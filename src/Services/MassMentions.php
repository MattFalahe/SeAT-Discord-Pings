<?php

namespace DiscordPings\Services;

use DiscordPings\Models\PluginSetting;

/**
 * Whether a broadcast may ping @everyone and @here. Both are allowed until an
 * admin switches one off on Settings > Send Form.
 *
 * Switched off, the forms stop offering it and refuse it in Custom Mention,
 * and the broadcast takes it out of the mention line as it goes out. That last
 * step is the one that counts for a broadcast scheduled before the switch went
 * off: it still goes out on time, without that ping.
 */
final class MassMentions
{
    public const EVERYONE = 'everyone';

    public const HERE = 'here';

    private const SETTINGS = [
        self::EVERYONE => 'allow_everyone_mention',
        self::HERE => 'allow_here_mention',
    ];

    public static function setting(string $which): string
    {
        return self::SETTINGS[$which];
    }

    public static function allowed(string $which): bool
    {
        return PluginSetting::getBool(self::SETTINGS[$which], true);
    }

    /** @return string[] 'everyone' and 'here', whichever are switched off */
    public static function off(): array
    {
        return array_values(array_filter(array_keys(self::SETTINGS), fn (string $which) => ! self::allowed($which)));
    }

    /** @return string[] the mention types a form may offer */
    public static function mentionTypes(?array $off = null): array
    {
        return array_values(array_diff(BroadcastForm::MENTION_TYPES, $off ?? self::off()));
    }

    /** "@everyone", "@here" or "@everyone and @here", for the forms to say what's off. */
    public static function label(array $which): string
    {
        return implode(' and ', array_map(fn (string $one) => '@' . $one, $which));
    }

    /**
     * Which of these the text would ping.
     *
     * @return string[] 'everyone' and 'here'
     */
    public static function found(string $text, array $which): array
    {
        return array_values(array_filter($which, fn (string $one) => preg_match(self::pattern($one), $text) === 1));
    }

    /**
     * A rule for mention_type. It refuses one that's switched off, and Custom
     * with one in its text, rather than send the broadcast without the ping
     * and leave the FC thinking it went.
     */
    public static function rule(): \Closure
    {
        return function (string $attribute, $value, \Closure $fail): void {
            $off = self::off();
            $value = (string) $value;

            if (in_array($value, $off, true)) {
                $fail(self::label([$value]) . ' is switched off in Settings.');

                return;
            }

            if ($value === 'custom' && $off !== []) {
                $found = self::found((string) request()->input('custom_mention', ''), $off);

                if ($found !== []) {
                    $fail(self::label($found) . (count($found) > 1 ? ' are' : ' is')
                        . ' switched off in Settings, so take ' . (count($found) > 1 ? 'them' : 'it') . ' out of Custom Mention.');
                }
            }
        };
    }

    /**
     * The payload with the switched-off ones taken out of its mention line.
     *
     * A line left with no @everyone or @here also tells Discord to ping only
     * members and roles, so a spelling this misses still pings nobody. While
     * one of the two is allowed and the line uses it, that can't be asked.
     */
    public static function apply(array $payload, array $off): array
    {
        if ($off === []) {
            return $payload;
        }

        $content = (string) ($payload['content'] ?? '');
        foreach ($off as $which) {
            $content = preg_replace(self::pattern($which), '', $content);
        }
        $content = trim(preg_replace('/[ \t]{2,}/', ' ', $content));

        if ($content === '') {
            unset($payload['content']);
        } else {
            $payload['content'] = $content;
        }

        if (self::found($content, array_keys(self::SETTINGS)) === []) {
            $payload['allowed_mentions'] = ['parse' => ['users', 'roles']];
        }

        return $payload;
    }

    /** Read the way MemberMentions reads it, so @hereford is a name, not @here. Any case, to be safe. */
    private static function pattern(string $which): string
    {
        return '/@' . preg_quote($which, '/') . '(?!\w)/i';
    }
}
