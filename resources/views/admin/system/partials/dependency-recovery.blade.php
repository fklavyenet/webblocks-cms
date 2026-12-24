@foreach (($dependencyRecoveries ?? collect()) as $dependencyOperation)
  <form method="POST" action="{{ route('admin.system.updates.dependency-recover', $dependencyOperation) }}" class="wb-stack wb-stack-2">
    @csrf
    <p class="wb-text-sm">{{ __('webblocks-cms::dependency_security.recovery_help', [], $adminLocale) }}</p>
    <div class="wb-field">
      <label class="wb-label" for="dependency-reason-{{ $dependencyOperation->id }}">{{ __('webblocks-cms::dependency_security.recovery_reason', [], $adminLocale) }}</label>
      <input id="dependency-reason-{{ $dependencyOperation->id }}" class="wb-input" name="reason" required minlength="3" maxlength="500">
    </div>
    <div><button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral">{{ __('webblocks-cms::dependency_security.recover', [], $adminLocale) }}</button></div>
  </form>
@endforeach
