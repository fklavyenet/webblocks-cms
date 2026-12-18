<dialog class="wb-modal wb-modal-lg" id="{{ $updateModalId }}" aria-labelledby="{{ $updateModalId }}-title" aria-describedby="{{ $updateModalId }}-body">
    <form class="wb-modal-dialog" method="POST" action="{{ $updateAction }}" data-wb-action-progress="false" data-wb-action-label="{{ __('webblocks-cms::modal-submit.updating') }}">
        @csrf
        @foreach ($updateFields ?? [] as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        <div class="wb-modal-header">
            <h2 class="wb-modal-title" id="{{ $updateModalId }}-title">{{ $updateText('update_confirm_title', ['label' => $updateName]) }}</h2>
            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $updateText('update_confirm_cancel') }}">
                <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
            </button>
        </div>
        <div class="wb-modal-body wb-stack wb-stack-4">
            <p class="wb-m-0" id="{{ $updateModalId }}-body">{{ $updateBody }}</p>
            <section class="wb-stack wb-stack-3" aria-labelledby="{{ $updateModalId }}-release-notes">
                <h3 class="wb-m-0" id="{{ $updateModalId }}-release-notes">{{ $updateText('update_release_notes') }}</h3>
                @if (is_string($updateRelease['summary'] ?? null) && $updateRelease['summary'] !== '')
                    <p class="wb-mb-0">{{ $updateRelease['summary'] }}</p>
                @endif
                @if (! empty($updateRelease['note_items']))
                    <ul class="wb-marker-list wb-text-sm">
                        @foreach ($updateRelease['note_items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @elseif (is_string($updateRelease['notes'] ?? null) && $updateRelease['notes'] !== '')
                    <p class="wb-mb-0">{{ $updateRelease['notes'] }}</p>
                @elseif (empty($updateRelease['summary']))
                    <p class="wb-text-sm wb-text-muted wb-mb-0">{{ $updateText('update_release_notes_unavailable') }}</p>
                @endif
                @if (! empty($updateRelease['details_url']))
                    <a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ $updateRelease['details_url'] }}" target="_blank" rel="noopener noreferrer">
                        <i class="wb-icon wb-icon-external-link" aria-hidden="true"></i>{{ $updateText('update_release_notes_link') }}
                    </a>
                @endif
            </section>
            @if ($updateHelp ?? null)
                <p class="wb-text-sm wb-text-muted wb-mb-0">{{ $updateHelp }}</p>
            @endif
        </div>
        <div class="wb-modal-footer">
            <div class="wb-cluster wb-cluster-2">
                <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary">{{ $updateText('update_confirm_submit') }}</button>
                <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ $updateText('update_confirm_cancel') }}</button>
            </div>
        </div>
    </form>
</dialog>
