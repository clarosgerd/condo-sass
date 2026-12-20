<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Actions\SaveLocation;
use App\Modules\Tasks\Actions\SaveTaskCategory;
use App\Modules\Tasks\Enums\CategoryKind;
use App\Modules\Tasks\Http\Requests\CatalogRequest;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\TaskCategory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * R1: las categorías y ubicaciones del condominio, en una pantalla. Son pocas: sin paginar.
 */
final class CatalogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('condominium/tasks/catalogs', [
            'categories' => TaskCategory::query()->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (TaskCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'kind' => $category->kind->value,
                    'kind_label' => $category->kind->label(),
                    'is_active' => $category->is_active,
                ])->values(),
            'locations' => Location::query()->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (Location $location): array => $location->only(['id', 'name', 'is_active']))->values(),
            'kinds' => array_map(fn (CategoryKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], CategoryKind::cases()),
        ]);
    }

    public function storeCategory(CatalogRequest $request, SaveTaskCategory $save): RedirectResponse
    {
        $save->handle(null, $request->categoryData());

        return $this->back(__('Categoría creada.'));
    }

    public function updateCategory(CatalogRequest $request, TaskCategory $taskCategory, SaveTaskCategory $save): RedirectResponse
    {
        $save->handle($taskCategory, $request->categoryData());

        return $this->back(__('Categoría guardada.'));
    }

    public function storeLocation(CatalogRequest $request, SaveLocation $save): RedirectResponse
    {
        $save->handle(null, $request->locationData());

        return $this->back(__('Ubicación creada.'));
    }

    public function updateLocation(CatalogRequest $request, Location $location, SaveLocation $save): RedirectResponse
    {
        $save->handle($location, $request->locationData());

        return $this->back(__('Ubicación guardada.'));
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.tasks.catalogs');
    }
}
