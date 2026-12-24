<?php

namespace DiscordPings\Services\Diagnostic;

use Carbon\Carbon;
use DiscordPings\Helpers\DiscordHelper;
use DiscordPings\Models\DiscordChannel;
use DiscordPings\Models\DiscordRole;
use DiscordPings\Models\DiscordWebhook;
use DiscordPings\Models\PapType;
use DiscordPings\Models\PingHistory;
use DiscordPings\Models\PingRequestButton;
use DiscordPings\Models\PluginSetting;
use DiscordPings\Models\ScheduledPing;
use DiscordPings\Models\StagingLocation;
use DiscordPings\Models\TacticalEvent;
use DiscordPings\Services\DiscordUserResolver;
use DiscordPings\Services\PingRequests\ButtonChecks;
use DiscordPings\Services\PingRequests\ErrorText;
use DiscordPings\Services\PluginHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * What the Diagnostics tabs show. A check is a label, a status (ok, warn or
 * info) and a message, and sits in a group that says why it is there. Info is
 * for anything that is somebody's choice, so a warning always means something
 * to fix. Nothing here writes.
 */
class Checks
{
    /** Every table the plugin has, and what it holds. */
    public const TABLES = [
        'discord_webhooks' => 'Webhooks',
        'discord_ping_histories' => 'Broadcast and request history',
        'discord_scheduled_pings' => 'Scheduled broadcasts',
        'discord_tactical_events' => 'Timers and ops from other plugins',
        'discord_settings' => 'Settings saved on the Settings page',
        'discord_roles' => 'Discord roles',
        'discord_channels' => 'Discord channels',
        'discord_staging_locations' => 'Staging locations',
        'discord_pap_types' => 'PAP types',
        'discord_webhook_roles' => 'SeAT roles stored for a webhook',
        'discord_pings_templates' => 'Templates',
        'discord_ping_request_buttons' => 'Ping request buttons',
        'discord_ping_request_presets' => 'Saved request forms',
        'discord_ping_request_answers' => 'Answers to requests',
    ];

    private const EVENT_BUS = '\ManagerCore\Services\EventBus';
    private const STRUCTURE_MANAGER = '\StructureManager\Services\TimerEventPublisher';
    private const MINING_MANAGER = '\MiningManager\Services\Events\MoonExtractionEventPublisher';

    /** @return array{stats: array, groups: array} */
    public function health(): array
    {
        $day = Carbon::now()->subDay();
        $broadcasts = $this->byStatus(fn () => PingHistory::broadcasts()->where('created_at', '>=', $day));
        $requests = $this->byStatus(fn () => PingHistory::memberRequests()->where('created_at', '>=', $day));

        return [
            'stats' => [
                $this->stat('Webhooks', fn () => DiscordWebhook::count(), fn () => DiscordWebhook::where('is_active', true)->count() . ' active, '
                    . DiscordWebhook::where('receives_structure_alerts', true)->count() . ' for structure timers, '
                    . DiscordWebhook::where('receives_mining_alerts', true)->count() . ' for mining, '
                    . DiscordWebhook::whereNotNull('corporation_id')->count() . ' limited to a corporation'),
                $this->stat('Broadcasts (24h)', fn () => $broadcasts->sum(), fn () => $broadcasts->get('sent', 0) . ' sent, '
                    . $broadcasts->get('failed', 0) . ' failed, ' . $broadcasts->get('rate_limited', 0) . ' over the rate limit'),
                $this->stat('Ping requests (24h)', fn () => $requests->sum(), fn () => $requests->get('sent', 0) . ' delivered, '
                    . $requests->get('failed', 0) . ' failed, ' . $requests->get('blocked', 0) . ' stopped by a cooldown, '
                    . $requests->get('rate_limited', 0) . ' over the rate limit'),
                $this->stat('Scheduled', fn () => ScheduledPing::where('is_active', true)->count(), fn () => ScheduledPing::due()->count() . ' due right now'),
                $this->stat('Timers and ops', fn () => TacticalEvent::active()->count(), fn () => TacticalEvent::active()->where('category_group', 'mining')->count() . ' mining, '
                    . TacticalEvent::where('last_seen_at', '>=', $day)->count() . ' updated in 24h, ' . TacticalEvent::count() . ' stored'),
                $this->stat('Discord roles', fn () => DiscordRole::count()),
                $this->stat('Discord channels', fn () => DiscordChannel::count()),
                $this->stat('Staging locations', fn () => StagingLocation::count()),
                $this->stat('PAP types', fn () => PapType::count()),
            ],
            'groups' => [
                $this->group('Other plugins', 'All of them are optional. One that is missing only switches off what needs it.', fn () => $this->otherPlugins()),
                $this->group('Alerts', 'The two switches on Settings > Structure Timers. Off means nobody gets that alert, whatever their webhook has ticked.', fn () => [
                    $this->masterSwitch('Structure timer reminders', 'structure_alerts_enabled'),
                    $this->masterSwitch('Mining extraction alerts', 'mining_alerts_enabled'),
                ]),
            ],
        ];
    }

