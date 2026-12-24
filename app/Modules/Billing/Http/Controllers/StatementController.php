<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\CloseStatement;
use App\Modules\Billing\Actions\DeleteStatement;
use App\Modules\Billing\Actions\ImportStatement;
use App\Modules\Billing\Actions\ReopenStatement;
use App\Modules\Billing\Actions\SaveBankFeeRule;
use App\Modules\Billing\Actions\UploadStatementFile;
use App\Modules\Billing\Enums\TreasuryKind;
use App\Modules\Billing\Http\Requests\StatementImportRequest;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Models\BankStatementMatch;
use App\Modules\Billing\Models\Treasury;
use App\Modules\Billing\Support\BankFees;
use App\Modules\Billing\Support\ExpenseOptions;
use App\Modules\Billing\Support\ReceiptFiles;
use App\Modules\Billing\Support\StatementFile;
use App\Modules\Billing\Support\StatementMapping;
use App\Modules\Billing\Support\StatementMatches;
use App\Modules\Billing\Support\StatementMovements;
use App\Modules\Billing\Support\StatementReconciliation;
use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Billing\Support\Treasuries;
use App\Modules\Billing\Support\TreasuryBalances;
use App\Modules\Tenancy\Actions\ListBillableUnits;
use App\Shared\Http\ImportFileRequest;
use App\Shared\Import\Cells;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CO1 (CON-01): los extractos del banco de una cuenta bancaria. Se importan en dos pasos: subir el
 * archivo y elegir qué columna es cada dato (con una vista previa). Ver: billing.view; importar y
 * borrar: billing.manage.
 */
final class StatementController extends Controller
{
    public function index(Treasury $treasury): Response
    {
        abort_unless($treasury->kind === TreasuryKind::Bank, 404);

        return Inertia::render('condominium/billing/bank-statements/index', [
            'treasury' => ['id' => $treasury->id, 'name' => $treasury->name, 'is_active' => $treasury->is_active],
            'statements' => BankStatement::query()->where('treasury_id', $treasury->id)->with('importer:id,name')->withCount('lines')
                ->orderByDesc('period_to')->orderByDesc('id')->get()
                ->map(fn (BankStatement $statement): array => [
                    'id' => $statement->id,
                    'period_from' => $statement->period_from->toDateString(),
                    'period_to' => $statement->period_to->toDateString(),
                    'opening_balance' => $statement->opening_balance,
                    'closing_balance' => $statement->closing_balance,
                    'lines' => $statement->lines_count,
                    'duplicates' => $statement->duplicates,
                    'file_name' => $statement->file_name,
                    'imported_by' => $statement->importer?->name,
                    'created_at' => $statement->created_at?->toIso8601String(),
                    'closed_at' => $statement->closed_at?->toIso8601String(),
                ])->values(),
            'can' => ['import' => $treasury->is_active && Gate::allows('update', $treasury), 'update' => Gate::allows('update', $treasury)],
            'bank_fees' => [
                'account_id' => $treasury->bank_fee_account_id,
                'words' => BankFees::words($treasury),
                // «Gastos bancarios» es la opción sin elegir: no se repite en la lista.
                'accounts' => array_values(array_filter(ExpenseOptions::accounts(onlyActive: true), fn (array $option): bool => ! str_starts_with($option['label'], SystemAccounts::BANK_FEES.' · '))),
            ],
        ]);
    }

