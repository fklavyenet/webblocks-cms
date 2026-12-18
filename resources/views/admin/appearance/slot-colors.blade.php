<div class="wb-stack wb-stack-3" role="group" aria-labelledby="appearance-slot-colors-title-{{ $slotColorsId ?? 'site' }}">
  <h2 class="wb-text-lg" id="appearance-slot-colors-title-{{ $slotColorsId ?? 'site' }}">{{ $text('slot_colors') }}</h2>
  <p class="wb-text-sm wb-text-muted">{{ $text('slot_scope') }}</p>
  @forelse ($appearanceSlots as $slot)
    <details class="wb-collapse-panel" @if ($loop->first || $errors->has('slot_colors.'.$slot->id.'.*')) open @endif>
      <summary class="wb-collapse-trigger">{{ $slot->name }} · {{ $slot->slug }}</summary>
      <div class="wb-collapse-body wb-stack wb-stack-4">
        @foreach (\WebBlocks\Cms\Support\Appearance\SlotColors::MODES as $slotMode)
          <div class="wb-stack wb-stack-3" role="group" aria-labelledby="appearance-slot-{{ $slot->id }}-{{ $slotMode }}">
            <h3 class="wb-text-base" id="appearance-slot-{{ $slot->id }}-{{ $slotMode }}">{{ $text('modes.'.$slotMode) }}</h3>
            @foreach (\WebBlocks\Cms\Support\Appearance\SlotColors::PROPERTIES as $property => $cssProperty)
              @php
                $key = 'slot_colors.'.$slot->id.'.'.$slotMode.'.'.$property;
                $saved = $slotColors[$slot->id][$slotMode][$property] ?? null;
                $value = old($key, $saved);
                $id = 'appearance-slot-'.$slot->id.'-'.$slotMode.'-'.$property;
                $label = $text('slot_field', ['slot' => $slot->name, 'mode' => $text('modes.'.$slotMode), 'field' => $text('fields.'.$property)]);
              @endphp
              <div class="wb-field wb-stack wb-stack-1" data-appearance-field data-kind="colour" data-slot="{{ $slot->slug }}" data-slot-mode="{{ $slotMode }}" data-css-property="{{ $cssProperty }}" data-saved="{{ $saved }}">
                <label class="wb-label" for="{{ $id }}"><span class="wb-sr-only">{{ $slot->name }} · {{ $text('modes.'.$slotMode) }} · </span>{{ $text('fields.'.$property) }}</label>
                <div class="wb-appearance-field-row has-colour">
                  <input type="color" class="wb-color" value="{{ $value ?: '#000000' }}" aria-label="{{ $label }}" data-appearance-colour @disabled(! $canWrite)>
                  <input class="wb-input" type="text" id="{{ $id }}" name="slot_colors[{{ $slot->id }}][{{ $slotMode }}][{{ $property }}]" value="{{ $value }}" placeholder="{{ $text('inherit') }}" data-appearance-value @disabled(! $canWrite)>
                  <button type="button" class="wb-action-btn" data-appearance-reset aria-label="{{ $text('reset_field', ['field' => $label]) }}" @disabled(! $canWrite)><i class="wb-icon wb-icon-rotate-ccw" aria-hidden="true"></i></button>
                </div>
                @error($key)<div class="wb-text-danger wb-text-sm">{{ $message }}</div>@enderror
              </div>
            @endforeach
          </div>
        @endforeach
      </div>
    </details>
  @empty
    <p class="wb-text-sm wb-text-muted">{{ $text('no_slots') }}</p>
  @endforelse
</div>
