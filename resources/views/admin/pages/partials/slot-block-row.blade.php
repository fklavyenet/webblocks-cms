@php
    $depth = $depth ?? 0;
    $hasChildren = $block->children->isNotEmpty();
    $canAddChildren = $block->canAcceptMoreChildren();
    $isExpanded = $expandedBlockIds->contains($block->id);
    $rowId = 'slot-block-row-'.$block->id;
    $controlledRowIds = $block->children->pluck('id')->map(fn ($id) => 'slot-block-row-'.$id)->implode(' ');
    $blockAdminSummary = app(\WebBlocks\Cms\Support\Blocks\BlockAdminSummary::class);
    $rowSummary = $blockAdminSummary->primary($block);
    $childCount = $block->children->count();
    if ($parentBlock instanceof \WebBlocks\Cms\Models\Block) $block->setRelation('parent', $parentBlock);
    $dynamicIndicators = app(\WebBlocks\Cms\Support\ContentSources\ContentSourceIndicators::class)->describe($block);
    $dynamicLabels = $dynamicIndicators['labels'];
    $sharedSlot = $sharedSlot ?? null;
    $inlineBlocksLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $inlineBlocksText = fn (string $key, array $replace = []) => $translator->admin('inline_blocks.'.$key, $inlineBlocksLocale, $replace);
    $roleLabels = [];
    if ($block->is_system) {
        $roleLabels['system'] = $inlineBlocksText('system_block');
    }
    foreach ($dynamicIndicators['roles'] as $role) {
        $roleLabels[$role] = $translator->get('dynamic-content.role_'.$role, $inlineBlocksLocale);
    }
    $roleIcons = ['system' => 'settings', 'loop' => 'repeat', 'template' => 'copy', 'binding' => 'link', 'descendants' => 'layers'];
@endphp

<tbody
    data-admin-sortable-item
    data-block-id="{{ $block->id }}"
    data-parent-id="{{ $block->parent_id ?? '' }}"
    data-slot-type-id="{{ $block->slot_type_id }}"
    data-depth="{{ $depth }}"
    draggable="true"
