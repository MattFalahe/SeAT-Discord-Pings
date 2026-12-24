@extends('web::layouts.grids.4-8')

@section('title', 'Edit Discord Webhook')
@section('page_header', 'Edit Discord Webhook')

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/discordpings/css/discord-pings.css') }}?v=6">
@endpush

@section('left')
<div class="discord-pings-wrapper">
    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-info-circle"></i> Instructions
            </h3>
        </div>
        <div class="card-body">
            <p>Update the webhook settings as needed.</p>
            <p>Paste a new webhook URL only if the Discord webhook was recreated. Left empty, the saved one stays.</p>
        </div>
    </div>
</div>
@stop

@section('right')
<div class="discord-pings-wrapper">
    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-edit"></i> Edit Webhook
            </h3>
        </div>
        <form method="POST" action="{{ route('discordpings.webhooks.update', $webhook->id) }}">
            @csrf
            @method('PUT')
            <div class="card-body">
                <div class="form-group">
                    <label>Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required
                           value="{{ old('name', $webhook->name) }}">
                </div>

                <div class="form-group">
                    <label>Webhook URL</label>
                    <input type="url" name="webhook_url" class="form-control" autocomplete="off"
                           placeholder="{{ $webhook->maskedUrl() }}" value="{{ old('webhook_url') }}">
                    <small class="text-muted">
                        Leave this empty to keep the saved address, or paste a new one to replace it.
                        The saved one is not shown in full, because anyone who has it can post to the channel.
                    </small>
                </div>

                <div class="form-group">
                    <label>Channel Type</label>
                    <input type="text" name="channel_type" class="form-control"
                           value="{{ old('channel_type', $webhook->channel_type) }}">
                </div>

                <div class="form-group">
                    <label>Default Embed Color</label>
                    <input type="text" name="embed_color" class="form-control"
                           value="{{ old('embed_color', $webhook->embed_color) }}"
                           pattern="^#[0-9A-Fa-f]{6}$" required>
                </div>

                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="is_active"
                               name="is_active" value="1"
                               {{ old('is_active', $webhook->is_active) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="is_active">
                            Active
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="receives_structure_alerts"
                               name="receives_structure_alerts" value="1"
                               {{ old('receives_structure_alerts', $webhook->receives_structure_alerts) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="receives_structure_alerts">
                            Receive structure timer alerts
                        </label>
                    </div>
                    <small class="text-muted">
                        When enabled, this webhook receives pre-timer reminder pings (T-24h and
                        T-1h) for structure timers ingested from Manager Core. Requires Manager
                        Core and Structure Manager to be installed.
                    </small>
                </div>

                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="receives_mining_alerts"
                               name="receives_mining_alerts" value="1"
                               {{ old('receives_mining_alerts', $webhook->receives_mining_alerts ?? false) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="receives_mining_alerts">
                            Receive mining extraction alerts
                        </label>
                    </div>
                    <small class="text-muted">
                        When enabled, this webhook receives a single pre-expiry alert (T-2h to the
                        end of the fleet-able window) for each moon extraction. Requires Manager
                        Core and Mining Manager v2.0.1+ to be installed.
                    </small>
                </div>

                <div class="form-group">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="receives_plugin_health"
                               name="receives_plugin_health" value="1"
                               {{ old('receives_plugin_health', $webhook->receives_plugin_health ?? false) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="receives_plugin_health">
                            Receive Plugin Health reports
                        </label>
                    </div>
                    <small class="text-muted">
                        For an admin channel. This webhook is told when a ping request button or a
                        webhook stops working, again weekly while it stays that way, and once when
                        everything is fixed. Works without any other plugin.
                    </small>
                </div>

                <div class="form-group">
                    <label>Corporation Scope</label>
                    <select name="corporation_id" class="form-control">
                        <option value="">Any corporation (receives all events)</option>
                        @foreach(($corporations ?? collect()) as $corp)
                            <option value="{{ $corp->corporation_id }}"
                                {{ (string) old('corporation_id', $webhook->corporation_id ?? '') === (string) $corp->corporation_id ? 'selected' : '' }}>
                                {{ $corp->name }}{{ $corp->ticker ? ' [' . $corp->ticker . ']' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <small class="text-muted">
                        When set, this webhook only receives structure-timer alerts for the chosen
                        corporation (events from other corps are skipped). Leave as "Any corporation"
                        on single-corp / single-alliance installs or for an org-wide ops channel.
                    </small>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-pings-primary">
                    <i class="fas fa-save"></i> Update Webhook
                </button>
                <a href="{{ route('discordpings.webhooks') }}" class="btn btn-pings-secondary">
                    <i class="fas fa-times"></i> Cancel
                </a>
            </div>
        </form>
    </div>
</div>
@stop
