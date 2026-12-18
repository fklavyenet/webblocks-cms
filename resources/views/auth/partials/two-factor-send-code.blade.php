<form method="POST" action="{{ route('webblocks.two-factor.send') }}" class="wb-stack-2">
    @csrf
    <input type="hidden" name="purpose" value="{{ $purpose }}">
    <input type="hidden" name="tab" value="{{ $sendTab }}">
    @if (isset($returnUser))<input type="hidden" name="target_user_id" value="{{ $returnUser }}">@endif
    <p class="wb-text-muted">{{ __('webblocks-cms::two-factor.send_help') }}</p>
    <div><button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.verifying') }}">{{ __('webblocks-cms::two-factor.request_code') }}</button></div>
</form>
