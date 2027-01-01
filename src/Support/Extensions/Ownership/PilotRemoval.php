<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;

final class PilotRemoval
{
  private const OPERATIONS = 'wbcms_ext_operations';

  private function actor(?Request $request): string
  {
    abort_unless(OwnershipLedger::allowsPermanentRemoval(), 403);
    if (! $request) {
      abort_unless(PHP_SAPI === 'cli' && function_exists('posix_geteuid')
        && (string) config('webblocks-plugins.removal_cli_uid') === (string) posix_geteuid(), 403);

      return 'cli:'.posix_geteuid();
    }
    if ($request->attributes->get('cms_native_management')) {
      $token = $request->attributes->get('cms_api_token')?->fresh();
      $caps = app(CmsApiTokenCapabilities::class);
      abort_unless($token && $caps->has($token, 'extensions.residuals.erase') && $caps->has($token, 'extensions.residuals.read'), 403);

      return 'api:'.$token->getKey().':'.$token->creator->getKey();
    }
    $user = $request->user()?->fresh();
    abort_unless($user && $user->is_active && $user->isSuperAdmin() && $user->can('access-system'), 403);

    return 'panel:'.$user->getKey();
  }

  public static function fence(string $handle): void
  {
    if (in_array($handle, ['webblocks-polls', 'webblocks-forms'], true) && OwnershipLedger::ready()
      && DB::table(self::OPERATIONS.' as op')->join('wbcms_ext_installs as i', 'op.install_id', '=', 'i.id')
        ->where(['i.handle' => $handle, 'op.action' => 'erase'])->whereIn('op.status', ['running', 'partial'])->exists()) {
      throw new \RuntimeException(__('webblocks-cms::plugin-removal.busy'));
    }
  }

  private function pending(int $id): ?object
  {
    return DB::table(self::OPERATIONS)->where(['install_id' => $id, 'action' => 'erase'])
      ->whereIn('status', ['running', 'partial'])->first();
  }

  private function epoch(int $id): int
  {
    return (int) DB::table(self::OPERATIONS)->where('install_id', $id)->max('id');
  }

  public function plan(int $id, ?Request $request = null): array
  {
    $actor = $this->actor($request);
    $item = DB::table('wbcms_ext_installs')->find($id);
    abort_unless($item, 404);
    try {
      PilotPolicy::check(app()->isDownForMaintenance(), 'maintenance');
      PilotPolicy::release($item);
      $op = $this->pending($id) ?? DB::table(self::OPERATIONS)
        ->where(['install_id' => $id, 'action' => 'erase', 'status' => 'complete'])->first();
      if ($op) {
        return $this->result($op->operation_key, $request);
      }
      $snapshot = PilotSnapshot::capture($item);

      return $this->ticket($item, $snapshot, $actor, (string) Str::uuid(), ['execute'], $this->epoch($id));
    } catch (\Throwable $error) {
      return ['executable' => false, 'blocked' => [$error instanceof PilotBlocked ? $error->getMessage() : 'unverified']];
    }
  }

  private function ticket(object $item, array $data, string $actor, string $key, array $actions, int $step = 0): array
  {
    $expires = now()->addMinutes(5);
    $plan = [$actor, $item->id, $key, $expires->timestamp, $actions, PilotPolicy::digest($data), $step];

    return ['executable' => true, 'id' => $item->id, 'package' => $item->handle, 'site_ids' => $data['sites'],
      'tables' => array_map(fn ($t) => count($t['rows']), $data['tables']), 'files' => count($data['files']),
      'migrations' => array_column($data['history'], 'migration'), 'actions' => $actions, 'idempotency_key' => $key,
      'expires_at' => $expires->toIso8601String(), 'plan' => Crypt::encryptString(serialize($plan))];
  }

