<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Community\Actions\DeleteDocument;
use App\Modules\Community\Actions\SaveDocument;
use App\Modules\Community\Enums\DocumentCategory;
use App\Modules\Community\Http\Requests\DocumentRequest;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Support\DocumentFiles;
use App\Modules\Community\Support\DocumentVisibility;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Shared\Http\Listing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * I3 (COM-02): documentos del condominio. La administración ve todos con quién los ve; los demás,
 * los de sus roles. Se bajan solo por la ruta de descarga, que pide permiso. La autorización va en
 * cada ruta (`can:`).
 */
final class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $manage = Gate::allows('manage', Document::class);
        $listing = Listing::fromRequest($request, ['title' => 'title', 'created_at' => 'created_at'], defaultSort: 'created_at', defaultDirection: 'desc');
        $category = DocumentCategory::tryFrom((string) $request->query('category', ''));

        $query = ($manage ? Document::query() : DocumentVisibility::visibleTo((int) $request->user()?->id))
            ->when($category !== null, fn ($query) => $query->where('category', $category));
        $listing->search($query, ['title', 'file_name']);
        $listing->sort($query)->orderByDesc('id');

        return Inertia::render('condominium/community/documents/index', [
            'documents' => $listing->paginate($query)->through(fn (Document $document) => self::present($document, $manage)),
            'filters' => [...$listing->filters(), 'category' => $category?->value],
            'categories' => self::categories(),
            'can' => ['manage' => $manage],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('condominium/community/documents/form', [
            'document' => null,
            ...self::options(),
        ]);
    }

    public function store(DocumentRequest $request, SaveDocument $save): RedirectResponse
    {
        $document = $save->handle(null, $request->documentData(), $request->upload(), $request->user()?->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Documento ":title" subido.', ['title' => $document->title])]);

        return to_route('condominium.community.documents.index');
    }

    public function edit(Document $document): Response
    {
        return Inertia::render('condominium/community/documents/form', [
            'document' => self::present($document, true),
            ...self::options(),
        ]);
    }

    public function update(DocumentRequest $request, Document $document, SaveDocument $save): RedirectResponse
    {
        $save->handle($document, $request->documentData(), $request->upload());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Documento actualizado.')]);

        return to_route('condominium.community.documents.index');
    }

    public function destroy(Document $document, DeleteDocument $delete): RedirectResponse
    {
        $delete->handle($document);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Documento ":title" borrado.', ['title' => $document->title])]);

        return to_route('condominium.community.documents.index');
    }

    public function download(Document $document): StreamedResponse
    {
        return self::file($document);
    }

    /** El archivo, con su nombre original (lo usan la web y la URL firmada de la API). */
    public static function file(Document $document): StreamedResponse
    {
        $disk = Storage::disk(DocumentFiles::DISK);
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->download($document->file_path, $document->file_name, ['Content-Type' => $document->mime_type]);
    }

    /**
     * @return array{id: int, title: string, category: string, category_label: string, file_name: string, mime_type: string, file_size: int, created_at: string|null, roles?: list<string>, roles_label?: list<string>, uploader?: string|null}
     */
    private static function present(Document $document, bool $manage): array
    {
        $row = [
            'id' => $document->id,
            'title' => $document->title,
            'category' => $document->category->value,
            'category_label' => $document->category->label(),
            'file_name' => $document->file_name,
            'mime_type' => $document->mime_type,
            'file_size' => $document->file_size,
            'created_at' => $document->created_at?->toIso8601String(),
        ];

        if (! $manage) {
            return $row;
        }

        return [
            ...$row,
            'roles' => array_map(fn (CondominiumRole $role) => $role->value, $document->visibleRoles()),
            'roles_label' => array_map(fn (CondominiumRole $role) => $role->label(), $document->visibleRoles()),
            'uploader' => $document->uploader?->name,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function categories(): array
    {
        return array_map(fn (DocumentCategory $category) => ['value' => $category->value, 'label' => $category->label()], DocumentCategory::cases());
    }

    /**
     * @return array{categories: list<array{value: string, label: string}>, roles: list<array{value: string, label: string}>, mimes: string, max_kb: int}
     */
    private static function options(): array
    {
        return [
            'categories' => self::categories(),
            'roles' => array_map(fn (CondominiumRole $role) => ['value' => $role->value, 'label' => $role->label()], DocumentVisibility::choosableRoles()),
            'mimes' => DocumentRequest::MIMES,
            'max_kb' => DocumentRequest::FILE_MAX_KB,
        ];
    }
}
