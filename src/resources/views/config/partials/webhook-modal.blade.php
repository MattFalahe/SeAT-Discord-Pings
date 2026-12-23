{{-- One modal adds and edits. It's moved to the body before it opens, and the wrapper class comes along so the styles still apply out there. --}}
@php
    // A refused form comes back here, so the modal opens again on what was typed.
    // A webhook deleted in the meantime has nothing left to edit.
    $webhookEdited = $webhooks->firstWhere('id', (int) old('webhook_form'));
    $webhookRefused = ! $webhookEdited && old('webhook_form') !== 'new' ? null : [
        'webhook' => $webhookEdited ? $webhookEdited->forSettingsForm() : null,
        'name' => old('name'),
        'webhook_url' => old('webhook_url'),
        'channel_type' => old('channel_type'),
        'embed_color' => old('embed_color'),
        'corporation_id' => old('corporation_id'),
        'is_active' => (bool) old('is_active'),
        'receives_structure_alerts' => (bool) old('receives_structure_alerts'),
        'receives_mining_alerts' => (bool) old('receives_mining_alerts'),
        'receives_plugin_health' => (bool) old('receives_plugin_health'),
    ];
@endphp
<div class="modal fade discord-pings-wrapper" id="webhookModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" id="webhookForm" action="{{ route('discordpings.webhooks.store') }}" data-store-url="{{ route('discordpings.webhooks.store') }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" disabled>
                <input type="hidden" name="webhook_form" value="new">
                <div class="modal-header">
                    <h5 class="modal-title" id="webhookModalTitle">Add Webhook</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    @if ($webhookRefused && $errors->any())
                        <div class="alert alert-danger js-webhook-errors">
                            @foreach ($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label for="webhook_name">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="webhook_name" name="name" maxlength="255" required placeholder="Alliance Pings">
                        </div>
                        <div class="col-md-6 form-group">
                            <label for="webhook_channel_type">Channel Type</label>
                            <input type="text" class="form-control" id="webhook_channel_type" name="channel_type" maxlength="50" placeholder="general, coord, strategic">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="webhook_url">Webhook URL <span class="text-danger js-webhook-adding">*</span></label>
                        <input type="url" class="form-control" id="webhook_url" name="webhook_url" autocomplete="off" required
                               placeholder="https://discord.com/api/webhooks/...">
                        <small class="text-muted js-webhook-adding">
                            In Discord: Edit Channel, Integrations, Webhooks, New Webhook, then Copy Webhook URL.
                        </small>
                        <small class="text-muted js-webhook-editing">
                            Leave this empty to keep the saved address, or paste a new one to replace it.
                            The saved one is not shown in full, because anyone who has it can post to the channel.
                        </small>
                    </div>

                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label for="webhook_embed_color">Default Embed Color</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="webhook_embed_color" name="embed_color" pattern="^#[0-9A-Fa-f]{6}$" maxlength="7" required>
                                <div class="input-group-append"><span class="dp-color-preview" id="webhookColorPreview"></span></div>
                            </div>
                        </div>
                        <div class="col-md-6 form-group">
                            <label for="webhook_corporation_id">Corporation Scope</label>
                            <select class="form-control" id="webhook_corporation_id" name="corporation_id">
                                <option value="">Any corporation (receives all events)</option>
                                @foreach ($webhookCorporations as $corporationId => $corporationName)
                                    <option value="{{ $corporationId }}">{{ $corporationName }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <small class="text-muted d-block mb-3">
                        With a corporation picked, the webhook only gets that corporation's structure timer and mining alerts.
                        Leave it on "Any corporation" with one corporation or alliance, or for a channel that should get them all.
                    </small>

                    <div class="form-group">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="webhook_is_active" name="is_active" value="1">
                            <label class="custom-control-label" for="webhook_is_active">Active</label>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="webhook_receives_structure_alerts" name="receives_structure_alerts" value="1">
                            <label class="custom-control-label" for="webhook_receives_structure_alerts">Receive structure timer alerts</label>
                        </div>
                        <small class="text-muted">
                            Reminder pings 24 hours and 1 hour before each structure timer. Needs Manager Core and Structure Manager.
                        </small>
                    </div>

                    <div class="form-group">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="webhook_receives_mining_alerts" name="receives_mining_alerts" value="1">
                            <label class="custom-control-label" for="webhook_receives_mining_alerts">Receive mining extraction alerts</label>
                        </div>
                        <small class="text-muted">
                            One alert 2 hours before the time to fleet a moon extraction runs out. Needs Manager Core and Mining Manager v2.0.1 or newer.
                        </small>
                    </div>

                    <div class="form-group mb-0">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="webhook_receives_plugin_health" name="receives_plugin_health" value="1">
                            <label class="custom-control-label" for="webhook_receives_plugin_health">Receive Plugin Health reports</label>
                        </div>
                        <small class="text-muted">
                            For an admin channel. This webhook is told when a ping request button or a webhook stops working,
                            again weekly while it stays that way, and once when everything is fixed. Works without any other plugin.
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-pings-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pings-primary"><i class="fas fa-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('javascript')
<script>
$(document).ready(function () {
    var $form = $('#webhookForm');
    var refused = @json($webhookRefused);
    var anyAddress = $form.find('[name=webhook_url]').attr('placeholder');

    // webhook is null for a new one, and typed is what a refused form had in it.
    function open(webhook, typed) {
        var values = typed || webhook || { embed_color: '#5865F2', is_active: true };

        $form.attr('action', webhook ? webhook.update_url : $form.data('store-url'));
        $form.find('[name=_method]').prop('disabled', !webhook);
        $form.find('[name=webhook_form]').val(webhook ? webhook.id : 'new');
        // The message belongs to the form that was refused, not to the next one opened.
        $form.find('.js-webhook-errors').toggle(!!typed);
        $('#webhookModalTitle').text(webhook ? 'Edit Webhook' : 'Add Webhook');
        $form.find('.js-webhook-adding').toggle(!webhook);
        $form.find('.js-webhook-editing').toggle(!!webhook);
        $form.find('[name=webhook_url]')
            .val(typed ? typed.webhook_url || '' : '')
            .prop('required', !webhook)
            .attr('placeholder', webhook ? webhook.masked_url : anyAddress);

        ['name', 'channel_type', 'embed_color', 'corporation_id'].forEach(function (field) {
            $form.find('[name=' + field + ']').val(values[field] || '');
        });
        ['is_active', 'receives_structure_alerts', 'receives_mining_alerts', 'receives_plugin_health'].forEach(function (field) {
            $form.find('[name=' + field + ']').prop('checked', !!values[field]);
        });
        $('#webhook_embed_color').trigger('input');
        $('#webhookModal').appendTo('body').modal('show');
    }

    $('#webhook_embed_color').on('input', function () {
        $('#webhookColorPreview').css('background-color', this.value);
    });
    $(document).on('click', '.js-webhook-add', function () { open(null, null); });
    $(document).on('click', '.js-webhook-edit', function () { open(JSON.parse($(this).attr('data-webhook')), null); });

    if (refused) {
        open(refused.webhook, refused);
    }
});
</script>
@endpush
