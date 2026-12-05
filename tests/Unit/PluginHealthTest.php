<?php

namespace DiscordPings\Tests\Unit;

use DiscordPings\Models\PingRequestButton;
use DiscordPings\Services\PingRequests\ButtonChecks;
use DiscordPings\Services\PluginHealth;
use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;

class PluginHealthTest extends TestCase
{
    private const DAY = 86400;
    private const NOW = 1764650000;

    private const KNOWN = ['discordpings.send', 'discordpings.admin'];

    /** Somebody holds Line Member and Send, so a button open to all or limited to Send has someone to show to. */
    private const HOLDERS = [
        'discordpings.line_member' => [10, 11],
        'discordpings.send' => [11],
    ];

    protected function setUp(): void
    {
        Client::$gets = [];
        Client::$replies = [];
    }

    protected function tearDown(): void
    {
        Client::$gets = [];
        Client::$replies = [];
    }

    private function button(int $id, string $name, array $attributes = []): PingRequestButton
    {
        return new PingRequestButton($attributes + [
            'id' => $id,
            'name' => $name,
            'type' => PingRequestButton::TYPE_REQUEST,
            'webhook' => (object) ['is_active' => true],
            'mention_role_id' => '123',
            'audience_permissions' => null,
        ]);
    }

    private function answer(int $code): object
    {
        return new class($code) {
            public function __construct(private int $code)
            {
            }

            public function getStatusCode(): int
            {
                return $this->code;
            }
        };
    }

    private function finding(string $key, string $severity = PluginHealth::SEVERITY_WARN): array
    {
        return ['key' => $key, 'severity' => $severity, 'title' => 'T ' . $key, 'detail' => 'D ' . $key, 'action' => 'A ' . $key];
    }

    public function test_a_healthy_button_raises_nothing(): void
    {
        $this->assertSame([], PluginHealth::buttonFindingsFrom([$this->button(1, 'Tackled')], self::KNOWN, self::HOLDERS));
    }

    public function test_a_button_whose_webhook_is_gone_or_off_posts_nowhere(): void
    {
        $findings = PluginHealth::buttonFindingsFrom([
            $this->button(7, 'Mining fleet', ['webhook' => (object) ['is_active' => false]]),
            $this->button(3, 'Tackled', ['webhook' => null, 'type' => PingRequestButton::TYPE_EMERGENCY]),
            $this->button(5, 'Fine'),
        ], self::KNOWN, self::HOLDERS);

        $this->assertCount(1, $findings);
        $this->assertSame('request_buttons_post_nowhere:3,7', $findings[0]['key']);
        $this->assertSame(PluginHealth::SEVERITY_WARN, $findings[0]['severity']);
        $this->assertSame('2 ping request buttons post nowhere', $findings[0]['title']);
        $this->assertStringContainsString('Mining fleet, Tackled (emergency).', $findings[0]['detail']);
        $this->assertSame('Settings, Ping Requests', $findings[0]['action']);
    }

    public function test_one_button_reads_in_the_singular(): void
    {
        $findings = PluginHealth::buttonFindingsFrom([$this->button(4, 'Tackled', ['webhook' => null])], self::KNOWN, self::HOLDERS);

        $this->assertSame('1 ping request button posts nowhere', $findings[0]['title']);
    }

    /** Posting without a ping can be what somebody chose, and a weekly nudge about a choice would be noise. Diagnostics still shows it. */
    public function test_an_emergency_that_pings_nobody_is_left_to_diagnostics(): void
    {
        $quiet = $this->button(2, 'Tackled', ['type' => PingRequestButton::TYPE_EMERGENCY, 'mention_role_id' => null]);

        $this->assertSame([], PluginHealth::buttonFindingsFrom([$quiet], self::KNOWN, self::HOLDERS));
        $this->assertSame([$quiet], ButtonChecks::emergenciesPingingNobody([$quiet]));
    }

    public function test_a_permission_that_is_gone_is_told_once_with_its_own_reason(): void
    {
        $findings = PluginHealth::buttonFindingsFrom([
            $this->button(9, 'Old', ['audience_permissions' => ['discordpings.merged_away']]),
        ], self::KNOWN, self::HOLDERS);

        $this->assertSame(['request_buttons_lost_permission:9'], array_column($findings, 'key'));
        $this->assertSame('1 ping request button is limited to a permission that is gone', $findings[0]['title']);
    }

