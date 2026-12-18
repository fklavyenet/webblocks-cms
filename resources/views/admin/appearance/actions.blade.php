<div class="wb-action-group wb-flex-wrap">
  <a class="wb-btn wb-btn--outline wb-btn--neutral wb-appearance-preview-jump" href="#appearance-preview">{{ $text('preview') }}</a>
  <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" @disabled(! $canWrite)>{{ $text('save') }}</button>
  <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.appearance.index', $appearanceContext) }}" data-appearance-cancel>{{ $text('cancel') }}</a>
</div>
