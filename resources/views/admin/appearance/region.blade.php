<div class="wb-stack wb-stack-3" role="group" aria-labelledby="appearance-{{ $region }}-content">
  <h2 class="wb-text-lg" id="appearance-{{ $region }}-content">{{ $text($region) }} · {{ $text('content') }}</h2>
  <p class="wb-text-sm wb-text-muted">{{ $text('shared_content_help') }}</p>
  @if (! $regions[$region]['canRead'])
    <p class="wb-text-sm">{{ $text('shared_content_unavailable') }}</p>
  @elseif ($regions[$region]['sources']->isEmpty())
    <p class="wb-text-sm">{{ $text('no_shared_source') }}</p>
  @else
    <div class="wb-table-wrap"><table class="wb-table" aria-labelledby="appearance-{{ $region }}-content">
      <thead><tr><th scope="col">{{ $text('shared_source') }}</th><th scope="col">{{ $text('used_on') }}</th>@if ($regions[$region]['canEdit'])<th scope="col">{{ $text('actions') }}</th>@endif</tr></thead>
      <tbody>
        @foreach ($regions[$region]['sources'] as $source)
          <tr>
            <th scope="row" class="wb-table-wrap-text">{{ $source->name }}<div class="wb-text-sm wb-text-muted">{{ $source->publicShellLabel() }} · {{ $source->statusLabel() }}</div></th>
            <td><bdi dir="ltr">{{ $source->usage_count }}</bdi></td>
            @if ($regions[$region]['canEdit'])<td class="wb-table-actions"><div class="wb-action-group"><a class="wb-action-btn" href="{{ route('admin.shared-slots.blocks.edit', $source) }}" aria-label="{{ $text('edit_blocks') }}: {{ $source->name }}" data-wb-tooltip="{{ $text('edit_blocks') }}" data-appearance-navigation><i class="wb-icon wb-icon-pencil" aria-hidden="true"></i></a></div></td>@endif
          </tr>
        @endforeach
      </tbody>
    </table></div>
  @endif
</div>

@if ($region === 'header')
  <div class="wb-stack wb-stack-2" role="group" aria-labelledby="appearance-header-related">
    <h2 class="wb-text-lg" id="appearance-header-related">{{ $text('related_settings') }}</h2>
    @if ($logoType = $types->firstWhere('slug', 'navbar-brand'))
      <a class="wb-link" href="{{ route('admin.appearance.index', ['site' => $site->id, 'block_type_id' => $logoType->id]) }}" data-appearance-navigation>{{ $text('logo_settings') }}</a>
    @endif
    @if ($canReadNavigation)<a class="wb-link" href="{{ route('admin.navigation.index', ['site' => $site->id]) }}" data-appearance-navigation>{{ $text('navigation_menus') }}</a>@endif
  </div>
@endif

@if ($slotColorsReady)
  @include('webblocks-cms::admin.appearance.slot-colors', ['appearanceSlots' => $appearanceSlots->where('slug', $region)->values(), 'slotColorsId' => $region])
@endif
