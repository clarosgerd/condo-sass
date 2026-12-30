<?php

declare(strict_types=1);

namespace App\Modules\Support\Database\Seeders;

use App\Models\User;
use App\Modules\Support\Enums\TicketKind;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\Support\DemoSeeding;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * SP1 (PLT-08): dos pedidos de ejemplo de Gestora Andina: una consulta ya resuelta y una falla en curso,
 * con la respuesta del soporte. Sin avisos. Idempotente: si ya hay alguno, no hace nada.
 */
final class SupportDemoSeeder extends Seeder
{
    public function run(): void
    {
        DemoSeeding::guard();

        // SP3: la Demo no trae pedidos de soporte (los responde la plataforma, sin cuenta de ejemplo).
        if (DemoSeeding::active()) {
            return;
        }

        $admin = User::query()->where('email', DemoSeeding::email('admin'))->first();
        $support = User::query()->where('email', DemoSeeding::email('superadmin'))->first();
        $organization = DemoSeeding::organization();

        if ($admin === null || $support === null || $organization === null || SupportTicket::query()->exists()) {
            return;
        }

        $condominium = $organization->condominiums()->orderBy('id')->value('id');
        $now = CarbonImmutable::now();

        $this->ticket($organization->id, $condominium, $admin, [
            'kind' => TicketKind::Question, 'priority' => TicketPriority::Normal, 'subject' => '¿Cómo cargo las alícuotas de todas las viviendas juntas?',
            'page_url' => '/condominio/viviendas',
        ], [
            [$admin, false, 'Tenemos 48 departamentos y cargarlos de a uno lleva mucho. ¿Se puede desde un Excel?', $now->subDays(6)],
            [$support, true, 'Sí: en Viviendas → Importar bajás la plantilla, completás la columna «alícuota» y la subís. Si una fila tiene un error, te devolvemos un Excel con el detalle.', $now->subDays(6)->addHours(2)],
            [$admin, false, '¡Listo, funcionó! Gracias.', $now->subDays(5)],
        ], TicketStatus::Resolved, $support->id);

        $this->ticket($organization->id, $condominium, $admin, [
            'kind' => TicketKind::Bug, 'priority' => TicketPriority::High, 'subject' => 'El PDF del estado de deudas sale sin el logo',
            'page_url' => '/condominio/cobranza/abonos/estado-de-deudas',
        ], [
            [$admin, false, 'Desde ayer, al exportar el estado de deudas en PDF no aparece el logo del condominio. En Excel sale bien.', $now->subDay()],
            [$support, true, 'Gracias por avisar. Lo estamos revisando; te escribimos cuando esté corregido.', $now->subHours(20)],
        ], TicketStatus::InProgress);
    }

    /**
     * @param  array{kind: TicketKind, priority: TicketPriority, subject: string, page_url: string}  $data
     * @param  non-empty-list<array{0: User, 1: bool, 2: string, 3: CarbonImmutable}>  $messages
     */
    private function ticket(int $organizationId, ?int $condominiumId, User $opener, array $data, array $messages, TicketStatus $status, ?int $resolvedBy = null): void
    {
        $last = $messages[array_key_last($messages)];
        $ticket = SupportTicket::query()->create($data + [
            'organization_id' => $organizationId,
            'source_condominium_id' => $condominiumId,
            'opened_by' => $opener->id,
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0',
            'last_message_at' => $last[3],
        ]);

        foreach ($messages as [$author, $fromPlatform, $body, $at]) {
            $message = $ticket->messages()->make(['user_id' => $author->id, 'from_platform' => $fromPlatform, 'body' => $body]);
            $message->created_at = $at;
            $message->save();
        }

        $ticket->forceFill([
            'status' => $status,
            'last_from_platform' => $last[1],
            'resolved_at' => $status === TicketStatus::Resolved ? $last[3] : null,
            'resolved_by' => $status === TicketStatus::Resolved ? $resolvedBy : null,
            'created_at' => $messages[0][3],
        ])->save();
    }
}
