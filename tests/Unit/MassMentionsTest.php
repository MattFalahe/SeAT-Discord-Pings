<?php

namespace DiscordPings\Tests\Unit;

use DiscordPings\Models\PluginSetting;
use DiscordPings\Services\MassMentions;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

class MassMentionsTest extends TestCase
{
    private const BOTH = [MassMentions::EVERYONE, MassMentions::HERE];

    protected function setUp(): void
    {
        Model::$found = [];
        $GLOBALS['FAKE_REQUEST'] = [];
    }

    private function saved(array $values): void
    {
        $id = 0;
        foreach ($values as $key => $value) {
            Model::$found[PluginSetting::class][++$id] = new PluginSetting(['id' => $id, 'key' => $key, 'value' => $value]);
        }
    }

    /** @return string[] what the rule refused with, if anything */
    private function refusal(string $mentionType, string $custom = ''): array
    {
        $GLOBALS['FAKE_REQUEST'] = ['custom_mention' => $custom];
        $failed = [];
        (MassMentions::rule())('mention_type', $mentionType, function (string $message) use (&$failed) {
            $failed[] = $message;
        });

        return $failed;
    }

    public function test_both_are_allowed_until_switched_off(): void
    {
        $this->assertSame([], MassMentions::off());

        $this->saved(['allow_everyone_mention' => '1', 'allow_here_mention' => '0']);
        $this->assertSame(['here'], MassMentions::off());

        $this->saved(['allow_everyone_mention' => '0', 'allow_here_mention' => '0']);
        $this->assertSame(['everyone', 'here'], MassMentions::off());
    }

    public function test_the_forms_refuse_a_switched_off_one(): void
    {
        $this->assertSame([], $this->refusal('everyone'));

        $this->saved(['allow_everyone_mention' => '0']);

        $this->assertSame(['@everyone is switched off in Settings.'], $this->refusal('everyone'));
        $this->assertSame([], $this->refusal('here'));
        $this->assertSame([], $this->refusal('none', '@everyone'), 'Custom Mention text only counts when Custom is picked');
        $this->assertSame(['@everyone is switched off in Settings, so take it out of Custom Mention.'], $this->refusal('custom', '<@123456789012345678> @everyone'));
        $this->assertSame([], $this->refusal('custom', '@here <@123456789012345678>'));
    }

    public function test_custom_with_both_switched_off_names_both(): void
    {
        $this->saved(['allow_everyone_mention' => '0', 'allow_here_mention' => '0']);

        $this->assertSame(['@everyone and @here are switched off in Settings, so take them out of Custom Mention.'], $this->refusal('custom', '@here @everyone'));
    }

    private function payload(?string $content): array
    {
        $payload = ['embeds' => [['title' => 'Fleet Broadcast', 'description' => 'Form up @everyone']], 'username' => 'SeAT Broadcast'];
        if ($content !== null) {
            $payload['content'] = $content;
        }

        return $payload;
    }

    public function test_with_both_allowed_the_payload_is_left_alone(): void
    {
        $payload = $this->payload('@everyone <@123456789012345678>');

        $this->assertSame($payload, MassMentions::apply($payload, []));
    }

    public function test_a_switched_off_mention_type_leaves_no_content_and_the_broadcast_still_goes(): void
    {
        $out = MassMentions::apply($this->payload('@everyone'), [MassMentions::EVERYONE]);

        $this->assertArrayNotHasKey('content', $out);
        $this->assertSame(['parse' => ['users', 'roles']], $out['allowed_mentions']);
        $this->assertSame('Form up @everyone', $out['embeds'][0]['description'], 'the embed never pings, so it stays as written');
    }

    public function test_members_and_roles_in_the_same_line_still_ping(): void
    {
        $out = MassMentions::apply($this->payload('@here <@123456789012345678>  <@&987654321098765432>'), self::BOTH);

        $this->assertSame('<@123456789012345678> <@&987654321098765432>', $out['content']);
        $this->assertSame(['parse' => ['users', 'roles']], $out['allowed_mentions']);
    }

    public function test_the_one_still_allowed_keeps_working(): void
    {
        $out = MassMentions::apply($this->payload('@everyone @here'), [MassMentions::EVERYONE]);

        $this->assertSame('@here', $out['content']);
        $this->assertArrayNotHasKey('allowed_mentions', $out, 'asking Discord for members and roles only would silence the @here');
    }

    public function test_any_case_is_taken_out(): void
    {
        $out = MassMentions::apply($this->payload('@Everyone @HERE go'), self::BOTH);

        $this->assertSame('go', $out['content']);
    }

    public function test_a_name_that_starts_like_one_is_not_it(): void
    {
        $this->assertSame([], MassMentions::found('@Hereford Smith', self::BOTH));
        $this->assertSame([], MassMentions::found('@everyoneelse', self::BOTH));

        $out = MassMentions::apply($this->payload('@Hereford'), [MassMentions::HERE]);
        $this->assertSame('@Hereford', $out['content']);
    }

    public function test_found_names_only_what_it_was_asked_about(): void
    {
        $this->assertSame(['everyone', 'here'], MassMentions::found('ping @here and @everyone', self::BOTH));
        $this->assertSame(['here'], MassMentions::found('ping @here and @everyone', [MassMentions::HERE]));
        $this->assertSame([], MassMentions::found('ping @here', []));
        $this->assertSame(['everyone'], MassMentions::found("line one\n@everyone, now", self::BOTH));
    }

    public function test_the_forms_offer_what_is_left(): void
    {
        $this->assertSame(['none', 'everyone', 'here', 'role', 'custom'], MassMentions::mentionTypes([]));
        $this->assertSame(['none', 'here', 'role', 'custom'], MassMentions::mentionTypes([MassMentions::EVERYONE]));
        $this->assertSame(['none', 'role', 'custom'], MassMentions::mentionTypes(self::BOTH));
    }

    public function test_the_label_reads_as_a_sentence_starts(): void
    {
        $this->assertSame('@everyone', MassMentions::label([MassMentions::EVERYONE]));
        $this->assertSame('@everyone and @here', MassMentions::label(self::BOTH));
    }
}
