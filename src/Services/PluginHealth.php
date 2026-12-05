<?php

namespace DiscordPings\Services;

use DiscordPings\Models\DiscordWebhook;
use DiscordPings\Models\PingRequestButton;
use DiscordPings\Models\PluginSetting;
use DiscordPings\Services\PingRequests\ButtonChecks;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Schema;

/**
 * What in this install will not work when somebody uses it, for the webhooks
 * that take Plugin Health reports.
 *
 * Deliberately not the Diagnostics page. Diagnostics is a deep report somebody
 * opens on purpose; this is the short list worth interrupting someone about. A
 * check belongs here only if an operator would want to be told without being
 * asked.
 *
 * Sending is deduplicated by state, not suppressed: the list goes out when it
 * changes, and again weekly while anything is still outstanding. There is no
 * mute, no snooze and no acknowledge, because a finding that can be waved away
 * stops being a finding.
 */
class PluginHealth
{
    /** Fingerprint of the findings as last sent. */
    public const STATE_KEY = 'plugin_health_last_fingerprint';

    /** Unix time the list last went out. */
    public const SENT_KEY = 'plugin_health_last_sent_at';

    /** Days before an unchanged, still-outstanding list is sent again. */
    public const NUDGE_DAYS = 7;

    /** A decision waiting on an admin. Nothing raises one yet: it is for a release that adds a setting somebody has to choose. */
    public const SEVERITY_CONFIG = 'config';

    public const SEVERITY_WARN = 'warn';

    /** How long asking Discord about every webhook may take, so a slow answer can't run the job into its timeout. */
    private const PROBE_BUDGET_SECONDS = 90;

    /** Names listed in a finding before the rest become "and N more". */
    private const NAMED = 6;

    /**
     * Everything worth telling an operator, decisions first.
     *
     * Each finding is ['key', 'severity', 'title', 'detail', 'action']. The key
     * carries the ids of what is broken and never the wording, because the
     * fingerprint is built from it: a newly broken button is news, a reworded
     * message is not.
     *
     * @return array<int, array<string, string>>
     */
    public function findings(): array
    {
        $findings = array_merge($this->buttonFindings(), $this->webhookFindings());

        usort($findings, function ($a, $b) {
            $order = [self::SEVERITY_CONFIG => 0, self::SEVERITY_WARN => 1];

            return ($order[$a['severity']] ?? 9) <=> ($order[$b['severity']] ?? 9);
        });

        return $findings;
    }

    public function buttonFindings(): array
    {
        try {
            if (! Schema::hasTable('discord_ping_request_buttons')) {
                return [];
            }

            $buttons = PingRequestButton::active()->with('webhook')->orderBy('sort_order')->orderBy('name')->get();

            if ($buttons->isEmpty()) {
                return [];
            }

            return self::buttonFindingsFrom(
                $buttons,
                array_keys(PingRequestButton::audienceOptions()),
                ButtonChecks::holdersOf(ButtonChecks::permissionsAskedFor($buttons))
            );
        } catch (\Throwable $e) {
            // A health check must never be what breaks a scheduled run. An
            // unreadable table reports nothing.
            return [];
        }
    }