>
    <tr
        id="{{ $rowId }}"
        class="wb-block-row wb-block-row-depth-{{ min($depth, 6) }}"
        data-slot-block-row
        data-block-id="{{ $block->id }}"
        data-wb-slot-block-row
        data-wb-slot-block-id="{{ $block->id }}"
        data-depth="{{ $depth }}"
        @if ($parentBlock)
            data-slot-parent-id="{{ $parentBlock->id }}"
            data-wb-slot-parent-id="{{ $parentBlock->id }}"
        @endif
        data-slot-depth="{{ $depth }}"
        data-wb-slot-depth="{{ $depth }}"
        data-wb-slot-block-search-text="{{ \Illuminate\Support\Str::lower(implode(' ', array_filter([(string) $block->id, $block->adminTypeName(), $block->typeName(), $block->typeSlug(), $rowSummary, ...$dynamicLabels, ...array_values($roleLabels)]))) }}"
    >
        <td class="wb-block-hierarchy-cell wb-admin-slot-block-type-cell">
            <div class="wb-block-hierarchy">
                <div class="wb-cms-block-tree-item">
                    <button type="button" class="wb-action-btn" data-admin-sortable-handle aria-label="{{ $inlineBlocksText('drag_to_reorder') }}" data-wb-tooltip="{{ $inlineBlocksText('drag_to_reorder') }}">
                        <span aria-hidden="true">::</span>
                    </button>
                    @if ($hasChildren)
                        <button
                            type="button"
                            class="wb-action-btn wb-cms-block-tree-toggle"
                            data-slot-block-toggle
                            data-slot-toggle="{{ $block->id }}"
                            data-wb-slot-block-toggle
                            data-wb-slot-toggle="{{ $block->id }}"
                            @if ($controlledRowIds !== '') aria-controls="{{ $controlledRowIds }}" @endif
                            aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
                            aria-label="{{ $isExpanded ? $inlineBlocksText('collapse_children') : $inlineBlocksText('expand_children') }}"
                            data-wb-tooltip="{{ $isExpanded ? $inlineBlocksText('collapse_children') : $inlineBlocksText('expand_children') }}"
                        >
                            <i class="wb-icon wb-icon-chevron-down wb-cms-block-tree-toggle-icon" aria-hidden="true"></i>
                        </button>
                    @endif

                    <span class="wb-admin-slot-block-type">
                        <strong>{{ $block->adminTypeName() }}</strong>
                        @foreach ($roleLabels as $role => $label)
                            <span @class(['wb-badge', 'wb-badge-primary' => in_array($role, ['loop', 'template', 'binding'], true), 'wb-badge-info' => $role === 'descendants']) data-wb-block-role="{{ $role }}">
                                <i class="wb-icon wb-icon-{{ $roleIcons[$role] }}" aria-hidden="true"></i>{{ $label }}
                            </span>
                        @endforeach
                    </span>
                </div>
            </div>
        </td>
        <td class="wb-admin-slot-block-summary-cell">
            @include('webblocks-cms::admin.blocks.partials.dynamic-indicators', ['indicatorBlock' => $block, 'indicatorLabels' => $dynamicLabels])
            <a href="{{ $slotBlockRoute(['edit' => $block->id]) }}" data-wb-slot-block-link data-base-url="{{ $slotBlockBaseRoute(['edit' => $block->id]) }}" aria-haspopup="dialog"><strong class="wb-cms-block-row-title">{{ $rowSummary ?? $block->adminTypeName() }}</strong></a>
        </td>
        <td class="wb-admin-slot-block-status-cell">
            <label class="wb-switch wb-admin-block-status-switch">
                <input type="checkbox" role="switch" @checked($block->status === 'published') data-wb-toggle="modal" data-wb-target="#block-status-{{ $block->id }}" aria-haspopup="dialog" aria-label="{{ __('webblocks-cms::feedback-controls.'.($block->status === 'published' ? 'disable_block' : 'enable_block')) }}: {{ $rowSummary ?? $block->adminTypeName() }}">
                <span class="wb-switch-track" aria-hidden="true"></span>
                <span class="wb-sr-only" data-wb-block-status-label>{{ $block->status === 'published' ? $inlineBlocksText('published') : $inlineBlocksText('draft') }}</span>
            </label>
            @push('overlays')
                @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
                    'id' => 'block-status-'.$block->id,
                    'nativeDialog' => true,
                    'title' => __('webblocks-cms::feedback-controls.'.($block->status === 'published' ? 'disable_block' : 'enable_block')),
                    'description' => __('webblocks-cms::feedback-controls.block_confirmation', ['name' => $rowSummary ?? $block->adminTypeName(), 'status' => $inlineBlocksText($block->status === 'published' ? 'draft' : 'published')]),
                    'action' => route('admin.blocks.status.update', $block),
                    'method' => 'PATCH',
                    'submitTone' => $block->status === 'published' ? 'warning' : 'primary',
                    'submitLabel' => $inlineBlocksText('save_status'),
                    'pendingOperation' => 'saving',
                ])
                    <input type="hidden" name="status" value="{{ $block->status === 'published' ? 'draft' : 'published' }}">
                    <input type="hidden" name="return_url" value="{{ request('return_url') }}">
                    @if ($sharedSlot)
                        <input type="hidden" name="shared_slot_id" value="{{ $sharedSlot->id }}">
                    @endif
                    @unless ($activeLocale->is_default)
                        <input type="hidden" name="locale" value="{{ $activeLocale->code }}">
                    @endunless
                @endcomponent
            @endpush
        </td>
        <td class="wb-cms-block-children-cell">
            @if ($canAddChildren || $hasChildren)
                <span class="wb-cms-block-children-badge" aria-label="{{ $childCount }} {{ $childCount === 1 ? $inlineBlocksText('child_block') : $inlineBlocksText('child_blocks') }}">{{ $childCount }}</span>
            @else
                <span class="wb-text-muted" aria-hidden="true">-</span>
            @endif
        </td>
        <td class="wb-admin-slot-block-actions-cell">
            <div class="wb-action-group">
                <form method="POST" action="{{ route('admin.blocks.move-up', $block) }}">
                    @csrf
                    <input type="hidden" name="return_url" value="{{ request('return_url') }}">
                    @if ($sharedSlot)
                        <input type="hidden" name="shared_slot_id" value="{{ $sharedSlot->id }}">
                    @endif
                    @unless ($activeLocale->is_default)
                        <input type="hidden" name="locale" value="{{ $activeLocale->code }}">
                    @endunless
                    <button type="submit" class="wb-action-btn" data-wb-action-label="{{ __('webblocks-cms::modal-submit.moving') }}" data-wb-tooltip="{{ $inlineBlocksText('move_up') }}" aria-label="{{ $inlineBlocksText('move_up') }}" data-wb-slot-block-move="up"><i class="wb-icon wb-icon-chevron-up" aria-hidden="true"></i></button>
                </form>
                <form method="POST" action="{{ route('admin.blocks.move-down', $block) }}">
                    @csrf
                    <input type="hidden" name="return_url" value="{{ request('return_url') }}">
                    @if ($sharedSlot)
                        <input type="hidden" name="shared_slot_id" value="{{ $sharedSlot->id }}">
                    @endif
                    @unless ($activeLocale->is_default)
                        <input type="hidden" name="locale" value="{{ $activeLocale->code }}">
                    @endunless
                    <button type="submit" class="wb-action-btn" data-wb-action-label="{{ __('webblocks-cms::modal-submit.moving') }}" data-wb-tooltip="{{ $inlineBlocksText('move_down') }}" aria-label="{{ $inlineBlocksText('move_down') }}" data-wb-slot-block-move="down"><i class="wb-icon wb-icon-chevron-down" aria-hidden="true"></i></button>
                </form>
                <a href="{{ $slotBlockRoute(['edit' => $block->id]) }}" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $inlineBlocksText('edit') }}" aria-label="{{ $inlineBlocksText('edit') }}" data-wb-slot-block-link data-base-url="{{ $slotBlockBaseRoute(['edit' => $block->id]) }}"><i class="wb-icon wb-icon-pencil" aria-hidden="true"></i></a>
                @if ($canAddChildren)
                    <a href="{{ $slotBlockRoute(['picker' => 1, 'parent_id' => $block->id]) }}" class="wb-action-btn" data-wb-tooltip="{{ $inlineBlocksText('add_child') }}" aria-label="{{ $inlineBlocksText('add_child') }}" data-wb-slot-block-link data-base-url="{{ $slotBlockBaseRoute(['picker' => 1, 'parent_id' => $block->id]) }}"><i class="wb-icon wb-icon-plus" aria-hidden="true"></i></a>
                @endif
                <a href="{{ $slotBlockRoute(['delete' => $block->id]) }}" class="wb-action-btn wb-action-btn-delete" data-wb-tooltip="{{ $inlineBlocksText('delete') }}" aria-label="{{ $inlineBlocksText('delete') }}" data-wb-slot-block-link data-base-url="{{ $slotBlockBaseRoute(['delete' => $block->id]) }}"><i class="wb-icon wb-icon-trash" aria-hidden="true"></i></a>
            </div>
        </td>
    </tr>
</tbody>

@foreach ($block->children as $child)
    @include('webblocks-cms::admin.pages.partials.slot-block-row', [
        'block' => $child,
        'parentBlock' => $block,
        'depth' => $depth + 1,
        'page' => $page,
        'slot' => $slot,
        'slotBlockRoute' => $slotBlockRoute,
        'slotBlockBaseRoute' => $slotBlockBaseRoute,
        'activeLocale' => $activeLocale,
        'expandedBlockIds' => $expandedBlockIds,
        'sharedSlot' => $sharedSlot,
    ])
@endforeach
