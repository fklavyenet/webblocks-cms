<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use WebBlocks\Cms\Support\Updates\ReleaseDefaults;

final class InstallationHistoryClient
{
  public function preview(): array
  {
    $identity = app(InstallationIdentityRepository::class);
    if (! $identity->mayReport()) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }

    return ['product' => 'webblocks-cms', 'installation_id' => $identity->id(),
      'aliases' => DB::table('wbcms_installation_aliases')->where('state', 'pending')->get(['kind', 'value'])->map(fn ($row) => (array) $row)->all()];
  }

  public function complete(string $request, #[\SensitiveParameter] string $authorization): array
  {
    if (! Str::isUuid($request)) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
    $identity = app(InstallationIdentityRepository::class);
    $payload = $this->preview();
    $expectedUuid = $payload['installation_id'];
    DB::table('wbcms_installation_deliveries')->updateOrInsert(['stream' => 'history-migration'], ['migration_request' => $request, 'state' => 'attempting']);
    $url = ReleaseDefaults::SERVER_URL.'/api/installation-migrations/'.$request;
    $client = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)->withToken($authorization);
    $response = $client->post($url.'/complete', ['product' => $payload['product'], 'installation_id' => $identity->id()]);
    $data = $response->json('data');
    if (! $response->successful() || $response->json('status') !== 'ok' || ! is_array($data) || ($data['state'] ?? null) !== 'completed' || ($data['request_id'] ?? null) !== $request || ($data['product_key'] ?? null) !== 'webblocks-cms' || ! is_int($data['installation_record_id'] ?? null) || $data['installation_record_id'] < 1) {
      throw new RuntimeException(__('webblocks-cms::installation.migration_unconfirmed'));
    }
    $readResponse = $client->get($url);
    $readback = $readResponse->json('data');
    if (! $readResponse->successful() || $readResponse->json('status') !== 'ok' || ! is_array($readback) || ($readback['request_id'] ?? null) !== $request || ($readback['product_key'] ?? null) !== 'webblocks-cms' || ($readback['state'] ?? null) !== 'completed' || ($readback['installation_record_id'] ?? null) !== ($data['installation_record_id'] ?? null)) {
      throw new RuntimeException(__('webblocks-cms::installation.migration_unconfirmed'));
    }
    DB::transaction(function () use ($data, $expectedUuid): void {
      $row = DB::table('wbcms_installations')->where('id', 1)->lockForUpdate()->first();
      if (! $row || $row->installation_id !== $expectedUuid) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      foreach (DB::table('wbcms_installation_aliases')->where('state', 'pending')->get() as $alias) {
        $digest = hash('sha256', ($alias->kind === 'production_v2' ? 'production_v2' : 'legacy_uuid').'|'.$alias->value);
        if (in_array($digest, $data['matched_alias_digests'] ?? [], true)) {
          DB::table('wbcms_installation_aliases')->where('id', $alias->id)->update(['state' => 'matched']);
        }
      }
      DB::table('wbcms_installation_deliveries')->where('stream', 'history-migration')->update(['state' => 'accepted', 'accepted_at' => now('UTC')]);
    });

    return ['state' => 'completed', 'request_id' => $request, 'installation_record_id' => $data['installation_record_id']];
  }
}
