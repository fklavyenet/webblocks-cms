<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Throwable;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\CleanupInstallationIdentitySources;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Http\Requests\Admin\InstallationRequest;
use WebBlocks\Cms\Support\Installation\InstallationHistoryClient;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;

final class InstallationController
{
  public function show(InstallationRequest $request, InstallationIdentityRepository $identity): mixed
  {
    $status = $identity->status();

    return ($request->expectsJson() || $request->routeIs('internal-content-api.*'))
      ? response()->json(['ok' => true, 'data' => $status])->header('Cache-Control', 'private, no-store')
      : response()->view('webblocks-cms::admin.system.installation', ['installation' => $status])->header('Cache-Control', 'private, no-store');
  }

  public function update(InstallationRequest $request): mixed
  {
    try {
      $operation = $request->route('operation');
      $data = match ($operation) {
        'adopt' => ['installation_id' => app(AdoptInstallationIdentity::class)->execute()],
        'resolve' => ['installation_id' => app(ResolveInstallationEnvironment::class)->execute(
          $request->validated('mode'), $request->validated('expected_uuid'), $request->validated('operation_id'), $request->user()?->id)],
        'cleanup' => app(CleanupInstallationIdentitySources::class)->execute(),
        'preview' => app(InstallationHistoryClient::class)->preview(),
        'complete' => app(InstallationHistoryClient::class)->complete($request->validated('request_id'), $request->validated('authorization')),
        default => throw new \RuntimeException,
      };
      if ($operation === 'adopt' && $data['installation_id'] === null) {
      throw new \RuntimeException;
      }
      if ($request->expectsJson() || $request->routeIs('internal-content-api.*')) {
        return response()->json(['ok' => true, 'data' => $data])->header('Cache-Control', 'private, no-store');
      }

      return redirect()->route('admin.system.installation.show')->with('status', __('webblocks-cms::installation.saved'));
    } catch (Throwable) {
      return ($request->expectsJson() || $request->routeIs('internal-content-api.*'))
        ? response()->json(['ok' => false, 'code' => 'installation_unconfirmed'], 409)
        : redirect()->route('admin.system.installation.show')->withErrors(['installation' => __($request->route('operation') === 'complete' ? 'webblocks-cms::installation.migration_unconfirmed' : 'webblocks-cms::installation.conflict')]);
    }
  }
}
