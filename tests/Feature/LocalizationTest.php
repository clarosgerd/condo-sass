<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;

/*
 * D2: la aplicación habla castellano (lang/es) y el frente formatea con es-BO.
 */

it('usa el idioma español', function () {
    expect(app()->getLocale())->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('es');

    $this->get('/login')->assertOk()->assertSee('<html lang="es"', false);
});

it('los errores de validación salen en castellano', function () {
    $this->post('/register', ['email' => 'no-es-correo'])
        ->assertSessionHasErrors([
            'name' => 'El campo nombre es obligatorio.',
            'email' => 'El campo correo electrónico no es un correo válido.',
        ]);
});

it('los correos de la cuenta salen en castellano', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', __('passwords.sent'));
    $user->sendEmailVerificationNotification();

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Restablezca su contraseña'
            && $mail->actionText === 'Restablecer contraseña';
    });
    Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification) => $notification->toMail($user)->subject !== 'Verify your email address'
        && $notification->toMail($user)->actionText === 'Confirme su correo electrónico');

    expect(__('passwords.sent'))->not->toBe('passwords.sent');
});

it('el frente formatea fechas y números solo con lib/format (es-BO)', function () {
    $offenders = collect(File::allFiles(resource_path('js')))
        ->reject(fn ($file) => str_ends_with(str_replace('\\', '/', $file->getPathname()), 'lib/format.ts'))
        ->filter(fn ($file) => preg_match('/\.toLocale(Date|Time)?String\(|new Intl\./', $file->getContents()) === 1)
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
