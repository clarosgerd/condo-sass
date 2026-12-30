<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * J2 (PLT-01): los tipos de aviso que cada persona puede prender o apagar, por canal (correo y push).
 * Las invitaciones y el acceso a la cuenta no están acá: no se pueden apagar.
 */
enum NotificationType: string
{
    case Charges = 'charges';
    case Payments = 'payments';
    case PaymentRequests = 'payment_requests';
    case LateFees = 'late_fees';
    case Announcements = 'announcements';
    case Visits = 'visits';
    case Tasks = 'tasks';
    case Reservations = 'reservations';
    case Exports = 'exports';
    case Staff = 'staff';
    case Polls = 'polls';
    case Meetings = 'meetings';
    case Rounds = 'rounds';

    public function label(): string
    {
        return match ($this) {
            self::Charges => __('Cargos nuevos'),
            self::Payments => __('Abonos y recibos'),
            self::PaymentRequests => __('Solicitudes de pago'),
            self::LateFees => __('Recordatorios de mora'),
            self::Announcements => __('Comunicados'),
            self::Visits => __('Visitas'),
            self::Tasks => __('Tareas y solicitudes'),
            self::Reservations => __('Reservas'),
            self::Exports => __('Exportaciones listas'),
            self::Staff => __('Personal'),
            self::Polls => __('Votaciones'),
            self::Meetings => __('Reuniones'),
            self::Rounds => __('Rondas de portería'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Charges => __('Cuando se generan cargos para tus unidades.'),
            self::Payments => __('Cuando la administración registra un abono de tus unidades.'),
            self::PaymentRequests => __('La respuesta a los pagos que avisás y, si cobrás, las solicitudes nuevas, los pagos por QR en revisión y el vencimiento del QR.'),
            self::LateFees => __('Cuando un cargo vence sin pagarse y genera una multa.'),
            self::Announcements => __('Los comunicados de la administración.'),
            self::Visits => __('Cuando portería registra el ingreso de tu visita.'),
            self::Tasks => __('La respuesta a las solicitudes que enviás y, si trabajás en las tareas, las que te asignan, sus comentarios y vencimientos.'),
            self::Reservations => __('La respuesta a las reservas que pedís y si la administración cancela una tuya; si administrás, los pedidos nuevos y las cancelaciones de los residentes.'),
            self::Exports => __('Cuando una exportación grande está lista para bajar.'),
            self::Staff => __('Si administrás el personal: documentos por vencer y turnos que quedan sin cubrir.'),
            self::Polls => __('Cuando se abre una votación en la que podés votar, y un recordatorio el día antes del cierre si todavía no votaste.'),
            self::Meetings => __('Cuando te convocan a una reunión, un recordatorio el día antes y cuando está el acta.'),
            self::Rounds => __('Si administrás portería: cuando una ronda programada no se hizo.'),
        };
    }

    /** Exportaciones solo por correo: el archivo se baja desde la web. */
    public function hasPush(): bool
    {
        return $this !== self::Exports;
    }
}
