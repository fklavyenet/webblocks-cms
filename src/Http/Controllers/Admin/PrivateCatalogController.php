<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use WebBlocks\Cms\Actions\Extensions\ManagePrivateCatalog;
use WebBlocks\Cms\Http\Requests\Plugins\PrivateCatalogRequest;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogConnection;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;

final class PrivateCatalogController
{
  public function show(PrivateCatalogRequest $request, PrivateCatalogConnection $connection): mixed
  {
    $status = $connection->status();

    return $request->route('api')
      ? response()->json(['ok' => true, 'data' => $status])->header('Cache-Control', 'private, no-store')
      : view('webblocks-cms::admin.plugins.catalog.connection', [
        'connection' => $status,
        'showPairing' => ! $status['configured'] || $status['status'] !== 'connected' || $request->boolean('reconnect'),
      ]);
  }

  public function update(PrivateCatalogRequest $request, ManagePrivateCatalog $action): mixed
  {
    $operation = $request->route('operation');
    try {
      $status = $action->execute($request, $operation, $request->validated('code'));
    } catch (PrivateCatalogException $exception) {
      $reason = in_array($exception->reason, ['pairing_invalid', 'installation_url_invalid', 'in_progress', 'disconnected', 'unauthorized', 'installation_mismatch'], true)
        ? $exception->reason : 'unavailable';
      $message = __('webblocks-cms::catalog-connection.'.$reason);

      return $request->route('api')
        ? response()->json(['ok' => false, 'code' => 'private_catalog_'.$reason, 'message' => $message], $reason === 'pairing_invalid' ? 422 : 503)->header('Cache-Control', 'private, no-store')
        : redirect()->route('admin.plugins.connection.show', $operation === 'pair' ? ['reconnect' => 1] : [])->withErrors(['catalog_connection' => $message]);
    }
    $result = $operation === 'disconnect' && ! $status['remote_disconnect_confirmed'] ? 'disconnect_unconfirmed' : $operation.'_succeeded';

    return $request->route('api')
      ? response()->json(['ok' => true, 'data' => $status, 'result' => $result])->header('Cache-Control', 'private, no-store')
      : redirect()->route('admin.plugins.connection.show')->with('catalog_connection_result', $result);
  }
}
