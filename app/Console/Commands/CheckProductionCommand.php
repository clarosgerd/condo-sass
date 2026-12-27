<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * PR1: revisa que el servidor esté listo para producción antes de abrirlo y después de cada cambio del
 * `.env`. Un error corta (sale con 1): debug prendido, sin HTTPS, correo que no sale, cola síncrona,
 * simulador de pagos, migraciones pendientes, carpetas sin permiso o cuentas de la demo. Un aviso no
 * corta: es algo que conviene completar (buzón de soporte, push, cuenta bancaria del plan).
 */
final class CheckProductionCommand extends Command
{
    protected $signature = 'produccion:revisar';

    protected $description = 'Revisa la configuración del servidor antes de abrir producción';

    /** @var list<array{string, string, string}> */
    private array $results = [];

    public function handle(Migrator $migrator): int
    {
        $this->checkApp();
        $this->checkMail();
        $this->checkServices();
        $this->checkDatabase($migrator);
        $this->checkFiles();

        $this->table([__('Estado'), __('Qué'), __('Detalle')], array_map(
            fn (array $result): array => [match ($result[0]) {
                'ok' => '<fg=green>OK</>',
                'warn' => '<fg=yellow>AVISO</>',
                default => '<fg=red>ERROR</>',
            }, $result[1], $result[2]],
            $this->results,
        ));

        $errors = count(array_filter($this->results, fn (array $result): bool => $result[0] === 'error'));
        $warnings = count(array_filter($this->results, fn (array $result): bool => $result[0] === 'warn'));

        if ($errors > 0) {
            $this->components->error(trans_choice('{1} Hay 1 error: producción no está lista.|[2,*] Hay :count errores: producción no está lista.', $errors, ['count' => $errors]));

            return self::FAILURE;
        }

        $this->components->info($warnings === 0
            ? __('Todo en orden.')
            : trans_choice('{1} Lista, con 1 aviso.|[2,*] Lista, con :count avisos.', $warnings, ['count' => $warnings]));

        return self::SUCCESS;
    }

    private function checkApp(): void
    {
        $this->check(app()->environment('production'), 'APP_ENV', __('Tiene que ser production (es «:env»).', ['env' => app()->environment()]));
        $this->check(! config('app.debug'), 'APP_DEBUG', __('Apagado: con debug, un error muestra el código y el .env.'));
        $this->check(filled(config('app.key')), 'APP_KEY', __('Generala con php artisan key:generate.'));

        $url = (string) config('app.url');
        $this->check(Str::startsWith($url, 'https://'), 'APP_URL', __('Con https:// (es «:url»).', ['url' => $url]));
        $this->check((bool) config('session.secure'), 'SESSION_SECURE_COOKIE', __('En true: la sesión viaja solo por HTTPS.'));

        $host = (string) parse_url($url, PHP_URL_HOST);
        $stateful = array_map('trim', (array) config('sanctum.stateful', []));
        $this->check($host !== '' && in_array($host, $stateful, true), 'SANCTUM_STATEFUL_DOMAINS', __('Incluye :host, para que la app web use la sesión.', ['host' => $host ?: '—']), warn: true);

        // LOG_LEVEL llega a los canales de archivo (single y daily).
        $this->check(config('logging.channels.single.level') !== 'debug', 'LOG_LEVEL', __('En warning o error: debug llena el disco.'), warn: true);
        $this->check(app()->configurationIsCached(), __('Caché de configuración'), __('Corré php artisan config:cache (lo hace actualizar.sh).'), warn: true);
    }

    private function checkMail(): void
    {
        $mailer = (string) config('mail.default');
        $this->check(! in_array($mailer, ['log', 'array'], true), 'MAIL_MAILER', __('Con «:mailer» no sale ningún correo.', ['mailer' => $mailer]));

        if ($mailer === 'resend') {
            $this->check(filled(config('services.resend.key')), 'RESEND_API_KEY', __('Falta la clave de Resend.'));
        }

        $from = (string) config('mail.from.address');
        $this->check($from !== '' && ! Str::endsWith($from, ['@example.com', '@demo.test']), 'MAIL_FROM_ADDRESS', __('Una dirección del dominio verificado en el proveedor (es «:from»).', ['from' => $from ?: '—']));

        $support = trim((string) config('support.email'));
        $this->check(filter_var($support, FILTER_VALIDATE_EMAIL) !== false, 'SUPPORT_EMAIL', __('Sin buzón, los pedidos de soporte se ven solo en el panel.'), warn: true);
    }

    private function checkServices(): void
    {
        $this->check(config('queue.default') !== 'sync', 'QUEUE_CONNECTION', __('Sync manda los correos y push dentro de cada pedido: usá database con el servicio de la cola.'));
        $this->check(! config('payments.simulator'), 'PAYMENTS_SIMULATOR', __('Apagado: en producción no cobra aunque esté prendido, pero confunde.'));

        $fcm = (string) config('services.fcm.credentials');
        $this->check($fcm !== '' && is_readable($fcm), 'FCM_CREDENTIALS', $fcm === '' ? __('Sin push: los avisos salen solo por correo.') : __('No se puede leer :path.', ['path' => $fcm]), warn: true);
        $this->check(filled(config('platform.bank.account')), 'PLATFORM_BANK_ACCOUNT', __('Sin cuenta, las administradoras no ven cómo pagar el plan por transferencia.'), warn: true);
    }

    private function checkDatabase(Migrator $migrator): void
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $exception) {
            $this->check(false, __('Base de datos'), __('No conecta: :message', ['message' => Str::limit($exception->getMessage(), 120)]));

            return;
        }

        $this->check(true, __('Base de datos'), '');

        if (! $migrator->repositoryExists()) {
            $this->check(false, __('Migraciones'), __('La base está vacía: corré php artisan migrate --force.'));

            return;
        }

        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
        $pending = array_diff(array_keys($files), $migrator->getRepository()->getRan());
        $this->check($pending === [], __('Migraciones'), trans_choice('{0} Al día.|{1} Falta 1: :list|[2,*] Faltan :count: :list', count($pending), ['count' => count($pending), 'list' => Str::limit(implode(', ', $pending), 120)]));

        $demo = User::query()->where('email', 'like', '%@demo.test')->count();
        $this->check($demo === 0, __('Cuentas de la demo'), trans_choice('{0} Ninguna.|{1} Hay 1 cuenta @demo.test con contraseña conocida: borrala.|[2,*] Hay :count cuentas @demo.test con contraseña conocida: es una base de demo.', $demo, ['count' => $demo]));
        $this->check(User::query()->where('is_superadmin', true)->exists(), __('Superadmin'), __('Creá la cuenta con php artisan plataforma:crear-superadmin.'), warn: true);
    }

    private function checkFiles(): void
    {
        foreach (['storage/app/private' => storage_path('app/private'), 'storage/framework' => storage_path('framework'), 'storage/logs' => storage_path('logs'), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $path) {
            $this->check(is_dir($path) && is_writable($path), $label, __('Tiene que poder escribir el usuario que corre esto (y el grupo www-data).'));
        }
    }

    private function check(bool $passed, string $label, string $detail, bool $warn = false): void
    {
        $this->results[] = [$passed ? 'ok' : ($warn ? 'warn' : 'error'), $label, $passed ? '' : $detail];
    }
}
