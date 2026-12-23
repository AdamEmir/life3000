<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Requests\UpdateAiSettingRequest;
use App\Modules\Admin\Settings\AiSettings;
use App\Modules\Llm\Data\LlmOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin page for the AI settings: shows each one with its source and saves or clears an override.
 */
class AiSettingsController extends Controller
{
    /**
     * Show every setting with the value in effect and where it comes from.
     */
    public function edit(AiSettings $settings): Response
    {
        return Inertia::render('admin/AiSettings', [
            'settings' => $settings->all(),
            'efforts' => LlmOptions::REASONING_EFFORTS,
        ]);
    }

    /**
     * Save one override. A bad value comes back as errors on "value".
     */
    public function update(UpdateAiSettingRequest $request, AiSettings $settings): RedirectResponse
    {
        $settings->set($request->string('key')->toString(), $request->input('value'), $request->user());

        return back();
    }

    /**
     * Remove one override so the .env value applies again.
     */
    public function destroy(Request $request, AiSettings $settings, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, AiSettings::KEYS), 404);

        $settings->clear($key, $request->user());

        return back();
    }
}
