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
use App\Modules\Tenancy\Support\DemoDates;
use App\Modules\Tenancy\Support\DemoSeeding;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use SplFileInfo;

/**
 * J5: datos de ejemplo de comunidad. Corre después de TenancyDemoSeeder.
 *
 * - I2: en cada condominio, dos comunicados publicados para todos (la asamblea y un corte de agua),
 *   uno para el primer bloque y un borrador sin publicar.
 * - I3: el reglamento interno (lo ven todos los residentes y el directorio), el acta de la última
 *   asamblea (propietarios y directorio) y el balance del mes pasado (directorio y contador).
 *
 * Idempotente: si el condominio ya tiene comunicados o documentos, no los repite.
 */
final class CommunityDemoSeeder extends Seeder
{
    public function run(RunForEachCondominium $forEach, SaveAnnouncement $save, PublishAnnouncement $publish, ListBlocks $blocks, SaveDocument $document): void
    {
        DemoSeeding::guard();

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

        // SP7: las fechas, relativas a hoy (DemoDates), así los avisos no envejecen.
        // "sábado 10 de enero"; al principio de la frase, "El martes 22 de diciembre".
        $day = fn (CarbonImmutable $date, bool $first = false): string => ($first ? 'El ' : '').$date->settings(['locale' => 'es'])->translatedFormat('l j \\d\\e F');
        $assembly = DemoDates::month(1)->addDays(8)->next(CarbonImmutable::SATURDAY);
        $waterCut = DemoDates::today()->addDays(6);

        $items = [
            ['Asamblea ordinaria', 'Convocamos a la asamblea ordinaria el '.$day($assembly)." a las 10:00, en el salón social.\n\nOrden del día: rendición de cuentas, presupuesto del año y elección del directorio.", $all, true],
            ['Corte de agua programado', $day($waterCut, true).", de 9:00 a 13:00, se corta el agua por la limpieza de tanques.\n\nTe recomendamos guardar agua la noche anterior.", $all, true],
            ['Borrador: horario de feriados', 'Horario de la administración en los feriados de '.DemoDates::monthName(1).'.', $all, false],
        ];

        if ($block !== null) {
            $items[] = ['Mantenimiento del ascensor', $day(DemoDates::today()->next(CarbonImmutable::THURSDAY), true)." se revisa el ascensor del bloque {$block}. Va a estar fuera de servicio de 14:00 a 17:00.", ['audience' => AnnouncementAudience::Block, 'audience_value' => $block], true];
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
        // SP7: el acta y el balance son del mes pasado.
        $last = DemoDates::monthName(-1);
        $year = DemoDates::month(-1)->format('Y');

        $items = [
            ['Reglamento interno', DocumentCategory::Rules, $residents, 'reglamento-interno.pdf', 'Reglamento interno del condominio. Uso de áreas comunes, mascotas, ruidos y mudanzas.'],
            ['Acta de asamblea de '.$last, DocumentCategory::Minutes, [CondominiumRole::Owner->value, CondominiumRole::Board->value], 'acta-asamblea-'.$last.'.pdf', 'Acta de la asamblea extraordinaria del 15 de '.$last.' de '.$year.'.'],
            ['Balance de '.$last, DocumentCategory::Financial, [CondominiumRole::Board->value, CondominiumRole::Accountant->value], 'balance-'.$last.'.pdf', 'Ingresos y egresos del condominio en '.$last.' de '.$year.'.'],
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
