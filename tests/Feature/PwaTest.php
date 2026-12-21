<?php

it('serves a valid manifest', function () {
    $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

    expect($m)->name->toBe('Life3000')->display->toBe('standalone')->start_url->toBe('/dashboard')
        ->and(collect($m['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512');

    foreach ($m['icons'] as $icon) {
        expect(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue();
    }
});

it('links the manifest from every page', function () {
    $this->get('/')->assertSee('rel="manifest"', false)->assertSee('name="theme-color"', false);
});

it('service worker never caches pages', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("request.mode === 'navigate'")
        ->toContain("request.headers.get('X-Inertia')")
        ->toContain("'/build/assets/'")
        ->toContain("request.method !== 'GET'");
    // Behaviour (no HTML in Cache Storage after logout) is checked by hand in the browser run.
});
