<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Actions\MatchLine;
use App\Modules\Billing\Actions\ProposeMatches;
use App\Modules\Billing\Actions\RegisterFromStatementLine;
use App\Modules\Billing\Actions\ResolveStatementLine;
use App\Modules\Billing\Models\BankStatement;
use App\Modules\Billing\Models\BankStatementLine;
use App\Modules\Billing\Support\StatementMovements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * CO2 (CON-02 … CON-04): el cruce de las líneas de un extracto, con billing.manage. Todo vuelve a
 * la página del extracto.
 */
final class StatementLineController extends Controller
{
    public function propose(BankStatement $statement, ProposeMatches $propose): RedirectResponse
    {
        $count = $propose->handle($statement);

        return $this->back($count === 0
            ? __('No encontramos movimientos que calcen con las líneas por revisar.')
            : trans_choice('{1} Una línea quedó propuesta: revisala.|[2,*] :count líneas quedaron propuestas: revisalas.', $count, ['count' => $count]));
    }

    public function match(Request $request, BankStatement $statement, BankStatementLine $line, MatchLine $match): RedirectResponse
    {
        $data = $request->validate([
            'movements' => ['required', 'array', 'min:1', 'max:100'],
            'movements.*.type' => ['required', Rule::in(StatementMovements::TYPES)],
            'movements.*.id' => ['required', 'integer'],
        ], ['movements.required' => __('Elegí al menos un movimiento.')]);

        /** @var list<array{type: string, id: int|string}> $movements */
        $movements = $data['movements'];
        $match->handle($line, array_map(fn (array $movement): array => ['type' => $movement['type'], 'id' => (int) $movement['id']], $movements), $request->user()?->id);

        return $this->back(__('Línea conciliada.'));
    }

    public function confirm(Request $request, BankStatement $statement, BankStatementLine $line, ResolveStatementLine $resolve): RedirectResponse
    {
        $resolve->handle($line, 'confirm', $request->user()?->id);

        return $this->back(__('Línea conciliada.'));
    }

    public function reject(BankStatement $statement, BankStatementLine $line, ResolveStatementLine $resolve): RedirectResponse
    {
        $resolve->handle($line, 'reject');

        return $this->back(__('Propuesta descartada: la línea quedó por revisar.'));
    }

    public function ignore(Request $request, BankStatement $statement, BankStatementLine $line, ResolveStatementLine $resolve): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']], ['note.required' => __('Contá por qué no corresponde.')]);
        $resolve->handle($line, 'ignore', $request->user()?->id, (string) $data['note']);

        return $this->back(__('Línea marcada como que no corresponde.'));
    }

    public function register(Request $request, BankStatement $statement, BankStatementLine $line, RegisterFromStatementLine $register): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['expense', 'payment', 'transfer'])],
            'account_id' => ['nullable', 'integer', 'required_if:kind,expense'],
            'supplier_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:255'],
            'unit_id' => ['nullable', 'integer', 'required_if:kind,payment'],
            'treasury_id' => ['nullable', 'integer', 'required_if:kind,transfer'],
        ], [
            'account_id.required_if' => __('Elegí la cuenta del egreso.'),
            'unit_id.required_if' => __('Elegí la vivienda.'),
            'treasury_id.required_if' => __('Elegí la otra caja.'),
        ]);

        $register->handle($line, [
            'kind' => (string) $data['kind'],
            'account_id' => isset($data['account_id']) ? (int) $data['account_id'] : null,
            'supplier_id' => isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            'description' => isset($data['description']) ? (string) $data['description'] : null,
            'unit_id' => isset($data['unit_id']) ? (int) $data['unit_id'] : null,
            'treasury_id' => isset($data['treasury_id']) ? (int) $data['treasury_id'] : null,
        ], $request->user()?->id);

        return $this->back(__('Movimiento registrado y línea conciliada.'));
    }

    public function undo(BankStatement $statement, BankStatementLine $line, ResolveStatementLine $resolve): RedirectResponse
    {
        $resolve->handle($line, 'undo');

        return $this->back(__('La línea volvió a por revisar.'));
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