    /** @return array{groups: array, warnings: int, passed: int} */
    public function masterTest(): array
    {
        $groups = [
            $this->group('Database', 'What the plugin stores, and that a webhook\'s address can\'t be read out of it.', fn () => $this->database()),
            $this->group('Sending', 'Whether what FCs scheduled really goes out.', fn () => $this->sending()),
            $this->group('Alerts and reports', 'Whether anything switched on has a webhook to go to.', fn () => $this->alertTargets()),
            $this->group('Manager Core', 'How structure timers and moon extractions get here.', fn () => $this->managerCore()),
            $this->group('Ping requests', 'A broken button only shows itself when somebody presses it, and on an emergency that is the worst moment to find out.', fn () => $this->pingRequests()),
        ];
        $statuses = collect($groups)->pluck('checks')->flatten(1)->countBy('status');

        return ['groups' => $groups, 'warnings' => $statuses->get('warn', 0), 'passed' => $statuses->get('ok', 0)];
    }

    /** @return array{groups: array} */
    public function system(): array
    {
        return ['groups' => [
            $this->group('Needed', 'The plugin can\'t work without these.', fn () => array_merge(
                [$this->check('PHP 8.1 or newer', version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'warn', 'Running ' . PHP_VERSION)],
                $this->classes([
                    'Seat\Services\AbstractSeatPlugin' => 'SeAT\'s base for plugins',
                    'Seat\Web\Models\Acl\Role' => 'SeAT\'s roles',
                    'Seat\Services\Seeding\AbstractScheduleSeeder' => 'SeAT\'s schedule seeder',
                    'GuzzleHttp\Client' => 'Sends everything to Discord',
                ], 'warn')
            )),
            $this->group('Optional', 'Classes from other plugins, looked for by the same name the feature itself uses. If one is installed and still missing here, that plugin is too old or didn\'t load.', fn () => $this->classes([
                self::EVENT_BUS => 'Manager Core: brings in structure timers and moon extractions',
                '\ManagerCore\Services\PluginBridge' => 'Manager Core: tells other plugins this one is here',
                '\ManagerCore\Topics' => 'Manager Core: publishes the pings.* events',
                self::STRUCTURE_MANAGER => 'Structure Manager: sends the structure timers',
                self::MINING_MANAGER => 'Mining Manager 2.0.1 or newer: sends the moon extractions',
            ], 'info')),
            $this->group('Version', 'What SeAT has loaded. After an update that isn\'t what you installed, restart the SeAT stack.', fn () => [
                $this->check('SeAT Broadcast', 'info', (string) config('discordpings.version', 'unknown')),
            ]),
        ]];
    }

