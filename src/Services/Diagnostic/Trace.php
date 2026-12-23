<?php

namespace DiscordPings\Services\Diagnostic;

use Carbon\Carbon;
use DiscordPings\Models\DiscordWebhook;
use DiscordPings\Models\PingHistory;
use DiscordPings\Models\PingRequestButton;
use DiscordPings\Models\PluginSetting;
use DiscordPings\Models\ScheduledPing;
use DiscordPings\Models\TacticalEvent;
use DiscordPings\Services\PingRequests\ErrorText;
use Illuminate\Support\Facades\Log;

/**
 * Follows one scheduled broadcast, one timer or one ping request, and says at
 * each step what happened or would happen now. The steps have the same shape
 * as every other check on Diagnostics. Nothing here writes or sends.
 */
class Trace
{
    /** What can be traced, by the name it goes by in the address. */
    public const KINDS = [
        'scheduled' => 'Scheduled broadcast',
        'tactical' => 'Timer or op',
        'request' => 'Ping request',
    ];

    /**
     * @return array{kind: string, id: int, steps: ?array, tables: array} steps is null when there is nothing with that number
     */
    public function run(string $kind, int $id): array
    {
        try {
            $found = match ($kind) {
                'tactical' => $this->timer($id),
                'request' => $this->request($id),
                default => $this->scheduled($id),
            };
        } catch (\Throwable $e) {
            $error = ErrorText::safe($e->getMessage());
            Log::error('[DiscordPings] Diagnostics could not trace ' . $kind . ' ' . $id . ': ' . $error);
            $found = ['steps' => [$this->step('The trace could not finish', 'warn', $error)]];
        }

        return ['kind' => $kind, 'id' => $id, 'steps' => $found['steps'] ?? null, 'tables' => $found['tables'] ?? []];
    }

    private function scheduled(int $id): ?array
    {
        $ping = ScheduledPing::with(['webhook', 'user'])->find($id);

        if (! $ping) {
            return null;
        }

        $due = ScheduledPing::due()->whereKey($id)->exists();

        // History doesn't say which scheduled broadcast it came from, so the
        // same person posting to the same webhook is the closest there is.
        $recent = PingHistory::broadcasts()
            ->where('webhook_id', $ping->webhook_id)
            ->where('user_id', $ping->user_id)
            ->where('created_at', '>=', Carbon::now()->subDays(7))
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return [
            'steps' => [
                $this->step('Created', 'info', $this->when($ping->created_at) . ' by ' . ($ping->user->name ?? 'user ' . $ping->user_id)),
                $this->webhook($ping->webhook),
                $this->step('Waiting to go out', $ping->is_active ? 'ok' : 'info', $ping->is_active ? 'Yes' : 'No, it was sent or switched off'),
                $this->step('Time', 'info', $this->when($ping->scheduled_at) . ($ping->repeat_interval ? ', repeats ' . $ping->repeat_interval : ', once')),
                $this->step('Goes out on the next run', 'info', $due ? 'Yes, it is due' : 'No, it is not due'),
                $this->step('Timer or op it is for', 'info', $ping->tactical_event_id ? 'Number ' . $ping->tactical_event_id : 'None, somebody wrote it by hand'),
            ],
            'tables' => [
                $this->history('What the same person sent to the same webhook in the last 7 days', $recent, 'Nothing.'),
            ],
        ];
    }

    private function timer(int $id): ?array
    {
        $event = TacticalEvent::with('scheduledPings')->find($id);

        if (! $event) {
            return null;
        }

        $mining = $event->category_group === 'mining';
        $sent = fn ($at) => $at ? 'Sent ' . $this->when($at) : 'Not sent yet';

        $steps = [
            $this->step('Arrived', 'info', $this->when($event->created_at) . ' from ' . $event->source_plugin . ', last updated ' . $this->when($event->last_seen_at)),
            $this->step('What it is', 'info', $event->event_type . ', ' . $event->severity . ($event->is_manual ? ', added by hand' : ', found automatically') . ', number ' . $event->external_timer_id . ' in ' . $event->source_plugin),
            $this->step('Active', $event->status === 'active' ? 'ok' : 'info', $event->status === 'active' ? 'Yes' : 'No, it is ' . $event->status),
            $this->step($mining ? 'The time to fleet it ends' : 'Timer', 'info', $this->when($event->eve_time)),
            $this->step('Who sees it', 'info', ($event->corporation_id ? 'Members of corporation ' . $event->corporation_id : 'Every corporation')
                . ($event->role_id ? ' with SeAT role ' . $event->role_id : '')
                . ($event->requiredPermissions() !== [] ? ', if they have a permission ' . $event->source_plugin . ' asks for' : '')),
        ];

        $switchedOn = PluginSetting::getBool($mining ? 'mining_alerts_enabled' : 'structure_alerts_enabled', true);
        $steps[] = $this->step('Alerts switched on', $switchedOn ? 'ok' : 'info', $switchedOn ? 'Yes' : 'No, Settings > Structure Timers has them off, so none goes out whatever the webhooks say');

        // Mining has a single alert, and keeps it in the 1 hour column.
        if ($mining) {
            $steps[] = $this->step('Alert 2 hours before', 'info', $sent($event->pinged_1h_at));
        } else {
            $steps[] = $this->step('Reminder 24 hours before', 'info', $sent($event->pinged_24h_at));
            $steps[] = $this->step('Reminder 1 hour before', 'info', $sent($event->pinged_1h_at));
        }

        $webhooks = DiscordWebhook::where('is_active', true)
            ->where($mining ? 'receives_mining_alerts' : 'receives_structure_alerts', true)
            ->where(function ($query) use ($event) {
                $query->whereNull('corporation_id');
                if ($event->corporation_id !== null) {
                    $query->orWhere('corporation_id', $event->corporation_id);
                }
            })
            ->orderBy('name')
            ->get();

        return [
            'steps' => $steps,
            'tables' => [
                $this->table(
                    $switchedOn ? 'Webhooks that would get an alert for it now' : 'Webhooks that would get an alert for it with alerts switched on',
                    ['Webhook', 'Corporation Scope'],
                    $webhooks->map(fn ($webhook) => [$webhook->name, $webhook->corporation_id ?: 'Any corporation']),
                    'None. It needs an active webhook with "' . ($mining ? 'Receive mining extraction alerts' : 'Receive structure timer alerts') . '" ticked, limited to this corporation or to none.'
                ),
                $this->table(
                    'Form-ups scheduled for it',
                    ['Number', 'Time', 'Waiting', 'Times sent'],
                    $event->scheduledPings->map(fn ($ping) => [$ping->id, $this->when($ping->scheduled_at), $ping->is_active ? 'Yes' : 'No', $ping->times_sent]),
                    'Nobody has scheduled one.'
                ),
            ],
        ];
    }

