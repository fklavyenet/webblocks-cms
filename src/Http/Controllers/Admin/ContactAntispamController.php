<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use WebBlocks\Cms\Actions\ContactMessages\ModerateContactMessage;
use WebBlocks\Cms\Actions\Sites\SaveAntispamSettings;
use WebBlocks\Cms\Actions\System\SaveAntispamInstallationSettings;
use WebBlocks\Cms\Http\Requests\Admin\AntispamInstallationSettingsRequest;
use WebBlocks\Cms\Http\Requests\Admin\AntispamSettingsRequest;
use WebBlocks\Cms\Http\Requests\Admin\ContactAntispamRequest;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\ContactAntispamPolicy;
use WebBlocks\Cms\Support\Antispam\AntispamInstallationSettings;
use WebBlocks\Cms\Support\Antispam\ContactAntispamService;

final class ContactAntispamController extends Controller
{
  public function updateInstallation(AntispamInstallationSettingsRequest $request, SaveAntispamInstallationSettings $action)
  {
    $action->execute($request->validated());

    return redirect()->route('admin.system.settings.edit', ['tab' => 'antispam'])->with('status', __('webblocks-cms::antispam.saved'));
  }

  public function edit(Request $request, Site $site)
  {
    abort_unless(app(ContactAntispamPolicy::class)->settings($request->user(), $site), 403);

    return response()->view('webblocks-cms::admin.contact-messages.antispam-settings', [
      'site' => $site, 'settings' => AntispamSite::find($site->id),
    ])->header('Cache-Control', 'no-store');
  }

  public function update(AntispamSettingsRequest $request, Site $site, SaveAntispamSettings $action)
  {
    $action->execute($site, $request->validated());

    return redirect()->route('admin.system.settings.edit', ['tab' => 'antispam'])->with('status', __('webblocks-cms::antispam.saved'));
  }

  public function retry(ContactAntispamRequest $request, ContactMessage $contactMessage, ContactAntispamService $service)
  {
    if (! app(AntispamInstallationSettings::class)->centralEnabled() || (! $service->prepare($contactMessage, preserveStatus: true) && ! $contactMessage->antispam)) {
      return back()->with('warning', __('webblocks-cms::antispam.error_not_configured'));
    }
    $ok = $service->sync($contactMessage);

    return back()->with($ok ? 'status' : 'warning', __('webblocks-cms::antispam.'.($ok ? 'synced' : 'pending_help')));
  }

  public function feedback(ContactAntispamRequest $request, ContactMessage $contactMessage, ModerateContactMessage $action)
  {
    $label = $request->validated('label');
    $ok = $action->execute($contactMessage, $label === 'spam' ? 'spam' : 'read', $label);

    if (! app(AntispamInstallationSettings::class)->feedbackEnabled() || ! $contactMessage->fresh()->antispam) {
    return back()->with('status', __('webblocks-cms::antispam.local_only'));
    }

    return back()->with($ok ? 'status' : 'warning', __('webblocks-cms::antispam.'.($ok ? 'feedback_saved' : 'feedback_pending')));
  }
}
