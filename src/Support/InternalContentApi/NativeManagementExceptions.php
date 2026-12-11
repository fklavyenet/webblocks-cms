<?php

namespace WebBlocks\Cms\Support\InternalContentApi;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Laravel's routing pipeline renders exceptions before outer middleware sees them. */
final class NativeManagementExceptions
{
  public static function register(Handler $handler): void
  {
    $handler->reportable(function (Throwable $exception) {
      if (! self::sensitive($exception)) {
      return null;
      }
      Log::warning('Native management operation failed.', ['exception' => $exception::class, 'route' => request()->route()?->getName()]);

      return false; // Do not log raw SMTP/SQL/provider exception text or bindings.
    });
    $handler->renderable(function (Throwable $exception, Request $request) {
      return self::sensitive($exception) ? NativeManagementResponse::error('native_management_failed', 500) : null;
    });
  }

  private static function sensitive(Throwable $exception): bool
  {
    return NativeManagementResponse::active()
      && ! $exception instanceof ValidationException
      && ! $exception instanceof AuthorizationException
      && ! $exception instanceof ModelNotFoundException
      && ! $exception instanceof HttpExceptionInterface;
  }
}
