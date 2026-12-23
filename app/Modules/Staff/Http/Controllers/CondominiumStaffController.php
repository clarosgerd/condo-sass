<?php

declare(strict_types=1);

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\StaffAssignment;
use App\Modules\Staff\Support\StaffCalendar;
use Inertia\Inertia;
use Inertia\Response;

/**
 * PE1: la administración del condominio ve quién trabaja en él: el personal que le asignó la
 * administradora, vigente o por empezar. Las fichas las maneja la administradora.
 */
final class CondominiumStaffController extends Controller
{
    public function index(): Response
    {
        $today = StaffCalendar::today();

        return Inertia::render('condominium/staff/index', [
            'assignments' => StaffAssignment::query()->with('member')->openOn($today)
                ->get()
                ->sortBy(fn (StaffAssignment $assignment): string => $assignment->position->value.'|'.mb_strtolower($assignment->member->name))
                ->map(fn (StaffAssignment $assignment): array => [
                    'id' => $assignment->id,
                    'name' => $assignment->member->name,
                    'document_number' => $assignment->member->document_number,
                    'phone' => $assignment->member->phone,
                    'position_label' => $assignment->position->label(),
                    'starts_on' => $assignment->starts_on->toDateString(),
                    'ends_on' => $assignment->ends_on?->toDateString(),
                    'notes' => $assignment->notes,
                    'state' => $assignment->state($today),
                ])->values()->all(),
        ]);
    }
}
