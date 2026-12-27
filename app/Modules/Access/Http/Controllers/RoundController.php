<?php

declare(strict_types=1);

namespace App\Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Access\Actions\SaveRoundCheckpoint;
use App\Modules\Access\Actions\SaveRoundSchedule;
use App\Modules\Access\Http\Requests\RoundCheckpointRequest;
use App\Modules\Access\Http\Requests\RoundScheduleRequest;
use App\Modules\Access\Models\RoundCheckpoint;
use App\Modules\Access\Models\RoundSchedule;
use App\Modules\Access\Support\InvitationQr;
use App\Modules\Access\Support\RoundBoard;
use App\Modules\Tenancy\Actions\DescribeActiveCondominium;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RD1 (ACC-17): las pantallas de rondas. Supervisión (cómo quedó cada vuelta de un día), la del
 * guardia (escanear los puntos) y la de configurar puntos y horarios. La autorización va en cada
 * ruta (`can:`).
 */
final class RoundController extends Controller
{
    public function __construct(private readonly DescribeActiveCondominium $condominium) {}

    public function index(Request $request): Response
    {
        $timezone = $this->condominium->handle()['timezone'];
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $day = self::date($request->query('date')) ?? $today;

        return Inertia::render('condominium/access/rounds/index', [
            ...RoundBoard::day($day, $timezone),
            'date' => $day->toDateString(),
            'today' => $today->toDateString(),
            'can_manage' => Gate::allows('manage', RoundCheckpoint::class),
        ]);
    }

    public function scan(): Response
    {
        return Inertia::render('condominium/access/rounds/scan', RoundBoard::desk($this->condominium->handle()['timezone']));
    }

    public function setup(): Response
    {
        return Inertia::render('condominium/access/rounds/setup', [
            'checkpoints' => RoundCheckpoint::query()->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (RoundCheckpoint $checkpoint): array => [
                    'id' => $checkpoint->id,
                    'name' => $checkpoint->name,
                    'hint' => $checkpoint->hint,
                    'is_active' => $checkpoint->is_active,
                ])->values(),
            'schedules' => RoundSchedule::query()->orderByDesc('is_active')->orderBy('starts_at')->orderBy('name')->get()
                ->map(fn (RoundSchedule $schedule): array => [
                    'id' => $schedule->id,
                    'name' => $schedule->name,
                    'starts_at' => substr($schedule->starts_at, 0, 5),
                    'ends_at' => substr($schedule->ends_at, 0, 5),
                    'every_minutes' => $schedule->every_minutes,
                    'days' => $schedule->days,
                    'checkpoint_ids' => $schedule->checkpoint_ids,
                    'is_active' => $schedule->is_active,
                ])->values(),
        ]);
    }

    /** Los carteles con el QR de cada punto activo, para imprimir y pegar. */
    public function print(): Response
    {
        return Inertia::render('condominium/access/rounds/print', [
            'condominium' => $this->condominium->handle()['name'],
            'checkpoints' => RoundCheckpoint::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (RoundCheckpoint $checkpoint): array => [
                    'id' => $checkpoint->id,
                    'name' => $checkpoint->name,
                    'hint' => $checkpoint->hint,
                    'qr' => InvitationQr::dataUri($checkpoint->qrContent()),
                ])->values(),
        ]);
    }

    public function storeCheckpoint(RoundCheckpointRequest $request, SaveRoundCheckpoint $save): RedirectResponse
    {
        $save->handle(null, $request->checkpointData());

        return $this->saved(__('Punto guardado.'));
    }

    public function updateCheckpoint(RoundCheckpointRequest $request, RoundCheckpoint $roundCheckpoint, SaveRoundCheckpoint $save): RedirectResponse
    {
        $save->handle($roundCheckpoint, $request->checkpointData());

        return $this->saved(__('Punto guardado.'));
    }

    public function storeSchedule(RoundScheduleRequest $request, SaveRoundSchedule $save): RedirectResponse
    {
        $save->handle(null, $request->scheduleData());

        return $this->saved(__('Ronda guardada.'));
    }

    public function updateSchedule(RoundScheduleRequest $request, RoundSchedule $roundSchedule, SaveRoundSchedule $save): RedirectResponse
    {
        $save->handle($roundSchedule, $request->scheduleData());

        return $this->saved(__('Ronda guardada.'));
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.access.rounds.setup');
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)?->startOfDay();
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
