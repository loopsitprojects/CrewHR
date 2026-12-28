<?php

// The portal can be installed to a phone's home screen.

test('the web app manifest describes an installable app', function () {
    $response = $this->get(route('pwa.manifest'))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/manifest+json');
    $manifest = $response->json();
    expect($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/dashboard')
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512');

    foreach ($manifest['icons'] as $icon) {
        expect(file_exists(public_path(parse_url($icon['src'], PHP_URL_PATH))))->toBeTrue();
    }
});

test('the login page links the manifest and registers the service worker', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee("serviceWorker.register", false);

    expect(file_exists(public_path('sw.js')))->toBeTrue()
        ->and(file_exists(public_path('offline.html')))->toBeTrue();
});

test('page titles never fall back to the framework name', function () {
    config(['app.name' => 'Laravel']); // what a server with the default .env would have

    $this->get(route('login'))->assertOk()
        ->assertSee('<title>Loops HR', false)
        ->assertDontSee('<title>Laravel', false);
});

test('sign-in page has the launch splash and its loading bar', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee('id="app-splash"', false)
        ->assertSee('id="nav-progress"', false)
        ->assertSee('viewport-fit=cover', false);
});

test('manifest splash colour matches the launch splash', function () {
    $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('background_color', '#0b132b');
});
