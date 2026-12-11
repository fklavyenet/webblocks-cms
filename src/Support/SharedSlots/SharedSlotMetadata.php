<?php

namespace WebBlocks\Cms\Support\SharedSlots;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\Pages\PageLayoutManager;

final class SharedSlotMetadata
{
  public function layoutRules(?SharedSlot $existing = null): array
  {
    return ['nullable', Rule::in(array_values(array_unique(array_filter([
      ...app(PageLayoutManager::class)->activeHandles(), $existing?->public_shell,
    ]))))];
  }

  public function layout(mixed $value): ?string
  {
    return filled($value) ? Page::normalizePublicShellHandle(trim((string) $value)) : null;
  }

  public function layoutValidator(mixed $value, ?SharedSlot $existing = null): \Illuminate\Validation\Validator
  {
    return Validator::make(['public_shell' => $this->layout($value)], ['public_shell' => $this->layoutRules($existing)]);
  }
}
