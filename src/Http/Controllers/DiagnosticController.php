<?php

namespace DiscordPings\Http\Controllers;

use DiscordPings\Services\Diagnostic\Checks;
use DiscordPings\Services\Diagnostic\Trace;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * For server admins, and only they get a link to it, in Settings and in Help.
 * It isn't in the menu. Nothing on it writes or sends anything.
 */
class DiagnosticController extends Controller
{
    /** Tabs and their icons, in order. */
    public const TABS = [
        'health' => 'fa-heartbeat',
        'master' => 'fa-clipboard-check',
        'system' => 'fa-cube',
        'settings' => 'fa-sliders-h',
        'data' => 'fa-database',
        'trace' => 'fa-search',
    ];

    /** Only the open tab does any work, so a slow check costs nothing until somebody asks for it. */
    public function index(Request $request, Checks $checks, Trace $trace)
    {
        $tab = $this->oneOf($request->query('diag_tab'), array_keys(self::TABS));
        $kind = $this->oneOf($request->query('trace_kind'), array_keys(Trace::KINDS));
        $traceId = $request->query('trace_id');
        $traceId = is_numeric($traceId) && $traceId > 0 ? (int) $traceId : null;

        return view('discordpings::diagnostic.index', [
            'tabs' => self::TABS,
            'tab' => $tab,
            'traceKinds' => Trace::KINDS,
            'traceKind' => $kind,
            'traceId' => $traceId,
            'result' => match ($tab) {
                'health' => $checks->health(),
                'master' => $checks->masterTest(),
                'system' => $checks->system(),
                'settings' => $checks->settings(),
                'data' => $checks->dataIntegrity(),
                'trace' => $traceId ? $trace->run($kind, $traceId) : null,
            },
        ]);
    }

    /** The first one when the address asks for something else. */
    private function oneOf($asked, array $known): string
    {
        return in_array($asked, $known, true) ? $asked : $known[0];
    }
}
