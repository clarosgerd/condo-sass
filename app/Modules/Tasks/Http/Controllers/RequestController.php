<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Actions\DeleteAttachment;
use App\Modules\Tasks\Actions\SendRequest;
use App\Modules\Tasks\Enums\CategoryKind;
use App\Modules\Tasks\Http\Requests\AttachmentRequest;
use App\Modules\Tasks\Http\Requests\SendRequestRequest;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\TaskAttachment;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\Entries;
use App\Modules\Tasks\Support\PublicTasks;
use App\Modules\Tasks\Support\TaskBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T1 (TAR-06, TAR-10): las solicitudes de quien entra (residentes y guardia), y las tareas públicas
 * del condominio. La autorización va en cada ruta (`can:`).
 */
final class RequestController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('condominium/requests/index', [
            'requests' => ResidentRequest::query()->where('user_id', $request->user()?->id)
                ->with(['category:id,name', 'location:id,name', 'task'])->orderByDesc('id')->paginate(20)
                ->through(fn (ResidentRequest $own): array => self::present($own)),
            'tasks' => PublicTasks::recent(units: PublicTasks::unitsOf($request->user()?->id)),
            'done_days' => TaskBoard::DONE_DAYS,
            // TW2 (TAR-14): la tarea del enlace compartido por WhatsApp, para resaltarla.
            'highlight' => $request->integer('tarea') ?: null,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('condominium/requests/form', [
            'categories' => TaskCategory::query()->where('is_active', true)->orderBy('name')->get()->map(fn (TaskCategory $category): array => [
                'value' => (string) $category->id,
                'label' => $category->name,
                'coexistence' => $category->kind === CategoryKind::Coexistence,
            ])->values(),
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Location $location): array => ['value' => (string) $location->id, 'label' => $location->name])->values(),
            'tasks' => PublicTasks::recent(onlyOpen: true, units: PublicTasks::unitsOf($request->user()?->id)),
            'limits' => Entries::limits(),
        ]);
    }

    public function store(SendRequestRequest $request, SendRequest $send): RedirectResponse
    {
        $sent = $send->handle($request->requestData(), (int) $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Solicitud enviada a la administración.')]);

        return to_route('condominium.requests.show', $sent);
    }

    public function show(ResidentRequest $residentRequest): Response
    {
        return Inertia::render('condominium/requests/show', [
            'request' => self::present($residentRequest),
            'attachments' => Entries::attachments($residentRequest),
            'limits' => Entries::limits(),
            'can' => ['attach' => Gate::allows('attach', $residentRequest)],
        ]);
    }

    public function storeAttachment(AttachmentRequest $request, ResidentRequest $residentRequest, AddAttachment $add): RedirectResponse
    {
        $file = $request->upload();
        $add->handle($residentRequest, $file, $file->getClientOriginalName(), $request->user()?->id);

        return to_route('condominium.requests.show', $residentRequest);
    }

    public function showAttachment(ResidentRequest $residentRequest, TaskAttachment $attachment): StreamedResponse
    {
        return TaskEntryController::file($attachment);
    }

    public function destroyAttachment(ResidentRequest $residentRequest, TaskAttachment $attachment, DeleteAttachment $delete): RedirectResponse
    {
        $delete->handle($attachment);

        return to_route('condominium.requests.show', $residentRequest);
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(ResidentRequest $request): array
    {
        return [
            'id' => $request->id,
            'title' => $request->title,
            'description' => $request->description,
            'category' => $request->category?->name,
            'location' => $request->location?->name,
            'created_at' => $request->created_at?->toIso8601String(),
            'status_label' => $request->status()->label(),
            'archive_reason' => $request->archive_reason,
        ];
    }
}
