<?php

namespace WebBlocks\Cms\Support\Audit;

use Illuminate\Support\Facades\Auth;

class CurrentActorResolver
{
  public function resolve(mixed $user = null, ?string $preferredSource = null): array
  {
    $resolvedUser = $user;

    if (! $resolvedUser) {
      // Bearer requests use delegated identity only, never an ambient session.
      $request = app()->bound('request') ? request() : null;
      $resolvedUser = $request?->attributes->has('cms_api_token')
        ? $request->attributes->get('cms_api_user')
        : Auth::user();
    }

    return [
      'user' => $resolvedUser,
      'user_id' => $resolvedUser?->id,
      'source' => $preferredSource ?: $this->defaultSource($resolvedUser),
    ];
  }

  private function defaultSource(mixed $user): string
  {
    if ($user) {
      return 'admin';
    }

    if (app()->runningInConsole()) {
      return 'console';
    }

    return 'system';
  }
}
