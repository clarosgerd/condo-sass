<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/*
 * Los archivos privados (comprobantes) los crea a veces la web (www-data) y a veces un comando o un
 * seeder corrido con otro usuario del grupo. Las carpetas y archivos nuevos tienen que dejar entrar
 * al grupo; con el 0700 de Laravel la web se quedaba sin acceso (pasó en staging con G3).
 */

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/permisos-'.uniqid();
    $this->umask = umask(0002); // la de los deploys (umask 002); el test no depende de la del entorno
});

afterEach(function () {
    umask($this->umask);
    (new Filesystem)->deleteDirectory($this->root);
});

it('el disco local crea carpetas y archivos privados con acceso para el grupo', function () {
    $disk = Storage::build([...config('filesystems.disks.local'), 'root' => $this->root]);

    $disk->put('payment-requests/7/comprobante.pdf', 'x');

    $mode = fn (string $path): int => fileperms($this->root.'/'.$path) & 0777;
    expect(decoct($mode('payment-requests')))->toBe('770')
        ->and(decoct($mode('payment-requests/7')))->toBe('770')
        ->and(decoct($mode('payment-requests/7/comprobante.pdf')))->toBe('660');
})->skipOnWindows();

it('el resto del mundo no lee los archivos privados', function () {
    expect(config('filesystems.disks.local.permissions.dir.private') & 0007)->toBe(0)
        ->and(config('filesystems.disks.local.permissions.file.private') & 0007)->toBe(0);
});
