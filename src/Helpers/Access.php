<?php

namespace DiscordPings\Helpers;

class Access
{
    /**
     * SeAT's own administrator, the tick on the user behind global.superuser.
     * No role can give it, so the plugin's Admin permission does not reach
     * what this guards.
     */
    public static function isServerAdmin($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user !== null && $user->can('global.superuser');
    }
}
