<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * SP3 (doc 22): borra todo lo de una administradora (la Demo) para volver a sembrarla.
 *
 * No lista tablas a mano: lee el esquema. Entra cada tabla con `condominium_id` (las filas de sus
 * condominios) o con `organization_id` (las de la administradora), y las que cuelgan de esas por una
 * clave foránea simple sin esas columnas (p. ej. los mensajes de un pedido de soporte). Se borran
 * de hijas a madres según las claves foráneas, porque casi todas son `restrict`. Así una tabla nueva
 * de cualquier módulo entra sola.
 *
 * Después borra las personas que solo estaban en esta administradora (ningún superadmin) y, una vez
 * confirmada la transacción, sus archivos privados: las columnas `path`/`*_path` de las filas
 * borradas y las carpetas por condominio o administradora.
 *
 * El libro de cobranza es de solo inserción: el borrado se habilita solo para esta transacción con
 * `app.purging` (migración 100105).
 */
final class DemoPurge
{
    private const string DISK = 'local';

    /** Carpetas del disco privado por condominio y por administradora. */
    private const array CONDOMINIUM_FOLDERS = ['condominiums', 'documents', 'tasks', 'exports', 'statements'];

    private const array ORGANIZATION_FOLDERS = ['organizations', 'support', 'subscription-receipts'];

    /** Tablas que vinculan a una persona con un condominio o una administradora. */
    private const array PEOPLE = [
        'memberships' => 'condominium_id',
        'unit_residents' => 'condominium_id',
        'organization_managers' => 'organization_id',
        'staff_members' => 'organization_id',
    ];

    /** @var list<string> */
    private array $files = [];

