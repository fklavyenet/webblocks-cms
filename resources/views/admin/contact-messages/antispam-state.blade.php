@php
    $central = $message->antispam;
    $text = static fn ($key, $replace = []) => __('webblocks-cms::antispam.'.$key, $replace);
    $canModerate = $canModerateAntispam ?? false;
    $pendingFeedback = $antispamPendingFeedback ?? 0;
    $shareFeedback = ($antispamFeedbackEnabled ?? false) && ($antispamConnectionEnabled ?? false);
@endphp
@if ($central || ($antispamConnectionEnabled ?? false))
    <section class="wb-card">
        <header class="wb-card-header"><h2 class="wb-card-title">WebBlocks Antispam</h2></header>
        <div class="wb-card-body wb-stack wb-stack-3">
            @if ($central && ($antispamConnectionEnabled ?? false) && ($central?->error_code || ! $central?->assessment_id || ($shareFeedback && $pendingFeedback)))
                <div class="wb-alert wb-alert--soft wb-alert-warning">{{ $text($central?->assessment_id ? ($pendingFeedback ? 'feedback_pending' : 'status_saved_pending') : ($message->resolvedNotificationStatus() === 'sent' ? 'assessment_pending' : 'pending_help')) }}</div>
            @endif
            <div class="wb-table-wrap"><table class="wb-table" aria-label="WebBlocks Antispam"><tbody>
                <tr><th scope="row" class="wb-table-key">{{ $text('assessment') }}</th><td>{{ $text($central?->assessment_id ? 'assessed' : ($central ? 'pending' : 'not_assessed')) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $text('score') }}</th><td>{{ $central?->remote_score ?? '—' }}</td></tr>
                @if ($central?->assessment_id)
                    <tr><th scope="row" class="wb-table-key">{{ $text('model') }}</th><td>{{ $central?->model_version }} · {{ $text($central?->model_ready ? 'model_ready' : 'model_cold') }}</td></tr>
                    <tr><th scope="row" class="wb-table-key">{{ $text('feedback') }}</th><td>{{ $text(! $shareFeedback ? ($pendingFeedback ? 'feedback_paused' : 'feedback_off') : ($pendingFeedback ? 'pending' : (($antispamFeedbackCount ?? 0) ? 'synced_state' : 'not_reviewed'))) }}</td></tr>
                @endif
                @if ($central?->error_code)<tr><th scope="row" class="wb-table-key">{{ $text('problem') }}</th><td>{{ $text('error_'.$central?->error_code) }}</td></tr>@endif
            </tbody></table></div>
        </div>
        @if ($canModerate)<footer class="wb-card-footer wb-cluster wb-gap-2">
            @foreach (['spam', 'ham'] as $label)
                <form method="POST" action="{{ route('admin.contact-messages.antispam.feedback', $message) }}">
                    @csrf <input type="hidden" name="label" value="{{ $label }}">
                    <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $text('mark_'.$label) }}</button>
                </form>
            @endforeach
            @if (($antispamConnectionEnabled ?? false) && ($central?->error_code || ! $central?->assessment_id || ($shareFeedback && $pendingFeedback)))
                <form method="POST" action="{{ route('admin.contact-messages.antispam.retry', $message) }}">@csrf
                    <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit">{{ $text($central ? 'retry' : 'assess') }}</button>
                </form>
            @endif
        </footer>@endif
    </section>
@endif
