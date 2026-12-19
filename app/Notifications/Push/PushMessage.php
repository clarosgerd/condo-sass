<?php

declare(strict_types=1);

namespace App\Notifications\Push;

/**
 * J2: un aviso push. link es el enlace profundo de la app (04-api-movil §8: `app://charges/9001`);
 * url, la página web equivalente, para el navegador; collapseKey, si el aviso reemplaza al anterior del mismo tipo (recordatorio de mora, estado de pago).
 */
final readonly class PushMessage
{
    public function __construct(
        public string $title,
        public string $body,
        public ?string $link = null,
        public ?string $collapseKey = null,
        public ?string $url = null,
    ) {}

    /**
     * @return array{title: string, body: string, link: string|null, collapse_key: string|null, url: string|null}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'link' => $this->link, 'collapse_key' => $this->collapseKey, 'url' => $this->url];
    }

    /**
     * @param  array{title: string, body: string, link: string|null, collapse_key: string|null, url?: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['title'], $data['body'], $data['link'], $data['collapse_key'], $data['url'] ?? null);
    }
}
