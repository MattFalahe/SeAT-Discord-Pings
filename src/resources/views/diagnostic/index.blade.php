@extends('web::layouts.grids.12')

@section('title', 'SeAT Broadcast ' . trans('discordpings::diagnostic.title'))
@section('page_header', 'SeAT Broadcast ' . trans('discordpings::diagnostic.title'))

@push('head')
<link rel="stylesheet" href="{{ asset('vendor/discordpings/css/discord-pings.css') }}?v=7">
<style>
    /* Diagnostic chrome — scoped to .discord-pings-wrapper.diagnostic-page so
       it cannot leak into other plugin views. Same primitives as Structure
       Manager's diagnostic page.
    */

    .discord-pings-wrapper.diagnostic-page .diag-tabs {
        display: flex; gap: 0; border-bottom: 2px solid #454d55;
        margin: 1.5rem 0 1.5rem 0; padding: 0; list-style: none; flex-wrap: wrap;
    }
    .discord-pings-wrapper.diagnostic-page .diag-tab {
        padding: 0.6rem 1.2rem; color: #8b95a5; cursor: pointer;
        border-bottom: 3px solid transparent; font-weight: 500;
        font-size: 0.9rem; transition: all 0.15s; user-select: none;
        display: flex; align-items: center; gap: 0.5rem;
        text-decoration: none;
    }
    .discord-pings-wrapper.diagnostic-page .diag-tab:hover {
        color: #c2c7d0; text-decoration: none; border-bottom-color: #3a4049;
    }
    .discord-pings-wrapper.diagnostic-page .diag-tab.active {
        color: #17a2b8; border-bottom-color: #17a2b8;
    }

    /* Mandatory per-tab intro box (per the standard). */
    .discord-pings-wrapper.diagnostic-page .diag-tab-intro {
        padding: 0.85rem 1.1rem; background: rgba(99, 102, 241, 0.08);
        border-left: 3px solid #6366f1; border-radius: 5px;
        margin-bottom: 1.25rem; color: #c2c7d0; font-size: 0.92rem; line-height: 1.5;
    }
    .discord-pings-wrapper.diagnostic-page .diag-tab-intro strong { color: #c7d2fe; }
    .discord-pings-wrapper.diagnostic-page .diag-tab-intro p { margin-bottom: 0.4rem; }
    .discord-pings-wrapper.diagnostic-page .diag-tab-intro p:last-child { margin-bottom: 0; }
    .discord-pings-wrapper.diagnostic-page .diag-tab-intro code {
        color: #a5b4fc; background: rgba(0, 0, 0, 0.25);
        padding: 0 0.25rem; border-radius: 3px;
    }

    .discord-pings-wrapper.diagnostic-page .diag-section {
        background: #2a2f3a; border: 1px solid #454d55;
        border-radius: 8px; margin-bottom: 1.5rem; overflow: hidden;
    }
    .discord-pings-wrapper.diagnostic-page .diag-section-header {
        padding: 0.8rem 1.2rem; background: #343a45;
        border-bottom: 1px solid #454d55;
        display: flex; align-items: center; justify-content: space-between;
    }
    .discord-pings-wrapper.diagnostic-page .diag-section-title {
        margin: 0; font-size: 1.05rem; font-weight: 600; color: #fff;
    }
    .discord-pings-wrapper.diagnostic-page .diag-section-body {
        padding: 1.2rem; color: #c2c7d0;
    }

    /* SEMANTIC status badges — do not recolour. */
    .discord-pings-wrapper.diagnostic-page .diag-badge {
        font-size: 0.78rem; font-weight: 700; padding: 0.25rem 0.55rem;
        border-radius: 0.25rem; letter-spacing: 0.04em; text-transform: uppercase;
    }
    .discord-pings-wrapper.diagnostic-page .diag-badge.ok    { background: #1c6f3e; color: #d4f4e2; }
    .discord-pings-wrapper.diagnostic-page .diag-badge.warn  { background: #7a5a0f; color: #fff1c7; }
    .discord-pings-wrapper.diagnostic-page .diag-badge.info  { background: #1d4d7a; color: #d0e4fb; }

    .discord-pings-wrapper.diagnostic-page .diag-detail-table {
        width: 100%; margin-top: 0.8rem; font-size: 0.85rem; border-collapse: collapse;
    }
    .discord-pings-wrapper.diagnostic-page .diag-detail-table th,
    .discord-pings-wrapper.diagnostic-page .diag-detail-table td {
        padding: 0.45rem 0.7rem; border-bottom: 1px solid #3a3f4a;
        color: #c2c7d0; text-align: left; vertical-align: top;
    }
    .discord-pings-wrapper.diagnostic-page .diag-detail-table th {
        color: #8b95a5; font-weight: 600;
        text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.05em;
    }
    .discord-pings-wrapper.diagnostic-page .diag-detail-table tr.row-warn td  { background: rgba(122, 90, 15, 0.08); }

    .discord-pings-wrapper.diagnostic-page .diag-summary {
        padding: 1rem 1.25rem; border-radius: 8px;
        margin-bottom: 1.5rem; border: 1px solid #454d55;
        background: #2a2f3a; color: #e2e8f0;
    }
    .discord-pings-wrapper.diagnostic-page .diag-summary.ok    { border-left: 4px solid #28a745; }
    .discord-pings-wrapper.diagnostic-page .diag-summary.warn  { border-left: 4px solid #ffc107; }

    .discord-pings-wrapper.diagnostic-page .diag-stat-grid {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 0.75rem;
    }
    .discord-pings-wrapper.diagnostic-page .diag-stat {
        background: #2a2f3a; border: 1px solid #454d55;
        border-radius: 6px; padding: 0.8rem 1rem;
    }
    .discord-pings-wrapper.diagnostic-page .diag-stat-label {
        color: #8b95a5; font-size: 0.78rem; text-transform: uppercase;
        letter-spacing: 0.04em; margin-bottom: 0.2rem;
    }
    .discord-pings-wrapper.diagnostic-page .diag-stat-value {
        color: #fff; font-size: 1.4rem; font-weight: 600;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    }
    .discord-pings-wrapper.diagnostic-page .diag-stat-sub {
        color: #94a3b8; font-size: 0.78rem; margin-top: 0.15rem;
    }
    .discord-pings-wrapper.diagnostic-page .diag-section-about { color: #94a3b8; font-size: 0.88rem; margin-bottom: 0.6rem; }
    .discord-pings-wrapper.diagnostic-page .diag-who { font-weight: 400; margin-left: 0.5rem; }
    .discord-pings-wrapper.diagnostic-page .diag-stat-grid { margin-bottom: 1.5rem; }
    .discord-pings-wrapper.diagnostic-page .diag-detail-table td:first-child { width: 28%; }
</style>
@endpush

@section('full')
<div class="discord-pings-wrapper diagnostic-page">
    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-stethoscope"></i> SeAT Broadcast {{ trans('discordpings::diagnostic.title') }}
                <small class="text-muted diag-who">server admins only</small>
            </h3>
            <div class="card-tools">
                <a href="{{ route('discordpings.config') }}" class="btn btn-sm btn-pings-secondary">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </div>
        </div>
        <div class="card-body">
            <nav class="diag-tabs">
                @foreach ($tabs as $id => $icon)
                    <a href="{{ route('discordpings.diagnostic', ['diag_tab' => $id]) }}" class="diag-tab {{ $tab === $id ? 'active' : '' }}">
                        <i class="fas {{ $icon }}"></i> {{ trans('discordpings::diagnostic.' . $id) }}
                    </a>
                @endforeach
            </nav>

            <div class="diag-tab-intro">
                <p><strong>What this tab does:</strong> {{ trans('discordpings::diagnostic.' . $tab . '_what') }}</p>
                <p><strong>When to use it:</strong> {{ trans('discordpings::diagnostic.' . $tab . '_when') }}</p>
            </div>

            @if ($tab === 'health')
                <div class="diag-stat-grid">
                    @foreach ($result['stats'] as $stat)
                        <div class="diag-stat">
                            <div class="diag-stat-label">{{ $stat['label'] }}</div>
                            <div class="diag-stat-value">{{ $stat['value'] }}</div>
                            @if ($stat['detail'])
                                <div class="diag-stat-sub">{{ $stat['detail'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($tab === 'master')
                <div class="diag-summary {{ $result['warnings'] ? 'warn' : 'ok' }}">
                    @if ($result['warnings'])
                        <strong>{{ $result['warnings'] }} to look at</strong>, {{ $result['passed'] }} fine.
                    @else
                        <strong>Nothing to fix.</strong> {{ $result['passed'] }} checks are fine.
                    @endif
                </div>
            @endif

            @if ($tab === 'settings')
                <div class="diag-section">
                    <div class="diag-section-body">
                        <table class="diag-detail-table">
                            <thead><tr><th>Setting</th><th>Now</th><th>Default</th><th>Comes from</th><th>What it does</th></tr></thead>
                            <tbody>
                                @foreach ($result['rows'] as $row)
                                    <tr>
                                        <td><code>{{ $row['key'] }}</code></td>
                                        <td><strong>{{ $row['value'] }}</strong></td>
                                        <td>{{ $row['default'] }}</td>
                                        <td>{{ $row['source'] }}</td>
                                        <td>{{ $row['note'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($tab === 'data')
                <div class="diag-section">
                    <div class="diag-section-header">
                        <h4 class="diag-section-title">Tables</h4>
                    </div>
                    <div class="diag-section-body">
                        <table class="diag-detail-table">
                            <thead><tr><th>Table</th><th>Holds</th><th>Rows</th></tr></thead>
                            <tbody>
                                @foreach ($result['tables'] as $table)
                                    <tr class="{{ $table['rows'] === null ? 'row-warn' : '' }}">
                                        <td><code>{{ $table['table'] }}</code></td>
                                        <td>{{ $table['holds'] }}</td>
                                        <td>
                                            @if ($table['rows'] === null)
                                                <span class="diag-badge warn">missing</span>
                                            @else
                                                {{ number_format($table['rows']) }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($tab === 'trace')
                @include('discordpings::diagnostic.partials.trace')
            @endif

            @foreach ($result['groups'] ?? [] as $group)
                @include('discordpings::diagnostic.partials.group', ['group' => $group])
            @endforeach
        </div>
    </div>
</div>
@stop