    /** @return array{rows: array} */
    public function settings(): array
    {
        $file = fn (string $key, $default, string $note) => [
            'key' => $key, 'value' => $this->shown(config('discordpings.' . $key, $default)), 'default' => $this->shown($default), 'source' => 'Config file', 'note' => $note,
        ];
        $saved = fn (string $key, string $note) => [
            'key' => $key, 'value' => $this->shown(PluginSetting::getBool($key, true)), 'default' => 'on', 'source' => 'Settings page', 'note' => $note,
        ];

        return ['rows' => [
            $file('structure_events.enabled', true, 'Whether structure timers are taken in at all'),
            $file('structure_events.retention_days', 14, 'Days a finished timer or op is kept'),
            $file('structure_events.formup_offset_minutes', 30, 'Form-up lead time, unless Settings has its own'),
            $file('mining_events.enabled', true, 'Whether moon extractions are taken in at all'),
            $file('history_retention_days', 90, 'Days History is kept'),
            $file('rate_limit.enabled', true, 'The plugin\'s own limit per webhook'),
            $file('rate_limit.max_per_minute', 10, 'Broadcasts a minute to one webhook'),
            $file('rate_limit.max_per_hour', 100, 'Broadcasts an hour to one webhook'),
            $file('rate_limit.requests_per_minute', 10, 'Ping requests a minute to one webhook. Emergencies are never held up'),
            $file('rate_limit.requests_per_hour', 100, 'Ping requests an hour to one webhook. Emergencies are never held up'),
            $file('max_scheduled_per_user', 50, 'Scheduled broadcasts one person can have waiting'),
            $file('app_name', 'SeAT Broadcast', 'The name messages are posted under'),
            $saved('structure_alerts_enabled', 'Structure timer reminders (Settings > Structure Timers)'),
            $saved('mining_alerts_enabled', 'Mining extraction alerts (Settings > Structure Timers)'),
            ['key' => 'formup_offset_minutes', 'value' => PluginSetting::getValue('formup_offset_minutes', 'from the config file'), 'default' => 'from the config file', 'source' => 'Settings page', 'note' => 'Form-up lead time in minutes (Settings > Structure Timers)'],
            $saved('allow_everyone_mention', 'Whether a broadcast may ping @everyone (Settings > Send Form)'),
            $saved('allow_here_mention', 'Whether a broadcast may ping @here (Settings > Send Form)'),
        ]];
    }

    /** @return array{tables: array, groups: array} */
    public function dataIntegrity(): array
    {
        $tables = [];

        foreach (self::TABLES as $table => $holds) {
            $tables[] = ['table' => $table, 'holds' => $holds, 'rows' => $this->quietly(fn () => Schema::hasTable($table) ? DB::table($table)->count() : null)];
        }

        return ['tables' => $tables, 'groups' => [
            $this->group('Leftovers', 'Rows that should have been cleaned up, or that point at something that is gone.', fn () => $this->leftovers()),
            $this->group('Timers and ops', 'What the other plugins have sent here.', fn () => $this->timers()),
        ]];
    }

    private function otherPlugins(): array
    {
        $fitting = DiscordHelper::detectFittingDoctrineClass();
        $plugin = fn (string $name, bool $installed, string $with, string $without) => $this->check($name, $installed ? 'ok' : 'info', $installed ? $with : 'Not installed. ' . $without);

        return [
            $plugin('Manager Core', class_exists(self::EVENT_BUS), 'Installed', 'No FC Opportunities, structure timers or moon extractions.'),
            $plugin('Structure Manager', class_exists(self::STRUCTURE_MANAGER), 'Installed', 'No structure timers.'),
            $plugin('Mining Manager', class_exists(self::MINING_MANAGER), 'Installed, 2.0.1 or newer', 'No moon extractions. They need 2.0.1 or newer.'),
            $plugin('Fitting plugin', (bool) $fitting, 'Doctrines come from ' . $fitting, 'The doctrine box takes any text.'),
            $plugin('seat-connector', DiscordUserResolver::isAvailable(), 'A ping request names the Discord account of whoever sent it', 'A ping request gives the main character and corporation only.'),
        ];
    }

    private function masterSwitch(string $label, string $key): array
    {
        $on = PluginSetting::getBool($key, true);

        return $this->check($label, $on ? 'ok' : 'info', $on ? 'Switched on' : 'Switched off');
    }

