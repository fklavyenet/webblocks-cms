@php($editorRecovery = $editorRecovery ?? ($recoveryPage ? app(\WebBlocks\Cms\Support\EditorRecovery\EditorRecovery::class)->form(request()->user(), $recoveryPage, $recoveryBlock ?? null, $recoveryLocale ?? null) : null))
@if ($editorRecovery)
    <div class="wb-card wb-card-muted" data-wb-editor-recovery
         data-endpoint="{{ $editorRecovery['endpoint'] }}" data-identity="{{ $editorRecovery['identity'] }}"
         data-locale="{{ $editorRecovery['locale'] }}" data-block-id="{{ $editorRecovery['block_id'] }}"
         data-roots="{{ $editorRecovery['roots'] }}"
         data-form-context="{{ isset($editorRecovery['context']) ? json_encode($editorRecovery['context'], JSON_THROW_ON_ERROR) : '' }}"
         data-context-fields="{{ $editorRecovery['context_fields'] ?? '' }}"
         @foreach (['ready', 'pending', 'protected', 'failed', 'available', 'paused', 'conflict', 'discarded', 'saving', 'save_failed', 'auth_failed', 'validation_failed'] as $message)
             data-message-{{ $message }}="{{ __('webblocks-cms::recovery.'.$message) }}"
         @endforeach>
        @if (isset($editorRecovery['context']))
            <input type="hidden" name="_editor_form_kind" value="{{ $editorRecovery['context']['form_kind'] }}">
        @endif
        <input type="hidden" name="_editor_recovery_session" value="{{ old('_editor_recovery_session') }}">
        <input type="hidden" name="_editor_recovery_base" value="{{ $editorRecovery['base'] }}">
        <div class="wb-card-body wb-stack wb-gap-2">
            <strong>{{ __('webblocks-cms::recovery.title') }}</strong>
            <span class="wb-text-sm" data-recovery-status role="status" aria-live="polite">{{ __('webblocks-cms::recovery.ready') }}</span>
            <ul class="wb-text-sm" data-recovery-errors></ul>
            <a class="wb-link" href="{{ route('webblocks.auth.login') }}" target="_blank" rel="noopener noreferrer" data-recovery-login hidden>{{ __('webblocks-cms::recovery.sign_in') }}</a>
            <a class="wb-link" href="{{ $editorRecovery['editor_url'] }}" target="_blank" rel="noopener noreferrer" data-recovery-saved-link hidden>{{ __('webblocks-cms::recovery.check_saved') }}</a>
            <span class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::recovery.help') }}</span>
            <div class="wb-stack wb-gap-2" data-recovery-choice hidden>
                <p class="wb-alert wb-alert--soft wb-alert-warning" data-recovery-conflict hidden>{{ __('webblocks-cms::recovery.conflict') }}</p>
                <label class="wb-label" data-recovery-review hidden><input type="checkbox" data-recovery-reviewed> {{ __('webblocks-cms::recovery.reviewed') }}</label>
                <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                    <button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-recovery-restore data-wb-action-label="{{ __('webblocks-cms::modal-submit.restoring') }}">{{ __('webblocks-cms::recovery.restore') }}</button>
                    <button type="button" class="wb-btn wb-btn--solid wb-btn--danger" data-recovery-discard data-wb-action-label="{{ __('webblocks-cms::modal-submit.processing') }}">{{ __('webblocks-cms::recovery.discard') }}</button>
                    <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-recovery-continue>{{ __('webblocks-cms::recovery.continue') }}</button>
                </div>
            </div>
        </div>
    </div>
@endif
