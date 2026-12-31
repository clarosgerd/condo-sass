<?php

declare(strict_types=1);

namespace App\Modules\Support\Support;

use App\Models\User;
use App\Modules\Tenancy\Authorization\CondominiumRole;
use App\Modules\Tenancy\Authorization\TenantAuthorization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * GU1: las guías de `docs/guia-*.md` en el panel de ayuda. Cada rol del condominio activo ve la suya; la
 * administración ve las tres para saber qué leen sus residentes y la guardia. El Markdown se pasa a HTML
 * con el HTML crudo escapado y los links a otras guías se vuelven `#guia-<clave>` (el panel cambia de pestaña).
 */
final class UserGuides
{
    /** Orden en que se muestran las pestañas. */
    public const array FILES = [
        'administradora' => 'guia-administradora.md',
        'residentes' => 'guia-residentes.md',
        'porteria' => 'guia-porteria.md',
    ];

    public function __construct(
        private readonly TenantAuthorization $authorization,
        private readonly TenantContext $tenant,
        private readonly ?string $directory = null,
    ) {}

    /**
     * Claves de las guías que el usuario puede leer en el condominio activo.
     *
     * @return list<string>
     */
    public function keysFor(User $user): array
    {
        // Sin condominio activo solo entran la administradora (sin condominios aún) y el superadmin.
        if (! $this->tenant->has()) {
            return array_keys(self::FILES);
        }

        $roles = $this->authorization->rolesOf($user);

        if (in_array(CondominiumRole::Admin, $roles, true)) {
            return array_keys(self::FILES);
        }

        $keys = [];

        foreach ($roles as $role) {
            $keys[] = match ($role) {
                CondominiumRole::Owner, CondominiumRole::Tenant => 'residentes',
                CondominiumRole::Guard => 'porteria',
                default => 'administradora',
            };
        }

        return array_values(array_filter(array_keys(self::FILES), fn (string $key) => in_array($key, $keys, true)));
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, title: string, html: string, sections: list<array{id: string, title: string}>}>
     */
    public function render(array $keys): array
    {
        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        $parser = new MarkdownParser($environment);
        $renderer = new HtmlRenderer($environment);
        $guides = [];

        foreach ($keys as $key) {
            $markdown = (string) file_get_contents(($this->directory ?? base_path('docs')).'/'.self::FILES[$key]);
            $document = $parser->parse($markdown);
            $title = Str::of($markdown)->before("\n")->after('# ')->trim()->toString();
            $sections = [];

            // Se juntan antes de tocarlos: quitar o reemplazar nodos a mitad del recorrido lo corta.
            foreach (iterator_to_array($document->iterator(), false) as $node) {
                if ($node instanceof Heading && $node->getLevel() === 1) {
                    $node->detach();
                } elseif ($node instanceof Heading && $node->getLevel() <= 3) {
                    $text = StringContainerHelper::getChildText($node);
                    $id = $key.'-'.Str::slug($text);
                    $node->data->set('attributes/id', $id);

                    if ($node->getLevel() === 2) {
                        $sections[] = ['id' => $id, 'title' => $text];
                    }
                } elseif ($node instanceof Link) {
                    $this->rewriteLink($node);
                }
            }

            $guides[] = [
                'key' => $key,
                'title' => $title,
                'html' => (string) $renderer->renderDocument($document),
                'sections' => $sections,
            ];
        }

        return $guides;
    }

    /** Link a otra guía → `#guia-<clave>`; externo → pestaña nueva; a otro documento interno → solo el texto. */
    private function rewriteLink(Link $link): void
    {
        $url = $link->getUrl();
        $guide = array_search(basename($url), self::FILES, true);

        if ($guide !== false) {
            $link->setUrl('#guia-'.$guide);

            return;
        }

        if (Str::startsWith($url, ['https://', 'http://', 'mailto:'])) {
            $link->data->set('attributes/target', '_blank');
            $link->data->set('attributes/rel', 'noopener noreferrer');

            return;
        }

        $link->replaceWith(new Text(StringContainerHelper::getChildText($link)));
    }
}
