@php
    $hasTargetedErrors = $errors->any() && (int) old('block_id') === $block->id;
    $resolvedLocaleCode = strtolower((string) ($block->getAttribute('resolved_locale_code') ?? app()->getLocale()));
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $successMessage = session('contact_form_success_block_id') === $block->id ? session('contact_form_success_message') : null;
    $contactFormCopy = [
        'submit' => $translator->get('blocks.contact_form.submit', $resolvedLocaleCode),
        'review' => $translator->get('blocks.contact_form.review', $resolvedLocaleCode),
        'storage' => $translator->get('blocks.contact_form.storage', $resolvedLocaleCode),
    ];
    foreach (['name', 'email', 'subject', 'message'] as $field) {
        $label = trim((string) $block->getAttribute($field.'_label'));
        $contactFormCopy[$field] = $label !== '' ? $label : $translator->get('blocks.contact_form.'.$field, $block->renderLocaleCode());
    }
    $showName = \WebBlocks\Cms\Support\Contact\ContactFormFields::visible($block, 'name');
    $showSubject = \WebBlocks\Cms\Support\Contact\ContactFormFields::visible($block, 'subject');
    $resolvedSubmitLabel = trim((string) ($block->submit_label ?? ''));
    $submitLabel = $resolvedSubmitLabel === '' || ($resolvedLocaleCode !== 'en' && $resolvedSubmitLabel === 'Send message')
        ? $contactFormCopy['submit']
        : $resolvedSubmitLabel;
    $formCheck = app(\WebBlocks\Cms\Support\Contact\ContactFormCheck::class);
    $formCheckName = $formCheck->fieldName($block);
    $consentLabelText = trim((string) ($block->consent_label ?? ''));
    $requiresConsent = (bool) $block->setting('consent_required', false);
    $consentUnavailable = $requiresConsent && $consentLabelText === '';
    $fieldErrors = fn (string $field) => $hasTargetedErrors ? $errors->get($field) : [];
    $privacyNoticeUrl = app(\WebBlocks\Cms\Support\Contact\ContactPrivacyNotice::class)->url($block);
@endphp

