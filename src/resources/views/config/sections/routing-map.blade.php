<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-route"></i> Notification Routing Map</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Read-only snapshot of where each event the plugin reacts to fires. Use this
            to confirm "what pings where" at a glance without clicking through every
            webhook. Updates live as you flag webhooks or change scope.
        </p>

        {{-- Integration status pills --}}
        <div class="mb-3">
            <span class="badge {{ ($managerCoreInstalled ?? false) ? 'badge-success' : 'badge-secondary' }}">
                <i class="fas fa-{{ ($managerCoreInstalled ?? false) ? 'check' : 'times' }}"></i>
                Manager Core {{ ($managerCoreInstalled ?? false) ? 'detected' : 'not installed' }}
            </span>
            <span class="badge {{ ($structureManagerInstalled ?? false) ? 'badge-success' : 'badge-secondary' }}">
                <i class="fas fa-{{ ($structureManagerInstalled ?? false) ? 'check' : 'times' }}"></i>
                Structure Manager {{ ($structureManagerInstalled ?? false) ? 'detected' : 'not installed' }}
            </span>
            <span class="badge {{ ($miningManagerInstalled ?? false) ? 'badge-success' : 'badge-secondary' }}">
                <i class="fas fa-{{ ($miningManagerInstalled ?? false) ? 'check' : 'times' }}"></i>
                Mining Manager {{ ($miningManagerInstalled ?? false) ? 'detected' : 'not installed' }}
            </span>
            <span class="badge {{ ($structureAlertsEnabled ?? true) ? 'badge-success' : 'badge-warning' }}">
                <i class="fas fa-{{ ($structureAlertsEnabled ?? true) ? 'check' : 'pause' }}"></i>
                Pre-timer pings master switch {{ ($structureAlertsEnabled ?? true) ? 'ON' : 'OFF' }}
            </span>
            <span class="badge {{ ($miningAlertsEnabled ?? true) ? 'badge-success' : 'badge-warning' }}">
                <i class="fas fa-{{ ($miningAlertsEnabled ?? true) ? 'check' : 'pause' }}"></i>
                Mining alerts master switch {{ ($miningAlertsEnabled ?? true) ? 'ON' : 'OFF' }}
            </span>
        </div>

        {{-- Pre-Timer Reminder Pings --}}
        <h5 class="mt-4"><i class="fas fa-bell"></i> Pre-Timer Reminder Pings</h5>
        <p class="text-muted">
            Webhooks flagged with "Receive structure timer alerts" fire automatically at
            T-24h and T-1h before each Structure Manager timer event. Corp-scoped webhooks
            only receive alerts for their corporation; "Any corporation" webhooks receive
            everything.
        </p>

        @if(($alertWebhooks ?? collect())->isEmpty())
            <div class="alert-pings-styled alert-pings-info">
                <i class="fas fa-info-circle"></i>
                No webhooks are flagged to receive structure timer alerts. Edit a webhook
                under Webhooks and tick "Receive structure timer alerts" to route
                pre-timer reminders here.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-striped table-hover" style="width:100%">
                    <thead>
                        <tr>
                            <th>Webhook</th>
                            <th>Corporation Scope</th>
                            <th>State</th>
                            <th>Receives pre-timer pings?</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($alertWebhooks as $w)
                        @php
                            $masterOn  = (bool) ($structureAlertsEnabled ?? true);
                            $mcOk      = (bool) ($managerCoreInstalled ?? false);
                            $smOk      = (bool) ($structureManagerInstalled ?? false);
                            $active    = (bool) $w->is_active;
                            $effective = $masterOn && $active && $mcOk && $smOk;
                            $corpName  = $w->corporation_id
                                ? (($routingCorpNames ?? [])[$w->corporation_id] ?? null)
                                : null;
                        @endphp
                        <tr>
                            <td>
                                <span class="color-badge" style="background-color: {{ $w->embed_color }}"></span>
                                <strong>{{ $w->name }}</strong>
                                @if($w->channel_type)
                                    <br><small class="text-muted">{{ $w->channel_type }}</small>
                                @endif
                            </td>
                            <td>
                                @if($w->corporation_id)
                                    <span class="badge badge-info">
                                        {{ $corpName ?: 'Corp #' . $w->corporation_id }}
                                    </span>
                                    <br><small class="text-muted">only this corp's events</small>
                                @else
                                    <span class="badge badge-secondary">Any corporation</span>
                                    <br><small class="text-muted">receives all events</small>
                                @endif
                            </td>
                            <td>
                                @if(! $active)
                                    <span class="badge badge-danger">Webhook disabled</span>
                                @elseif(! $masterOn)
                                    <span class="badge badge-warning">Master switch OFF</span>
                                @elseif(! $mcOk || ! $smOk)
                                    <span class="badge badge-secondary">Integration dormant</span>
                                @else
                                    <span class="badge badge-success">Active</span>
                                @endif
                            </td>
                            <td>
                                @if($effective)
                                    <span class="badge badge-success">Yes</span>
                                @else
                                    <span class="badge badge-secondary">No</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            @php
                $deliveringCount = $alertWebhooks->filter(function ($w) use ($structureAlertsEnabled, $managerCoreInstalled, $structureManagerInstalled) {
                    return $w->is_active
                        && ($structureAlertsEnabled ?? true)
                        && ($managerCoreInstalled ?? false)
                        && ($structureManagerInstalled ?? false);
                })->count();
            @endphp
            <p class="text-muted mt-3" style="font-size: 0.9rem;">
                <strong>Summary:</strong>
                {{ $alertWebhooks->count() }} webhook{{ $alertWebhooks->count() === 1 ? '' : 's' }}
                flagged for structure alerts;
                {{ $deliveringCount }} actively delivering right now.
                @if($deliveringCount === 0 && $alertWebhooks->count() > 0)
                    <span class="text-warning">No pings will fire until the issues in the State column are resolved.</span>
                @endif
            </p>
        @endif

        {{-- Pre-Expiry Mining Alerts --}}
        <h5 class="mt-4"><i class="fas fa-gem"></i> Pre-Expiry Mining Alerts</h5>
        <p class="text-muted">
            Webhooks flagged with "Receive mining extraction alerts" fire a single
            T-2h Discord embed before each moon extraction's fleet-able window closes.
            Corp-scoped webhooks only receive alerts for their corporation; "Any
            corporation" webhooks receive everything.
        </p>

        @if(($miningAlertWebhooks ?? collect())->isEmpty())
            <div class="alert-pings-styled alert-pings-info">
                <i class="fas fa-info-circle"></i>
                No webhooks are flagged to receive mining extraction alerts. Edit a
                webhook under Webhooks and tick "Receive mining extraction alerts"
                to route pre-expiry reminders here.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-striped table-hover" style="width:100%">
                    <thead>
                        <tr>
                            <th>Webhook</th>
                            <th>Corporation Scope</th>
                            <th>State</th>
                            <th>Receives mining alerts?</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($miningAlertWebhooks as $w)
                        @php
                            $masterOn  = (bool) ($miningAlertsEnabled ?? true);
                            $mcOk      = (bool) ($managerCoreInstalled ?? false);
                            $mmOk      = (bool) ($miningManagerInstalled ?? false);
                            $active    = (bool) $w->is_active;
                            $effective = $masterOn && $active && $mcOk && $mmOk;
                            $corpName  = $w->corporation_id
                                ? (($routingCorpNames ?? [])[$w->corporation_id] ?? null)
                                : null;
                        @endphp
                        <tr>
                            <td>
                                <span class="color-badge" style="background-color: {{ $w->embed_color }}"></span>
                                <strong>{{ $w->name }}</strong>
                                @if($w->channel_type)
                                    <br><small class="text-muted">{{ $w->channel_type }}</small>
                                @endif
                            </td>
                            <td>
                                @if($w->corporation_id)
                                    <span class="badge badge-info">
                                        {{ $corpName ?: 'Corp #' . $w->corporation_id }}
                                    </span>
                                    <br><small class="text-muted">only this corp's extractions</small>
                                @else
                                    <span class="badge badge-secondary">Any corporation</span>
                                    <br><small class="text-muted">receives all extractions</small>
                                @endif
                            </td>
                            <td>
                                @if(! $active)
                                    <span class="badge badge-danger">Webhook disabled</span>
                                @elseif(! $masterOn)
                                    <span class="badge badge-warning">Master switch OFF</span>
                                @elseif(! $mcOk || ! $mmOk)
                                    <span class="badge badge-secondary">Integration dormant</span>
                                @else
                                    <span class="badge badge-success">Active</span>
                                @endif
                            </td>
                            <td>
                                @if($effective)
                                    <span class="badge badge-success">Yes</span>
                                @else
                                    <span class="badge badge-secondary">No</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            @php
                $miningDeliveringCount = $miningAlertWebhooks->filter(function ($w) use ($miningAlertsEnabled, $managerCoreInstalled, $miningManagerInstalled) {
                    return $w->is_active
                        && ($miningAlertsEnabled ?? true)
                        && ($managerCoreInstalled ?? false)
                        && ($miningManagerInstalled ?? false);
                })->count();
            @endphp
            <p class="text-muted mt-3" style="font-size: 0.9rem;">
                <strong>Summary:</strong>
                {{ $miningAlertWebhooks->count() }} webhook{{ $miningAlertWebhooks->count() === 1 ? '' : 's' }}
                flagged for mining alerts;
                {{ $miningDeliveringCount }} actively delivering right now.
                @if($miningDeliveringCount === 0 && $miningAlertWebhooks->count() > 0)
                    <span class="text-warning">No alerts will fire until the issues in the State column are resolved.</span>
                @endif
            </p>
        @endif

        {{-- Plugin Health Reports --}}
        <h5 class="mt-4"><i class="fas fa-heartbeat"></i> Plugin Health Reports</h5>
        <p class="text-muted">
            Webhooks with "Receive Plugin Health reports" ticked are told when a ping
            request button or a webhook stops working, again weekly while it stays that
            way, and once when everything is fixed. Checked daily. Not scoped to a
            corporation: the report covers the whole install.
        </p>

        @if(($healthWebhooks ?? collect())->isEmpty())
            <div class="alert-pings-styled alert-pings-info">
                <i class="fas fa-info-circle"></i>
                No webhook takes Plugin Health reports. Edit a webhook under
                Webhooks and tick "Receive Plugin Health reports" to be told when something
                here stops working.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-striped table-hover" style="width:100%">
                    <thead>
                        <tr>
                            <th>Webhook</th>
                            <th>State</th>
                            <th>Receives reports?</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($healthWebhooks as $w)
                        <tr>
                            <td>
                                <span class="color-badge" style="background-color: {{ $w->embed_color }}"></span>
                                <strong>{{ $w->name }}</strong>
                                @if($w->channel_type)
                                    <br><small class="text-muted">{{ $w->channel_type }}</small>
                                @endif
                            </td>
                            <td>
                                @if($w->is_active)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-danger">Webhook disabled</span>
                                @endif
                            </td>
                            <td>
                                @if($w->is_active)
                                    <span class="badge badge-success">Yes</span>
                                @else
                                    <span class="badge badge-secondary">No</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Planning Data Ingest (informational) --}}
        <h5 class="mt-4"><i class="fas fa-satellite-dish"></i> Planning Data Ingest <small class="text-muted">(informational)</small></h5>
        <p class="text-muted">
            Structure timer and mining extraction events ingest into the local
            <code>discord_tactical_events</code> table and surface on the
            <strong>FC Opportunities</strong> board (the planning surface). They are
            not displayed on the Broadcasts Calendar, which stays focused on actual
            broadcasts. Not a notification (no Discord delivery); listed here for
            completeness of the event routing surface.
        </p>
        <div class="mb-3">
            <span class="badge badge-secondary">
                <i class="fas fa-arrow-right"></i>
                Source: <code>structure_manager.timer.*</code> via Manager Core EventBus
            </span>
            <span class="badge badge-secondary">
                <i class="fas fa-arrow-right"></i>
                Destination: FC Opportunities (<code>discord_tactical_events</code>)
            </span>
            <span class="badge {{ ($managerCoreInstalled ?? false) && ($structureManagerInstalled ?? false) ? 'badge-success' : 'badge-warning' }}">
                <i class="fas fa-{{ ($managerCoreInstalled ?? false) && ($structureManagerInstalled ?? false) ? 'check' : 'pause' }}"></i>
                {{ ($managerCoreInstalled ?? false) && ($structureManagerInstalled ?? false) ? 'Active' : 'Inactive — needs Manager Core + Structure Manager' }}
            </span>
        </div>
        <div class="mb-3">
            <span class="badge badge-secondary">
                <i class="fas fa-arrow-right"></i>
                Source: <code>mining.extraction_*</code> via Manager Core EventBus
            </span>
            <span class="badge badge-secondary">
                <i class="fas fa-arrow-right"></i>
                Destination: FC Opportunities (<code>discord_tactical_events</code>, category=mining)
            </span>
            <span class="badge {{ ($managerCoreInstalled ?? false) && ($miningManagerInstalled ?? false) ? 'badge-success' : 'badge-warning' }}">
                <i class="fas fa-{{ ($managerCoreInstalled ?? false) && ($miningManagerInstalled ?? false) ? 'check' : 'pause' }}"></i>
                {{ ($managerCoreInstalled ?? false) && ($miningManagerInstalled ?? false) ? 'Active' : 'Inactive — needs Manager Core + Mining Manager v2.0.1+' }}
            </span>
        </div>
    </div>
</div>
