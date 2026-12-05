<?php

namespace DiscordPings\Jobs;

use DiscordPings\Models\DiscordWebhook;
use DiscordPings\Services\PingRequests\ErrorText;
use DiscordPings\Services\PluginHealth;
use GuzzleHttp\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends the Plugin Health list to every active webhook with "Receive Plugin
 * Health reports" ticked.
 *
 * Nothing is sent unless the list has changed since last time, or a week has
 * passed and something is still outstanding. That is deduplication, not
 * suppression: a finding is never dropped, it is just not repeated daily.
 */
class SendPluginHealthReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Asking Discord about the webhooks stops at 90 seconds, then one post per webhook ticked. Well under the 960 s retry_after. */
    public $timeout = 180;

    /** A missed report is picked up by the next day's run, and a retried post could arrive twice. */
    public $tries = 1;

    public $backoff = [60];

    /** Set by the command's --force flag, for an operator testing the wiring. */
    protected bool $force;

    public function __construct(bool $force = false)
    {
        $this->force = $force;
    }

    public function handle(PluginHealth $health): void
    {
        try {
            // Asked before anything else, so an install where nobody ticked the
            // switch costs one query and never calls Discord.
            $targets = DiscordWebhook::where('is_active', true)->where('receives_plugin_health', true)->get();

            if ($targets->isEmpty()) {
                Log::debug('[DiscordPings] Plugin health: no webhook takes the reports, nothing checked.');

                return;
            }

            $findings = $health->findings();

            if (! $this->force && ! $health->shouldSend($findings)) {
                Log::debug('[DiscordPings] Plugin health: nothing new to report.');

                return;
            }

            $payload = PluginHealth::payload($findings, time());
            $client = new Client(['timeout' => 10]);
            $sent = false;

            foreach ($targets as $webhook) {
                try {
                    $client->post($webhook->webhook_url, ['json' => $payload]);
                    $sent = true;
                } catch (\Throwable $e) {
                    Log::warning('[DiscordPings] Plugin health: a webhook did not take the report', [
                        'webhook_id' => $webhook->id,
                        'error'      => ErrorText::safe($e->getMessage()),
                    ]);
                }
            }

            if ($sent) {
                $health->recordSent($findings);
                Log::info('[DiscordPings] Plugin health: reported ' . count($findings) . ' finding(s).');
            } else {
                // Leaving the fingerprint alone means the next run tries again
                // rather than treating this as told.
                Log::warning('[DiscordPings] Plugin health: no webhook took the report.');
            }
        } catch (\Throwable $e) {
            Log::error('[DiscordPings] Plugin health report failed: ' . ErrorText::safe($e->getMessage()));
        }
    }
}
