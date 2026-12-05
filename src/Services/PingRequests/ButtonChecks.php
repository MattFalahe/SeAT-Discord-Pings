<?php

namespace DiscordPings\Services\PingRequests;

use Illuminate\Support\Facades\DB;

/**
 * What can be wrong with a switched-on ping request button. Diagnostics and
 * Plugin Health both ask, and they ask here so the two never disagree about
 * which buttons are broken.
 *
 * A broken button only shows itself when somebody presses it, and on an
 * emergency that is the worst moment to find out.
 */
class ButtonChecks
{
    public const LINE_MEMBER = 'discordpings.line_member';

    /** Pressing these posts nothing, because the webhook is gone or switched off. */
    public static function postingNowhere(iterable $buttons): array
    {
        return self::matching($buttons, fn ($button) => ! $button->webhook || ! $button->webhook->is_active);
    }

    public static function emergenciesPingingNobody(iterable $buttons): array
    {
        return self::matching($buttons, fn ($button) => $button->isEmergency() && empty($button->mention_role_id));
    }

    /**
     * @param string[] $known the permissions a button can still be limited to
     */
    public static function limitedToLostPermissions(iterable $buttons, array $known): array
    {
        return self::matching($buttons, fn ($button) => array_diff($button->audience_permissions ?: [], $known) !== []);
    }

    /**
     * Buttons only admins can see. Line Member is what opens the page, so a
     * role with Send and nothing else still can't see a button limited to Send.
     *
     * @param array<string, int[]> $holders user ids by permission
     */
    public static function seenByNobody(iterable $buttons, array $holders): array
    {
        $lineMembers = $holders[self::LINE_MEMBER] ?? [];

        return self::matching($buttons, function ($button) use ($holders, $lineMembers) {
            $asks = $button->audience_permissions ?: [];

            if ($asks === []) {
                return $lineMembers === [];
            }

            foreach ($asks as $permission) {
                if (array_intersect($lineMembers, $holders[$permission] ?? []) !== []) {
                    return false;
                }
            }

            return true;
        });
    }

    /** @return string[] Line Member and every permission these buttons are limited to */
    public static function permissionsAskedFor(iterable $buttons): array
    {
        $permissions = [self::LINE_MEMBER];

        foreach ($buttons as $button) {
            foreach ($button->audience_permissions ?: [] as $permission) {
                $permissions[] = $permission;
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * SeAT only hands a permission out through roles, so this is everybody
     * who has one apart from superusers.
     *
     * @param string[] $permissions
     * @return array<string, int[]> user ids by permission
     */
    public static function holdersOf(array $permissions): array
    {
        $holders = [];

        $rows = DB::table('role_user')
            ->join('permission_role', 'role_user.role_id', '=', 'permission_role.role_id')
            ->join('permissions', 'permission_role.permission_id', '=', 'permissions.id')
            ->whereIn('permissions.title', $permissions)
            ->get(['permissions.title', 'role_user.user_id']);

        foreach ($rows as $row) {
            $holders[$row->title][] = (int) $row->user_id;
        }

        return $holders;
    }

    private static function matching(iterable $buttons, callable $test): array
    {
        $found = [];

        foreach ($buttons as $button) {
            if ($test($button)) {
                $found[] = $button;
            }
        }

        return $found;
    }
}
