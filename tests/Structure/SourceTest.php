<?php

namespace DiscordPings\Tests\Structure;

use DiscordPings\Services\Diagnostic\Checks;
use PHPUnit\Framework\TestCase;

/**
 * Things a mistake in the source would break on a live install that nothing
 * else catches before then, read from the files themselves.
 */
class SourceTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';
    private const SRC = self::ROOT . 'src/';
    private const HELP_VIEW = 'src/resources/views/help/index.blade.php';

    /** Everything before this has shipped and can't be renamed, so the naming rules start here. */
    private const FIRST_RULED_MIGRATION = 20;

    /** From the first release, never used, and dropped again by migration 000013. */
    private const GONE_TABLES = ['discord_pings_webhooks', 'discord_pings_histories', 'discord_pings_scheduled', 'discord_pings_webhook_roles'];

    /** @return string[] paths of the files under src/ with this ending */
    private static function files(string $ending, string $under = ''): array
    {
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC . $under, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getPathname(), $ending)) {
                $found[] = $file->getPathname();
            }
        }
        sort($found);

        return $found;
    }

    /**
     * Blade reads a directive with \B@\w+, so counting @if and @endif proves
     * nothing: {{ $h }}h@endif is not a directive, and leaves its @if open.
     */
    public function test_every_blade_directive_is_closed_the_way_blade_reads_it(): void
    {
        $opens = [
            'if' => 'endif', 'unless' => 'endunless', 'isset' => 'endisset', 'foreach' => 'endforeach',
            'forelse' => 'endforelse', 'for' => 'endfor', 'while' => 'endwhile', 'push' => 'endpush',
        ];
        $closes = array_flip($opens) + ['endsection' => 'section', 'stop' => 'section', 'endphp' => 'php'];

        foreach (self::files('.blade.php') as $path) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($path));
            $source = preg_replace('/\B@php\b(?!\s*\().*?\B@endphp\b/s', '', $source);
            // A section with its content in the call has nothing to close.
            $source = preg_replace("/\B@section\(\s*'[^']*'\s*,.*\)\s*$/m", '', $source);

            preg_match_all('/\B@(\w+)/', $source, $matches);
            $stack = [];
            foreach ($matches[1] as $directive) {
                if ($directive === 'section') {
                    $stack[] = 'section';
                } elseif (isset($opens[$directive])) {
                    $stack[] = $directive;
                } elseif (isset($closes[$directive])) {
                    $this->assertSame($closes[$directive], array_pop($stack), basename($path) . ": @$directive closes the wrong block");
                }
            }

            $this->assertSame([], $stack, basename($path) . ': left open');
        }
    }

    /** A script that isn't there fails without a word: the page still loads, just with a 404 and half its look gone. */
    public function test_every_asset_a_view_links_ships_with_the_plugin(): void
    {
        $linked = [];
        foreach (self::files('.blade.php', 'resources/views') as $path) {
            preg_match_all("/asset\('vendor\/discordpings\/([^']+)'\)/", file_get_contents($path), $matches);
            foreach ($matches[1] as $asset) {
                $linked[$asset] = basename($path);
            }
        }

        $this->assertNotEmpty($linked, 'No links found, so this pattern no longer matches how views link assets');

        foreach ($linked as $asset => $view) {
            $this->assertFileExists(self::SRC . 'resources/assets/' . $asset, "$view links it");
        }
    }

    /** The menu and the permission list name their keys in config, not through trans(), and a miss shows as raw text. */
    public function test_every_language_key_named_in_the_source_exists(): void
    {
        $lang = [];
        foreach (self::files('.php', 'resources/lang/en') as $path) {
            $lang[basename($path, '.php')] = require $path;
        }

        foreach (self::files('.php') as $path) {
            preg_match_all("/(?:\b(?:trans|__)\(\s*|'(?:label|description)'\s*=>\s*)'discordpings::([a-z_]+)\.([a-zA-Z0-9_.]+)'\s*[,)]/", file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $file, $key]) {
                $value = $lang[$file] ?? null;
                foreach (explode('.', $key) as $part) {
                    $value = is_array($value) ? ($value[$part] ?? null) : null;
                }
                $this->assertNotNull($value, basename($path) . " names $file.$key, which is not there");
            }
        }
    }

    /** @return string[] the migrations the naming rules apply to, in number order */
    private static function ruledMigrations(): array
    {
        $found = array_filter(
            self::files('.php', 'database/migrations'),
            fn ($path) => (int) substr(basename($path), 11, 6) >= self::FIRST_RULED_MIGRATION
        );
        usort($found, fn ($a, $b) => substr(basename($a), 11, 6) <=> substr(basename($b), 11, 6));

        return $found;
    }

    public function test_new_migrations_are_named_classes_matching_their_file(): void
    {
        foreach (self::ruledMigrations() as $path) {
            $source = file_get_contents($path);
            $suffix = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($path, '.php'));
            $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $suffix)));

            $this->assertStringNotContainsString('return new class', $source, basename($path));
            $this->assertMatchesRegularExpression('/\bclass ' . $class . ' extends Migration\b/', $source, basename($path));
            $this->assertStringContainsString('discord_ping', $suffix, basename($path) . ' has to name the plugin: migrations share one namespace');
        }
    }

    public function test_new_migration_numbers_run_in_order_with_none_repeated(): void
    {
        $numbers = array_map(fn ($path) => (int) substr(basename($path), 11, 6), self::ruledMigrations());

        $this->assertSame(range(self::FIRST_RULED_MIGRATION, self::FIRST_RULED_MIGRATION + count($numbers) - 1), $numbers);
    }

    public function test_index_names_fit_in_what_mysql_allows(): void
    {
        foreach (self::ruledMigrations() as $path) {
            preg_match_all("/'(dp_[a-z0-9_]+)'/", file_get_contents($path), $matches);
            foreach ($matches[1] as $name) {
                $this->assertLessThanOrEqual(64, strlen($name), $name);
            }
        }
    }

    /** SeAT's tables are read, never written. Our data lives in our own tables. */
    public function test_nothing_writes_a_table_that_is_not_the_plugins(): void
    {
        $this->expectNotToPerformAssertions();

        foreach (self::files('.php') as $path) {
            preg_match_all("/DB::table\('([a-zA-Z_]+)(?: as \w+)?'\)((?:(?!DB::table|;).)*?)->(insert|insertOrIgnore|insertUsing|insertGetId|update|updateOrInsert|upsert|delete|truncate|increment|decrement)\(/s", file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $table]) {
                if (!str_starts_with($table, 'discord_')) {
                    $this->fail(basename($path) . " writes $table");
                }
            }
        }
    }

    /** A column or an index on SeAT's own tables is SeAT's to add, not ours. */
    public function test_nothing_changes_a_table_that_is_not_the_plugins(): void
    {
        foreach (self::files('.php', 'database/migrations') as $path) {
            $source = file_get_contents($path);

            preg_match_all("/Schema::(?:create|table|drop|dropIfExists|rename)\(\s*'([a-zA-Z_]+)'/", $source, $named);
            preg_match_all('/\b(?:ALTER TABLE|CREATE (?:UNIQUE )?INDEX \S+ ON|DROP TABLE(?: IF EXISTS)?)\s+`?([a-zA-Z_]+)/i', $source, $statements);

            foreach (array_merge($named[1], $statements[1]) as $table) {
                $this->assertStringStartsWith('discord_', $table, basename($path));
            }
        }

        foreach (self::files('.php') as $path) {
            if (!str_contains(str_replace('\\', '/', $path), 'database/migrations')) {
                $this->assertDoesNotMatchRegularExpression('/Schema::(create|table|drop|dropIfExists|rename)\(/', file_get_contents($path), basename($path) . ' changes a schema outside a migration');
            }
        }
    }

    public function test_every_command_is_registered(): void
    {
        $provider = file_get_contents(self::SRC . 'DiscordPingsServiceProvider.php');

        foreach (glob(self::SRC . 'Console/Commands/*.php') as $path) {
            $this->assertStringContainsString(basename($path, '.php') . '::class', $provider, basename($path));
        }
    }

    /** A command that narrows one of these is a fatal when the class loads, and php -l can't see that. */
    public function test_no_command_narrows_a_method_symfony_declares_public(): void
    {
        $this->expectNotToPerformAssertions();

        $taken = [
            'run', 'execute', 'initialize', 'interact', 'configure', 'handle',
            'getName', 'setName', 'getHelp', 'setHelp', 'getDescription', 'setDescription',
            'isEnabled', 'getDefinition', 'setDefinition', 'getApplication', 'setApplication',
            'addOption', 'addArgument', 'getSynopsis', 'mergeApplicationDefinition',
            'ask', 'confirm', 'choice', 'secret', 'call', 'callSilent',
            'option', 'options', 'argument', 'arguments', 'line', 'info', 'warn', 'error', 'comment', 'table',
        ];

        foreach (glob(self::SRC . 'Console/Commands/*.php') as $path) {
            preg_match_all('/^\s*(private|protected)\s+(?:static\s+)?function\s+(\w+)\s*\(/m', file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $visibility, $method]) {
                if (in_array($method, $taken, true)) {
                    $this->fail(basename($path) . ": $visibility function $method() narrows a method Symfony declares public");
                }
            }
        }
    }

    public function test_the_docs_cover_every_command_and_name_none_that_is_gone(): void
    {
        $known = [];
        foreach (glob(self::SRC . 'Console/Commands/*.php') as $path) {
            $this->assertSame(1, preg_match("/signature = 'discordpings:([a-z-]+)/", file_get_contents($path), $signature), basename($path));
            $known[] = $signature[1];
        }

        foreach (['README.md', self::HELP_VIEW] as $file) {
            $docs = file_get_contents(self::ROOT . $file);

            foreach ($known as $command) {
                $this->assertStringContainsString("discordpings:$command", $docs, "$file leaves out $command");
            }

            preg_match_all('/discordpings:([a-z-]+)/', $docs, $named);
            foreach (array_unique($named[1]) as $command) {
                $this->assertContains($command, $known, "$file names $command, which is not a command");
            }
        }
    }

    /** A package name with a branch in it stops working the day the branch goes, and people copy what the docs say. */
    public function test_the_docs_name_the_package_and_no_branch(): void
    {
        foreach (['README.md', 'CHANGELOG.md', self::HELP_VIEW] as $file) {
            $this->assertDoesNotMatchRegularExpression('/seat-discord-pings:dev|dev-dev-|dev-2\.0/', file_get_contents(self::ROOT . $file), $file);
        }
    }

    /** The stylesheet opens an answer by a class on the item around it, so a click has to mark the item and not the answer. */
    public function test_a_click_on_a_help_question_marks_what_the_stylesheet_opens(): void
    {
        $this->assertStringContainsString('.faq-item.open .faq-answer {', file_get_contents(self::SRC . 'resources/assets/css/discord-pings.css'));
        $this->assertStringContainsString("$(this).closest('.faq-item').toggleClass('open')", file_get_contents(self::ROOT . self::HELP_VIEW));
    }

    /** An address made by hand can send a list, and casting one to text is a 500. */
    public function test_no_query_value_is_cast_to_text_directly(): void
    {
        foreach (self::files('.php') as $path) {
            $this->assertStringNotContainsString('(string) $request->query(', file_get_contents($path), basename($path));
        }
    }

    /** sendPing publishes pings.broadcast.sent, and HR Manager gives the FC badge off those. */
    public function test_the_request_sender_never_goes_through_send_ping(): void
    {
        $source = file_get_contents(self::SRC . 'Services/PingRequests/PingRequestSender.php');

        $this->assertStringNotContainsString('->sendPing(', $source);
        $this->assertStringNotContainsString('SendPingJob', $source);
        $this->assertStringNotContainsString('BroadcastEventPublisher', $source);
    }

    public function test_every_member_route_needs_line_member(): void
    {
        $routes = file_get_contents(self::SRC . 'Http/routes.php');

        $total = preg_match_all("/'PingRequestController@\w+'/", $routes);
        $gated = preg_match_all("/'PingRequestController@\w+'\)\s*->name\('[a-z.-]+'\)\s*->middleware\('can:discordpings\.line_member'\)/", $routes);

        $this->assertGreaterThan(0, $total);
        $this->assertSame($total, $gated);
    }

    /** Deleting every button at once is one request, so the button settings can't have a single route left open. */
    public function test_every_button_setting_needs_manage_webhooks(): void
    {
        $routes = file_get_contents(self::SRC . 'Http/routes.php');

        $total = preg_match_all("/'PingRequestButtonController@\w+'/", $routes);
        $gated = preg_match_all("/'PingRequestButtonController@\w+'\)\s*->name\('[a-z.-]+'\)\s*->middleware\('can:discordpings\.manage_webhooks'\)/", $routes);

        $this->assertGreaterThan(0, $total);
        $this->assertSame($total, $gated);
    }

    /** Resend posts as an FC broadcast, which is the one thing a member's request must never become. */
    public function test_a_ping_request_can_never_be_resent(): void
    {
        foreach (['history/index.blade.php', 'history/show.blade.php'] as $view) {
            $source = file_get_contents(self::SRC . 'resources/views/' . $view);
            $this->assertSame(
                preg_match_all("/route\('discordpings\.history\.resend'/", $source),
                preg_match_all("/isMemberRequest\(\)\)\s*<form method=\"POST\" action=\"\{\{ route\('discordpings\.history\.resend'/", $source),
                $view . ' offers Resend without checking for a ping request'
            );
        }

        $controller = file_get_contents(self::SRC . 'Http/Controllers/HistoryController.php');
        $resend = substr($controller, strpos($controller, 'function resend'));
        $this->assertMatchesRegularExpression(
            '/if \(\$history->isMemberRequest\(\)\) \{\s*return redirect\(\)->back\(\)->with\(\'error\'.*SendPingJob::dispatch/s',
            $resend,
            'HistoryController::resend has to refuse a ping request before it queues anything'
        );
    }

    /** A browser sends nothing for an unticked box, so a switch read any other way can be switched on and never off. */
    public function test_every_switch_on_the_webhook_form_can_be_switched_off(): void
    {
        preg_match_all('/type="checkbox"[^>]*?name="(\w+)"/s', file_get_contents(self::SRC . 'resources/views/config/partials/webhook-modal.blade.php'), $boxes);
        $controller = file_get_contents(self::SRC . 'Http/Controllers/WebhookController.php');
        [$store, $update] = [substr($controller, strpos($controller, 'function store'), strpos($controller, 'function update') - strpos($controller, 'function store')), substr($controller, strpos($controller, 'function update'))];

        $this->assertContains('is_active', $boxes[1]);
        foreach ($boxes[1] as $box) {
            $this->assertStringContainsString("'$box' => \$request->boolean('$box')", $update, "Unticking $box does not switch it off");
            $this->assertStringContainsString("'$box' => \$request->boolean('$box')", $store, "Adding a webhook without $box switches it on");
        }
    }

    /** A name with no route is a 500 on whichever page prints it. */
    public function test_every_route_named_in_the_source_exists(): void
    {
        preg_match_all("/->name\('([\w.-]+)'\)/", file_get_contents(self::SRC . 'Http/routes.php'), $named);
        $used = [];
        foreach (self::files('.php') as $file) {
            preg_match_all("/\broute\('(discordpings\.[\w.-]+)'/", file_get_contents($file), $calls);
            foreach ($calls[1] as $name) {
                $used[$name] = basename($file);
            }
        }

        $this->assertGreaterThan(40, count($used));
        $this->assertSame([], array_diff_key($used, array_flip($named[1])));
    }

    /** @return string[] the sections in Settings' menu */
    private static function settingsSections(): array
    {
        preg_match('/\$settingsGroups = \[(.*?)\n    \];/s', file_get_contents(self::SRC . 'resources/views/config/index.blade.php'), $menu);
        preg_match_all("/^            \['([a-z-]+)',/m", $menu[1], $ids);

        return $ids[1];
    }

    /** The browser never sends the section, so a save that goes "back" or names a wrong one opens Webhooks instead. */
    public function test_every_settings_save_comes_back_to_a_section_that_exists(): void
    {
        $sections = self::settingsSections();
        $this->assertCount(9, $sections);
        foreach ($sections as $section) {
            $this->assertFileExists(self::SRC . "resources/views/config/sections/$section.blade.php");
        }

        foreach (['DiscordConfigController', 'PingRequestButtonController', 'WebhookController'] as $name) {
            $controller = file_get_contents(self::SRC . "Http/Controllers/$name.php");
            preg_match_all("/(?:toSettings|validateForSettings|settingsAddress)\('([a-z-]+)'/", $controller, $named);

            $this->assertNotEmpty($named[1], $name);
            $this->assertSame([], array_values(array_diff($named[1], $sections)), "$name names a section Settings does not have");
            $this->assertStringNotContainsString('redirect()->back()', $controller, $name);
        }

        foreach (self::files('.blade.php') as $file) {
            preg_match_all("/route\('discordpings\.config'\) \}\}#([\w-]+)/", file_get_contents($file), $links);
            $this->assertSame([], array_values(array_diff($links[1], $sections)), basename($file) . ' links to a section Settings does not have');
        }
    }

    /** No form shows a webhook's SeAT roles, so a save that doesn't send them must not clear them. */
    public function test_saving_a_webhook_leaves_its_roles_alone(): void
    {
        $controller = file_get_contents(self::SRC . 'Http/Controllers/WebhookController.php');
        $update = substr($controller, strpos($controller, 'function update'));

        $this->assertMatchesRegularExpression("/if \(\\\$request->has\('role_ids'\)\) \{\s*\\\$webhook->roles\(\)->sync\(/", $update);
        $this->assertSame(1, substr_count($update, '->sync('));
    }

    /** The menu and the page have to agree, or a link leads to a refusal or a page has no link. */
    public function test_the_wider_permission_opens_its_page_and_its_menu_entry_alone(): void
    {
        $routes = str_replace("\r\n", "\n", file_get_contents(self::SRC . 'Http/routes.php'));
        $menu = file_get_contents(self::SRC . 'Config/Menu/package.sidebar.php');

        foreach ([['history', 'view_history', 'view_all_history', 2], ['templates', 'manage_templates', 'manage_global_templates', 7]] as [$page, $own, $all, $count]) {
            $this->assertSame($count, substr_count($routes, "CanAny::class . ':discordpings.$own,discordpings.$all'"), $page);
            $this->assertStringNotContainsString("'can:discordpings.$own'", $routes, $page);
            $this->assertMatchesRegularExpression("/'route' => 'discordpings\.$page',\s*'permission' => \['discordpings\.$own', 'discordpings\.$all'\]/", $menu, $page);
        }
    }

    /** A saved choice missing from its list is sent back empty, so saving anything else on the form would drop it. */
    public function test_settings_lists_keep_a_saved_choice_that_was_switched_off(): void
    {
        foreach (['send-form', 'ping-requests'] as $section) {
            $view = file_get_contents(self::SRC . "resources/views/config/sections/$section.blade.php");
            preg_match_all('/<select[^>]*name="(?:answer_defaults\[)?(\w+)\]?".*?<\/select>/s', $view, $lists, PREG_SET_ORDER);
            $checked = 0;
            foreach ($lists as [$list, $field]) {
                if (in_array($field, ['webhook_id', 'role_mention', 'channel_link', 'pap_type'], true)) {
                    $this->assertStringNotContainsString("where('is_active'", $list, "$section: $field");
                    $checked += substr_count($list, "\$offered(");
                }
            }
            $this->assertSame(4, $checked, $section);
        }
    }

    /** Without its own corporation on the list, a webhook's form shows "Any corporation" and saving takes the limit off. */
    public function test_a_webhooks_form_always_lists_the_corporation_it_is_limited_to(): void
    {
        $controller = file_get_contents(self::SRC . 'Http/Controllers/DiscordConfigController.php');
        $list = substr($controller, strpos($controller, 'function requestCorporations('), 1600);

        $this->assertStringContainsString('$webhookCorporations = $this->requestCorporations($webhooks,', $controller);
        $this->assertStringContainsString('$names[$corporationId] = $names[$corporationId] ?? \'Corporation \' . $corporationId;', $list);
    }

    /** It shows every corporation's timers and who asked for help, so no permission of this plugin may open it or lead there. */
    public function test_only_server_admins_reach_diagnostics_or_a_link_to_it(): void
    {
        $routes = str_replace("\r\n", "\n", file_get_contents(self::SRC . 'Http/routes.php'));
        $this->assertSame(1, substr_count($routes, 'DiagnosticController@'));
        $this->assertMatchesRegularExpression("/'DiagnosticController@index'\)\s*->name\('discordpings\.diagnostic'\)\s*->middleware\('can:global\.superuser'\);/", $routes);

        $links = 0;
        foreach (self::files('.blade.php') as $path) {
            if (str_contains(str_replace('\\', '/', $path), '/views/diagnostic/')) {
                continue;
            }
            $view = file_get_contents($path);
            $links += substr_count($view, "route('discordpings.diagnostic'");
            $outside = preg_replace('/\B@if \(\$isServerAdmin\).*?\B@endif\b/s', '', $view);
            foreach (["route('discordpings.diagnostic'", 'admin-diagnostics', 'discordpings::diagnostic.'] as $trace) {
                $this->assertStringNotContainsString($trace, $outside, basename($path) . ' shows it to everybody');
            }
        }
        $this->assertSame(3, $links, 'Settings, and the Quick Links and Diagnostics section in Help');

        $menu = str_replace("\r\n", "\n", file_get_contents(self::SRC . 'Config/Menu/package.sidebar.php'));
        $this->assertSame(1, substr_count($menu, "'discordpings.diagnostic'"));
        $this->assertMatchesRegularExpression("/'route' => 'discordpings\.diagnostic',\s*'permission' => 'global\.superuser',\s*\],\s*\[\s*'name'\s*=> 'Settings',/", $menu);
    }

    /** A tab nobody can read the point of doesn't get used, and Help prints the same words. */
    public function test_every_diagnostics_tab_says_what_it_is_for(): void
    {
        $words = require self::SRC . 'resources/lang/en/diagnostic.php';
        $controller = file_get_contents(self::SRC . 'Http/Controllers/DiagnosticController.php');
        preg_match('/const TABS = \[(.*?)\];/s', $controller, $list);
        preg_match_all("/'(\w+)' => 'fa-/", $list[1], $tabs);
        $this->assertCount(6, $tabs[1]);

        foreach ($tabs[1] as $tab) {
            $this->assertNotEmpty($words[$tab] ?? null, $tab);
            $this->assertNotEmpty($words[$tab . '_what'] ?? null, $tab);
            $this->assertNotEmpty($words[$tab . '_when'] ?? null, $tab);
            $this->assertStringContainsString("'$tab' => ", explode('match ($tab)', $controller)[1], "$tab shows nothing");
        }

        $this->assertStringContainsString('class="diag-tab-intro"', file_get_contents(self::SRC . 'resources/views/diagnostic/index.blade.php'));
    }

    /** The page and Help know three statuses. Any other has no colour and is left out of Master Test's count. */
    public function test_diagnostics_uses_no_other_status(): void
    {
        foreach (['Checks', 'Trace'] as $class) {
            preg_match_all("/\\\$this->(?:check|step)\((?:'[^']*'|[^,()]+), (?:[^,?]+\? )?'(\w+)'(?: : '(\w+)')?/", file_get_contents(self::SRC . "Services/Diagnostic/$class.php"), $used);
            $statuses = array_filter(array_unique(array_merge($used[1], $used[2])));

            $this->assertNotEmpty($statuses, $class);
            $this->assertSame([], array_values(array_diff($statuses, ['ok', 'warn', 'info'])), $class);
        }
    }

    /** A table Diagnostics leaves out can be missing on an install and still pass its checks. */
    public function test_diagnostics_checks_every_table_the_plugin_has(): void
    {
        $created = [];
        foreach (self::files('.php', 'database/migrations') as $file) {
            $up = explode('function down', file_get_contents($file))[0];
            preg_match_all("/Schema::create\('(\w+)'/", $up, $tables);
            $created = array_merge($created, $tables[1]);
        }

        $this->assertSame([], array_values(array_diff($created, self::GONE_TABLES, array_keys(Checks::TABLES))), 'Diagnostics leaves a table out');

        // Both tabs that look at the tables have to read that one list.
        $checks = file_get_contents(self::SRC . 'Services/Diagnostic/Checks.php');
        $this->assertStringContainsString('array_filter(array_keys(self::TABLES), fn ($table) => ! Schema::hasTable($table))', $checks);
        $this->assertStringContainsString('foreach (self::TABLES as $table => $holds)', $checks);
    }

    /** The Calendar and an FC's recent list are about broadcasts. A member shouting for help would only be noise there. */
    public function test_ping_requests_stay_off_the_calendar_and_the_recent_list(): void
    {
        $queries = [
            'ScheduledController.php' => "PingHistory::with(['webhook', 'user'])",
            'PingController.php' => "PingHistory::where('user_id', auth()->id())",
        ];

        foreach ($queries as $file => $start) {
            $source = file_get_contents(self::SRC . 'Http/Controllers/' . $file);
            $this->assertStringContainsString($start, $source, $file . ' no longer reads history this way');
            $this->assertStringContainsString('->broadcasts()', substr($source, strpos($source, $start), 120), $file . ' lets ping requests in');
        }
    }

    /** Form-up and the link in Discord carry the request's id or ref, so neither may open one the FC couldn't see on the board. */
    public function test_form_up_opens_a_request_only_through_the_board(): void
    {
        $controller = file_get_contents(self::SRC . 'Http/Controllers/PingController.php');

        $this->assertStringContainsString("RequestBoard::find(\$user, \$request->input('ping_request_id'))", $controller);
        $this->assertStringContainsString("RequestBoard::findByRef(\$user, \$request->input('request'))", $controller);
        $this->assertSame(1, substr_count($controller, "input('ping_request_id')"), 'PingController reads the request id somewhere the board does not check');
        $this->assertSame(1, substr_count($controller, "input('request')"), 'PingController reads the ref somewhere the board does not check');

        // The board, Form-up and the link all leave out what never reached Discord.
        $board = file_get_contents(self::SRC . 'Services/PingRequests/RequestBoard.php');
        $this->assertSame(1, substr_count($board, "->where('status', 'sent')"));
        $this->assertSame(3, substr_count($board, 'self::open()'), 'Something in RequestBoard reads requests without the board\'s rule');
    }

    /** The hidden field that says what a broadcast answers is the browser's word, so it's checked against the board on every save. */
    public function test_a_broadcast_answers_a_request_only_through_the_board(): void
    {
        $send = file_get_contents(self::SRC . 'Http/Controllers/PingController.php');
        $this->assertStringContainsString("unset(\$validated['answers_request']);", $send);
        $this->assertStringContainsString("RequestBoard::find(auth()->user(), \$request->input('answers_request'))", $send);
        $this->assertSame(2, substr_count($send, 'withAnsweredRequest($request, '), 'A send path keeps answers_request without the board checking it');

        $scheduled = file_get_contents(self::SRC . 'Http/Controllers/ScheduledController.php');
        $this->assertStringContainsString("RequestBoard::find(auth()->user(), \$validated['answers_request'])", $scheduled);
        $this->assertSame(1, substr_count($scheduled, "\$fields['answers_request'] = (int) \$validated['answers_request'];"));
    }

    /** Send, Schedule and Templates share one set of boxes, so a field added to one can't go missing from the others. */
    public function test_every_broadcast_form_uses_the_shared_boxes(): void
    {
        foreach (['send', 'scheduled/create', 'scheduled/edit', 'templates/create', 'templates/edit'] as $page) {
            $view = file_get_contents(self::SRC . 'resources/views/' . $page . '.blade.php');

            foreach (['broadcast-main', 'broadcast-optional', 'broadcast-scripts'] as $partial) {
                $this->assertStringContainsString("@include('discordpings::partials." . $partial . "'", $view, $page . ' is missing ' . $partial);
            }

            $this->assertStringNotContainsString('<textarea', $view, $page . ' has a message box of its own');
        }
    }

    /** FC Opportunities is read through Manager Core, so the menu shows it whenever MC is there and never when it isn't. */
    public function test_fc_opportunities_shows_only_with_manager_core(): void
    {
        $menu = file_get_contents(self::SRC . 'Config/Menu/package.sidebar.php');

        $this->assertStringContainsString("class_exists('\\ManagerCore\\Services\\EventBus')", $menu);
        $this->assertStringNotContainsString('StructureManager', $menu);
        $this->assertStringNotContainsString('MiningManager', $menu);
    }

    /**
     * Lines of each validate() call inside a try whose first catch isn't
     * ValidationException. A catch-all there turns a refused field into
     * "please check logs", and the form never hears what was wrong.
     *
     * @return int[]
     */
    private static function validationsSwallowed(string $source): array
    {
        $tokens = array_values(array_filter(token_get_all($source), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $names = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
        $blocks = [];
        $opens = null;
        $tries = 0;
        $inside = [];
        $firstCatch = [];

        foreach ($tokens as $i => $token) {
            $kind = is_array($token) ? $token[0] : $token;

            if ($kind === T_TRY || $kind === T_FUNCTION) {
                $opens = $kind;
            } elseif ($kind === '{' || $kind === T_CURLY_OPEN || $kind === T_DOLLAR_OPEN_CURLY_BRACES) {
                $blocks[] = $kind === '{' && $opens !== null ? [$opens, $opens === T_TRY ? ++$tries : 0] : [null, 0];
                $opens = null;
            } elseif ($kind === '}') {
                [$opener, $try] = array_pop($blocks);
                $next = $tokens[$i + 1] ?? null;
                if ($opener === T_TRY && is_array($next) && $next[0] === T_CATCH && is_array($tokens[$i + 3] ?? null) && in_array($tokens[$i + 3][0], $names, true)) {
                    $firstCatch[$try] = ltrim($tokens[$i + 3][1], '\\');
                }
            } elseif (($kind === T_OBJECT_OPERATOR || $kind === T_NULLSAFE_OBJECT_OPERATOR) && is_array($tokens[$i + 1] ?? null) && $tokens[$i + 1][1] === 'validate' && ($tokens[$i + 2] ?? null) === '(') {
                for ($b = count($blocks) - 1; $b >= 0 && $blocks[$b][0] !== T_FUNCTION; $b--) {
                    if ($blocks[$b][0] === T_TRY) {
                        $inside[] = [$token[2], $blocks[$b][1]];
                        break;
                    }
                }
            }
        }

        $swallowed = [];
        foreach ($inside as [$line, $try]) {
            if (! in_array($firstCatch[$try] ?? '', ['ValidationException', 'Illuminate\Validation\ValidationException'], true)) {
                $swallowed[] = $line;
            }
        }

        return $swallowed;
    }

    public function test_the_validation_check_finds_what_it_should(): void
    {
        $method = fn (string $body) => self::validationsSwallowed("<?php class C { public function f(\$request) {\n" . $body . "\n} }");

        $this->assertSame([3], $method("try {\n\$request->validate([]);\n} catch (\\Exception \$e) {}"));
        $this->assertSame([3], $method("try {\n\$v = \$request->validate([]);\nif (\$v) { \$x = \"{\$v['a']}\"; }\n} catch (\\Throwable \$e) {} catch (ValidationException \$e) {}"));
        $this->assertSame([], $method("try {\n\$request->validate([]);\n} catch (ValidationException \$e) {\nthrow \$e;\n} catch (\\Exception \$e) {}"));
        $this->assertSame([], $method("try { \$a = 1; } catch (\\Exception \$e) {}\n\$request->validate([]);"));
        $this->assertSame([], $method("try {\n\$f = function (\$r) { return \$r->validate([]); };\n} catch (\\Exception \$e) {}"));
    }

    /** Laravel sends a refused field back to the form with what was typed; a catch-all in the way hides why. */
    public function test_a_refused_field_reaches_the_form(): void
    {
        $checked = 0;
        foreach (self::files('.php', 'Http/Controllers') as $path) {
            $source = file_get_contents($path);
            $checked += substr_count($source, '->validate(');
            $this->assertSame([], self::validationsSwallowed($source), basename($path) . ' swallows validation on these lines');
        }

        $this->assertGreaterThan(10, $checked);
    }

    /** What sits between the bracket at $open and the one closing it, skipping brackets inside strings. */
    private static function bracketed(string $source, int $open): string
    {
        $depth = 0;
        $quote = null;
        for ($i = $open, $length = strlen($source); $i < $length; $i++) {
            $character = $source[$i];
            if ($quote !== null) {
                if ($character === '\\') {
                    $i++;
                } elseif ($character === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($character === '"' || $character === "'") {
                $quote = $character;
            } elseif ($character === '(') {
                $depth++;
            } elseif ($character === ')' && --$depth === 0) {
                return substr($source, $open + 1, $i - $open - 1);
            }
        }

        return substr($source, $open + 1);
    }

    /**
     * The calendar's event window is filled from what people typed: the fields,
     * the message, the webhook's name. Handed to .html(), or glued onto markup,
     * any of them runs for whoever opens the event. A value that only picks
     * between fixed strings is fine.
     *
     * @return string[] each place an event value is read as HTML
     */
    private static function eventValuesReadAsHtml(string $script): array
    {
        $found = [];
        $offset = 0;
        while (($at = strpos($script, '.html(', $offset)) !== false) {
            $argument = self::bracketed($script, $at + strlen('.html'));
            if (preg_match('/props\.\w+(?!\w|\s*\?)/', $argument)) {
                $found[] = '.html(' . $argument . ')';
            }
            $offset = $at + 1;
        }

        $markup = '(?:\'[^\'\n]*<[^\'\n]*\'|"[^"\n]*<[^"\n]*")';
        preg_match_all('/' . $markup . '\s*\+\s*props\.|props\.[\w.\[\]]+\s*\+\s*(?:\'[^\'\n]*<|"[^"\n]*<)/', $script, $glued);

        return array_merge($found, $glued[0]);
    }

    public function test_the_calendar_check_finds_what_it_should(): void
    {
        foreach ([
            "\$('#w').html(props.webhook);",
            "\$('#t').html('<i></i> ' + props.title);",
            "html += '<div class=\"value\">' + props.fields[key] + '</div>';",
            "var line = props.message + '<br>';",
            "\$('#w').html(\"<b>\" + (props.isActive ? props.webhook : 'none'));",
        ] as $broken) {
            $this->assertNotSame([], self::eventValuesReadAsHtml($broken), $broken);
        }

        foreach ([
            "\$('#t').html('<i class=\"fas fa-clock\"></i> ' + (props.isHistory ? 'Manual Broadcast' : 'Scheduled Broadcast'));",
            "\$('<span/>', { 'class': 'badge', 'text': props.webhook }).css('background-color', props.webhookColor);",
            "\$('#m').text(props.message);",
            "\$('#x').html(')' + '<b>fixed</b>'); \$('#y').text(props.message);",
        ] as $fine) {
            $this->assertSame([], self::eventValuesReadAsHtml($fine), $fine);
        }
    }

    /**
     * A view that builds a link with url() instead of route() gets no check
     * from Laravel: a wrong prefix only shows as a 404 when someone clicks it.
     *
     * @return string[] each url() path that no route of the plugin starts with
     */
    private static function linksToNowhere(string $views, string $routes): array
    {
        preg_match("/'prefix'\s*=>\s*'([^']+)'/", $routes, $prefix);
        preg_match_all("/Route::(?:get|post|put|patch|delete)\(\s*'\/?([^']*)'/", $routes, $uris);
        preg_match_all('/\burl\(\s*([\'"])([^\'"]+)\1/', $views, $links);

        $nowhere = [];
        foreach ($links[2] as $link) {
            $known = str_starts_with($link, $prefix[1] . '/');
            if ($known) {
                // Up to the first placeholder, matched by whole path segments, so "schedule" isn't "scheduled".
                $start = rtrim(explode('__', substr($link, strlen($prefix[1]) + 1))[0], '/');
                $known = (bool) array_filter($uris[1], fn (string $uri) => $uri === $start || str_starts_with($uri, $start . '/'));
            }
            if (! $known) {
                $nowhere[] = $link;
            }
        }

        return $nowhere;
    }

    public function test_the_link_check_finds_what_it_should(): void
    {
        $routes = "Route::group(['prefix' => 'discord-pings'], function () {\nRoute::get('/scheduled/{id}/edit', 'C@e');\nRoute::post('/requests/{id}/press', 'C@p');\n});";

        $this->assertSame(['discordpings/scheduled'], self::linksToNowhere("'{{ url(\"discordpings/scheduled\") }}/' + id + '/edit'", $routes));
        $this->assertSame(['discord-pings/schedule'], self::linksToNowhere("@json(url('discord-pings/schedule'))", $routes), 'a path no route has');
        $this->assertSame([], self::linksToNowhere("'{{ url(\"discord-pings/scheduled\") }}/' + id + '/edit' @json(url('discord-pings/requests/__ID__/press'))", $routes));
    }

    public function test_every_link_a_view_builds_by_hand_has_a_route(): void
    {
        $routes = file_get_contents(self::SRC . 'Http/routes.php');
        $checked = 0;
        foreach (array_merge(self::files('.blade.php', 'resources/views'), self::files('.js', 'resources/assets/js')) as $path) {
            if (str_contains($path, 'vendor')) {
                continue;
            }
            $source = file_get_contents($path);
            $checked += preg_match_all('/\burl\(\s*[\'"]/', $source);
            $this->assertSame([], self::linksToNowhere($source, $routes), basename($path) . ' links where no route is');
        }

        $this->assertGreaterThan(10, $checked);
    }

    public function test_the_calendar_puts_what_was_typed_in_as_text(): void
    {
        $script = file_get_contents(self::SRC . 'resources/views/scheduled/calendar.blade.php');

        $this->assertStringContainsString('#eventFieldsContainer', $script);
        $this->assertSame([], self::eventValuesReadAsHtml($script));
    }
}
