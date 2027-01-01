<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotOperation;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotPolicy;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotRemoval;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotSnapshot;

final class ExtensionRemovalCommand extends Command
{
  protected $signature = 'cms:extension-removal {action=report} {id?} {--package=} {--key=} {--confirm}';

  protected $description = 'Plan or recover a maintenance removal. Pass the encrypted approval on standard input.';

  public function handle(PilotRemoval $pilot): int
  {
    $id = (string) $this->argument('id');
    $action = $this->argument('action');
    try {
      if ($action === 'report') {
        return $this->call('cms:extension-residuals');
      }
      if (in_array($action, ['preflight', 'verify'], true)) {
        if (config('webblocks-plugins.removal_pilot') !== true || ! app()->isDownForMaintenance() || ! $this->option('no-interaction')) {
          return self::FAILURE;
        }
        $proof = Crypt::decryptString((string) fgets(STDIN, 4096));
        [$task, $target, $time] = explode('/', $proof);
        if ($task !== $action || $target !== $id || abs(now()->timestamp - (int) $time) > 60) {
          return self::FAILURE;
        }
      }
      if ($action === 'preflight') {
        $item = DB::table('wbcms_ext_installs')->find($id);
        $data = PilotSnapshot::capture($item);
        $this->line(PilotPolicy::digest($data));

        return self::SUCCESS;
      }
      if ($action === 'verify') {
        $op = DB::table('wbcms_ext_operations')->where(['operation_key' => $id, 'action' => 'erase'])->firstOrFail();
        $this->line((new PilotOperation($op))->verify());

        return self::SUCCESS;
      }
      if ($action === 'result') {
        $data = $pilot->result($id);
      } elseif (! preg_match('/\A[1-9]\d{0,17}\z/', $id)) {
        return self::INVALID;
      } elseif ($action === 'plan') {
        $data = $pilot->plan((int) $id);
      } elseif (in_array($action, ['execute', 'resume', 'restore'], true) && $this->option('confirm')) {
        $data = $pilot->execute((int) $id, ['action' => $action, 'package' => $this->option('package'),
          'idempotency_key' => $this->option('key'), 'confirm' => true, 'plan' => trim((string) fgets(STDIN, 4096))]);
      } else {
        return self::INVALID;
      }
      $this->line(json_encode($data, JSON_THROW_ON_ERROR));

      return empty($data['blocked']) ? self::SUCCESS : self::FAILURE;
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::residuals.unavailable'));

      return self::FAILURE;
    }
  }
}
