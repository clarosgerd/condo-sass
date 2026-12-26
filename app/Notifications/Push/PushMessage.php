<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * J2: un aviso push. link es el enlace profundo de la app (04-api-movil §8: `app://charges/9001`);
 * url, la página web equivalente, para el navegador; collapseKey, si el aviso reemplaza al anterior del mismo tipo (recordatorio de mora, estado de pago).
 * urgent: prioridad alta en FCM, para que llegue aunque el teléfono esté en reposo (AL1: la alarma).
 */
final readonly class PushMessage
{
    public function __construct(
        public string $title,
        public string $body,
        public ?string $link = null,
        public ?string $collapseKey = null,
        public ?string $url = null,
        public bool $urgent = false,
    ) {}

    /**
     * @return array{title: string, body: string, link: string|null, collapse_key: string|null, url: string|null, urgent: bool}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'link' => $this->link, 'collapse_key' => $this->collapseKey, 'url' => $this->url, 'urgent' => $this->urgent];
    }

    /**
     * @param  array{title: string, body: string, link: string|null, collapse_key: string|null, url?: string|null, urgent?: bool}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['title'], $data['body'], $data['link'], $data['collapse_key'], $data['url'] ?? null, $data['urgent'] ?? false);
    }
}
