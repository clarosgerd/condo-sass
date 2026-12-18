<?php

declare(strict_types=1);

namespace App\Modules\Community\Database\Seeders;

use App\Modules\Community\Actions\PublishAnnouncement;
use App\Modules\Community\Actions\SaveAnnouncement;
use App\Modules\Community\Actions\SaveDocument;
use App\Modules\Community\Enums\AnnouncementAudience;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Tenancy\Actions\ListBlocks;
use App\Modules\Tenancy\Actions\RunForEachCondominium;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use RuntimeException;
use SplFileInfo;

/**
 * J5: datos de ejemplo de comunidad. Corre después de TenancyDemoSeeder.
 *
 * - I2: en cada condominio, dos comunicados publicados para todos (la asamblea y un corte de agua),
 *   uno para el primer bloque y un borrador sin publicar.
 * - I3: el reglamento interno (lo ven todos los residentes y el directorio), el acta de la última
 *   asamblea (propietarios y directorio) y el balance de noviembre (directorio y contador).
 *
 * Idempotente: si el condominio ya tiene comunicados o documentos, no los repite.
 */
final class CommunityDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, SaveAnnouncement $save, PublishAnnouncement $publish, ListBlocks $blocks, SaveDocument $document): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Los datos de ejemplo no se cargan en producción.');
        }

        $forEach->handle(function () use ($save, $publish, $blocks, $document): void {
            if (! Announcement::query()->exists()) {
                $this->announcements($save, $publish, $blocks->handle()[0] ?? null);
            }

            if (! Document::query()->exists()) {
                $this->documents($document);
            }
        });
    }

    private function announcements(SaveAnnouncement $save, PublishAnnouncement $publish, ?string $block): void
    {
        $all = ['audience' => AnnouncementAudience::All, 'audience_value' => null];

        $items = [
            ['Asamblea ordinaria de fin de año', "Convocamos a la asamblea ordinaria el sábado 10 de enero a las 10:00, en el salón social.\n\nOrden del día: rendición de cuentas de 2026, presupuesto de 2027 y elección del directorio.", $all, true],
            ['Corte de agua programado', "El martes 22 de diciembre, de 9:00 a 13:00, se corta el agua por la limpieza de tanques.\n\nTe recomendamos guardar agua la noche anterior.", $all, true],
            ['Borrador: horario de fiestas', 'Horario de la administración entre el 24 de diciembre y el 2 de enero.', $all, false],
        ];

        if ($block !== null) {
            $items[] = ['Mantenimiento del ascensor', "El jueves 17 se revisa el ascensor del bloque {$block}. Va a estar fuera de servicio de 14:00 a 17:00.", ['audience' => AnnouncementAudience::Block, 'audience_value' => $block], true];
        }

        foreach ($items as [$title, $body, $audience, $published]) {
            $announcement = $save->handle(null, ['title' => $title, 'body' => $body, ...$audience]);

            if ($published) {
                $publish->handle($announcement);
            }
        }
    }

    private function documents(SaveDocument $save): void
    {
        $residents = [CondominiumRole::Owner->value, CondominiumRole::Tenant->value, CondominiumRole::Board->value];

        $items = [
            ['Reglamento interno', DocumentCategory::Rules, $residents, 'reglamento-interno.pdf', 'Reglamento interno del condominio. Uso de áreas comunes, mascotas, ruidos y mudanzas.'],
            ['Acta de asamblea de noviembre', DocumentCategory::Minutes, [CondominiumRole::Owner->value, CondominiumRole::Board->value], 'acta-asamblea-noviembre.pdf', 'Acta de la asamblea extraordinaria del 15 de noviembre de 2026.'],
            ['Balance de noviembre', DocumentCategory::Financial, [CondominiumRole::Board->value, CondominiumRole::Accountant->value], 'balance-noviembre.pdf', 'Ingresos y egresos del condominio en noviembre de 2026.'],
        ];

        foreach ($items as [$title, $category, $roles, $name, $text]) {
            $file = tempnam(sys_get_temp_dir(), 'demo');

            if ($file === false) {
                continue;
            }

            try {
                file_put_contents($file, Pdf::loadHTML('<h1>'.e($title).'</h1><p>'.e($text).'</p><p>Documento de ejemplo.</p>')->output());
                $save->handle(null, ['title' => $title, 'category' => $category, 'roles' => $roles], ['file' => new SplFileInfo($file), 'name' => $name]);
            } finally {
                @unlink($file);
            }
        }
    }
}
