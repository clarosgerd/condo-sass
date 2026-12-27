<?php

declare(strict_types=1);

namespace App\Modules\Community\Support;

/**
 * Los mensajes con los que arranca cada condominio, según los que ya manda la administración del piloto
 * (16-whatsapp-backlog.md). Lo que va entre corchetes se completa antes de abrir WhatsApp; algunos datos
 * los pone el sistema (MessageData). Los asteriscos son la negrita de WhatsApp.
 *
 * Cambiarlos acá no toca los condominios que ya existen: cada uno edita los suyos.
 */
final class DefaultMessageTemplates
{
    /** WP1: el recordatorio de deuda a una persona, que se abre desde el estado de deudas. */
    public const string DEBT_REMINDER = 'debt_reminder';

    /**
     * WP1 (BIL-16): el mensaje privado al responsable de pago de una vivienda en mora. Lo completa el
     * sistema con los datos de esa vivienda (DebtReminder); va a una persona, nunca a un grupo.
     *
     * @return array{key: string, topic: string, title: string, body: string}
     */
    public static function debtReminder(): array
    {
        return [
            'key' => self::DEBT_REMINDER,
            'topic' => 'Pagos',
            'title' => 'Recordatorio de deuda (a una persona)',
            'body' => "Hola, *[nombre]*.\n\nLe escribimos de la administración de *[condominio]* por la vivienda *[vivienda]*."
                ."\n\n*Vencido:* [vencido] ([meses])\n*Multas impagas:* [multas]\n*Deuda total:* [deuda total]"
                ."\n\nLe pedimos regularizar el pago a la brevedad."
                ."\n\n*DATOS PARA EL PAGO*\n*Banco:* [banco]\n*Cuenta:* [cuenta]\n*A nombre de:* [titular]"
                ."\n\nVea el detalle y avise su pago, con el comprobante, en:\n[enlace de pagos]"
                ."\n\nSi ya realizó su pago, no tome en cuenta este mensaje.",
        ];
    }

    /**
     * @return list<array{topic: string, title: string, body: string}>
     */
    public static function all(): array
    {
        return [
            ['topic' => 'Pagos', 'title' => 'Recordatorio de expensas', 'body' => self::payment(
                "📢 *RECORDATORIO DE PAGO DE EXPENSAS*\n\nSe recuerda a todos los habitantes de *[condominio]* que el *[fecha de vencimiento]* vence el plazo para el pago de la expensa de *[mes]*.",
                '*¡Evite multas y pague a tiempo!*',
            )],
            ['topic' => 'Pagos', 'title' => 'Vence hoy', 'body' => self::payment(
                "🚨 *VENCIMIENTO HOY* 🚨\n📢 *RECORDATORIO DE PAGO DE EXPENSAS*\n\nSe recuerda a todos los habitantes de *[condominio]* que hoy, *[fecha de hoy]*, vence el plazo para el pago de la expensa de *[mes]*.",
                '*¡Evite multas y pague a tiempo!*',
            )],
            ['topic' => 'Pagos', 'title' => 'Plazo vencido', 'body' => self::payment(
                "📢 *PLAZO DE PAGO VENCIDO*\n\nSe informa a los habitantes de *[condominio]* que venció el plazo para el pago de la expensa de *[mes]*. A quienes tengan el pago pendiente, les pedimos regularizarlo a la brevedad.",
                'Si ya realizó su pago, no tome en cuenta este mensaje.',
            )],
            ['topic' => 'Agua', 'title' => 'Corte por limpieza de tanques', 'body' => "*COMUNICADO IMPORTANTE - CORTE DE AGUA*\n\nSe comunica a todos los habitantes de *[condominio]* que el *[fecha]* se realizará la *limpieza de los depósitos de agua potable*, a cargo de la empresa *[empresa]*.\n\nPor tanto, tendremos un *CORTE DE AGUA* en [bloques]:\n\n🕐 *Desde las [hora de inicio] hasta las [hora de fin].*\n\nSe ruega tomar las previsiones necesarias y almacenar agua con anticipación.\n\nGracias por su atención y comprensión."],
            ['topic' => 'Agua', 'title' => 'Avance', 'body' => "Buenas tardes.\n\nSe está esperando la carga de los tanques, hasta que lleguen a un nivel óptimo para abastecer [bloques].\n\nSe prevé habilitar las bombas y el suministro de agua a las *[hora]*."],
            ['topic' => 'Agua', 'title' => 'Suministro restablecido', 'body' => "*COMUNICADO*\n\nLa limpieza de tanques, a cargo de la empresa [empresa], concluyó con éxito.\n\nSe está habilitando el suministro de agua en [bloques]. Les pedimos verificar llaves, grifos, lavadoras y duchas, para evitar fugas de agua.\n\n¡Gracias por su paciencia!"],
            ['topic' => 'Arreglos', 'title' => 'Fuera de servicio', 'body' => "*COMUNICADO*\n\nSe informa que está fuera de servicio: *[equipo o lugar]*.\n\nYa se avisó al técnico. Les informaremos cuando esté solucionado.\n\nGracias por su comprensión."],
            ['topic' => 'Arreglos', 'title' => 'Avance', 'body' => "El técnico está trabajando en: *[equipo o lugar]*.\n\nSe prevé que vuelva a funcionar a las *[hora]*."],
            ['topic' => 'Arreglos', 'title' => 'Solucionado', 'body' => "Se informa que ya funciona con normalidad: *[equipo o lugar]*.\n\n¡Gracias por su paciencia!"],
            ['topic' => 'Luz', 'title' => 'Corte programado', 'body' => "*COMUNICADO IMPORTANTE - CORTE DE LUZ*\n\nSe comunica que el *[fecha]* habrá un corte de luz en [bloques].\n\n🕐 *Desde las [hora de inicio] hasta las [hora de fin].*\n\nGracias por su atención y comprensión."],
            ['topic' => 'Convivencia', 'title' => 'Volumen de la música', 'body' => "Estimados vecinos:\n\nLes recordamos mantener un volumen moderado, sobre todo después de las *[hora]*, para cuidar el descanso de todos.\n\nGracias por su colaboración."],
            ['topic' => 'Convivencia', 'title' => 'Mascotas', 'body' => "Estimados vecinos:\n\nLes pedimos llevar a sus mascotas *con correa* en las áreas comunes y recoger lo que ensucien.\n\nGracias por su colaboración."],
        ];
    }

    private static function payment(string $opening, string $closing): string
    {
        return $opening."\n\n".$closing
            ."\n\n*DATOS PARA EL PAGO*\n*Banco:* [banco]\n*Cuenta:* [cuenta]\n*A nombre de:* [titular]"
            ."\n\nVea su monto y avise su pago, con el comprobante, en:\n[enlace de pagos]";
    }
}
