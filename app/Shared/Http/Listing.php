<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * C8: búsqueda, orden y paginación de los listados. Lee `q`, `sort`, `direction` y `per_page` de la
 * query. Solo se ordena por las claves que el controlador declara (clave pública → columna): una
 * columna que no está en la lista se ignora, así la query no puede ordenar por cualquier cosa.
 *
 * En el frente lo acompaña el componente DataTable.
 */
final readonly class Listing
{
    /** @var list<int> */
    public const array PER_PAGE = [10, 25, 50, 100];

    /**
     * @param  'asc'|'desc'  $direction
     * @param  array<string, string>  $sortable
     */
    private function __construct(
        public string $search,
        public ?string $sort,
        public string $direction,
        public int $perPage,
        private array $sortable,
    ) {}

    /**
     * @param  array<string, string>  $sortable  clave pública → columna (puede ser calificada o un alias del select)
     * @param  'asc'|'desc'  $defaultDirection
     */
    public static function fromRequest(
        Request $request,
        array $sortable = [],
        ?string $defaultSort = null,
        string $defaultDirection = 'asc',
        int $defaultPerPage = 25,
    ): self {
        $sort = (string) $request->query('sort', '');
        $sort = array_key_exists($sort, $sortable) ? $sort : $defaultSort;

        $direction = match (strtolower((string) $request->query('direction', ''))) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => $defaultDirection,
        };

        $perPage = (int) $request->query('per_page', (string) $defaultPerPage);
        $perPage = in_array($perPage, self::PER_PAGE, true) ? $perPage : $defaultPerPage;

        return new self(
            search: mb_substr(trim((string) $request->query('q', '')), 0, 100),
            sort: $sort,
            direction: $direction,
            perPage: $perPage,
            sortable: $sortable,
        );
    }

    /**
     * Busca el texto (sin comodines del usuario) en cualquiera de las columnas, sin distinguir
     * mayúsculas.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public function search(Builder $query, array $columns): Builder
    {
        if ($this->search === '' || $columns === []) {
            return $query;
        }

        $like = '%'.addcslashes($this->search, '\\%_').'%';

        return $query->where(function (Builder $where) use ($columns, $like): void {
            foreach ($columns as $column) {
                $where->orWhereLike($column, $like);
            }
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function sort(Builder $query): Builder
    {
        if ($this->sort === null || ! isset($this->sortable[$this->sort])) {
            return $query;
        }

        return $query->orderBy($this->sortable[$this->sort], $this->direction);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(Builder $query): LengthAwarePaginator
    {
        return $query->paginate($this->perPage)->withQueryString();
    }

    /**
     * Pagina una lista ya armada en memoria (filtrada y ordenada por quien la llama), cuando los datos
     * vienen de más de un módulo y no hay una sola query.
     *
     * @template TItem
     *
     * @param  list<TItem>  $items
     * @return LengthAwarePaginator<int, TItem>
     */
    public function paginateItems(array $items, Request $request): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return new LengthAwarePaginator(
            array_slice($items, ($page - 1) * $this->perPage, $this->perPage),
            count($items),
            $this->perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    /**
     * Lo que el frente necesita para dibujar los controles.
     *
     * @return array{q: string, sort: string|null, direction: 'asc'|'desc', per_page: int}
     */
    public function filters(): array
    {
        return [
            'q' => $this->search,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'per_page' => $this->perPage,
        ];
    }
}
