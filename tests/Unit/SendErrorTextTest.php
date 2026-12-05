<?php

namespace DiscordPings\Tests\Unit;

use DiscordPings\Helpers\DiscordHelper;
use DiscordPings\Models\PingHistory;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\TestCase;

/**
 * Whatever Discord or the network says when a broadcast or an alert fails, the
 * webhook's token must not reach the log, the history row, the page or the
 * queue's failure record.
 */
class SendErrorTextTest extends TestCase
{
    private const TOKEN = 'aBcD-eFgH_iJkLmNoPqRsTuV';
    private const ADDRESS = 'https://discord.com/api/webhooks/123456/' . self::TOKEN;

    protected function setUp(): void
    {
        Client::$posts = [];
        Client::$replies = [];
        Model::$created = [];
        Log::$lines = [];
        Log::$context = [];
        $GLOBALS['FAKE_CONFIG']['discordpings.rate_limit.enabled'] = false;
    }

    protected function tearDown(): void
    {
        Client::$posts = [];
        Client::$replies = [];
        Model::$created = [];
        unset($GLOBALS['FAKE_CONFIG']['discordpings.rate_limit.enabled']);
    }

    /** @dataProvider senders */
    public function test_a_refused_send_keeps_the_token_out_of_the_log_the_row_and_the_answer(callable $send, string $logLine): void
    {
        Client::$replies = [new RequestException('Client error: `POST ' . self::ADDRESS . '?wait=true` resulted in a `404 Not Found` response: {"message": "Unknown Webhook"}')];

        $result = $send(new DiscordHelper(), $this->webhook());

        $this->assertSame(self::ADDRESS, Client::$posts[0][0], 'the post still goes to the real address');
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('404 Not Found', $result['error']);
        $this->assertStringContainsString('[webhook address removed]', $result['error']);

        $this->assertCount(1, Model::$created);
        [$class, $row] = Model::$created[0];
        $this->assertSame(PingHistory::class, $class);
        $this->assertSame('failed', $row['status']);
        $this->assertSame($result['error'], $row['error_message']);

        $this->assertContains($logLine, Log::$lines);
        $this->assertTokenNowhere($result, $row, Log::$lines, Log::$context);
    }

    /** @dataProvider senders */
    public function test_a_failed_connection_still_fails_the_send_but_without_the_token(callable $send): void
    {
        Client::$replies = [new ConnectException('cURL error 28: Operation timed out after 10001 milliseconds (see https://curl.se/libcurl/c/libcurl-errors.html) for ' . self::ADDRESS)];

        try {
            $send(new DiscordHelper(), $this->webhook());
            $this->fail('A failed connection has always left the sender as an exception, so a queued send is marked failed');
        } catch (\RuntimeException $e) {
            $this->assertNotInstanceOf(ConnectException::class, $e);
            $this->assertStringContainsString('cURL error 28', $e->getMessage());
            $this->assertStringContainsString('[webhook address removed]', $e->getMessage());
            $this->assertNull($e->getPrevious(), 'a chained original would be printed in full by the queue');
            $this->assertTokenNowhere($e->getMessage(), (string) $e);
        }

        $this->assertSame([], Model::$created, 'no history row, as before');
    }

    public static function senders(): array
    {
        return [
            'broadcast' => [
                static fn (DiscordHelper $helper, object $webhook) => $helper->sendPing($webhook, ['message' => 'Form up in 1DQ', 'mention_type' => 'none'], (object) ['id' => 5, 'name' => 'Some FC']),
                'Discord ping send error',
            ],
            'structure timer alert' => [
                static fn (DiscordHelper $helper, object $webhook) => $helper->sendStructureTimerAlert($webhook, self::event(), 'upcoming_1h'),
                'Discord structure alert send error',
            ],
            'mining extraction alert' => [
                static fn (DiscordHelper $helper, object $webhook) => $helper->sendMiningExtractionAlert($webhook, self::event()),
                'Discord mining alert send error',
            ],
        ];
    }

    public function test_an_error_saved_before_this_version_is_shown_without_the_token(): void
    {
        $stored = 'Client error: `POST ' . self::ADDRESS . '` resulted in a `404 Not Found` response';
        $history = new PingHistory(['error_message' => $stored]);

        $this->assertSame('Client error: `POST [webhook address removed]` resulted in a `404 Not Found` response', $history->errorText());
        $this->assertSame($stored, $history->error_message, 'the row itself is left as it is');
        $this->assertNull((new PingHistory(['error_message' => null]))->errorText());
    }

    private function webhook(): object
    {
        return (object) ['id' => 7, 'name' => 'Ops', 'webhook_url' => self::ADDRESS, 'embed_color' => '#5865F2'];
    }

    private static function event(): object
    {
        return (object) [
            'id' => 31,
            'title' => 'Astrahan armor timer',
            'severity' => 'warning',
            'structure_name' => 'Home Astrahan',
            'system_name' => '1DQ1-A',
            'system_security' => -0.4,
            'event_type' => 'armor_timer',
            'eve_time' => null,
            'owner_corporation_name' => null,
            'attacker_corporation_name' => null,
            'notes' => null,
            'payload' => ['moon_name' => '1DQ1-A I - Moon 1'],
        ];
    }

    private function assertTokenNowhere(...$places): void
    {
        $this->assertStringNotContainsString(self::TOKEN, json_encode($places, JSON_UNESCAPED_SLASHES));
    }
}