<section class="wb-card wb-public-contact-form-card" {{ $block->publicStyleAttributes() }}  id="contact-form-{{ $block->id }}">
    <div class="wb-card-body wb-stack wb-gap-4">
        @if ($block->title)
            <div class="wb-stack wb-gap-2">
                <h2 {{ $block->publicStyleAttributes('title') }}>{{ $block->title }}</h2>

                @if ($block->content)
                    <p {{ $block->publicStyleAttributes('body') }}>{{ $block->content }}</p>
                @endif
            </div>
        @elseif ($block->content)
            <p {{ $block->publicStyleAttributes('body') }}>{{ $block->content }}</p>
        @endif

        @if ($hasTargetedErrors)
            <div id="contact-errors-{{ $block->id }}" class="wb-alert wb-alert-danger" tabindex="-1" data-wb-contact-error-summary aria-labelledby="contact-errors-title-{{ $block->id }}">
                <div>
                    <div id="contact-errors-title-{{ $block->id }}" class="wb-alert-title">{{ $contactFormCopy['review'] }}</div>
                    <ul>
                        @foreach ($errors->getMessages() as $field => $messages)
                            @foreach ($messages as $message)
                                <li>
                                    @if (in_array($field, ['email', 'message'], true) || ($field === 'name' && $showName) || ($field === 'subject' && $showSubject) || ($field === 'consent' && $requiresConsent && ! $consentUnavailable))
                                        <a class="wb-link" href="#contact-{{ $field }}-{{ $block->id }}">{{ $message }}</a>
                                    @else
                                        {{ $message }}
                                    @endif
                                </li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <form data-wb-action-progress="false" data-wb-action-feedback data-wb-action-label="{{ $translator->get('modal-submit.processing', $resolvedLocaleCode) }}" method="POST" action="{{ route('contact-messages.store') }}" class="wb-stack wb-gap-3">
            @csrf
            <input type="hidden" name="block_id" value="{{ $block->id }}">
            <input type="hidden" name="page_id" value="{{ $page->id ?? $block->renderPageId() ?? $block->page_id }}">
            <input dir="ltr" type="hidden" name="source_url" value="{{ request()->getRequestUri() }}">
            <input type="hidden" name="_form_stamp" value="{{ $formCheck->issueStamp($block) }}">
            <input type="hidden" name="_form_check_name" value="{{ $formCheck->signedFieldName($block) }}">

            <div class="wb-sr-only" inert aria-hidden="true">
                <label for="contact-form-check-{{ $block->id }}">Leave this field empty</label>
                <input dir="auto" id="contact-form-check-{{ $block->id }}" type="text" name="{{ $formCheckName }}" tabindex="-1" autocomplete="off">
            </div>

            <div @class(['wb-grid wb-grid-2' => $showName])>
                @if ($showName)
                    <div class="wb-stack wb-gap-1">
                        <label for="contact-name-{{ $block->id }}" class="wb-label">{{ $contactFormCopy['name'] }}</label>
                        <input dir="auto" id="contact-name-{{ $block->id }}" name="name" @if ($fieldErrors('name')) aria-invalid="true" aria-describedby="contact-name-errors-{{ $block->id }}" @endif type="text" class="wb-input" value="{{ old('block_id') == $block->id ? old('name') : '' }}" maxlength="255" autocomplete="name" required>
                        @if ($fieldErrors('name'))
                            <div id="contact-name-errors-{{ $block->id }}" class="wb-text-sm wb-text-danger">
                                @foreach ($fieldErrors('name') as $message)<div>{{ $message }}</div>@endforeach
                            </div>
                        @endif
                    </div>
                @endif

                <div class="wb-stack wb-gap-1">
                    <label for="contact-email-{{ $block->id }}" class="wb-label">{{ $contactFormCopy['email'] }}</label>
                    <input dir="ltr" id="contact-email-{{ $block->id }}" name="email" @if ($fieldErrors('email')) aria-invalid="true" aria-describedby="contact-email-errors-{{ $block->id }}" @endif type="email" class="wb-input" value="{{ old('block_id') == $block->id ? old('email') : '' }}" maxlength="255" autocomplete="email" required>
                    @if ($fieldErrors('email'))
                            <div id="contact-email-errors-{{ $block->id }}" class="wb-text-sm wb-text-danger">
                                @foreach ($fieldErrors('email') as $message)<div>{{ $message }}</div>@endforeach
                            </div>
                        @endif
                </div>
            </div>

            @if ($showSubject)
                <div class="wb-stack wb-gap-1">
                    <label for="contact-subject-{{ $block->id }}" class="wb-label">{{ $contactFormCopy['subject'] }}</label>
                    <input dir="auto" id="contact-subject-{{ $block->id }}" name="subject" @if ($fieldErrors('subject')) aria-invalid="true" aria-describedby="contact-subject-errors-{{ $block->id }}" @endif type="text" class="wb-input" value="{{ old('block_id') == $block->id ? old('subject') : '' }}" maxlength="255">
                    @if ($fieldErrors('subject'))
                            <div id="contact-subject-errors-{{ $block->id }}" class="wb-text-sm wb-text-danger">
                                @foreach ($fieldErrors('subject') as $message)<div>{{ $message }}</div>@endforeach
                            </div>
                        @endif
                </div>
            @endif

            <div class="wb-stack wb-gap-1">
                <label for="contact-message-{{ $block->id }}" class="wb-label">{{ $contactFormCopy['message'] }}</label>
                <textarea dir="auto" id="contact-message-{{ $block->id }}" name="message" @if ($fieldErrors('message')) aria-invalid="true" aria-describedby="contact-message-errors-{{ $block->id }}" @endif class="wb-textarea" rows="7" required>{{ old('block_id') == $block->id ? old('message') : '' }}</textarea>
                @if ($fieldErrors('message'))
                            <div id="contact-message-errors-{{ $block->id }}" class="wb-text-sm wb-text-danger">
                                @foreach ($fieldErrors('message') as $message)<div>{{ $message }}</div>@endforeach
                            </div>
                        @endif
            </div>

            @if ($privacyNoticeUrl)
                <p {{ $block->publicStyleAttributes('body') }} class="wb-m-0"><a class="wb-link" href="{{ $privacyNoticeUrl }}">{{ $translator->get('blocks.contact_form.privacy_notice', $block->renderLocaleCode()) }}</a></p>
            @endif

            @if ($consentUnavailable)
                <div class="wb-alert wb-alert-warning" role="alert">{{ $translator->get('validation.contact_form.consent_unavailable', $resolvedLocaleCode) }}</div>
            @elseif ($requiresConsent)
                <div class="wb-stack wb-gap-1">
                    <label class="wb-check">
                        <input id="contact-consent-{{ $block->id }}" type="checkbox" name="consent" @if ($fieldErrors('consent')) aria-invalid="true" aria-describedby="contact-consent-errors-{{ $block->id }}" @endif value="1" @checked(old('block_id') == $block->id && old('consent')) required>
                        <span>{{ $consentLabelText }}</span>
                    </label>
                    @if ($fieldErrors('consent'))
                            <div id="contact-consent-errors-{{ $block->id }}" class="wb-text-sm wb-text-danger">
                                @foreach ($fieldErrors('consent') as $message)<div>{{ $message }}</div>@endforeach
                            </div>
                        @endif
                </div>
            @endif

            <div class="wb-cluster wb-cluster-between wb-cluster-2">
                <span class="wb-text-sm wb-text-muted">{{ $contactFormCopy['storage'] }}</span>
                <button type="submit" class="wb-btn wb-btn-primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.sending_message') }}" @disabled($consentUnavailable)>{{ $submitLabel }}</button>
            </div>

            @if ($successMessage !== null)
                <div id="contact-form-success-{{ $block->id }}" class="wb-alert wb-alert-success" role="status" tabindex="-1">
                    <strong {{ $block->publicStyleAttributes('title') }} class="wb-alert-title">{{ $translator->public('toast.contact_message_sent', $block->renderLocaleCode()) }}</strong>
                    <p {{ $block->publicStyleAttributes('body') }}>{{ $successMessage }}</p>
                </div>
            @endif
        </form>
    </div>
</section>
