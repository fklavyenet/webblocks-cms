<?php

namespace WebBlocks\Cms\Support\SystemPages;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use WebBlocks\Cms\Http\Middleware\CheckSiteMaintenance;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Pages\PageRouteResolver;
use WebBlocks\Cms\Support\Pages\PublicMount;
use WebBlocks\Cms\Support\Sites\SiteResolver;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

final class PayloadTooLargeResponse
{
  public function render(Request $request, HttpExceptionInterface $exception): ?Response
  {
    if ($request->is('webadmin/api', 'webadmin/api/*') || is_file(resource_path('views/errors/413.blade.php'))) {
      return null;
    }

    // ValidatePostSize can reject the body before routing and session startup.
    // Match only to determine ownership. Never dispatch or replay the request.
    try {
      $route = $request->route() ?? Route::getRoutes()->match($request);
    } catch (HttpExceptionInterface) {
      return null;
    }

    $panel = $request->is('webadmin', 'webadmin/*') && $route->named('admin.*') && Route::has('admin.dashboard');
    $site = null;
    $media = false;
    if ($panel) {
      $locale = app(AdminLocaleResolver::class)->locale();
      $media = $route->named('admin.media.store') && Route::has('admin.media.index');
      $destination = $media ? route('admin.media.index', ['modal' => 'upload-asset']) : route('admin.dashboard');
      $action = $media ? 'modal-submit.choose_smaller_file' : 'admin-feedback.not_found.back';
    } elseif (in_array(CheckSiteMaintenance::class, $route->middleware(), true)) {
      $site = app(SiteResolver::class)->current($request);
      $locale = app(LocaleResolver::class)->forError($request, $site)->code;
      $destination = app(PageRouteResolver::class)->homePath($locale, $site) ?? app(PublicMount::class)->path('/');
      $action = 'public.errors.not_found.cta';
    } else {
      return null;
    }

    $translator = app(CmsTranslator::class);
    $text = static fn (string $key) => $translator->get(match ($key) {
      'cta' => $action,
      'body' => $media ? 'modal-submit.upload_too_large' : 'modal-submit.request_too_large',
      'title' => 'modal-submit.too_large_title',
    }, $locale);

    return response()->view('webblocks-cms::errors.413', compact('locale', 'site', 'panel', 'destination', 'text'), 413, $exception->getHeaders())
      ->header('X-Robots-Tag', 'noindex, nofollow')
      ->header('Cache-Control', 'private, no-store');
  }
}
