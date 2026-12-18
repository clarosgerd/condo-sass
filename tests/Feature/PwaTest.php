<?php

declare(strict_types=1);

use App\Http\Controllers\PwaController;

/*
 * J3 (PLT-03): portal instalable. Manifest con íconos que existen, service worker en la raíz y una
 * página sin conexión que abre sin recursos de afuera.
 */

it('publica el manifest con el nombre de la app y abre en el inicio', function () {
    config(['app.name' => 'Condominios']);

    $response = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json');

    $manifest = $response->json();
    expect($manifest)->toMatchArray([
        'name' => 'Condominios',
        'short_name' => 'Condominios',
        'start_url' => '/dashboard',
        'scope' => '/',
        'display' => 'standalone',
        'theme_color' => PwaController::THEME_COLOR,
    ]);

    // Chrome pide uno de 192 y uno de 512; Android usa el maskable para el ícono redondo.
    $sizes = array_column($manifest['icons'], 'sizes');
    expect($sizes)->toContain('192x192', '512x512')
        ->and(array_column($manifest['icons'], 'purpose'))->toContain('maskable');

    foreach ($manifest['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect($path)->toBeFile();
        [$width, $height] = getimagesize($path);
        expect("{$width}x{$height}")->toBe($icon['sizes']);
    }
});

it('acorta el nombre para el ícono si es largo', function () {
    config(['app.name' => 'Condominios Torres del Sol']);

    expect($this->get('/manifest.webmanifest')->json('short_name'))->toBe('Condominios ');
});

it('cada página enlaza el manifest y lo que pide iPhone', function () {
    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain('<link rel="manifest" href="/manifest.webmanifest">')
        ->toContain('<meta name="theme-color" content="'.PwaController::THEME_COLOR.'">')
        ->toContain('<meta name="apple-mobile-web-app-capable" content="yes">')
        ->toContain('<link rel="apple-touch-icon" href="/apple-touch-icon.png">');

    [$width] = getimagesize(public_path('apple-touch-icon.png'));
    expect($width)->toBe(180);
});

it('el service worker guarda lo que la página sin conexión necesita y no guarda páginas', function () {
    $worker = file_get_contents(public_path('sw.js'));
    preg_match('/const PRECACHE = \\[(.*?)\\];/', $worker, $match);

    preg_match("/const OFFLINE = '(.*?)';/", $worker, $offline);

    expect($offline[1])->toBe('/offline.html');
    foreach (explode(',', $match[1]) as $entry) {
        $entry = trim($entry, " '");
        expect(public_path(ltrim($entry === 'OFFLINE' ? $offline[1] : $entry, '/')))->toBeFile();
    }

    // Las páginas van siempre a la red; solo los assets con hash salen de la caché.
    expect($worker)->toContain("request.mode === 'navigate'")
        ->toContain("url.pathname.startsWith('/build/assets/')")
        ->toContain("request.method !== 'GET'");
});

it('la página sin conexión no depende de nada de afuera', function () {
    $html = file_get_contents(public_path('offline.html'));

    expect($html)->toContain('Sin conexión')
        ->not->toMatch('/(src|href)="https?:/')
        ->not->toContain('@import');
});