    /**
     * @return array{tables: array<string, int>, users: int, kept_users: int, files: int}
     */
    public function handle(Organization $organization, bool $dryRun = false): array
    {
        $condominiums = array_values(DB::table('condominiums')->where('organization_id', $organization->id)->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $scope = $this->scope($organization->id, $condominiums);
        $order = $this->order(array_keys($scope));
        $people = $this->people($organization->id, $condominiums);

        $tables = [];

        foreach ($order as $table) {
            $count = (int) (DB::selectOne("select count(*) as total from \"{$table}\" where {$scope[$table]}")->total ?? 0);

            if ($count > 0) {
                $tables[$table] = $count;
            }
        }

        $this->files = $this->filePaths($scope);

        if ($dryRun) {
            return ['tables' => $tables, 'users' => count($this->leaving($people, $organization->id, $condominiums)), 'kept_users' => 0, 'files' => count($this->files)];
        }

        [$deleted, $kept] = DB::transaction(function () use ($order, $scope, $people): array {
            DB::select("select set_config('app.purging', 'on', true)");

            foreach ($order as $table) {
                DB::delete("delete from \"{$table}\" where {$scope[$table]}");
            }

            // La siembra que sigue va en la misma transacción: el libro vuelve a ser de solo inserción.
            DB::select("select set_config('app.purging', 'off', true)");

            return $this->deleteUsers($people);
        });

        return ['tables' => $tables, 'users' => $deleted, 'kept_users' => $kept, 'files' => count($this->files)];
    }

    /**
     * Borra los archivos de lo borrado. Va aparte para correr después de confirmar la transacción.
     *
     * @param  list<int>  $condominiums
     */
    public function deleteFiles(int $organizationId, array $condominiums): void
    {
        $disk = Storage::disk(self::DISK);

        foreach ($this->files as $path) {
            $disk->delete($path);
        }

        foreach ($condominiums as $id) {
            foreach (self::CONDOMINIUM_FOLDERS as $folder) {
                $disk->deleteDirectory("{$folder}/{$id}");
            }
        }

        foreach (self::ORGANIZATION_FOLDERS as $folder) {
            $disk->deleteDirectory("{$folder}/{$organizationId}");
        }

        $this->files = [];
    }

    /**
     * La condición de cada tabla que entra, en SQL. Los ids son enteros, sin entrada del usuario.
     *
     * @param  list<int>  $condominiums
     * @return array<string, string>
     */
    private function scope(int $organizationId, array $condominiums): array
    {
        $inCondominiums = $condominiums === [] ? 'false' : 'condominium_id in ('.implode(',', $condominiums).')';
        $columns = DB::table('information_schema.columns as c')
            ->join('information_schema.tables as t', fn ($join) => $join->on('t.table_schema', '=', 'c.table_schema')->on('t.table_name', '=', 'c.table_name'))
            ->whereRaw('c.table_schema = current_schema()')
            ->where('t.table_type', 'BASE TABLE')
            ->whereIn('c.column_name', ['condominium_id', 'organization_id'])
            ->get(['c.table_name', 'c.column_name']);

        $direct = ['organizations' => ["id = {$organizationId}"]];

        foreach ($columns as $column) {
            $direct[(string) $column->table_name][] = $column->column_name === 'condominium_id' ? $inCondominiums : "organization_id = {$organizationId}";
        }

        $scope = array_map(fn (array $parts): string => '('.implode(' or ', $parts).')', $direct);

        // Las tablas que cuelgan de las anteriores por una clave foránea simple (que no sea SET NULL).
        $links = array_filter($this->foreignKeys(), fn (array $fk): bool => $fk['single'] && $fk['action'] !== 'n' && $fk['child'] !== $fk['parent'] && ! isset($direct[$fk['child']]));

        for ($round = 0; $round < 5; $round++) {
            $derived = [];

            foreach ($links as $fk) {
                if (isset($scope[$fk['parent']])) {
                    $derived[$fk['child']][] = "\"{$fk['column']}\" in (select \"{$fk['parent_column']}\" from \"{$fk['parent']}\" where {$scope[$fk['parent']]})";
                }
            }

            $before = $scope;

            foreach ($derived as $table => $parts) {
                $scope[$table] = '('.implode(' or ', $parts).')';
            }

            if ($scope === $before) {
                break;
            }
        }

        return $scope;
    }

    /**
     * De hijas a madres: una tabla se borra cuando ya no queda ninguna que la referencie. Cuentan
     * también las claves en cascada: la cascada de una madre chocaría con las `restrict` de sus nietas.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function order(array $tables): array
    {
        $set = array_flip($tables);
        $referencedBy = array_fill_keys($tables, []);

        foreach ($this->foreignKeys() as $fk) {
            if ($fk['child'] !== $fk['parent'] && isset($set[$fk['child']], $set[$fk['parent']]) && $fk['action'] !== 'n') {
                $referencedBy[$fk['parent']][$fk['child']] = true;
            }
        }

        $order = [];

        while ($referencedBy !== []) {
            $ready = array_keys(array_filter($referencedBy, fn (array $children): bool => $children === []));

            if ($ready === []) {
                throw new RuntimeException('Las tablas de la demo se referencian en círculo: '.implode(', ', array_keys($referencedBy)));
            }

            sort($ready);

            foreach ($ready as $table) {
                $order[] = $table;
                unset($referencedBy[$table]);
            }

            foreach ($referencedBy as $parent => $children) {
                $referencedBy[$parent] = array_diff_key($children, array_flip($ready));
            }
        }

        return $order;
    }

    /**
     * @return list<array{child: string, column: string, parent: string, parent_column: string, action: string, single: bool}>
     */
    private function foreignKeys(): array
    {
        static $cache = null;

        return $cache ??= array_values(array_map(function (object $row): array {
            $value = fn (string $key): string => is_scalar($field = get_object_vars($row)[$key] ?? null) ? (string) $field : '';

            return [
                'child' => $value('child'), 'column' => $value('column'), 'parent' => $value('parent'),
                'parent_column' => $value('parent_column'), 'action' => $value('action'), 'single' => $value('single') === '1',
            ];
        }, DB::select(<<<'SQL'
            select cl.relname::text as child, a.attname::text as "column", pr.relname::text as parent,
                   pa.attname::text as parent_column, con.confdeltype::text as action,
                   array_length(con.conkey, 1) = 1 as single
            from pg_constraint con
            join pg_class cl on cl.oid = con.conrelid
            join pg_class pr on pr.oid = con.confrelid
            join pg_namespace n on n.oid = cl.relnamespace and n.nspname = current_schema()
            join pg_attribute a on a.attrelid = con.conrelid and a.attnum = con.conkey[1]
            join pg_attribute pa on pa.attrelid = con.confrelid and pa.attnum = con.confkey[1]
            where con.contype = 'f'
            SQL)));
    }

    /**
     * @param  array<string, string>  $scope
     * @return list<string>
     */
    private function filePaths(array $scope): array
    {
        $columns = DB::table('information_schema.columns')
            ->whereRaw('table_schema = current_schema()')
            ->whereIn('table_name', array_keys($scope))
            ->whereIn('data_type', ['text', 'character varying'])
            ->where(fn ($query) => $query->where('column_name', 'path')->orWhere('column_name', 'like', '%\_path'))
            ->get(['table_name', 'column_name']);

        $paths = [];

        foreach ($columns as $column) {
            $table = (string) $column->table_name;
            $name = (string) $column->column_name;

            foreach (DB::select("select \"{$name}\" as path from \"{$table}\" where {$scope[$table]} and \"{$name}\" is not null") as $row) {
                $paths[] = (string) $row->path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Las personas vinculadas a la administradora o a sus condominios.
     *
     * @param  list<int>  $condominiums
     * @return list<int>
     */
    private function people(int $organizationId, array $condominiums): array
    {
        $ids = [];

        foreach (self::PEOPLE as $table => $column) {
            $values = $column === 'condominium_id' ? $condominiums : [$organizationId];

            if ($values !== []) {
                $ids = [...$ids, ...DB::table($table)->whereIn($column, $values)->whereNotNull('user_id')->pluck('user_id')->all()];
            }
        }

        return array_values(array_unique(array_map(fn (mixed $id): int => (int) $id, $ids)));
    }

    /**
     * Las que no están en ningún otro lado (para el `--dry-run`, antes de borrar nada).
     *
     * @param  list<int>  $people
     * @param  list<int>  $condominiums
     * @return list<int>
     */
    private function leaving(array $people, int $organizationId, array $condominiums): array
    {
        return array_values(array_filter($people, function (int $id) use ($organizationId, $condominiums): bool {
            if (User::query()->whereKey($id)->where('is_superadmin', true)->exists()) {
                return false;
            }

            foreach (self::PEOPLE as $table => $column) {
                $outside = $column === 'condominium_id' ? DB::table($table)->whereNotIn($column, $condominiums === [] ? [0] : $condominiums) : DB::table($table)->where($column, '!=', $organizationId);

                if ($outside->where('user_id', $id)->exists()) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Ya borrados los datos: las que no quedaron en ningún otro lado se borran. Si alguna sigue
     * referenciada por algo de otra administradora, se deja.
     *
     * @param  list<int>  $people
     * @return array{int, int}
     */
    private function deleteUsers(array $people): array
    {
        [$deleted, $kept] = [0, 0];

        foreach ($people as $id) {
            $linked = User::query()->whereKey($id)->where('is_superadmin', true)->exists();

            foreach (array_keys(self::PEOPLE) as $table) {
                $linked = $linked || DB::table($table)->where('user_id', $id)->exists();
            }

            if ($linked) {
                $kept++;

                continue;
            }

            try {
                DB::transaction(function () use ($id): void {
                    $email = DB::table('users')->where('id', $id)->value('email');
                    DB::table('sessions')->where('user_id', $id)->delete();
                    DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->where('tokenable_id', $id)->delete();
                    DB::table('password_reset_tokens')->where('email', $email)->delete();
                    DB::table('users')->where('id', $id)->delete();
                });
                $deleted++;
            } catch (QueryException) {
                $kept++;
            }
        }

        return [$deleted, $kept];
    }
}
