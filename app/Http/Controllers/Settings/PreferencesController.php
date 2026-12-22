<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PreferencesUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings page for the user's display language and time zone.
 */
class PreferencesController extends Controller
{
    /**
     * Show the language and time zone settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Preferences', [
            'preferences' => [
                'locale' => $request->user()->locale,
                'timezone' => $request->user()->timezone,
            ],
        ]);
    }

    /**
     * Save the user's language and time zone. Invalid values are refused with 422 (validation errors).
     *
     * Also sets the locale cookie so the login and register pages stay in the same language after logout.
     */
    public function update(PreferencesUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return to_route('preferences.edit')
            ->withCookie(cookie()->forever('locale', $request->validated('locale'), httpOnly: false));
    }
}
