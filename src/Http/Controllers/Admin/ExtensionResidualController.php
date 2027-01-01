<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use WebBlocks\Cms\Http\Requests\Admin\ExtensionResidualRequest;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotRemoval;
use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;

final class ExtensionResidualController
{
  public function plan(Request $request, PilotRemoval $pilot, int $id): Response|JsonResponse
  {
    abort_if(array_diff(array_keys($request->all()), ['_token']), 422);

    return $this->respond($request, $pilot->plan($id, $request));
  }

  public function execute(Request $request, PilotRemoval $pilot, int $id): Response|JsonResponse
  {
    $rules = [
      'plan' => 'required|string|max:4096', 'package' => 'required|string|max:190',
      'idempotency_key' => 'required|uuid', 'confirm' => 'required|in:1', 'action' => 'required|in:execute,resume,restore',
    ];
    abort_if(array_diff(array_keys($request->all()), array_keys($rules), ['_token']), 422);
    $input = validator($request->all(), $rules);
    abort_if($input->fails(), 422);

    return $this->respond($request, $pilot->execute($id, $input->validated(), $request));
  }

  public function result(Request $request, PilotRemoval $pilot, string $id): Response|JsonResponse
  {
    return $this->respond($request, $pilot->result($id, $request));
  }

  private function respond(Request $request, array $result): Response|JsonResponse
  {
    $response = $request->attributes->get('cms_native_management')
      ? response()->json($result)
      : response()->view('webblocks-cms::admin.system.residuals.removal', compact('result'));

    return $response->header('Cache-Control', 'private, no-store');
  }

  public function index(ExtensionResidualRequest $request, ResidualInventory $inventory): Response|JsonResponse
  {
    $filters = array_filter($request->validated(), fn ($value) => $value !== null && $value !== '');
    $rows = $inventory->listing($filters);
    if ($request->attributes->get('cms_native_management')) {
      return response()->json(['data' => $rows->items(), 'page' => $rows->currentPage(),
        'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'executable' => false]);
    }
    AdminPagination::redirectOutOfRange($rows, $request);

    return response()->view('webblocks-cms::admin.system.residuals.index', compact('rows', 'filters'))
      ->header('Cache-Control', 'private, no-store');
  }

  public function preview(ExtensionResidualRequest $request, ResidualInventory $inventory, int $id): Response|JsonResponse
  {
    $token = $request->attributes->get('cms_api_token');
    $actor = ($token ? 'api:'.$token->getKey() : 'panel').':'.$request->user()->getAuthIdentifier();
    $report = $inventory->preview($id, $actor, $request->validated());
    if ($request->attributes->get('cms_native_management')) {
      return response()->json($report);
    }

    return response()->view('webblocks-cms::admin.system.residuals.preview', [
      'report' => $report, 'item' => $report['summary'], 'measure' => $request->boolean('measure'),
    ])->header('Cache-Control', 'private, no-store');
  }
}
