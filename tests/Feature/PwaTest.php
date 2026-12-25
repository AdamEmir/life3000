<?php

use App\Models\User;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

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

    // Notification links are resolved first and must still be on this origin: "/\\evil.com", "/\t/evil.com" and
    // "/\n/evil.com" all start with one slash yet resolve to another host.
    expect(preg_match('/function safePath\(url\) \{(.*?)\n\}/s', $sw, $match))->toBe(1)
        ->and($match[1])->toContain('new URL(url, self.location.origin)')
        ->toContain('.origin === self.location.origin');
});

it('ships a monochrome notification badge', function () {
    $size = getimagesize(public_path('icons/badge-96.png'));

    expect($size)->not->toBeFalse()
        ->and([$size[0], $size[1]])->toBe([96, 96])
        ->and($size['mime'])->toBe('image/png');

    // Android paints the badge from its alpha only: transparent around the bell, opaque white on it.
    $image = imagecreatefrompng(public_path('icons/badge-96.png'));
    $corner = imagecolorsforindex($image, imagecolorat($image, 0, 0));
    $glyph = imagecolorsforindex($image, imagecolorat($image, 48, 66)); // the bell's bottom edge

    expect($corner['alpha'])->toBe(127)
        ->and($glyph)->toMatchArray(['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0]);
});

it('only lets same-origin paths through the notification link check', function () {
    $sw = file_get_contents(public_path('sw.js'));
    preg_match('/const DEFAULT_URL = [^;]+;/', $sw, $default);
    preg_match('/function safePath\(url\) \{.*?\n\}/s', $sw, $fn);

    $script = "const self = { location: { origin: 'https://life3000.test' } };\n"
        .$default[0]."\n".$fn[0]."\n"
        .'const cases = JSON.parse(process.argv[1]);'
        .'console.log(JSON.stringify(cases.map((c) => safePath(c))));';

    $cases = ['/\\evil.com', "/\t/evil.com", "/\n/evil.com", '//evil.com', '/..//evil.com', 'https://evil.com/x',
        'javascript:alert(1)', null, 42, '/vehicles/5?x=1#a', '/'];

    $process = new Process(['node', '-e', $script, json_encode($cases)]);
    $process->mustRun();

    expect(json_decode($process->getOutput(), true))->toBe([
        '/dashboard', '/dashboard', '/dashboard', '/dashboard', '/dashboard', '/dashboard',
        '/dashboard', '/dashboard', '/dashboard', '/vehicles/5?x=1#a', '/',
    ]);
})->skip(fn () => (new ExecutableFinder)->find('node') === null, 'node is not on PATH');

it('offers home-screen shortcuts', function () {
    $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

    expect(collect($m['shortcuts'] ?? [])->map(fn ($s) => [$s['name'], $s['short_name'], $s['url']])->all())->toBe([
        ['Log food', 'Log food', '/food#add-food'],
        ['Log weight', 'Log weight', '/weight#log-weight'],
        ['Today', 'Today', '/dashboard'],
    ]);

    $user = User::factory()->create();

    foreach ($m['shortcuts'] as $shortcut) {
        $this->actingAs($user)->get(parse_url($shortcut['url'], PHP_URL_PATH))->assertOk();

        foreach ($shortcut['icons'] as $icon) {
            $size = getimagesize(public_path(ltrim($icon['src'], '/')));

            expect($icon['sizes'])->toBe('96x96')
                ->and($size)->not->toBeFalse()
                ->and([$size[0], $size[1]])->toBe([96, 96]);
        }
    }
});

it('never caches progress photos', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("const STATIC_PREFIXES = ['/build/assets/', '/icons/'];")
        ->not->toContain("'/weight");
});
