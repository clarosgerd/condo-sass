<?php

declare(strict_types=1);

namespace App\Modules\Tasks\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Tasks\Actions\AddAttachment;
use App\Modules\Tasks\Actions\SendRequest;
use App\Modules\Tasks\Enums\CategoryKind;
use App\Modules\Tasks\Http\Requests\AttachmentRequest;
use App\Modules\Tasks\Http\Requests\SendRequestRequest;
use App\Modules\Tasks\Http\Resources\ResidentRequestResource;
use App\Modules\Tasks\Models\Location;
use App\Modules\Tasks\Models\ResidentRequest;
use App\Modules\Tasks\Models\TaskCategory;
use App\Modules\Tasks\Support\PublicTasks;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * T4 (TAR-06, TAR-10): las solicitudes de quien entra y las tareas públicas, lo mismo que la pantalla
 * «Solicitudes» de la web.
 */
#[Group('Tareas y solicitudes', weight: 6)]
final class ResidentRequestController extends Controller
{
    /**
     * Mis solicitudes, de la más nueva a la más vieja.
     */
    #[QueryParameter('cursor', description: 'El `meta.next_cursor` de la página anterior.', type: 'string')]
    #[QueryParameter('limit', description: 'Cantidad por página, de 1 a 100.', type: 'integer', default: 20)]
    public function index(Request $request): AnonymousResourceCollection
    {
        return ResidentRequestResource::collection(ResidentRequest::query()->where('user_id', $request->user()?->getAuthIdentifier())
            ->with(['category', 'location', 'task', 'attachments'])->orderByDesc('id')
            ->cursorPaginate(max(1, min(100, (int) $request->query('limit', '20'))))->withQueryString());
    }

    /**
     * Categorías y ubicaciones para armar el formulario.
     *
     * En las de convivencia (`coexistence`), conviene decir que si está pasando ahora se avise a portería.
     */
    public function setup(): JsonResponse
    {
        return response()->json(['data' => [
            'categories' => TaskCategory::query()->where('is_active', true)->orderBy('name')->get()->map(fn (TaskCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'coexistence' => $category->kind === CategoryKind::Coexistence,
            ])->values()->all(),
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Location $location): array => ['id' => $location->id, 'name' => $location->name])->values()->all(),
        ]]);
    }

    /**
     * Tareas públicas: las abiertas y las terminadas hace poco. También las privadas que la
     * administración compartió con una vivienda de quien pregunta.
     */
    public function publicTasks(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(fn (array $task): array => [
            'id' => $task['id'],
            'title' => $task['title'],
            'category_id' => (int) $task['category_id'],
            'category' => $task['category'],
            'location' => $task['location'],
            'status' => ['value' => $task['status'], 'label' => $task['status_label']],
            'created_at' => $task['created_at'],
        ], PublicTasks::recent(units: PublicTasks::unitsOf($request->user()?->id)))]);
    }

    /**
     * Enviar una solicitud. Las fotos se suben después, de a una.
     */
    public function store(SendRequestRequest $request, SendRequest $send): JsonResponse
    {
        return (new ResidentRequestResource($send->handle($request->requestData(), (int) $request->user()?->id)))->response()->setStatusCode(201);
    }

    /**
     * Una solicitud mía.
     */
    public function show(ResidentRequest $residentRequest): ResidentRequestResource
    {
        return new ResidentRequestResource($residentRequest);
    }

    /**
     * Agregar una foto o un archivo, mientras no la hayan respondido.
     */
    public function attach(AttachmentRequest $request, ResidentRequest $residentRequest, AddAttachment $add): ResidentRequestResource
    {
        $file = $request->upload();
        $add->handle($residentRequest, $file, $file->getClientOriginalName(), $request->user()?->id);

        return new ResidentRequestResource($residentRequest);
    }
}
