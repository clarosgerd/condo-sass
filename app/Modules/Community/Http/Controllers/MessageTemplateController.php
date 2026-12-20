<?php

declare(strict_types=1);

namespace App\Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Community\Actions\DeleteMessageTemplate;
use App\Modules\Community\Actions\SaveMessageTemplate;
use App\Modules\Community\Http\Requests\MessageTemplateRequest;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Support\MessageData;
use App\Modules\Tenancy\Actions\ListBlocks;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Mensajes para WhatsApp": la administración elige un mensaje común, completa los datos y abre
 * WhatsApp con el texto listo. El sistema no lo envía ni sabe si se envió.
 */
final class MessageTemplateController extends Controller
{
    public function index(MessageData $data, ListBlocks $blocks): Response
    {
        return Inertia::render('condominium/community/messages/index', [
            'templates' => MessageTemplate::query()->orderBy('id')->get()
                ->map(fn (MessageTemplate $template): array => $template->only(['id', 'topic', 'title', 'body']))->values(),
            'known' => $data->known(),
            'blocks' => $blocks->handle(),
            'body_max' => MessageTemplateRequest::BODY_MAX,
        ]);
    }

    public function store(MessageTemplateRequest $request, SaveMessageTemplate $save): RedirectResponse
    {
        $save->handle(null, $request->templateData());

        return $this->back(__('Mensaje agregado.'));
    }

    public function update(MessageTemplateRequest $request, MessageTemplate $messageTemplate, SaveMessageTemplate $save): RedirectResponse
    {
        $save->handle($messageTemplate, $request->templateData());

        return $this->back(__('Mensaje guardado.'));
    }

    public function destroy(MessageTemplate $messageTemplate, DeleteMessageTemplate $delete): RedirectResponse
    {
        $delete->handle($messageTemplate);

        return $this->back(__('Mensaje borrado.'));
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('condominium.community.messages.index');
    }
}
