<?php

namespace WebBlocks\Cms\Support\InternalContentApi;

use Illuminate\Http\JsonResponse;

/** JSON transport for the same validated native operation used by the panel. */
final class NativeManagementResponse
{
  public static function active(): bool
  {
    return request()->attributes->get('cms_native_management') === true;
  }

  public static function ok(array $data = [], int $status = 200): JsonResponse
  {
    return response()->json(app(InternalApiResponseMetadata::class)->merge(['ok' => true, ...$data]), $status)
      ->header('Cache-Control', 'private, no-store');
  }

  public static function error(string $code, int $status = 409, array $data = []): JsonResponse
  {
    return response()->json(['ok' => false, 'code' => $code, ...$data], $status)->header('Cache-Control', 'private, no-store');
  }
}
