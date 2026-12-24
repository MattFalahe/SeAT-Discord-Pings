<?php

namespace DiscordPings\Models\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * For anything limited by corporation_id and role_id columns.
 *
 * A row is visible when BOTH gates pass:
 *   - corporation_id is null (no gate) OR one of the viewer's corps
 *   - role_id is null (no gate) OR one of the viewer's SeAT roles
 *
 * Corp membership uses the canonical ecosystem resolver
 * (refresh_tokens + character_affiliations).
 */
trait VisibleToViewer
{
    public function scopeVisibleTo($query, $user)
    {
        // A SeAT superuser sees every row, as on Structure Manager's own board.
        if ($user && $user->isAdmin()) {
            return $query;
        }

        $corpIds = [];
        $roleIds = [];

        if ($user) {
            try {
                $corpIds = DB::table('refresh_tokens')
                    ->where('refresh_tokens.user_id', $user->id)
                    ->whereNull('refresh_tokens.deleted_at')
                    ->join('character_affiliations', 'refresh_tokens.character_id', '=', 'character_affiliations.character_id')
                    ->pluck('character_affiliations.corporation_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            } catch (\Throwable $e) {
                $corpIds = [];
            }

            try {
                $roleIds = $user->roles->pluck('id')->map(fn ($id) => (int) $id)->all();
            } catch (\Throwable $e) {
                $roleIds = [];
            }
        }

        // Being an admin of this plugin says nothing about whether another
        // corporation wanted you reading its timers, so it opens no real rows.
        // Test structures are the exception: they belong to corporations
        // nobody is a member of, so without this only a superuser could see
        // whether a test alert had arrived.
        $seesTestRows = $user && $user->can('discordpings.admin');

        return $query->where(function ($visible) use ($corpIds, $roleIds, $seesTestRows) {
            $visible->where(function ($gated) use ($corpIds, $roleIds) {
                $gated
                    ->where(function ($q) use ($corpIds) {
                        $q->whereNull('corporation_id');
                        if (! empty($corpIds)) {
                            $q->orWhereIn('corporation_id', $corpIds);
                        }
                    })
                    ->where(function ($q) use ($roleIds) {
                        $q->whereNull('role_id');
                        if (! empty($roleIds)) {
                            $q->orWhereIn('role_id', $roleIds);
                        }
                    });
            });

            if ($seesTestRows) {
                // The range Structure Manager keeps for its test corporations.
                $visible->orWhereBetween('corporation_id', [2100000000, 2100000099]);
            }
        });
    }
}
