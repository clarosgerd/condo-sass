<?php

declare(strict_types=1);

namespace App\Modules\Exports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Exports\Actions\QueueExport;
use App\Modules\Exports\Actions\WriteExport;
use App\Modules\Exports\Models\Export;
use App\Modules\Exports\Support\ExportFiles;
use App\Modules\Exports\Support\ExportWriter;
use App\Shared\Export\ExportFormat;
use App\Shared\Export\ExportRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * J1 (BIL-15, PLT-02): exportar un listado con los filtros de la pantalla. Hasta SYNC_MAX_ROWS filas
 * se baja en el momento; más, va a la cola y se avisa por correo. "Exportaciones" muestra las
 * propias de los últimos días.
 */
final class ExportController extends Controller
{
    /** Hasta cuántas filas se baja en el momento (config exports.sync_max_rows). */
    public const int SYNC_MAX_ROWS = 1_000;

    /** Lo que no es filtro del listado. */
    private const array IGNORED = ['format', 'page', 'per_page'];

    public function index(Request $request): Response
    {
        $exports = Export::query()
            ->where('user_id', $request->user()?->id)
            ->latest()->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('condominium/exports/index', [
            'exports' => $exports->map(fn (Export $export) => [
                'id' => $export->id,
                'title' => $export->title,
                'format' => $export->format->value,
                'format_label' => $export->format->label(),
                'status' => $export->status->value,
                'status_label' => $export->status->label(),
                'rows' => $export->rows,
                'created_at' => $export->created_at?->toIso8601String(),
                'expires_at' => $export->created_at?->addDays(Export::KEEP_DAYS)->toIso8601String(),
            ])->values(),
            'keep_days' => Export::KEEP_DAYS,
        ]);
    }

    public function create(Request $request, string $type, ExportRegistry $registry, WriteExport $write, QueueExport $queue): RedirectResponse|BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $registry->allows($type, $user), 403);

        $format = ExportFormat::tryFrom((string) $request->query('format')) ?? ExportFormat::Xlsx;
        $params = self::params($request);
        $export = $registry->make($type, $params);
        $count = $export->exportCount();

        $pdfMax = ExportWriter::pdfMaxRows();

        if ($format === ExportFormat::Pdf && $count > $pdfMax) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Son :count filas: demasiadas para un PDF (hasta :max). Filtrá el listado o exportalo a Excel.', [
                'count' => number_format($count, 0, ',', '.'), 'max' => number_format($pdfMax, 0, ',', '.'),
            ])]);

            return back();
        }

        if ($count > (int) config('exports.sync_max_rows', self::SYNC_MAX_ROWS)) {
            $queue->handle($user->id, $type, $export->exportTitle(), $format, $params);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Son :count filas: la preparamos aparte y te avisamos por correo. También la vas a encontrar en Exportaciones.', [
                'count' => number_format($count, 0, ',', '.'),
            ])]);

            return back();
        }

        $path = tempnam(sys_get_temp_dir(), 'export');
        abort_if($path === false, 500);
        $write->handle($export, $format, $path);

        return response()->download($path, ExportFiles::name($export->exportTitle(), $format), ['Content-Type' => $format->mimeType()])
            ->deleteFileAfterSend();
    }

    public function download(Export $export): StreamedResponse
    {
        $disk = Storage::disk(ExportFiles::DISK);
        abort_unless($export->file_path !== null && $disk->exists($export->file_path), 404);

        return $disk->download($export->file_path, (string) $export->file_name, ['Content-Type' => $export->format->mimeType()]);
    }

    /**
     * Los filtros de la URL (texto o listas de texto), sin página ni formato.
     *
     * @return array<string, string|list<string>>
     */
    private static function params(Request $request): array
    {
        $params = [];

        foreach ($request->query() as $key => $value) {
            if (! is_string($key) || in_array($key, self::IGNORED, true)) {
                continue;
            }

            if (is_string($value)) {
                $params[$key] = mb_substr($value, 0, 200);
            } elseif (is_array($value)) {
                $params[$key] = array_values(array_map(fn ($item) => mb_substr((string) $item, 0, 200), array_filter($value, is_scalar(...))));
            }
        }

        return $params;
    }
}
