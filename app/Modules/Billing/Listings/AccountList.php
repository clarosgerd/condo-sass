<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listings;

use App\Modules\Billing\Enums\AccountType;
use App\Modules\Billing\Models\Account;
use App\Shared\Export\ColumnType;
use App\Shared\Export\Exportable;
use App\Shared\Export\ExportColumn;
use App\Shared\Http\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * E1, J1: el catálogo de cuentas (filtro por tipo). Lo usan la pantalla y la exportación.
 */
final class AccountList implements Exportable
{
    public readonly Listing $listing;

    public readonly ?AccountType $type;

    public function __construct(Request $request)
    {
        $this->listing = Listing::fromRequest($request, [
            'code' => 'code',
            'name' => 'name',
            'type' => 'type',
        ], defaultSort: 'code');
        $this->type = AccountType::tryFrom((string) $request->query('type', ''));
    }

    /**
     * @return Builder<Account>
     */
    public function query(): Builder
    {
        $query = Account::query()
            ->when($this->type !== null, fn ($query) => $query->where('type', $this->type))
            // Las de sistema primero.
            ->orderByDesc('is_system');

        $this->listing->search($query, ['code', 'name']);
        $this->listing->sort($query)->orderBy('id');

        return $query;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function filters(): array
    {
        return [...$this->listing->filters(), 'type' => $this->type?->value];
    }

    public function exportTitle(): string
    {
        return __('Cuentas');
    }

    public function exportFilters(): array
    {
        return ListFilters::of($this->listing, [
            $this->type !== null ? __('Tipo: :type', ['type' => $this->type->label()]) : null,
        ]);
    }

    public function exportColumns(): array
    {
        return [
            new ExportColumn(__('Código')),
            new ExportColumn(__('Nombre')),
            new ExportColumn(__('Tipo')),
            new ExportColumn(__('Día de vencimiento'), ColumnType::Integer),
            new ExportColumn(__('Estado')),
        ];
    }

    public function exportCount(): int
    {
        return $this->query()->count();
    }

    public function exportRows(): iterable
    {
        foreach ($this->query()->lazy(500) as $account) {
            yield [
                $account->code,
                $account->name,
                $account->type->label(),
                $account->due_day,
                $account->is_active ? __('Activa') : __('Inactiva'),
            ];
        }
    }
}
