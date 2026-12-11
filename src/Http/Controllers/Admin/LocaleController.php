<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Locales\SaveLocale;
use WebBlocks\Cms\Http\Requests\Admin\LocaleRequest;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Queries\AdminTableSort;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\Locales\LocaleLifecycleGuard;
use WebBlocks\Cms\Support\Locales\LocaleOptionCatalog;

class LocaleController extends Controller
{
  public function __construct(
    private readonly LocaleLifecycleGuard $lifecycleGuard,
    private readonly LocaleOptionCatalog $localeOptionCatalog,
  ) {}

  public function index(): View
  {
    $totalCount = Locale::query()->count();
    $locales = Locale::query()
      ->orderByDesc('is_default')
      ->orderBy('name')
      ->tap(fn ($query) => AdminTableSort::for('locales')->apply($query))
      ->paginate(AdminPagination::perPage())->withQueryString();

    AdminPagination::redirectOutOfRange($locales);

    return view('webblocks-cms::admin.locales.index', [
      'locales' => $locales,
      'reports' => $this->lifecycleGuard->inspectMany(collect($locales->items())),
      'totalCount' => $totalCount,
      'filteredCount' => $locales->total(),
    ]);
  }

  public function create(): View
  {
    $installedCodes = Locale::query()->pluck('code')->all();

    return view('webblocks-cms::admin.locales.form', [
      'locale' => new Locale(['is_enabled' => true]),
      'localeOptions' => $this->localeOptionCatalog->options($installedCodes),
      'formAction' => route('admin.locales.store'),
      'formMethod' => 'POST',
    ]);
  }

  public function store(LocaleRequest $request): RedirectResponse
  {
    $locale = app(SaveLocale::class)->execute($request->validated());

    return redirect()->route('admin.locales.edit', $locale)->with('status_key', 'locales_form.created');
  }

  public function edit(Locale $locale): View
  {
    return view('webblocks-cms::admin.locales.form', [
      'locale' => $locale,
      'localeOptions' => $this->localeOptionCatalog->options(Locale::query()->whereKeyNot($locale->id)->pluck('code')->all()),
      'report' => $this->lifecycleGuard->inspect($locale),
      'formAction' => route('admin.locales.update', $locale),
      'formMethod' => 'PUT',
    ]);
  }

  public function update(LocaleRequest $request, Locale $locale): RedirectResponse
  {
    app(SaveLocale::class)->execute($request->validated(), $locale);

    return redirect()->route('admin.locales.edit', $locale)->with('status_key', 'locales_form.updated');
  }

  public function enable(Locale $locale): RedirectResponse
  {
    try {
      app(SaveLocale::class)->setEnabled($locale, true);
    } catch (ValidationException $exception) {
      return redirect()->route('admin.locales.index')->withErrors($exception->errors());
    }

    return redirect()->route('admin.locales.index')->with('status_key', 'locales_index.enabled_success');
  }

  public function disable(Locale $locale): RedirectResponse
  {
    try {
      app(SaveLocale::class)->setEnabled($locale, false);
    } catch (ValidationException $exception) {
      return redirect()->route('admin.locales.index')->withErrors($exception->errors());
    }

    return redirect()->route('admin.locales.index')->with('status_key', 'locales_index.disabled_success');
  }

  public function destroy(Locale $locale): RedirectResponse
  {
    try {
      app(SaveLocale::class)->delete($locale);
    } catch (ValidationException $exception) {
      return redirect()->route('admin.locales.index')->withErrors($exception->errors());
    }

    return redirect()->route('admin.locales.index')->with('status_key', 'locales_index.deleted_success');
  }
}
