<?php

namespace DiscordPings\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Settings shows one section at a time, picked by what follows the # in the
 * address. A browser never sends that part, so going "back" would always open
 * the first section, and each save has to name its own.
 */
trait ComesBackToSettings
{
    private function toSettings(string $section): RedirectResponse
    {
        return redirect()->to($this->settingsAddress($section));
    }

    private function validateForSettings(string $section, Request $request, array $rules): array
    {
        try {
            return $request->validate($rules);
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->settingsAddress($section));
        }
    }

    private function settingsAddress(string $section): string
    {
        return route('discordpings.config') . '#' . $section;
    }
}
