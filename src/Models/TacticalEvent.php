<?php

namespace DiscordPings\Models;

use Carbon\Carbon;
use DiscordPings\Models\Concerns\VisibleToViewer;
use Illuminate\Database\Eloquent\Model;

/**
 * A tactical event ingested from another plugin via Manager Core's EventBus.
 *
 * Today the only publisher is Structure Manager (`structure_manager.timer.*`):
 * auto-detected reinforce timers, anchoring, fuel-expiry timers, and manually
 * entered fleet ops. Rows are written by StructureTimerHandler and surfaced on
 * the Broadcasts Calendar.
 *
 * Stays empty and inert when Manager Core is not installed.
 */
class TacticalEvent extends Model
{
    use VisibleToViewer;

    protected $table = 'discord_tactical_events';

    protected $fillable = [
        'source_plugin', 'external_timer_id', 'last_event_id',
        'event_type', 'category_group', 'severity', 'title',
        'eve_time', 'is_manual', 'is_elapsed',
        'structure_id', 'structure_name', 'structure_type',
        'system_id', 'system_name', 'system_security',
        'owner_corporation_name', 'attacker_corporation_name',
        'corporation_id', 'role_id',
        'url', 'notes', 'status', 'payload',
        'pinged_24h_at', 'pinged_1h_at', 'last_seen_at',
    ];

    protected $casts = [
        'eve_time'      => 'datetime',
        'last_seen_at'  => 'datetime',
        'pinged_24h_at' => 'datetime',
        'pinged_1h_at'  => 'datetime',
        'is_manual'     => 'boolean',
        'is_elapsed'    => 'boolean',
        'payload'       => 'array',
    ];

    /**
     * Scheduled pings an FC has set up for this op (form-up broadcasts
     * created from the Schedule button on FC Opportunities).
     * Pure informational correlation — pruning a tactical event does
     * NOT cascade-delete its scheduled-ping rows.
     */
    public function scheduledPings()
    {
        return $this->hasMany(ScheduledPing::class, 'tactical_event_id');
    }

    /**
     * Active timers — still relevant, shown solid on FC Opportunities.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Everything FC Opportunities shows — active plus elapsed (elapsed
     * renders dimmed). Dismissed timers are hidden. The name is from when
     * timers were on the Calendar.
     */
    public function scopeOnCalendar($query)
    {
        return $query->where('status', '!=', 'dismissed');
    }

    /**
     * Rows the daily cleanup deletes: dismissed or elapsed and untouched since
     * the cutoff, plus extractions still marked active whose window closed
     * before it. Those never got their expired event, and nothing else would
     * ever take them out.
     *
     * Mining only. A structure timer still active after its time is left for
     * Structure Manager to settle.
     */
    public function scopePrunable($query, Carbon $cutoff)
    {
        return $query->where(function ($q) use ($cutoff) {
            $q->where(function ($resolved) use ($cutoff) {
                $resolved->whereIn('status', ['dismissed', 'elapsed'])
                    ->where('updated_at', '<', $cutoff);
            })->orWhere(function ($missed) use ($cutoff) {
                $missed->where('status', 'active')
                    ->where('category_group', 'mining')
                    ->where('eve_time', '<', $cutoff);
            });
        });
    }

    /**
     * Permissions the publishing plugin says a viewer must hold before this
     * row may be shown to them. All of them, not any one: a publisher's gate
     * is a requirement, unlike a request button's audience.
     *
     * Empty means no gate. That covers every row ingested before publishers
     * started declaring one, and every row from a publisher whose operator
     * has not asked for it, so nothing changes for an install that upgrades
     * and does nothing else.
     *
     * Read from the stored envelope rather than a column of its own: the
     * envelope is kept verbatim for exactly this kind of forward
     * compatibility, and the gate runs over the few dozen rows a window
     * holds rather than in SQL, so there is nothing to index.
     */
    public function requiredPermissions(): array
    {
        $payload  = is_array($this->payload) ? $this->payload : [];
        $declared = $payload['visibility']['required_permissions'] ?? [];

        if (! is_array($declared)) {
            return [];
        }

        $clean = [];
        foreach ($declared as $permission) {
            if (is_string($permission) && trim($permission) !== '') {
                $clean[] = trim($permission);
            }
        }

        return $clean;
    }

    /**
     * Whether the publisher calls this row opsec-sensitive, for labelling.
     * It carries no gate of its own: what a publisher wants enforced is in
     * requiredPermissions().
     */
    public function isSensitive(): bool
    {
        $payload = is_array($this->payload) ? $this->payload : [];

        return (bool) ($payload['visibility']['sensitive'] ?? false);
    }

