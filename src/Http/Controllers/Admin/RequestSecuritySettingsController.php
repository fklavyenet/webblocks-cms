<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use WebBlocks\Cms\Actions\System\UpdateRequestSecuritySettings;
use WebBlocks\Cms\Http\Requests\Admin\RequestSecuritySettingsRequest;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

class RequestSecuritySettingsController extends Controller
{
  public function update(RequestSecuritySettingsRequest $request, UpdateRequestSecuritySettings $update): RedirectResponse|JsonResponse
  {
    $update->handle($request->validated());
    if (Native::active()) {
    return Native::ok();
    }

    return redirect()->route('admin.system.settings.edit', ['tab' => 'security'])
      ->with('status', app(CmsTranslator::class)->admin('system_settings.security_saved', app(AdminLocaleResolver::class)->locale()));
  }
}
