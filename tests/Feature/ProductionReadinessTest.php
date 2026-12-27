<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
 * PR1: la revisión de producción y la primera cuenta de superadmin, sin la demo.
 */

describe('produccion:revisar', function () {
    it('en un entorno de pruebas corta y dice por qué', function () {
        config(['app.debug' => true, 'mail.default' => 'array', 'queue.default' => 'sync', 'app.url' => 'http://localhost']);

        $this->artisan('produccion:revisar')
            ->expectsOutputToContain('APP_ENV')
            ->expectsOutputToContain('APP_DEBUG')
            ->expectsOutputToContain('MAIL_MAILER')
            ->expectsOutputToContain('QUEUE_CONNECTION')
            ->expectsOutputToContain('producción no está lista')
            ->assertFailed();
    });

    it('con la configuración de producción pasa, y los avisos no cortan', function () {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false,
            'app.url' => 'https://condominios.ejemplo.com',
            'session.secure' => true,
            'sanctum.stateful' => ['condominios.ejemplo.com'],
            'mail.default' => 'resend',
            'services.resend.key' => 're_prueba',
            'mail.from.address' => 'avisos@condominios.ejemplo.com',
            'queue.default' => 'database',
            'payments.simulator' => false,
            'logging.channels.single.level' => 'warning',
            'support.email' => '',
        ]);
        User::factory()->superadmin()->create();

        $this->artisan('produccion:revisar')
            ->expectsOutputToContain('SUPPORT_EMAIL')
            ->expectsOutputToContain('Lista, con')
            ->assertSuccessful();
    });

    it('una cuenta de la demo es un error: su contraseña es conocida', function () {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false, 'app.url' => 'https://condominios.ejemplo.com', 'session.secure' => true,
            'mail.default' => 'smtp', 'mail.from.address' => 'avisos@condominios.ejemplo.com', 'queue.default' => 'database',
        ]);
        User::factory()->create(['email' => 'admin@demo.test']);

        $this->artisan('produccion:revisar')->expectsOutputToContain('@demo.test')->assertFailed();
    });
});

describe('plataforma:crear-superadmin', function () {
    it('crea la cuenta con el correo verificado y la contraseña escrita dos veces', function () {
        $this->artisan('plataforma:crear-superadmin', ['email' => ' Ana@Plataforma.test ', '--name' => 'Ana Rojas'])
            ->expectsQuestion('Contraseña', 'una-clave-larga-1')
            ->expectsQuestion('Repetí la contraseña', 'una-clave-larga-1')
            ->expectsOutputToContain('ana@plataforma.test es superadmin')
            ->assertSuccessful();

        $user = User::query()->where('email', 'ana@plataforma.test')->sole();
        expect($user->is_superadmin)->toBeTrue()
            ->and($user->name)->toBe('Ana Rojas')
            ->and($user->email_verified_at)->not->toBeNull()
            ->and(Hash::check('una-clave-larga-1', $user->password))->toBeTrue();
    });

    it('no crea nada si las contraseñas no coinciden o el correo no sirve', function () {
        $this->artisan('plataforma:crear-superadmin', ['email' => 'ana@plataforma.test', '--name' => 'Ana'])
            ->expectsQuestion('Contraseña', 'una-clave-larga-1')
            ->expectsQuestion('Repetí la contraseña', 'otra-clave-larga-2')
            ->assertFailed();
        $this->artisan('plataforma:crear-superadmin', ['email' => 'no-es-un-correo'])->assertFailed();

        expect(User::query()->count())->toBe(0);
    });

    it('a una cuenta que ya existe la vuelve superadmin sin tocar su contraseña', function () {
        $user = User::factory()->create(['email' => 'luis@plataforma.test', 'password' => 'la-de-siempre-123']);

        $this->artisan('plataforma:crear-superadmin', ['email' => 'luis@plataforma.test'])
            ->expectsConfirmation("La cuenta de {$user->name} (luis@plataforma.test) ya existe. ¿La volvés superadmin?", 'yes')
            ->assertSuccessful();

        $user->refresh();
        expect($user->is_superadmin)->toBeTrue()->and(Hash::check('la-de-siempre-123', $user->password))->toBeTrue();

        $this->artisan('plataforma:crear-superadmin', ['email' => 'luis@plataforma.test'])->expectsOutputToContain('ya es superadmin')->assertSuccessful();
    });
});
