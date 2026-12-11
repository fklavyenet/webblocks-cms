<?php

namespace WebBlocks\Cms\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use WebBlocks\Cms\Policies\NativeManagementApiPolicy;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenActivityLogger;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse;

final class AuthorizeNativeManagementApi
{
  public function handle(Request $request, Closure $next, string $confirmation = ''): mixed
  {
    $request->headers->set('Accept', 'application/json');
    $token = $request->attributes->get('cms_api_token');
    abort_unless(app(NativeManagementApiPolicy::class)->allows($token), 403);
    // In particular, never use a logged-in browser user instead of this actor.
    $actor = $token->creator;
    $request->attributes->set('cms_native_management', true);
    $request->attributes->set('cms_api_user', $actor);
    $request->setUserResolver(fn () => $actor);
    $guard = Auth::guard();
    $previous = $guard->user();
    $guard->setUser($actor);
    try {
      if ($confirmation === 'confirmed' && $request->header('X-WebBlocks-Confirm') !== '1') {
        return NativeManagementResponse::error('explicit_confirmation_required', 422);
      }
      $route = (string) $request->route()?->getName();
      if (in_array($route, ['internal-content-api.system.settings.update', 'internal-content-api.system.settings.mail.update'], true)) {
        $mail = in_array($request->input('section'), ['mail', 'mail_mode', 'mail_custom'], true);
        if ($mail !== str_contains($route, '.mail.')) {
        return NativeManagementResponse::error('settings_section_capability_mismatch', 422);
        }
      }
      foreach (app(NativeManagementApiPolicy::class)->additionalCapabilities($request) as $capability) {
        if (! app(CmsApiTokenCapabilities::class)->has($token, $capability)) {
          app(CmsApiTokenActivityLogger::class)->capabilityDenied($token, $request, $capability);

          return NativeManagementResponse::error(str_replace('.', '_', $capability).'_capability_required', 403);
        }
      }
      // Archive filesystem paths are panel-owned. API clients upload a package.
      if ($route === 'internal-content-api.sites.promote.dry-run' && $request->filled('archive_path')) {
        return NativeManagementResponse::error('archive_upload_required', 422);
      }
      // Native definitions do not provide a back door to human-only markup.
      foreach (['before_html', 'start_html', 'end_html', 'after_html'] as $field) {
        if ($request->has($field)) {
          return NativeManagementResponse::error('human_only_html', 422);
        }
      }

      $response = $next($request);
      $response->headers->set('Cache-Control', 'private, no-store');

      return $response->getStatusCode() >= 500 ? NativeManagementResponse::error('native_management_failed', 500) : $response;
    } catch (ValidationException|AuthorizationException|ModelNotFoundException|HttpExceptionInterface $exception) {
      throw $exception;
    } catch (\Throwable $exception) {
      // Do not copy SMTP credentials, SQL bindings, archive paths or provider
      // exceptions into an API response, even on a debug-enabled host.
      Log::warning('Native management operation failed.', ['exception' => $exception::class, 'route' => $request->route()?->getName()]);

      return NativeManagementResponse::error('native_management_failed', 500);
    } finally {
      $previous ? $guard->setUser($previous) : $guard->forgetUser();
    }
  }
}
