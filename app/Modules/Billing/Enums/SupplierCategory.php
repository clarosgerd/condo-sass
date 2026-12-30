<?php

declare(strict_types=1);

namespace App\Modules\Billing\Enums;

/**
 * SD1 (ACC-21): el rubro de un proveedor, para agrupar los recomendados que ven los residentes.
 */
enum SupplierCategory: string
{
    case Plumbing = 'plumbing';
    case Electrical = 'electrical';
    case Gas = 'gas';
    case Locksmith = 'locksmith';
    case Cleaning = 'cleaning';
    case Gardening = 'gardening';
    case Painting = 'painting';
    case Masonry = 'masonry';
    case PestControl = 'pest_control';
    case Appliances = 'appliances';
    case Internet = 'internet';
    case Moving = 'moving';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Plumbing => __('Plomería'),
            self::Electrical => __('Electricidad'),
            self::Gas => __('Gas'),
            self::Locksmith => __('Cerrajería'),
            self::Cleaning => __('Limpieza'),
            self::Gardening => __('Jardinería'),
            self::Painting => __('Pintura'),
            self::Masonry => __('Albañilería'),
            self::PestControl => __('Fumigación'),
            self::Appliances => __('Electrodomésticos'),
            self::Internet => __('Internet y TV'),
            self::Moving => __('Mudanzas'),
            self::Other => __('Otro'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $category) => ['value' => $category->value, 'label' => $category->label()], self::cases());
    }
}
