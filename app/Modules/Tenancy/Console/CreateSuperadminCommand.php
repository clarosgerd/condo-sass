<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * PR1: la primera cuenta de la plataforma en producción, donde no corre la demo. Crea la cuenta con el
 * correo verificado o, si ya existe, la vuelve superadmin sin tocar su contraseña. La contraseña se
 * escribe oculta y dos veces; en producción, con la regla fuerte de Password::defaults().
 */
final class CreateSuperadminCommand extends Command
{
    protected $signature = 'plataforma:crear-superadmin {email : El correo de la cuenta} {--name= : El nombre (solo si la cuenta es nueva)}';

    protected $description = 'Crea la cuenta de superadmin de la plataforma, o vuelve superadmin una que ya existe';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email:rfc', 'max:255']])->fails()) {
            $this->components->error(__('«:email» no es un correo válido.', ['email' => $email]));

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            if ($user->is_superadmin) {
                $this->components->info(__(':email ya es superadmin.', ['email' => $email]));

                return self::SUCCESS;
            }

            if (! $this->confirm(__('La cuenta de :name (:email) ya existe. ¿La volvés superadmin?', ['name' => $user->name, 'email' => $email]))) {
                return self::FAILURE;
            }

            $user->forceFill(['is_superadmin' => true])->save();
            $this->components->info(__(':email ahora es superadmin. Su contraseña no cambió.', ['email' => $email]));

            return self::SUCCESS;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask(__('Nombre'))));
        $password = (string) $this->secret(__('Contraseña'));
        $confirmation = (string) $this->secret(__('Repetí la contraseña'));

        $validator = Validator::make(
            ['name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            ['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', Password::default(), 'confirmed']],
            attributes: ['name' => __('nombre'), 'password' => __('contraseña')],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
            'is_superadmin' => true,
        ])->save();

        $this->components->info(__('Listo: :email es superadmin. Entrá y activá la verificación en dos pasos en tu perfil.', ['email' => $email]));

        return self::SUCCESS;
    }
}
