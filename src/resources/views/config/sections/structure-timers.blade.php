<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-satellite-dish"></i> Structure Timers</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            When Manager Core and Structure Manager are installed, structure timers and
            fleet ops appear automatically on the FC Opportunities board, and flagged webhooks
            can send pre-timer reminder pings. This integration is optional.
        </p>

        {{-- Integration status --}}
        <div class="mb-3">
            <span class="badge {{ $managerCoreInstalled ? 'badge-success' : 'badge-secondary' }}">
                <i class="fas fa-{{ $managerCoreInstalled ? 'check' : 'times' }}"></i>
                Manager Core {{ $managerCoreInstalled ? 'detected' : 'not installed' }}
            </span>
            <span class="badge {{ $structureManagerInstalled ? 'badge-success' : 'badge-secondary' }}">
                <i class="fas fa-{{ $structureManagerInstalled ? 'check' : 'times' }}"></i>
                Structure Manager {{ $structureManagerInstalled ? 'detected' : 'not installed' }}
            </span>
            <span class="badge {{ ($miningManagerInstalled ?? false) ? 'badge-success' : 'badge-secondary' }}">
                <i class="fas fa-{{ ($miningManagerInstalled ?? false) ? 'check' : 'times' }}"></i>
                Mining Manager {{ ($miningManagerInstalled ?? false) ? 'detected' : 'not installed' }}
            </span>
        </div>

        @if(! ($managerCoreInstalled ?? false) || ! ($structureManagerInstalled ?? false))
            <div class="alert-pings-styled alert-pings-info">
                <i class="fas fa-info-circle"></i>
                Install Manager Core and Structure Manager to activate this integration.
                Structure timers will then show on FC Opportunities automatically.
                Install Mining Manager (v2.0.1+) too to also surface moon extractions.
            </div>
        @endif

        {{-- Settings form --}}
        <form method="POST" action="{{ route('discordpings.config.structure-timers') }}">
            @csrf
            <div class="form-group dp-feature" data-enabled="{{ ($structureAlertsEnabled ?? true) ? '1' : '0' }}">
                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input js-feature-toggle" id="structure_alerts_enabled"
                           name="structure_alerts_enabled" value="1"
                           {{ ($structureAlertsEnabled ?? true) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="structure_alerts_enabled">
                        Send pre-timer reminder pings (structure timers)
                    </label>
                </div>
                <small class="text-muted dp-feature-body">
                    When enabled, webhooks flagged with "Receive structure timer alerts" (under
                    Webhooks) get an automatic Discord reminder at T-24h and T-1h before each
                    structure timer. Turn this off to stop all pre-timer pings without un-flagging
                    individual webhooks. FC Opportunities keeps showing timers either way.
                </small>
            </div>

            <div class="form-group dp-feature" data-enabled="{{ ($miningAlertsEnabled ?? true) ? '1' : '0' }}">
                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input js-feature-toggle" id="mining_alerts_enabled"
                           name="mining_alerts_enabled" value="1"
                           {{ ($miningAlertsEnabled ?? true) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="mining_alerts_enabled">
                        Send pre-expiry alerts (mining extractions)
                    </label>
                </div>
                <small class="text-muted dp-feature-body">
                    When enabled, webhooks flagged with "Receive mining extraction alerts" get a
                    single Discord alert at T-2h before the fleet-able window closes on each moon
                    extraction. Requires Mining Manager v2.0.1+. Turn off to silence mining alerts
                    without un-flagging webhooks; mining extractions still show on FC Opportunities.
                </small>
            </div>

            <div class="form-group">
                <label for="formup_offset_minutes">Default form-up lead time (minutes)</label>
                <input type="number" class="form-control" id="formup_offset_minutes"
                       name="formup_offset_minutes" min="5" max="720" step="5"
                       value="{{ $formupOffsetMinutes ?? 30 }}"
                       style="max-width: 200px;">
                <small class="text-muted">
                    When an FC clicks "Schedule" on an FC Opportunities row, the broadcast
                    is pre-scheduled this many minutes before the timer. Defaults to 30.
                    Range: 5 minutes to 12 hours.
                </small>
            </div>

            <button type="submit" class="btn btn-pings-primary">
                <i class="fas fa-save"></i> Save
            </button>
        </form>
    </div>
</div>
