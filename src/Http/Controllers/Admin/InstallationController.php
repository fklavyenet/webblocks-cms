<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Throwable;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\CleanupInstallationIdentitySources;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Http\Requests\Admin\InstallationRequest;
use WebBlocks\Cms\Support\Installation\InstallationHistoryClient;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;

final class InstallationController
{
  public function show(InstallationRequest $request, InstallationIdentityRepository $identity): JsonResponse
  {
    $status = $identity->status();

    return response()->json(['ok' => true, 'data' => $status])->header('Cache-Control', 'private, no-store');
  }

  public function update(InstallationRequest $request): JsonResponse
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

      return response()->json(['ok' => true, 'data' => $data])->header('Cache-Control', 'private, no-store');
    } catch (Throwable) {
      return response()->json(['ok' => false, 'code' => 'installation_unconfirmed'], 409);
    }
  }
}