    /** CO3: la cuenta de egreso y las palabras de los gastos bancarios de esta cuenta. */
    public function bankFees(Request $request, Treasury $treasury, SaveBankFeeRule $save): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['nullable', 'integer'],
            'words' => ['nullable', 'string', 'max:1000'],
        ]);
        $save->handle($treasury, isset($data['account_id']) ? (int) $data['account_id'] : null, (string) ($data['words'] ?? ''));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Guardamos la regla de los gastos bancarios.')]);

        return back();
    }

    /** Primer paso: el archivo queda guardado y se pasa a elegir las columnas. */
    public function upload(ImportFileRequest $request, Treasury $treasury, UploadStatementFile $upload): RedirectResponse
    {
        $file = $request->importFile();
        $token = $upload->handle($treasury, $file, $file->getClientOriginalName());

        return to_route('condominium.billing.treasuries.statements.create', ['treasury' => $treasury->id, 'file' => $token, 'name' => $file->getClientOriginalName()]);
    }

    /** Segundo paso: la grilla del archivo, las columnas (las de la vez pasada, si hay) y la vista previa. */
    public function create(Request $request, Treasury $treasury, TenantContext $tenant): Response|RedirectResponse
    {
        abort_unless($treasury->kind === TreasuryKind::Bank, 404);
        $token = basename($request->string('file')->toString());
        $path = UploadStatementFile::folder($tenant->idOrFail()).'/'.$token;

        if ($token === '' || ! Storage::disk(ReceiptFiles::DISK)->exists($path)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('El archivo ya no está: subilo de nuevo.')]);

            return to_route('condominium.billing.treasuries.statements.index', $treasury);
        }

        $grid = StatementFile::grid($path);
        $width = max(array_map('count', $grid ?: [[]]));
        $mapping = $request->has('mapping') ? (array) $request->input('mapping') : ($treasury->statement_mapping ?? self::guess($grid));
        $preview = null;

        if ($request->has('mapping')) {
            try {
                $parsed = StatementFile::parse($grid, StatementMapping::from($mapping));
                $preview = [
                    'lines' => array_slice($parsed['lines'], 0, 10),
                    'count' => count($parsed['lines']),
                    'errors' => array_slice($parsed['errors'], 0, 10),
                    'credits' => array_sum(array_filter(array_column($parsed['lines'], 'amount'), fn (int $amount) => $amount > 0)),
                    'debits' => -array_sum(array_filter(array_column($parsed['lines'], 'amount'), fn (int $amount) => $amount < 0)),
                ];
            } catch (ValidationException $e) {
                $preview = ['lines' => [], 'count' => 0, 'errors' => array_values(array_map(fn ($messages) => (string) $messages[0], $e->errors())), 'credits' => 0, 'debits' => 0];
            }
        }

        return Inertia::render('condominium/billing/bank-statements/create', [
            'treasury' => ['id' => $treasury->id, 'name' => $treasury->name],
            'file' => $token,
            'file_name' => $request->string('name')->toString() ?: $token,
            'columns' => array_map(fn (int $index): string => StatementMapping::letter($index), range(0, max(0, $width - 1))),
            'rows' => array_map(fn (array $row): array => array_map(fn (mixed $cell): ?string => Cells::text(is_scalar($cell) ? $cell : null), $row), array_slice($grid, 0, StatementFile::PREVIEW_ROWS)),
            'total_rows' => count($grid),
            'mapping' => $mapping,
            'saved' => $treasury->statement_mapping !== null,
            'preview' => $preview,
        ]);
    }

    public function store(StatementImportRequest $request, Treasury $treasury, ImportStatement $import): RedirectResponse
    {
        Gate::authorize('update', $treasury);
        $statement = $import->handle(
            $treasury,
            $request->string('file')->toString(),
            $request->mapping(),
            $request->balance('opening_balance'),
            $request->balance('closing_balance'),
            $request->user()?->id,
            $request->string('file_name')->toString() ?: null,
        );

        $message = trans_choice('{1} Extracto importado: :count línea nueva.|[2,*] Extracto importado: :count líneas nuevas.', $statement->rows_read - $statement->duplicates, ['count' => $statement->rows_read - $statement->duplicates]);
        $fees = $statement->lines()->where('status', 'registered')->count();

        if ($fees > 0) {
            $message .= ' '.trans_choice('{1} Un gasto bancario se cargó solo.|[2,*] :count gastos bancarios se cargaron solos.', $fees, ['count' => $fees]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.billing.treasuries.statements.show', $statement);
    }

    public function show(BankStatement $statement, ListBillableUnits $units): Response
    {
        $statement->load(['treasury', 'importer:id,name', 'closer:id,name']);
        $treasury = $statement->treasury;
        $system = $treasury->opening_on !== null && $treasury->opening_on->lessThanOrEqualTo($statement->period_to)
            ? (TreasuryBalances::current($statement->period_to)[$treasury->id] ?? 0)
            : null;
        $lines = $statement->lines()->with('matches')->orderBy('posted_on')->orderBy('row')->get();
        $manage = Gate::allows('update', $statement) && ! $statement->isClosed();
        // CO2: cada movimiento de la cuenta, para mostrar lo cruzado y elegir lo que falta.
        $movements = collect(StatementMovements::all($treasury))->keyBy(fn (array $movement): string => StatementMovements::key($movement['type'], $movement['id']));
        $window = [$statement->period_from->subDays(31)->toDateString(), $statement->period_to->addDays(31)->toDateString()];

        return Inertia::render('condominium/billing/bank-statements/show', [
            'treasury' => ['id' => $treasury->id, 'name' => $treasury->name],
            'statement' => [
                'id' => $statement->id,
                'period_from' => $statement->period_from->toDateString(),
                'period_to' => $statement->period_to->toDateString(),
                'opening_balance' => $statement->opening_balance,
                'closing_balance' => $statement->closing_balance,
                'movements_total' => $statement->movements_total,
                // El archivo cuadra consigo mismo: saldo inicial + movimientos = saldo final.
                'file_difference' => $statement->opening_balance + $statement->movements_total - $statement->closing_balance,
                'rows_read' => $statement->rows_read,
                'duplicates' => $statement->duplicates,
                'file_name' => $statement->file_name,
                'imported_by' => $statement->importer?->name,
                'created_at' => $statement->created_at?->toIso8601String(),
                // El saldo de la cuenta en el sistema a la última fecha del extracto (sin cajas sin saldo inicial).
                'system_balance' => $system,
                'closed_at' => $statement->closed_at?->toIso8601String(),
                'closed_by' => $statement->closer?->name,
                'reopened_at' => $statement->reopened_at?->toIso8601String(),
                'reopen_reason' => $statement->reopen_reason,
            ],
            // CO2b: si cuadra con el sistema (la del cierre, si está cerrado).
            'reconciliation' => StatementReconciliation::current($statement),
            'lines' => $lines->map(fn (BankStatementLine $line): array => [
                'id' => $line->id,
                'row' => $line->row,
                'posted_on' => $line->posted_on->toDateString(),
                'description' => $line->description,
                'reference' => $line->reference,
                'amount' => $line->amount,
                'balance' => $line->balance,
                'status' => $line->status,
                'note' => $line->note,
                'matches' => $line->matches->map(fn (BankStatementMatch $match): array => [
                    'type' => $match->movement_type,
                    'id' => $match->movement_id,
                    'amount' => $match->amount,
                    'date' => $movements->get(StatementMovements::key($match->movement_type, $match->movement_id))['date'] ?? null,
                    'label' => $movements->get(StatementMovements::key($match->movement_type, $match->movement_id))['label'] ?? __('Movimiento ya no está en la cuenta'),
                ])->values(),
            ])->values(),
            'counts' => collect(['pending', 'proposed', 'matched', 'registered', 'ignored'])->mapWithKeys(fn (string $status): array => [$status => $lines->where('status', $status)->count()]),
            // Lo que se puede cruzar a mano: sin línea, de un mes antes a un mes después del extracto.
            'candidates' => $manage ? $movements->filter(fn (array $movement): bool => $movement['line_id'] === null && $movement['date'] >= $window[0] && $movement['date'] <= $window[1])
                ->map(fn (array $movement): array => ['type' => $movement['type'], 'id' => $movement['id'], 'date' => $movement['date'], 'amount' => $movement['amount'], 'label' => $movement['label'], 'detail' => $movement['detail'], 'reference' => $movement['reference']])
                ->values() : [],
            'options' => $manage ? [
                'accounts' => ExpenseOptions::accounts(onlyActive: true),
                'suppliers' => ExpenseOptions::suppliers(onlyActive: true),
                'units' => array_map(fn (array $unit): array => ['value' => $unit['id'], 'label' => $unit['code']], $units->handle()),
                'treasuries' => array_values(array_filter(Treasuries::forForms()['options'], fn (array $option): bool => $option['id'] !== $treasury->id)),
            ] : null,
            'can' => [
                'manage' => $manage,
                'close' => $manage,
                'reopen' => $statement->isClosed() && Gate::allows('update', $statement),
                'delete' => Gate::allows('delete', $statement) && ! $statement->isClosed() && $lines->every(fn (BankStatementLine $line): bool => in_array($line->status, StatementMatches::OPEN, true)),
            ],
        ]);
    }

    public function close(Request $request, BankStatement $statement, CloseStatement $close): RedirectResponse
    {
        $close->handle($statement, $request->user()?->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Conciliación cerrada.')]);

        return back();
    }

    public function reopen(Request $request, BankStatement $statement, ReopenStatement $reopen): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => __('Contá por qué se reabre.')]);
        $reopen->handle($statement, (string) $data['reason'], $request->user()?->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Conciliación reabierta.')]);

        return back();
    }

    public function destroy(BankStatement $statement, DeleteStatement $delete): RedirectResponse
    {
        $treasury = $statement->treasury_id;
        $delete->handle($statement);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Extracto borrado.')]);

        return to_route('condominium.billing.treasuries.statements.index', $treasury);
    }

    public function download(BankStatement $statement): StreamedResponse
    {
        $disk = Storage::disk(ReceiptFiles::DISK);
        abort_unless($statement->file_path !== '' && $disk->exists($statement->file_path), 404);

        return $disk->download($statement->file_path, $statement->file_name);
    }

    /**
     * Sin mapeo guardado: la primera fila que empieza con una fecha y esa columna como fecha.
     *
     * @param  list<list<mixed>>  $grid
     * @return array<string, mixed>
     */
    private static function guess(array $grid): array
    {
        foreach (array_slice($grid, 0, StatementFile::PREVIEW_ROWS) as $offset => $row) {
            foreach ($row as $index => $cell) {
                $text = Cells::date(is_string($cell) ? explode(' ', trim($cell))[0] : $cell);

                if ($text !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 && $text >= '2000-01-01') {
                    return ['first_row' => $offset + 1, 'date' => StatementMapping::letter($index), 'amounts' => 'split', 'decimal' => ','];
                }
            }
        }

        return ['first_row' => 1, 'amounts' => 'split', 'decimal' => ','];
    }
}
