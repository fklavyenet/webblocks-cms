<div class="wb-modal wb-modal-lg" id="acl-event-{{ $event->id }}" role="dialog" aria-modal="true" aria-labelledby="acl-event-{{ $event->id }}-title">
    <div class="wb-modal-dialog">
        <div class="wb-modal-header">
            <h2 class="wb-modal-title" id="acl-event-{{ $event->id }}-title">{{ __('webblocks-cms::acl.history_details') }}</h2>
            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ __('webblocks-cms::acl.close') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
        </div>
        <div class="wb-modal-body">
            @include('webblocks-cms::admin.partials.date-timezone')
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped"><tbody>
                    @foreach (['time' => $event->created_at, 'actor' => $eventActor, 'action' => $eventAction, 'role' => $event->role_name, 'user' => $event->user_name, 'site' => $event->site_name, 'permission' => $event->permission, 'before' => $event->before_value, 'after' => $event->after_value] as $label => $value)
                        <tr><th scope="row" class="wb-table-key">{{ __('webblocks-cms::acl.'.$label) }}</th><td>@if ($label === 'time')
                            @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $value, 'dateSeconds' => true])
                        @else{{ in_array($label, ['before', 'after'], true) && in_array($event->action, ['user.access.saved', 'user.activity.changed', 'user.system_role.changed'], true) && in_array($value, ['active', 'inactive', 'super_admin', 'site_roles'], true) ? __('webblocks-cms::acl.event_values.'.$value) : (in_array($label, ['before', 'after'], true) && in_array($event->action, ['user.two_factor.reset', 'user.two_factor.recovered'], true) ? __('webblocks-cms::two-factor.audit_state_'.$value) : ($value ?? '—')) }}@endif</td></tr>
                    @endforeach
                    @if ($event->source ?? null)
                        <tr><th scope="row">{{ __('webblocks-cms::two-factor.audit_source') }}</th><td>{{ __('webblocks-cms::two-factor.source_'.$event->source) }}</td></tr>
                        <tr><th scope="row">{{ __('webblocks-cms::two-factor.reset_reason') }}</th><td>{{ $event->reason }}</td></tr>
                    @endif
                </tbody></table>
            </div>
        </div>
        <div class="wb-modal-footer"><button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ __('webblocks-cms::acl.close') }}</button></div>
    </div>
</div>