    /**
     * @param string[] $known the permissions a button can still be limited to
     * @param array<string, int[]> $holders user ids by permission
     * @return array<int, array<string, string>>
     */
    public static function buttonFindingsFrom(iterable $buttons, array $known, array $holders): array
    {
        $findings = [];
        $label = fn ($button) => $button->isEmergency() ? $button->name . ' (emergency)' : (string) $button->name;

        $nowhere = ButtonChecks::postingNowhere($buttons);
        if ($nowhere !== []) {
            $findings[] = self::finding(
                'request_buttons_post_nowhere',
                $nowhere,
                self::count($nowhere, 'ping request button posts', 'ping request buttons post') . ' nowhere',
                'The webhook is deleted or switched off, so pressing the button posts nothing: ' . self::names($nowhere, $label) . '.',
                'Settings, Ping Requests'
            );
        }

        $lost = ButtonChecks::limitedToLostPermissions($buttons, $known);
        if ($lost !== []) {
            $findings[] = self::finding(
                'request_buttons_lost_permission',
                $lost,
                self::count($lost, 'ping request button is', 'ping request buttons are') . ' limited to a permission that is gone',
                'SeAT Broadcast no longer has a permission the button is limited to, so only admins can see it: ' . self::names($lost, $label) . '.',
                'Settings, Ping Requests'
            );
        }

        // A button limited to a permission that is gone is hidden as well. It
        // is told once, with the reason that fixes it.
        $lostIds = array_map(fn ($button) => $button->id, $lost);
        $unseen = array_values(array_filter(
            ButtonChecks::seenByNobody($buttons, $holders),
            fn ($button) => ! in_array($button->id, $lostIds, true)
        ));
        if ($unseen !== []) {
            $findings[] = self::finding(
                'request_buttons_unseen',
                $unseen,
                self::count($unseen, 'ping request button is', 'ping request buttons are') . ' hidden from everyone but admins',
                'Nobody holds Line Member together with what the button asks for, so no member can press it: ' . self::names($unseen, $label) . '.',
                'Settings, Ping Requests, or the roles in Access Management'
            );
        }

        return $findings;
    }

    public function webhookFindings(): array
    {
        try {
            $webhooks = DiscordWebhook::where('is_active', true)->orderBy('name')->get();
        } catch (\Throwable $e) {
            return [];
        }

        $gone = $this->goneWebhooks($webhooks);

        if ($gone === []) {
            return [];
        }

        return [self::finding(
            'webhooks_gone',
            $gone,
            'Discord no longer knows ' . self::count($gone, 'webhook', 'webhooks'),
            'Discord answers that the webhook was deleted or its address no longer works, so everything sent to it is lost, '
                . 'broadcasts, ping request buttons and alerts alike: ' . self::names($gone, fn ($webhook) => (string) $webhook->name) . '.',
            'Webhooks: paste a new address from Discord, or switch the webhook off'
        )];
    }

    /**
     * Webhooks Discord says no longer exist. Reading a webhook's address posts
     * nothing, so a channel nobody has used since its webhook was deleted is
     * caught before the emergency that needs it. Only 401 and 404 count:
     * anything else, a timeout or a rate limit included, says nothing about
     * the webhook and is not reported.
     */
    public function goneWebhooks(iterable $webhooks): array
    {
        $client = new Client(['timeout' => 10, 'connect_timeout' => 5, 'http_errors' => false]);
        $deadline = microtime(true) + self::PROBE_BUDGET_SECONDS;
        $gone = [];

        foreach ($webhooks as $webhook) {
            if (microtime(true) > $deadline) {
                break;
            }

            try {
                $status = (int) $client->get((string) $webhook->webhook_url)->getStatusCode();
            } catch (\Throwable $e) {
                continue;
            }

            if ($status === 401 || $status === 404) {
                $gone[] = $webhook;
            }
        }

        return $gone;
    }

    /**
     * Built from the keys alone, so rewording a message does not read as a new
     * problem.
     *
     * @param array<int, array<string, string>> $findings
     */
    public static function fingerprint(array $findings): string
    {
        $keys = array_map(fn ($finding) => (string) ($finding['key'] ?? ''), $findings);
        sort($keys);

        return $keys === [] ? 'clear' : md5(implode('|', $keys));
    }

    /** @param array<int, array<string, string>> $findings */
    public function shouldSend(array $findings, ?int $now = null): bool
    {
        return self::due(
            self::fingerprint($findings),
            (string) PluginSetting::getValue(self::STATE_KEY, ''),
            PluginSetting::getValue(self::SENT_KEY),
            $now ?? time()
        );
    }