    /**
     * The publisher's half of the visibility contract, which scopeVisibleTo()
     * cannot express, because a per-viewer permission check is not a column.
     *
     * Not bypassed for discordpings.admin, on purpose. Being an admin of this
     * plugin says nothing about whether another plugin's operator wanted you
     * reading its timers. A SeAT superuser passes regardless, since SeAT
     * grants a superuser every permission before a policy is consulted.
     *
     * Every path that hands a row to a viewer runs this, the ones that look a
     * single row up by id included, or an FC could reach a hidden op by
     * guessing its number.
     */
    public function passesPublisherGate($user): bool
    {
        $required = $this->requiredPermissions();

        if ($required === []) {
            return true;
        }

        if (! $user) {
            return false;
        }

        foreach ($required as $permission) {
            if (! $user->can($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build the broadcast-form prefill payload for this tactical event,
     * tailored to one of two FC workflows:
     *
     *   - 'send'     : the FC wants to send a broadcast RIGHT NOW (form-up
     *                  call). No scheduled_at. Embed type defaults to
     *                  'prepping' (the urgent "we're staging" template).
     *                  Message is short + urgent.
     *
     *   - 'schedule' : the FC wants to schedule a broadcast that fires
     *                  before the timer / window closes. scheduled_at is
     *                  pre-populated to (eve_time − formup_offset_minutes),
     *                  clamped to "now + 5 min" if the deadline is past.
     *                  Embed type defaults to 'fleet'. Message is informational.
     *
     * Both modes return the same canonical keys, so callers can simply
     * spread the result into the form's `old()` defaults. The schedule
     * mode adds a `scheduled_at` key; send mode omits it.
     *
     * Category-aware: mining ops use moon name + window-closes language;
     * structure timers use structure name + timer language; hostile and
     * defense ops get the matching emoji prefix.
     */
    public function buildBroadcastPrefill(string $mode = 'schedule', ?object $user = null): array
    {
        $user ??= auth()->user();
        $isMining   = $this->category_group === 'mining';
        $payload    = is_array($this->payload) ? $this->payload : [];

        // Op label — emoji + short noun phrase matching the calendar/board.
        $opLabel = match (true) {
            $isMining                                  => '⛏️ Mining',
            $this->event_type === 'hostile_op'         => '⚔️ Hostile op',
            $this->event_type === 'defense_op'         => '🛡️ Defense op',
            default => trim(ucwords(str_replace(['_', '-'], ' ', (string) $this->event_type))) ?: 'Structure op',
        };

        // Target line — for mining we lead with moon, fall back to structure.
        // For structure events we lead with structure_name then system.
        if ($isMining) {
            $moonName      = $payload['moon_name']      ?? null;
            $structureName = $payload['structure_name'] ?? $this->structure_name;
            $target = $moonName ?: $structureName ?: ($this->system_name ?: 'TBC');
            if ($moonName && $structureName && $structureName !== $moonName) {
                $target .= ' (' . $structureName . ')';
            }
        } else {
            $target = $this->structure_name
                ? $this->structure_name . ($this->system_name ? ' (' . $this->system_name . ')' : '')
                : ($this->system_name ?: 'TBC');
        }

        $eveTimeStr    = optional($this->eve_time)->format('Y-m-d H:i');
        $deadlineLabel = $isMining ? 'Window closes' : 'Timer';

        if ($mode === 'send') {
            // Immediate send — urgent + concise. PREPING embed type signals
            // "we're forming up RIGHT NOW" in Discord.
            $message = sprintf(
                "%s — forming up NOW!\n%s\n%s: %s EVE",
                $opLabel,
                $target,
                $deadlineLabel,
                $eveTimeStr ?: 'TBC'
            );

            return [
                'message'         => $message,
                'fc_name'         => optional($user)->name ?: '',
                'formup_location' => $this->system_name ?: '',
                'embed_type'      => 'prepping',
            ];
        }

        // Default: schedule mode.
        $offsetMinutes = (int) PluginSetting::getValue(
            'formup_offset_minutes',
            (int) config('discordpings.structure_events.formup_offset_minutes', 30)
        );
        $offsetMinutes = max(5, min(720, $offsetMinutes));

        $scheduledAt = $this->eve_time
            ? $this->eve_time->copy()->subMinutes($offsetMinutes)
            : Carbon::now()->addMinutes($offsetMinutes);

        if ($scheduledAt->isPast()) {
            $scheduledAt = Carbon::now()->addMinutes(5);
        }

        $message = sprintf(
            '%s: %s. %s at %s EVE. Form up %d min prior.',
            $opLabel,
            $target,
            $deadlineLabel,
            $eveTimeStr ?: 'TBC',
            $offsetMinutes
        );

        return [
            'scheduled_at'    => $scheduledAt->format('Y-m-d\TH:i'),
            'message'         => $message,
            'fc_name'         => optional($user)->name ?: '',
            'formup_location' => $this->system_name ?: '',
            'embed_type'      => 'fleet',
        ];
    }
}