    private function database(): array
    {
        $missing = array_filter(array_keys(self::TABLES), fn ($table) => ! Schema::hasTable($table));
        $checks = [$this->check(
            'Every table is there',
            $missing === [] ? 'ok' : 'warn',
            $missing === [] ? 'All ' . count(self::TABLES) . ' of them' : 'Missing: ' . implode(', ', $missing) . '. Restart the SeAT stack so the migrations run.'
        )];

        $saved = in_array('discord_webhooks', $missing, true) ? null : DB::table('discord_webhooks')->whereNotNull('webhook_url')->value('webhook_url');

        if ($saved !== null) {
            $encrypted = strlen($saved) > 100 && ! str_contains($saved, 'discord.com/api/webhooks/');
            $checks[] = $this->check(
                'Webhook addresses are encrypted',
                $encrypted ? 'ok' : 'warn',
                $encrypted ? 'The database holds no readable address' : 'An address is saved as plain text. Restart the SeAT stack so the migrations run, then look again.'
            );
        }

        return $checks;
    }

    private function sending(): array
    {
        $late = ScheduledPing::due()->where('scheduled_at', '<', Carbon::now()->subMinutes(5))->count();
        $offset = (int) PluginSetting::getValue('formup_offset_minutes', (int) config('discordpings.structure_events.formup_offset_minutes', 30));
        $offsetFits = $offset >= 5 && $offset <= 720;

        return [
            $this->check(
                'Scheduled broadcasts go out on time',
                $late === 0 ? 'ok' : 'warn',
                $late === 0 ? 'None is more than 5 minutes late' : $late . ' should have gone out more than 5 minutes ago. Check that SeAT\'s scheduler and queue workers are running.'
            ),
            $this->check(
                'Form-up lead time makes sense',
                $offsetFits ? 'ok' : 'warn',
                $offset . ' minutes' . ($offsetFits ? '' : '. It has to be between 5 and 720, so set it again on Settings > Structure Timers.')
            ),
        ];
    }

    private function alertTargets(): array
    {
        $checks = [];

        // Installed, switched on and going to nobody looks exactly like "no extractions" from the outside.
        foreach ([
            ['Structure timer reminders', self::STRUCTURE_MANAGER, 'structure_alerts_enabled', 'receives_structure_alerts', 'Receive structure timer alerts'],
            ['Mining extraction alerts', self::MINING_MANAGER, 'mining_alerts_enabled', 'receives_mining_alerts', 'Receive mining extraction alerts'],
        ] as [$label, $class, $switch, $column, $tick]) {
            if (! class_exists($class) || ! PluginSetting::getBool($switch, true)) {
                continue;
            }

            $count = DiscordWebhook::where($column, true)->where('is_active', true)->count();
            $checks[] = $this->check(
                $label . ' have a webhook',
                $count > 0 ? 'ok' : 'warn',
                $count > 0 ? $count . ' active webhook(s) take them' : 'Switched on, but no active webhook has "' . $tick . '" ticked, so they go to nobody. Tick it on one, or switch them off on Settings > Structure Timers.'
            );
        }

        $count = DiscordWebhook::where('receives_plugin_health', true)->where('is_active', true)->count();
        $sent = PluginSetting::getValue(PluginHealth::SENT_KEY);
        $when = is_numeric($sent) ? 'last sent ' . Carbon::createFromTimestamp((int) $sent)->toDateTimeString() . ' EVE time' : 'none sent yet';

        // Info, because the reports are opt-in.
        $checks[] = $this->check(
            'Plugin Health reports have a webhook',
            $count > 0 ? 'ok' : 'info',
            $count > 0 ? $count . ' active webhook(s) take them, ' . $when : 'No active webhook has "Receive Plugin Health reports" ticked, so nobody is told when a button or a webhook stops working'
        );

        return $checks;
    }