    /**
     * Whether the list is worth sending: when it has changed since the last
     * send, or when it is unchanged, not empty, and the weekly nudge is due.
     * "Everything is clear" goes out once, as the all-clear, and is never
     * nudged.
     *
     * @param mixed $lastSentAt unix time, as stored
     */
    public static function due(string $fingerprint, string $lastFingerprint, $lastSentAt, int $now): bool
    {
        if ($lastFingerprint === '') {
            // Never sent. An install with nothing wrong stays quiet rather
            // than opening with an all-clear nobody asked for.
            return $fingerprint !== 'clear';
        }

        if ($lastFingerprint !== $fingerprint) {
            return true;
        }

        if ($fingerprint === 'clear') {
            return false;
        }

        if (! is_numeric($lastSentAt)) {
            return true;
        }

        return (int) $lastSentAt + self::NUDGE_DAYS * 86400 <= $now;
    }

    /** @param array<int, array<string, string>> $findings */
    public function recordSent(array $findings, ?int $now = null): void
    {
        PluginSetting::setValue(self::STATE_KEY, self::fingerprint($findings));
        PluginSetting::setValue(self::SENT_KEY, (string) ($now ?? time()));
    }

    /**
     * One embed, one field per finding. An empty list is the all-clear, which
     * only goes out when something was outstanding before.
     *
     * @param array<int, array<string, string>> $findings
     */
    public static function payload(array $findings, int $now): array
    {
        $embed = [
            'footer'    => ['text' => 'plugin.health'],
            'timestamp' => gmdate('c', $now),
        ];

        if ($findings === []) {
            return ['embeds' => [$embed + [
                'title'       => '✅ SeAT Broadcast: nothing outstanding',
                'description' => 'Everything reported before has been dealt with.',
                'color'       => 0x2ECC71,
            ]]];
        }

        $needsDecision = array_filter($findings, fn ($finding) => ($finding['severity'] ?? '') === self::SEVERITY_CONFIG) !== [];

        $fields = [];
        foreach (array_slice($findings, 0, 10) as $finding) {
            $value = (string) ($finding['detail'] ?? '');

            if (! empty($finding['action'])) {
                $value .= "\n**Where:** " . $finding['action'];
            }

            $fields[] = [
                'name'   => (($finding['severity'] ?? '') === self::SEVERITY_CONFIG ? '⚙️' : '⚠️') . ' ' . mb_substr((string) ($finding['title'] ?? 'Finding'), 0, 250),
                'value'  => mb_substr($value, 0, 1024),
                'inline' => false,
            ];
        }

        return ['embeds' => [$embed + [
            'title'       => '🩺 SeAT Broadcast health: ' . count($findings) . ' ' . (count($findings) === 1 ? 'thing' : 'things') . ' to look at',
            'description' => $needsDecision
                ? 'Something here is waiting on an admin decision.'
                : 'These look set up, but will not work when somebody uses them.',
            'color'       => $needsDecision ? 0xE0A800 : 0x667EEA,
            'fields'      => $fields,
        ]]];
    }

    private static function finding(string $key, array $items, string $title, string $detail, string $action): array
    {
        $ids = array_map(fn ($item) => (int) $item->id, $items);
        sort($ids);

        return [
            'key'      => $key . ':' . implode(',', $ids),
            'severity' => self::SEVERITY_WARN,
            'title'    => $title,
            'detail'   => $detail,
            'action'   => $action,
        ];
    }

    private static function count(array $items, string $one, string $many): string
    {
        return count($items) . ' ' . (count($items) === 1 ? $one : $many);
    }

    private static function names(array $items, callable $label): string
    {
        $named = implode(', ', array_map($label, array_slice($items, 0, self::NAMED)));

        if (count($items) > self::NAMED) {
            $named .= ', and ' . (count($items) - self::NAMED) . ' more';
        }

        return $named;
    }
}
