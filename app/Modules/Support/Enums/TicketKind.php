<?php

declare(strict_types=1);

namespace App\Modules\Support\Enums;

/**
 * SP1 (PLT-08): de qué se trata el pedido.
 */
enum TicketKind: string
{
    case Question = 'question';
    case Bug = 'bug';
    case Change = 'change';

    public function label(): string
    {
        return match ($this) {
            self::Question => __('Consulta'),
            self::Bug => __('Falla'),
            self::Change => __('Pedido de cambio'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Question => __('No sabés cómo hacer algo.'),
            self::Bug => __('Algo no funciona o muestra un error.'),
            self::Change => __('Querés que el sistema haga algo distinto.'),
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label(), 'description' => $kind->description()], self::cases());
    }
}