    private function managerCore(): array
    {
        if (! class_exists(self::EVENT_BUS)) {
            return [$this->check('Manager Core', 'info', 'Not installed, so there is nothing to check here')];
        }

        $row = fn (string $table, array $where) => Schema::hasTable($table) && DB::table($table)->where($where)->exists();
        $listens = fn (string $pattern) => $row('manager_core_event_subscriptions', ['subscriber_plugin' => 'seat-discord-pings', 'event_pattern' => $pattern]);
        $again = 'Restart the SeAT stack, which signs it up again.';

        $structures = $listens('structure_manager.timer.*');
        $registered = $row('manager_core_plugin_registry', ['plugin_name' => 'seat-discord-pings']);
        $checks = [
            $this->check('Listens for structure timers', $structures ? 'ok' : 'warn', $structures ? 'Signed up for structure_manager.timer.*' : 'Not signed up, so no structure timer arrives. ' . $again),
            $this->check('Known to Manager Core', $registered ? 'ok' : 'warn', $registered ? 'On its list of plugins' : 'Not on its list, so Manager Core shows SeAT Broadcast as offline. ' . $again),
        ];

        if (class_exists(self::MINING_MANAGER)) {
            $mining = $listens('mining.extraction_*');
            $checks[] = $this->check('Listens for moon extractions', $mining ? 'ok' : 'warn', $mining ? 'Signed up for mining.extraction_*' : 'Not signed up, so no moon extraction arrives. ' . $again);
        } else {
            $checks[] = $this->check('Listens for moon extractions', 'info', 'Mining Manager 2.0.1 or newer is not installed, so none are sent');
        }

        return $checks;
    }

    private function pingRequests(): array
    {
        $buttons = PingRequestButton::active()->with('webhook')->get();

        if ($buttons->isEmpty()) {
            return [$this->check('Buttons', 'info', 'None is switched on')];
        }

        $check = function (string $label, array $broken, string $fine, string $wrong) {
            return $this->check($label, $broken === [] ? 'ok' : 'warn', $broken === [] ? $fine : $wrong . ': ' . collect($broken)->pluck('name')->implode(', '));
        };

        return [
            $check(
                'Buttons can post',
                ButtonChecks::postingNowhere($buttons),
                $buttons->count() . ' switched on, each with an active webhook',
                'Pressing these posts nothing, because their webhook is gone or switched off'
            ),
            $check(
                'Emergency buttons ping a role',
                ButtonChecks::emergenciesPingingNobody($buttons),
                'Every emergency button does',
                'These post without pinging anybody'
            ),
            $check(
                'Limited to permissions that exist',
                ButtonChecks::limitedToLostPermissions($buttons, array_keys(PingRequestButton::audienceOptions())),
                'Every permission a button asks for is still there',
                'These ask for a permission SeAT Broadcast no longer has'
            ),
            $check(
                'Somebody can see them',
                ButtonChecks::seenByNobody($buttons, ButtonChecks::holdersOf(ButtonChecks::permissionsAskedFor($buttons))),
                'Every button has at least one person with Line Member and what the button asks for',
                'Nobody has Line Member together with what these ask for, so only admins see them'
            ),
        ];
    }

    private function leftovers(): array
    {
        $orphans = DB::table('discord_ping_histories')
            ->leftJoin('discord_webhooks', 'discord_ping_histories.webhook_id', '=', 'discord_webhooks.id')
            ->whereNull('discord_webhooks.id')
            ->count();

        $days = max(1, (int) config('discordpings.structure_events.retention_days', 14));
        $old = TacticalEvent::prunable(Carbon::now()->subDays($days))->count();
        $stuck = ScheduledPing::due()->where('scheduled_at', '<', Carbon::now()->subMinutes(15))->count();

        return [
            $this->check(
                'History without a webhook',
                $orphans === 0 ? 'ok' : 'warn',
                $orphans === 0 ? 'None' : $orphans . ' rows name a webhook that is gone. Deleting a webhook takes its history with it, so something removed one straight from the database.'
            ),
            $this->check(
                'Finished timers and extractions past their ' . $days . ' days',
                $old === 0 ? 'ok' : 'info',
                $old === 0 ? 'None' : $old . ' waiting for the next daily cleanup. If the number only grows, discordpings:cleanup-history isn\'t running.'
            ),
            $this->check(
                'Scheduled broadcasts left behind',
                $stuck === 0 ? 'ok' : 'warn',
                $stuck === 0 ? 'None' : $stuck . ' are more than 15 minutes late and still waiting. SeAT\'s scheduler or queue workers may be down.'
            ),
        ];
    }