    public function test_a_button_nobody_holds_the_permissions_for_is_hidden(): void
    {
        $findings = PluginHealth::buttonFindingsFrom([
            $this->button(1, 'Admins only', ['audience_permissions' => ['discordpings.admin']]),
            $this->button(2, 'Send', ['audience_permissions' => ['discordpings.send']]),
            $this->button(3, 'Either', ['audience_permissions' => ['discordpings.admin', 'discordpings.send']]),
        ], self::KNOWN, self::HOLDERS);

        $this->assertSame(['request_buttons_unseen:1'], array_column($findings, 'key'));
        $this->assertSame('1 ping request button is hidden from everyone but admins', $findings[0]['title']);
        $this->assertSame('Settings, Ping Requests, or the roles in Access Management', $findings[0]['action']);
    }

    /** Send without Line Member doesn't open the page. */
    public function test_holding_the_button_permission_without_line_member_does_not_count(): void
    {
        $holders = ['discordpings.line_member' => [10], 'discordpings.send' => [11]];
        $findings = PluginHealth::buttonFindingsFrom([$this->button(2, 'Send', ['audience_permissions' => ['discordpings.send']])], self::KNOWN, $holders);

        $this->assertSame(['request_buttons_unseen:2'], array_column($findings, 'key'));
    }

    public function test_an_open_button_is_hidden_only_while_nobody_holds_line_member(): void
    {
        $open = [$this->button(1, 'Tackled')];

        $this->assertSame([], PluginHealth::buttonFindingsFrom($open, self::KNOWN, ['discordpings.line_member' => [10]]));
        $this->assertSame(['request_buttons_unseen:1'], array_column(PluginHealth::buttonFindingsFrom($open, self::KNOWN, []), 'key'));
    }

    public function test_a_long_list_names_six_and_counts_the_rest(): void
    {
        $buttons = [];
        foreach (range(1, 9) as $id) {
            $buttons[] = $this->button($id, 'B' . $id, ['webhook' => null]);
        }

        $finding = PluginHealth::buttonFindingsFrom($buttons, self::KNOWN, self::HOLDERS)[0];

        $this->assertStringContainsString(': B1, B2, B3, B4, B5, B6, and 3 more.', $finding['detail']);
        $this->assertSame('request_buttons_post_nowhere:1,2,3,4,5,6,7,8,9', $finding['key']);
    }

    public function test_the_permissions_to_look_up_start_with_line_member_and_hold_no_repeats(): void
    {
        $this->assertSame(['discordpings.line_member', 'discordpings.send', 'discordpings.admin'], ButtonChecks::permissionsAskedFor([
            $this->button(1, 'A', ['audience_permissions' => ['discordpings.send']]),
            $this->button(2, 'B', ['audience_permissions' => ['discordpings.send', 'discordpings.admin']]),
            $this->button(3, 'C'),
        ]));
    }

    public function test_only_a_webhook_discord_says_is_gone_is_reported(): void
    {
        $webhooks = [];
        foreach ([1 => 404, 2 => 401, 3 => 200, 4 => 429, 5 => 500] as $id => $code) {
            $webhooks[] = (object) ['id' => $id, 'name' => 'W' . $id, 'webhook_url' => 'https://discord.com/api/webhooks/' . $id . '/token'];
            Client::$replies[] = $this->answer($code);
        }

        $gone = (new PluginHealth())->goneWebhooks($webhooks);

        $this->assertSame([1, 2], array_map(fn ($webhook) => $webhook->id, $gone));
        $this->assertCount(5, Client::$gets, 'each webhook is read, and read is all');
        $this->assertSame('https://discord.com/api/webhooks/1/token', Client::$gets[0][0]);
    }

    /** No answer at all says nothing about the webhook, and one bad address must not stop the rest being checked. */
    public function test_a_failed_request_or_an_unreadable_address_is_skipped(): void
    {
        $unreadable = new class {
            public $id = 2;

            public function __get($name)
            {
                throw new \RuntimeException('The MAC is invalid.');
            }
        };
        $webhooks = [
            (object) ['id' => 1, 'name' => 'W1', 'webhook_url' => 'https://discord.com/api/webhooks/1/token'],
            $unreadable,
            (object) ['id' => 3, 'name' => 'W3', 'webhook_url' => 'https://discord.com/api/webhooks/3/token'],
        ];
        Client::$replies = [new \RuntimeException('cURL error 28: timed out'), $this->answer(404)];

        $gone = (new PluginHealth())->goneWebhooks($webhooks);

        $this->assertSame([3], array_map(fn ($webhook) => $webhook->id, $gone));
    }

