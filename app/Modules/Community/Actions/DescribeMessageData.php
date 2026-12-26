<?php

declare(strict_types=1);

namespace App\Modules\Community\Actions;

use App\Modules\Community\Support\MessageData;

/**
 * Los datos entre corchetes que el sistema completa solo (nombre del condominio, mes, cuenta
 * bancaria...), para los módulos que arman un mensaje para WhatsApp.
 */
final class DescribeMessageData
{
    public function __construct(private readonly MessageData $data) {}

    /**
     * @return array<string, string>
     */
    public function handle(): array
    {
        return $this->data->known();
    }
}