    private function timers(): array
    {
        $categories = TacticalEvent::active()
            ->selectRaw('category_group, COUNT(*) as total')
            ->groupBy('category_group')
            ->pluck('total', 'category_group')
            ->map(fn ($total, $category) => ($category ?: 'no category') . ': ' . $total);

        // Somebody who switched permissions on in the plugin that sends these
        // should see it arrive here.
        $limited = [];
        TacticalEvent::active()->select(['id', 'source_plugin', 'payload'])->chunkById(500, function ($rows) use (&$limited) {
            foreach ($rows as $row) {
                if ($row->requiredPermissions() !== []) {
                    $plugin = $row->source_plugin ?: 'unknown';
                    $limited[$plugin] = ($limited[$plugin] ?? 0) + 1;
                }
            }
        });

        // Mining Manager says when an extraction is over, so a pile of old ones means that word isn't arriving.
        $stale = TacticalEvent::active()
            ->where('category_group', 'mining')
            ->whereNotNull('eve_time')
            ->where('eve_time', '<', Carbon::now()->subHours(3))
            ->count();

        return [
            $this->check('Active now', 'info', $categories->isEmpty() ? 'None' : $categories->implode(', ')),
            $this->check(
                'Limited by the plugin that sent them',
                'info',
                $limited === [] ? 'None' : collect($limited)->map(fn ($total, $plugin) => $plugin . ': ' . $total)->implode(', ') . '. On FC Opportunities only people with the permissions that plugin asks for see them.'
            ),
            $this->check(
                'Extractions that should be over',
                $stale === 0 ? 'ok' : 'warn',
                $stale === 0 ? 'None' : $stale . ' closed more than 3 hours ago and still show as active. Mining Manager\'s scan or Manager Core\'s event delivery may have stopped. The daily cleanup removes them once they are past their days.'
            ),
        ];
    }

    /** @param array<string, string> $classes what each is for, by class */
    private function classes(array $classes, string $whenMissing): array
    {
        return collect($classes)
            ->map(fn ($for, $class) => $this->check(ltrim($class, '\\'), class_exists($class) ? 'ok' : $whenMissing, $for . (class_exists($class) ? '' : '. Not found.')))
            ->values()
            ->all();
    }

    private function check(string $label, string $status, string $message): array
    {
        return compact('label', 'status', 'message');
    }

    /** Checks that throw say so in their own box, because something being broken is when this page is needed most. */
    private function group(string $title, string $description, callable $checks): array
    {
        try {
            $checks = $checks();
        } catch (\Throwable $e) {
            $error = ErrorText::safe($e->getMessage());
            Log::error('[DiscordPings] Diagnostics could not run "' . $title . '": ' . $error);
            $checks = [$this->check('These checks could not run', 'warn', $error)];
        }

        return compact('title', 'description', 'checks');
    }

    private function stat(string $label, callable $value, ?callable $detail = null): array
    {
        return ['label' => $label, 'value' => $this->quietly($value) ?? '?', 'detail' => $detail ? $this->quietly($detail) : null];
    }

    /** How many of each status, read once for the count and the line under it. */
    private function byStatus(callable $rows)
    {
        return $this->quietly(fn () => $rows()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')) ?? collect();
    }

    /** Null when it can't be read. The Master Test says why. */
    private function quietly(callable $read)
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function shown($value): string
    {
        return is_bool($value) ? ($value ? 'on' : 'off') : (string) $value;
    }
}
