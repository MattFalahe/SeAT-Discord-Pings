{{-- Settings > Send Form: how the Send and Schedule forms start. --}}
@php
    $sendDefaultsOn = ($sendFormMode ?? 'empty') === 'defaults';
    $saved = $sendFormDefaults ?? [];
    $massOff = \DiscordPings\Services\MassMentions::off();
    // A default switched off since it was picked stays listed, or saving the form would drop it.
    $offered = fn ($list, $key, $by = 'id') => $list->filter(fn ($one) => $one->is_active || (string) $one->$by === (string) ($saved[$key] ?? ''));
    $allowEveryone = ! in_array(\DiscordPings\Services\MassMentions::EVERYONE, $massOff, true);
    $allowHere = ! in_array(\DiscordPings\Services\MassMentions::HERE, $massOff, true);
@endphp

<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-bullhorn"></i> @@everyone and @@here</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Whether a broadcast may ping the whole channel. Switched off, the Send, Schedule and Templates forms stop offering it,
            and won't take it typed into Custom Mention either. A template that used it opens with No Mention.
            A broadcast scheduled before you switched it off still goes out on time, without that ping.
        </p>

        <form method="POST" action="{{ route('discordpings.config.mass-mentions') }}" id="massMentionSettings">
            @csrf

            <div class="form-group">
                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="allow_everyone_mention" name="allow_everyone" value="1"
                           {{ $allowEveryone ? 'checked' : '' }}>
                    <label class="custom-control-label" for="allow_everyone_mention">Allow @@everyone</label>
                </div>
                <small class="text-muted">Pings everyone who can see the channel, online or not.</small>
            </div>

            <div class="form-group">
                <div class="custom-control custom-switch">
                    <input type="checkbox" class="custom-control-input" id="allow_here_mention" name="allow_here" value="1"
                           {{ $allowHere ? 'checked' : '' }}>
                    <label class="custom-control-label" for="allow_here_mention">Allow @@here</label>
                </div>
                <small class="text-muted">Pings only those online in Discord who can see the channel.</small>
            </div>

            <button type="submit" class="btn btn-pings-primary">
                <i class="fas fa-save"></i> Save
            </button>
        </form>
    </div>
</div>

