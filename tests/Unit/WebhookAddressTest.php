<?php

namespace DiscordPings\Tests\Unit;

use DiscordPings\Models\DiscordWebhook;
use PHPUnit\Framework\TestCase;

class WebhookAddressTest extends TestCase
{
    private const TOKEN = 'aBcD-eFgH_iJkLmNoPqRsTuV';

    /** @dataProvider addresses */
    public function test_a_page_gets_the_address_without_its_token(?string $address, string $shown): void
    {
        $masked = (new DiscordWebhook(['webhook_url' => $address]))->maskedUrl();

        $this->assertSame($shown, $masked);
        $this->assertStringNotContainsString(self::TOKEN, $masked);
    }

    public static function addresses(): array
    {
        $start = 'https://discord.com/api/webhooks/123456/';

        return [
            'as Discord gives it' => [$start . self::TOKEN, $start . '...'],
            'for a thread' => [$start . self::TOKEN . '?thread_id=42', $start . '...?thread_id=42'],
            'with something after the token' => [$start . self::TOKEN . '/slack', '[saved address hidden]'],
            'another shape' => ['https://example.com/' . self::TOKEN, '[saved address hidden]'],
            'none' => [null, '[saved address hidden]'],
        ];
    }

    /** The pop-up fills itself from this, so a field missing here opens empty and is saved empty. */
    public function test_the_edit_form_gets_every_field_and_never_the_token(): void
    {
        $webhook = new DiscordWebhook(['name' => 'Ops', 'webhook_url' => 'https://discord.com/api/webhooks/123456/' . self::TOKEN, 'corporation_id' => 98000001, 'is_active' => false]);
        $GLOBALS['FAKE_ROUTES'] = ['discordpings.webhooks.update' => '/webhooks'];
        $form = $webhook->forSettingsForm();
        unset($GLOBALS['FAKE_ROUTES']);

        preg_match_all('/<(?:input|select)[^>]*\bname="(\w+)"/s', file_get_contents(__DIR__ . '/../../src/resources/views/config/partials/webhook-modal.blade.php'), $fields);
        $shown = array_diff($fields[1], ['_method', 'webhook_form', 'webhook_url']);

        $this->assertGreaterThan(7, count($shown));
        $this->assertSame([], array_values(array_diff($shown, array_keys($form))));
        $this->assertStringNotContainsString(self::TOKEN, json_encode($form));
        $this->assertFalse($form['is_active']);
        $this->assertSame(98000001, $form['corporation_id']);
    }

    /** The model decrypts the address, so printing it anywhere in a view hands the token to the browser. */
    public function test_no_view_prints_a_saved_address(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src/resources/views', \FilesystemIterator::SKIP_DOTS));

        foreach ($views as $view) {
            $this->assertStringNotContainsString('->webhook_url', file_get_contents($view->getPathname()), $view->getFilename() . ' prints a saved webhook address');
        }
    }
}
