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

it('ships a real multi-size favicon.ico', function () {
    $ico = file_get_contents(public_path('favicon.ico'));
    ['type' => $type, 'count' => $count] = unpack('x2/vtype/vcount', $ico);

    expect($type)->toBe(1)
        ->and($count)->toBeGreaterThanOrEqual(3);

    $sizes = [];
    for ($i = 0; $i < $count; $i++) {
        $sizes[] = ord($ico[6 + $i * 16]) ?: 256;
    }

    expect($sizes)->toContain(16, 32, 48);
});

it('links the favicon.ico the browser requests anyway', function () {
    $this->get('/')->assertSee('href="/favicon.ico"', false);
});

it('shows pushes and opens their page', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("addEventListener('push'")
        ->toContain("addEventListener('notificationclick'")
        ->toContain('showNotification')
        ->toContain('openWindow')
        ->toContain('/icons/badge-96.png')
        // The caching rules stay as they were.
        ->toContain("request.mode === 'navigate'")
        ->toContain("request.headers.get('X-Inertia')")
        ->toContain("'/build/assets/'")
        ->toContain("request.method !== 'GET'");
});

it('ships a monochrome notification badge', function () {
    $size = getimagesize(public_path('icons/badge-96.png'));

    expect($size)->not->toBeFalse()
        ->and([$size[0], $size[1]])->toBe([96, 96])
        ->and($size['mime'])->toBe('image/png');
});