<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-paper-plane"></i> Send Form</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            How the Send and Schedule pages start. FCs can change anything before they send.
            The message is never a default: it only starts filled in when an FC answers a ping request,
            and each Ping Requests button can set its own starting point for that.
        </p>

        <form method="POST" action="{{ route('discordpings.config.send-defaults') }}" id="sendFormDefaults">
            @csrf

            <div class="form-group">
                <label class="d-block">When the form opens</label>
                <div class="custom-control custom-radio">
                    <input type="radio" class="custom-control-input js-send-form-mode" id="send_form_mode_empty"
                           name="send_form_mode" value="empty" {{ $sendDefaultsOn ? '' : 'checked' }}>
                    <label class="custom-control-label" for="send_form_mode_empty">Start empty</label>
                </div>
                <div class="custom-control custom-radio">
                    <input type="radio" class="custom-control-input js-send-form-mode" id="send_form_mode_defaults"
                           name="send_form_mode" value="defaults" {{ $sendDefaultsOn ? 'checked' : '' }}>
                    <label class="custom-control-label" for="send_form_mode_defaults">Start from the defaults below</label>
                </div>
            </div>

            {{-- Dimmed while the form starts empty, and still editable so the defaults can be ready before they go on. --}}
            <div id="sendFormDefaultsBody" class="send-form-defaults{{ $sendDefaultsOn ? '' : ' is-off' }}">
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="send_default_webhook_id">Webhook</label>
                        <select class="form-control" id="send_default_webhook_id" name="webhook_id">
                            <option value="">No default</option>
                            @foreach ($offered($webhooks, 'webhook_id') as $webhook)
                                <option value="{{ $webhook->id }}" {{ (int) ($saved['webhook_id'] ?? 0) === (int) $webhook->id ? 'selected' : '' }}>{{ $webhook->name }}{{ $webhook->is_active ? '' : ' (switched off)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="send_default_embed_type">Broadcast type</label>
                        <select class="form-control" id="send_default_embed_type" name="embed_type">
                            <option value="">No default</option>
                            @foreach (['fleet' => '📢 Fleet Broadcast', 'announcement' => '📣 Announcement', 'message' => '💬 Message', 'prepping' => '‼️ PREPING ‼️'] as $embedValue => $embedLabel)
                                <option value="{{ $embedValue }}" {{ ($saved['embed_type'] ?? '') === $embedValue ? 'selected' : '' }}>{{ $embedLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="send_default_mention_type">Mentions</label>
                        <select class="form-control" id="send_default_mention_type" name="mention_type">
                            <option value="">No default</option>
                            @foreach (['none' => 'No Mention', 'everyone' => '@everyone', 'here' => '@here', 'role' => 'Discord Role', 'custom' => 'Custom'] as $mentionValue => $mentionLabel)
                                <option value="{{ $mentionValue }}" {{ ($saved['mention_type'] ?? '') === $mentionValue ? 'selected' : '' }}>{{ $mentionLabel }}{{ in_array($mentionValue, $massOff, true) ? ' (switched off)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="send_default_role_mention">Role, for Discord Role</label>
                        <select class="form-control" id="send_default_role_mention" name="role_mention">
                            <option value="">No default</option>
                            @foreach ($offered($roles, 'role_mention') as $role)
                                <option value="{{ $role->id }}" {{ (int) ($saved['role_mention'] ?? 0) === (int) $role->id ? 'selected' : '' }}>{{ $role->name }}{{ $role->is_active ? '' : ' (switched off)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="send_default_custom_mention">Custom mention</label>
                        <input type="text" class="form-control" id="send_default_custom_mention" name="custom_mention"
                               maxlength="{{ \DiscordPings\Services\MemberMentions::MAX_LENGTH }}" placeholder="@Main Name or a Discord user ID"
                               value="{{ $saved['custom_mention'] ?? '' }}">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="send_default_channel_link">Discord channel</label>
                        <select class="form-control" id="send_default_channel_link" name="channel_link">
                            <option value="">No default</option>
                            @foreach ($offered($channels, 'channel_link') as $channel)
                                <option value="{{ $channel->id }}" {{ (int) ($saved['channel_link'] ?? 0) === (int) $channel->id ? 'selected' : '' }}>#{{ $channel->name }}{{ $channel->is_active ? '' : ' (switched off)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="send_default_embed_color">Embed color</label>
                        <input type="text" class="form-control" id="send_default_embed_color" name="embed_color" maxlength="7"
                               pattern="^#[0-9A-Fa-f]{6}$" placeholder="No default, or #RRGGBB" value="{{ $saved['embed_color'] ?? '' }}">
                        <small class="text-muted">Empty uses the webhook's own color.</small>
                    </div>
                </div>

                <div class="form-group">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="send_default_fc_main" name="fc_main" value="1"
                               {{ ! empty($saved['fc_main']) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="send_default_fc_main">Start FC Name as the sender's main character</label>
                    </div>
                    <small class="text-muted">The FC can pick another of their characters or type any name.</small>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="send_default_formup_location">Formup location</label>
                        <input type="text" class="form-control" id="send_default_formup_location" name="formup_location" maxlength="100"
                               list="send_default_stagings" autocomplete="off" value="{{ $saved['formup_location'] ?? '' }}">
                        <datalist id="send_default_stagings">
                            @foreach ($stagings->where('is_active', true) as $staging)
                                <option value="{{ $staging->getFullLocationString() }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="send_default_pap_type">PAP type</label>
                        <select class="form-control" id="send_default_pap_type" name="pap_type">
                            <option value="">No default</option>
                            @foreach ($offered($papTypes, 'pap_type', 'name') as $pap)
                                <option value="{{ $pap->name }}" {{ ($saved['pap_type'] ?? '') === $pap->name ? 'selected' : '' }}>{{ $pap->name }}{{ $pap->is_active ? '' : ' (switched off)' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="send_default_comms">Comms</label>
                        <input type="text" class="form-control" id="send_default_comms" name="comms" maxlength="200"
                               value="{{ $saved['comms'] ?? '' }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="send_default_doctrine">Doctrine</label>
                        <input type="text" class="form-control" id="send_default_doctrine" name="doctrine" maxlength="200"
                               list="send_default_doctrines" autocomplete="off" value="{{ $saved['doctrine'] ?? '' }}">
                        <datalist id="send_default_doctrines">
                            @foreach ($doctrineNames ?? [] as $doctrineName)
                                <option value="{{ $doctrineName }}"></option>
                            @endforeach
                        </datalist>
                        <small class="text-muted">A SeAT Fitting doctrine's name picks it from the list on the form.</small>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-pings-primary">
                <i class="fas fa-save"></i> Save
            </button>
        </form>
    </div>
</div>

@push('javascript')
<script>
$(function () {
    $('.js-send-form-mode').on('change', function () {
        $('#sendFormDefaultsBody').toggleClass('is-off', $('#send_form_mode_defaults').prop('checked') !== true);
    });
});
</script>
@endpush