    public function test_the_fingerprint_ignores_order_and_wording(): void
    {
        $a = $this->finding('webhooks_gone:1');
        $b = $this->finding('request_buttons_unseen:2');
        $reworded = ['detail' => 'Something else entirely'] + $a;

        $this->assertSame(PluginHealth::fingerprint([$a, $b]), PluginHealth::fingerprint([$b, $reworded]));
        $this->assertSame('clear', PluginHealth::fingerprint([]));
    }

    public function test_a_newly_broken_button_changes_the_fingerprint(): void
    {
        $this->assertNotSame(
            PluginHealth::fingerprint([$this->finding('request_buttons_post_nowhere:3')]),
            PluginHealth::fingerprint([$this->finding('request_buttons_post_nowhere:3,7')])
        );
    }

    public function test_a_first_run_with_nothing_wrong_stays_quiet(): void
    {
        $this->assertFalse(PluginHealth::due('clear', '', null, self::NOW));
        $this->assertTrue(PluginHealth::due('abc', '', null, self::NOW));
    }

    public function test_a_change_is_sent_at_once(): void
    {
        $sentAnHourAgo = (string) (self::NOW - 3600);

        $this->assertTrue(PluginHealth::due('def', 'abc', $sentAnHourAgo, self::NOW));
        $this->assertTrue(PluginHealth::due('clear', 'abc', $sentAnHourAgo, self::NOW), 'the all-clear');
    }

    public function test_an_unchanged_list_waits_a_week(): void
    {
        $this->assertFalse(PluginHealth::due('abc', 'abc', (string) (self::NOW - 7 * self::DAY + 1), self::NOW));
        $this->assertTrue(PluginHealth::due('abc', 'abc', (string) (self::NOW - 7 * self::DAY), self::NOW));
    }

    public function test_the_all_clear_is_never_nudged(): void
    {
        $this->assertFalse(PluginHealth::due('clear', 'clear', (string) (self::NOW - 30 * self::DAY), self::NOW));
    }

    public function test_an_unreadable_send_time_sends_rather_than_staying_quiet(): void
    {
        $this->assertTrue(PluginHealth::due('abc', 'abc', null, self::NOW));
        $this->assertTrue(PluginHealth::due('abc', 'abc', 'yesterday', self::NOW));
    }

    public function test_the_all_clear_is_green_and_says_so(): void
    {
        $embed = PluginHealth::payload([], self::NOW)['embeds'][0];

        $this->assertSame('✅ SeAT Broadcast: nothing outstanding', $embed['title']);
        $this->assertSame(0x2ECC71, $embed['color']);
        $this->assertSame(['text' => 'plugin.health'], $embed['footer']);
        $this->assertSame(gmdate('c', self::NOW), $embed['timestamp']);
        $this->assertArrayNotHasKey('fields', $embed);
    }

    public function test_each_finding_is_a_field_with_where_to_fix_it(): void
    {
        $embed = PluginHealth::payload([$this->finding('webhooks_gone:1')], self::NOW)['embeds'][0];

        $this->assertSame('🩺 SeAT Broadcast health: 1 thing to look at', $embed['title']);
        $this->assertSame(0x667EEA, $embed['color']);
        $this->assertSame([[
            'name' => '⚠️ T webhooks_gone:1',
            'value' => "D webhooks_gone:1\n**Where:** A webhooks_gone:1",
            'inline' => false,
        ]], $embed['fields']);
    }

    public function test_a_decision_waiting_on_an_admin_turns_it_amber(): void
    {
        $embed = PluginHealth::payload([$this->finding('a'), $this->finding('b', PluginHealth::SEVERITY_CONFIG)], self::NOW)['embeds'][0];

        $this->assertSame(0xE0A800, $embed['color']);
        $this->assertSame('🩺 SeAT Broadcast health: 2 things to look at', $embed['title']);
        $this->assertSame('⚙️ T b', $embed['fields'][1]['name']);
    }

    /** Discord refuses the whole message when a field runs over, so the report would never arrive. */
    public function test_a_field_stays_inside_discords_limits(): void
    {
        $long = ['detail' => str_repeat('x', 2000), 'title' => str_repeat('y', 400)] + $this->finding('a');
        $findings = array_fill(0, 12, $long);

        $fields = PluginHealth::payload($findings, self::NOW)['embeds'][0]['fields'];

        $this->assertCount(10, $fields);
        $this->assertSame(1024, mb_strlen($fields[0]['value']));
        $this->assertLessThanOrEqual(256, mb_strlen($fields[0]['name']));
    }
}