    private function request(int $id): ?array
    {
        $request = PingHistory::memberRequests()->with(['webhook', 'answers'])->find($id);

        if (! $request) {
            return null;
        }

        $fields = $request->fields ?: [];
        $button = PingRequestButton::find($fields['button_id'] ?? 0);

        return [
            'steps' => [
                $this->step('Pressed', 'info', $this->when($request->created_at)),
                $this->step('By', 'info', implode(', ', array_filter([$request->user_name, $fields['corporation'] ?? null, $fields['discord'] ?? 'no Discord account linked']))),
                $this->button($request, $button),
                $this->webhook($request->webhook),
                // Not kept with the request, so this is only what the button does now.
                $this->step('Role it pings now', $button && $button->isEmergency() && ! $button->mention_role_id ? 'warn' : 'info', $button ? ($button->mention_role_id ?: 'None') : 'The button is gone'),
                $this->result($request),
                $this->step('Answered', $request->answers->isEmpty() ? 'info' : 'ok', $request->answers->isEmpty() ? 'Not by an FC through SeAT' : 'By ' . $request->answers->pluck('fc_name')->implode(', ') . ', first ' . $this->when($request->answers->first()->created_at)),
            ],
            'tables' => [
                $this->history(
                    'Other presses of the same button in the last 7 days',
                    PingHistory::memberRequests()
                        ->where('fields->button_id', $fields['button_id'] ?? 0)
                        ->where('id', '!=', $id)
                        ->where('created_at', '>=', Carbon::now()->subDays(7))
                        ->orderByDesc('id')
                        ->limit(10)
                        ->get(),
                    'None.'
                ),
            ],
        ];
    }

    private function button(PingHistory $request, ?PingRequestButton $button): array
    {
        $name = ($request->fields['button'] ?? 'Unknown') . ($request->isEmergencyRequest() ? ' (emergency)' : ' (request)');

        if (! $button) {
            return $this->step('Button', 'info', $name . ', deleted since');
        }

        return $this->step('Button', $button->is_active ? 'ok' : 'info', $name . ($button->is_active ? '' : ', switched off now') . ($button->name !== ($request->fields['button'] ?? null) ? ', called "' . $button->name . '" now' : ''));
    }

    private function result(PingHistory $request): array
    {
        $why = $request->errorText() ? ' ' . $request->errorText() : '';

        return match ($request->status) {
            'sent' => $this->step('Result', 'ok', 'Reached Discord' . ($request->discord_message_id ? ' as message ' . $request->discord_message_id : '') . '.' . $why),
            'blocked' => $this->step('Result', 'info', 'Not sent, the button was on cooldown for this person.' . $why),
            'rate_limited' => $this->step('Result', 'warn', 'Not sent, too many messages were going to this webhook.' . $why),
            default => $this->step('Result', 'warn', 'Not delivered.' . $why),
        };
    }

    /** The address goes in cut, because its last part is all anyone needs to post as the webhook. */
    private function webhook(?DiscordWebhook $webhook): array
    {
        if (! $webhook) {
            return $this->step('Webhook', 'warn', 'It is gone, so nothing can be sent');
        }

        return $this->step('Webhook', $webhook->is_active ? 'ok' : 'warn', $webhook->name . ', ' . $webhook->maskedUrl() . ($webhook->is_active ? '' : '. It is switched off.'));
    }

    private function history(string $title, $rows, string $empty): array
    {
        return $this->table($title, ['Number', 'Time', 'By', 'Status', 'Error'], $rows->map(fn ($row) => [
            $row->id, $this->when($row->created_at), $row->user_name, $row->status, $row->errorText() ?: '',
        ]), $empty);
    }

    private function table(string $title, array $columns, $rows, string $empty): array
    {
        return ['title' => $title, 'columns' => $columns, 'rows' => collect($rows)->values()->all(), 'empty' => $empty];
    }

    private function step(string $label, string $status, string $message): array
    {
        return compact('label', 'status', 'message');
    }

    private function when($at): string
    {
        return $at ? Carbon::parse($at)->format('Y-m-d H:i') . ' EVE time' : 'never';
    }
}