  public function execute(int $id, array $input, ?Request $request = null): array
  {
    $actor = $this->actor($request);
    try {
      [$owner, $install, $key, $expiry, $actions, $digest, $step] = unserialize(Crypt::decryptString($input['plan']), ['allowed_classes' => false]);
    } catch (\Throwable) {
      abort(422);
    }
    $item = DB::table('wbcms_ext_installs')->find($id);
    $action = $input['action'];
    abort_unless($install === $id && $item && $owner === $actor && $key === $input['idempotency_key']
      && $item->handle === $input['package'] && in_array($action, $actions, true) && (string) $input['confirm'] === '1', 422);
    $root = app(InstalledPluginRepository::class)->rootPath();
    $path = $root.'/'.$item->handle;
    PilotPolicy::database();
    $locks = [];
    $mutex = hash('sha256', 'webblocks-removal:'.DB::getDatabaseName());
    $pdo = DB::connection()->getPdo();
    $acquire = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $acquire->execute([$mutex]);
    abort_unless((int) $acquire->fetchColumn() === 1, 409);
    $acquire->closeCursor();
    try {
      foreach (['install' => $path, 'dependencies' => $root, 'database' => $path] as $kind => $target) {
        $lock = Cache::lock('webblocks-plugin-'.$kind.'-'.hash('sha256', $target), 600);
        abort_unless($lock->get(), 409);
        $locks[] = $lock;
      }
      abort_unless($this->actor($request) === $actor, 403);
      $op = DB::table(self::OPERATIONS)->where('operation_key', $key)->first();
      if ($op && ($action === 'execute' || $op->finished_at)) {
        return $this->result($key, $request);
      }
      abort_unless($expiry > now()->timestamp && app()->isDownForMaintenance(), 409);
      if (! $op) {
        abort_unless($action === 'execute' && ! $this->pending($id) && $this->epoch($id) === $step, 409);
        try {
          $data = PilotSnapshot::capture($item);
          PilotPolicy::check($digest === PilotPolicy::digest($data));
          PilotOperation::preflight($item, $digest);
          PilotSnapshot::save($key, $data);
          PilotPolicy::check($expiry > now()->timestamp && $data === PilotSnapshot::capture($item));
        } catch (\Throwable) {
          abort(409);
        }
        abort_unless($this->actor($request) === $actor, 403);
        $op = DB::transaction(function () use ($id, $key, $actor, $digest, $input, $request) {
          $opId = DB::table(self::OPERATIONS)->insertGetId(['install_id' => $id, 'operation_key' => $key,
            'actor_id' => $request?->user()?->getAuthIdentifier(), 'approval_digest' => hash('sha256', $input['plan']),
            'action' => 'erase', 'status' => 'running', 'started_at' => now()]);
          OwnershipLedger::step($opId, 'backup', 'installation', 'verified', expected: hash('sha256', $actor), observed: $digest);

          return DB::table(self::OPERATIONS)->find($opId);
        });
      } else {
        $this->authorizeResult($op, $actor);
        abort_unless($op->install_id === $id && $this->lastStep($op) === $step && $digest === PilotPolicy::digest(PilotSnapshot::load($key)), 409);
      }
      $query = DB::table(self::OPERATIONS)->where('id', $op->id);
      try {
        OwnershipLedger::step($op->id, 'approval', $action, 'verified', expected: hash('sha256', $input['plan']));
        (new PilotOperation($op))->run($action === 'restore');
        $query->update(['status' => $action === 'restore' ? 'restored' : 'complete', 'finished_at' => now(), 'result_code' => 'verified']);
      } catch (\Throwable $error) {
        $query->update(['status' => 'partial', 'result_code' => $error instanceof PilotBlocked ? $error->getMessage() : 'unverified']);
      }

      return $this->result($key, $request);
    } finally {
      $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$mutex]);
      foreach (array_reverse($locks) as $lock) {
        $lock->release();
      }
    }
  }

  private function lastStep(object $op): int
  {
    return DB::table('wbcms_ext_steps')->where('operation_id', $op->id)->max('id');
  }

  private function authorizeResult(object $op, string $actor): void
  {
    abort_unless($op->action === 'erase' && DB::table('wbcms_ext_steps')->where(['operation_id' => $op->id,
      'stage' => 'backup', 'expected_hash' => hash('sha256', $actor)])->exists(), 403);
  }

  public function result(string $key, ?Request $request = null): array
  {
    $actor = $this->actor($request);
    $op = DB::table(self::OPERATIONS)->where('operation_key', $key)->first();
    abort_unless($op, 404);
    $this->authorizeResult($op, $actor);
    $item = DB::table('wbcms_ext_installs')->find($op->install_id);
    [$tables, $runs] = PilotPolicy::release($item);
    $steps = DB::table('wbcms_ext_steps')->where('operation_id', $op->id)->orderBy('id')->get();
    $removed = $remaining = $unverified = [];
    $done = (bool) $op->finished_at;
    foreach (array_keys($tables + $runs) as $name) {
      if (! $done) {
        $events = isset($tables[$name])
          ? $steps->where('target', $name)->whereIn('stage', ['drop', 'restore'])
          : $steps->where('target', 'migrations')->whereIn('stage', ['history', 'history_restore']);
        $last = $events->last();
        if ($last && $last->status !== 'verified') {
          $unverified[] = $name;
        } elseif ($last && in_array($last->stage, ['drop', 'history'], true)) {
          $removed[] = $name;
        } else {
          $remaining[] = $name;
        }
      } elseif ($op->status === 'complete') {
        $removed[] = $name;
      } else {
        $remaining[] = $name;
      }
    }
    $result = ['operation' => $key, 'status' => $op->status, 'last_stage' => $steps->last()->stage,
      'package' => $item->handle, 'removed' => $removed, 'remaining' => [...$remaining, 'audit', 'backup', 'shared_catalog'],
      'blocked' => $done ? [] : [$op->result_code ?? 'interrupted'], 'unverified' => $unverified,
      'quarantined' => $done ? 0 : null,
      'files_removed' => $op->status === 'complete' ? $steps->where('stage', 'purge')->pluck('target')->unique()->count() : null];
    if (! $done) {
      try {
        $data = PilotSnapshot::load($key);
        $result['quarantined'] = 0;
        foreach ($data['files'] as $relative => $bytes) {
          if (is_file(PilotFiles::vault().'/'.$key.'.'.hash('sha256', $relative))) {
            $result['quarantined']++;
          }
        }
        $actions = $steps->contains('stage', 'rollback') ? ['restore'] : ['resume', 'restore'];

        return $result + $this->ticket($item, $data, $actor, $key, $actions, $steps->last()->id);
      } catch (\Throwable) {
        $result['blocked'][] = 'backup';
      }
    }

    return $result + ['executable' => false];
  }
}
