<?php

namespace DiscordPings\Console\Commands;

use DiscordPings\Jobs\SendPluginHealthReport;
use DiscordPings\Services\PluginHealth;
use Illuminate\Console\Command;

class ReportPluginHealth extends Command
{
    protected $signature = 'discordpings:plugin-health
                            {--force : Send the report even when nothing has changed}
                            {--show : Print the findings here and send nothing}';

    protected $description = 'Tell the webhooks that take Plugin Health reports about ping request buttons and webhooks that will not work when used';

    public function handle(PluginHealth $health): int
    {
        if (! $this->option('show')) {
            SendPluginHealthReport::dispatch((bool) $this->option('force'));
            $this->info('Report queued. It goes only to webhooks with "Receive Plugin Health reports" ticked, and only when the list has changed or weekly while anything is outstanding.');

            return self::SUCCESS;
        }

        $findings = $health->findings();

        if ($findings === []) {
            $this->info('Nothing outstanding.');

            return self::SUCCESS;
        }

        foreach ($findings as $finding) {
            $this->line(sprintf('[%s] %s', strtoupper((string) $finding['severity']), (string) $finding['title']));
            $this->line('    ' . (string) $finding['detail']);
            $this->line('    Where: ' . (string) $finding['action']);
        }

        return self::SUCCESS;
    }
}
