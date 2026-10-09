<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Relations\BelongsTo;
use App\Core\Relations\BelongsToMany;
use App\Core\Relations\HasMany;
use App\Core\Relations\HasOne;
use App\Core\Relations\Relation;
use JsonSerializable;
use LogicException;
use RuntimeException;

/**
 * Modelo base (Active Record).
 *
 * Sustituye a Eloquent conservando su superficie de uso: $fillable,
 * $hidden, $casts, relaciones, soft deletes, accesores
 * getAlgoAttribute() y serializacion JSON. La logica migrada de los
 * controladores y servicios se escribe igual que antes.
 */
abstract class Model implements JsonSerializable
{
    /** Nombre de la tabla. Si se deja vacio se deriva del nombre de la clase. */
    protected static string $table = '';

    protected static string $primaryKey = 'id';

    /** Campos asignables en masa. Nada fuera de esta lista entra por fill(). */
    protected static array $fillable = [];

    /** Campos ocultos al serializar (contrasenas, tokens). */
    protected static array $hidden = [];

    /** Atributos calculados que se agregan al serializar. */
    protected static array $appends = [];

    /** @var array<string, string> columna => tipo */
    protected static array $casts = [];

    protected static bool $timestamps = true;

    protected static bool $softDeletes = false;

    protected static string $deletedAt = 'deleted_at';

    /**
     * Columnas geometricas (POINT, MULTIPOLYGON...).
     *
     * MySQL las devuelve y las espera en binario (WKB), que no es
     * representable en JSON. Al leer se convierten a texto (WKT) y al
     * escribir se interpretan desde texto, de modo que el resto del
     * codigo trabaja siempre con cadenas como "POINT(-74.07 4.71)" -el
     * mismo formato que exponia la capa PostGIS anterior.
     *
     * @var list<string>
     */
    protected static array $spatial = [];

    /** @var array<string, mixed> */
    protected array $attributes = [];

    /** @var array<string, mixed> valores tal como vinieron de la base de datos */
    protected array $original = [];

    /** @var array<string, mixed> relaciones ya cargadas */
    protected array $relations = [];

    protected bool $exists = false;

    /** @param array<string, mixed> $attributes */
    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    // -----------------------------------------------------------------
    // Metadatos
    // -----------------------------------------------------------------

    public static function table(): string
    {
        if (static::$table !== '') {
            return static::$table;
        }

        $short = substr(static::class, (int) strrpos(static::class, '\\') + 1);

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $short) ?? $short) . 's';
    }

    public static function primaryKey(): string
    {
        return static::$primaryKey;
    }

    public static function usesSoftDeletes(): bool
    {
        return static::$softDeletes;
    }

    public static function deletedAtColumn(): string
    {
        return static::$deletedAt;
    }

    public function getKey(): int|string|null
    {
        $key = $this->attributes[static::$primaryKey] ?? null;

        return is_int($key) || is_string($key) ? $key : null;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    // -----------------------------------------------------------------
    // Consultas
    // -----------------------------------------------------------------

    public static function query(): QueryBuilder
    {
        $query = (new QueryBuilder(static::table()))->setModel(static::class);

        if (static::$spatial === []) {
            return $query;
        }

        // Se pide '*' y, despues, la version en texto de cada columna
        // geometrica con el mismo nombre: al repetirse el nombre de
        // columna, el valor que queda en la fila es el ultimo, es decir
        // el texto legible y no el binario.
        $query->addSelect(new Expression(static::table() . '.*'));

        foreach (static::$spatial as $column) {
            $query->addSelect(new Expression(sprintf(
                'ST_AsText(`%s`.`%s`) AS `%s`',
                static::table(),
                $column,
                $column
            )));
        }

        return $query;
    }

    public static function where(string|\Closure|array $column, mixed $operator = null, mixed $value = null): QueryBuilder
    {
        $query = static::query();

        return func_num_args() === 2
            ? $query->where($column, '=', $operator)
            : $query->where($column, $operator, $value);
    }

    public static function whereIn(string $column, array $values): QueryBuilder
    {
        return static::query()->whereIn($column, $values);
    }

    public static function with(string ...$relations): QueryBuilder
    {
        return static::query()->with(...$relations);
    }

    public static function find(int|string $id): ?static
    {
        /** @var static|null $model */
        $model = static::query()->find($id, static::$primaryKey);

        return $model;
    }

    public static function findOrFail(int|string $id): static
    {
        $model = static::find($id);

        if ($model === null) {
            throw new ModelNotFoundException(static::class, $id);
        }

        return $model;
    }

    /** @return list<static> */
    public static function all(): array
    {
        /** @var list<static> $models */
        $models = static::query()->get();

        return $models;
    }

    public static function count(): int
    {
        return static::query()->count();
    }

    /**
     * Construye un modelo a partir de una fila de la base de datos: los
     * valores quedan como "originales" y el modelo se marca como existente.
     *
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): static
    {
        $model = new static();
        $model->attributes = $row;
        $model->original = $row;
        $model->exists = true;

        return $model;
    }

    // -----------------------------------------------------------------
    // Atributos
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $attributes */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            if (static::$fillable === [] || in_array($key, static::$fillable, true)) {
                $this->setAttribute($key, $value);
            }
        }

        return $this;
    }

    /**
     * Asigna atributos sin filtrar por $fillable. Solo para codigo interno
     * de confianza (nunca con datos de la peticion).
     *
     * @param array<string, mixed> $attributes
     */
    public function forceFill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        return $this;
    }

    public function setAttribute(string $key, mixed $value): static
    {
        $mutator = 'set' . str_replace(' ', '', ucwords(str_replace('_', ' ', $key))) . 'Attribute';

        if (method_exists($this, $mutator)) {
            /** @var mixed $value */
            $value = $this->{$mutator}($value);
        }

        $this->attributes[$key] = $value;

        return $this;
    }

    public function getAttribute(string $key): mixed
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->castAttribute($key, $this->attributes[$key]);
        }

        $accessor = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $key))) . 'Attribute';

        if (method_exists($this, $accessor)) {
            return $this->{$accessor}();
        }

        return null;
    }

    public function hasAttribute(string $key): bool
    {
        return array_key_exists($key, $this->attributes);
    }

    /**
     * Columnas de fecha que se convierten siempre, sin declararlas en
     * $casts. Es lo que hacia Eloquent, y de ello depende que la API siga
     * publicando los timestamps en ISO 8601 y no como texto de MySQL.
     */
    private const TIMESTAMPS_IMPLICITOS = ['created_at', 'updated_at', 'deleted_at'];

    private function castAttribute(string $key, mixed $value): mixed
    {
        $cast = static::$casts[$key] ?? null;

        if ($cast === null && in_array($key, self::TIMESTAMPS_IMPLICITOS, true)) {
            $cast = 'datetime';
        }

        if ($cast === null || $value === null) {
            return $value;
        }

        if (str_starts_with($cast, 'decimal:')) {
            return round((float) $value, (int) substr($cast, 8));
        }

        return match ($cast) {
            'int', 'integer' => (int) $value,
            'float', 'double', 'real' => (float) $value,
            'bool', 'boolean' => (bool) $value,
            'string' => (string) $value,
            'array', 'json' => $this->castToArray($value),
            'datetime', 'date', 'timestamp' => $this->castToDate($value),
            default => $value,
        };
    }

    /** @return array<mixed> */
    private function castToArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function castToDate(mixed $value): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeImmutable) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, new \DateTimeZone((string) Config::get('app.timezone', 'America/Bogota')));
        } catch (\Exception) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Atributos modificados respecto a lo que hay en la base de datos.
     *
     * @return array<string, mixed>
     */
    public function getDirty(): array
    {
        $dirty = [];

        foreach ($this->attributes as $key => $value) {
            if (!array_key_exists($key, $this->original) || $this->original[$key] !== $value) {
                $dirty[$key] = $value;
            }
        }

        return $dirty;
    }

    public function isDirty(): bool
    {
        return $this->getDirty() !== [];
    }

    // -----------------------------------------------------------------
    // Persistencia
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $attributes */
    public static function create(array $attributes): static
    {
        $model = new static($attributes);
        $model->save();

        return $model;
    }

    /**
     * Crea el registro sin filtrar por $fillable. Solo para codigo interno.
     *
     * @param array<string, mixed> $attributes
     */
    public static function forceCreate(array $attributes): static
    {
        $model = new static();
        $model->forceFill($attributes);
        $model->save();

        return $model;
    }

    /**
     * Gancho que se ejecuta antes de cada escritura. Las subclases lo
     * sobrescriben para derivar columnas a partir de otras (por ejemplo
     * la geometria de un puesto a partir de su latitud y longitud).
     */
    protected function beforeSave(): void
    {
        // Sin comportamiento por omision.
    }

    public function save(): bool
    {
        $this->beforeSave();

        $now = Dates::nowString();

        if ($this->exists) {
            $dirty = $this->getDirty();

            if ($dirty === []) {
                return true;
            }

            if (static::$timestamps) {
                $dirty['updated_at'] = $now;
                $this->attributes['updated_at'] = $now;
            }

            $key = $this->getKey();

            if ($key === null) {
                throw new LogicException(static::class . ': no se puede actualizar un registro sin clave primaria.');
            }

            static::baseQuery()
                ->where(static::$primaryKey, '=', $key)
                ->update($this->prepareForStorage($dirty));

            $this->original = $this->attributes;

            return true;
        }

        if (static::$timestamps) {
            $this->attributes['created_at'] ??= $now;
            $this->attributes['updated_at'] ??= $now;
        }

        $id = static::baseQuery()->insertGetId($this->prepareForStorage($this->attributes));

        if (!isset($this->attributes[static::$primaryKey])) {
            $this->attributes[static::$primaryKey] = $id;
        }

        $this->exists = true;
        $this->original = $this->attributes;

        return true;
    }

    /** @param array<string, mixed> $attributes */
    public function update(array $attributes): bool
    {
        $this->fill($attributes);

        return $this->save();
    }

    /**
     * Convierte los valores PHP a algo que MySQL acepte: los arrays van
     * como JSON, los booleanos como 0/1 y las fechas en formato SQL.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function prepareForStorage(array $values): array
    {
        $prepared = [];

        foreach ($values as $key => $value) {
            if ($value instanceof Expression) {
                $prepared[$key] = $value;

                continue;
            }

            // Columna geometrica: el valor llega como WKT y MySQL necesita
            // que se interprete con el sistema de referencia 4326 (el de
            // las coordenadas GPS).
            if (in_array($key, static::$spatial, true) && is_string($value) && $value !== '') {
                $prepared[$key] = new Expression('ST_GeomFromText(?, 4326)', [$value]);

                continue;
            }

            $prepared[$key] = match (true) {
                is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                is_bool($value) => $value ? 1 : 0,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
                default => $value,
            };
        }

        return $prepared;
    }

    public function delete(): bool
    {
        $key = $this->getKey();

        if ($key === null) {
            return false;
        }

        if (static::$softDeletes) {
            $now = Dates::nowString();
            $this->attributes[static::$deletedAt] = $now;

            static::baseQuery()
                ->where(static::$primaryKey, '=', $key)
                ->update([static::$deletedAt => $now]);

            return true;
        }

        static::baseQuery()->where(static::$primaryKey, '=', $key)->delete();
        $this->exists = false;

        return true;
    }

    public function forceDelete(): bool
    {
        $key = $this->getKey();

        if ($key === null) {
            return false;
        }

        static::baseQuery()->where(static::$primaryKey, '=', $key)->delete();
        $this->exists = false;

        return true;
    }

    public function restore(): bool
    {
        if (!static::$softDeletes) {
            return false;
        }

        $key = $this->getKey();

        if ($key === null) {
            return false;
        }

        $this->attributes[static::$deletedAt] = null;

        static::baseQuery()
            ->where(static::$primaryKey, '=', $key)
            ->update([static::$deletedAt => null]);

        return true;
    }

    public function refresh(): static
    {
        $key = $this->getKey();

        if ($key !== null) {
            $fresh = static::query()->withTrashed()->find($key, static::$primaryKey);

            if ($fresh instanceof static) {
                $this->attributes = $fresh->attributes;
                $this->original = $fresh->original;
                $this->relations = [];
            }
        }

        return $this;
    }

    /**
     * Consulta sin el filtro de soft deletes ni hidratacion: la usan las
     * escrituras, que deben poder tocar incluso filas borradas logicamente.
     */
    private static function baseQuery(): QueryBuilder
    {
        return new QueryBuilder(static::table());
    }

    // -----------------------------------------------------------------
    // Relaciones
    // -----------------------------------------------------------------

    /** @param class-string<Model> $related */
    protected function belongsTo(string $related, ?string $foreignKey = null, ?string $ownerKey = null): BelongsTo
    {
        $foreignKey ??= $this->guessForeignKey($related);

        return new BelongsTo($this, $related, $foreignKey, $ownerKey ?? $related::primaryKey());
    }

    /** @param class-string<Model> $related */
    protected function hasMany(string $related, ?string $foreignKey = null, ?string $localKey = null): HasMany
    {
        $foreignKey ??= $this->guessForeignKey(static::class);

        return new HasMany($this, $related, $foreignKey, $localKey ?? static::primaryKey());
    }

    /** @param class-string<Model> $related */
    protected function hasOne(string $related, ?string $foreignKey = null, ?string $localKey = null): HasOne
    {
        $foreignKey ??= $this->guessForeignKey(static::class);

        return new HasOne($this, $related, $foreignKey, $localKey ?? static::primaryKey());
    }

    /** @param class-string<Model> $related */
    protected function belongsToMany(
        string $related,
        string $pivotTable,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null
    ): BelongsToMany {
        return new BelongsToMany(
            $this,
            $related,
            $pivotTable,
            $foreignPivotKey ?? $this->guessForeignKey(static::class),
            $relatedPivotKey ?? $this->guessForeignKey($related)
        );
    }

    /** @param class-string<Model> $class */
    private function guessForeignKey(string $class): string
    {
        $short = substr($class, (int) strrpos($class, '\\') + 1);

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $short) ?? $short) . '_id';
    }

    public function relationLoaded(string $relation): bool
    {
        return array_key_exists($relation, $this->relations);
    }

    public function getRelation(string $relation): mixed
    {
        return $this->relations[$relation] ?? null;
    }

    public function setRelation(string $relation, mixed $value): static
    {
        $this->relations[$relation] = $value;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getRelations(): array
    {
        return $this->relations;
    }

    /**
     * Carga relaciones sobre un modelo ya obtenido: $user->load('role').
     */
    public function load(string ...$relations): static
    {
        static::eagerLoadRelations([$this], $relations);

        return $this;
    }

    /**
     * Carga las relaciones indicadas para una coleccion de modelos usando
     * una sola consulta por relacion (evita el problema N+1).
     *
     * @param list<Model> $models
     * @param list<string> $relations
     */
    public static function eagerLoadRelations(array $models, array $relations): void
    {
        if ($models === []) {
            return;
        }

        foreach ($relations as $name) {
            // Relaciones anidadas: 'votante.municipio'
            $nested = null;

            if (str_contains($name, '.')) {
                [$name, $nested] = explode('.', $name, 2);
            }

            $first = $models[0];

            if (!method_exists($first, $name)) {
                throw new RuntimeException(static::class . ": la relacion '{$name}' no existe.");
            }

            /** @var mixed $relation */
            $relation = $first->{$name}();

            if (!$relation instanceof Relation) {
                throw new RuntimeException(static::class . ": '{$name}' no devuelve una relacion.");
            }

            $relation->eagerLoad($models, $name);

            if ($nested === null) {
                continue;
            }

            $children = [];

            foreach ($models as $model) {
                $value = $model->getRelation($name);

                if ($value instanceof Model) {
                    $children[] = $value;
                } elseif (is_array($value)) {
                    foreach ($value as $child) {
                        if ($child instanceof Model) {
                            $children[] = $child;
                        }
                    }
                }
            }

            if ($children !== []) {
                $children[0]::eagerLoadRelations($children, [$nested]);
            }
        }
    }

    // -----------------------------------------------------------------
    // Acceso dinamico
    // -----------------------------------------------------------------

    public function __get(string $key): mixed
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->castAttribute($key, $this->attributes[$key]);
        }

        if (array_key_exists($key, $this->relations)) {
            return $this->relations[$key];
        }

        $accessor = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $key))) . 'Attribute';

        if (method_exists($this, $accessor)) {
            return $this->{$accessor}();
        }

        // Acceso a una relacion como propiedad: la carga y la memoriza.
        if (method_exists($this, $key)) {
            /** @var mixed $relation */
            $relation = $this->{$key}();

            if ($relation instanceof Relation) {
                $this->relations[$key] = $relation->getResults();

                return $this->relations[$key];
            }
        }

        return null;
    }

    public function __set(string $key, mixed $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return array_key_exists($key, $this->attributes)
            || array_key_exists($key, $this->relations)
            || $this->getAttribute($key) !== null;
    }

    public function __unset(string $key): void
    {
        unset($this->attributes[$key], $this->relations[$key]);
    }

    // -----------------------------------------------------------------
    // Serializacion
    // -----------------------------------------------------------------

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = [];

        foreach ($this->attributes as $key => $value) {
            if (in_array($key, static::$hidden, true)) {
                continue;
            }

            $cast = $this->castAttribute($key, $value);
            $data[$key] = $cast instanceof \DateTimeInterface ? $cast->format(DATE_ATOM) : $cast;
        }

        foreach (static::$appends as $key) {
            $value = $this->getAttribute($key);
            $data[$key] = $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value;
        }

        foreach ($this->relations as $key => $value) {
            if (in_array($key, static::$hidden, true)) {
                continue;
            }

            // La clave va en snake_case, no con el nombre del metodo que
            // declara la relacion: el frontend lee puesto_votacion y
            // cargo_electoral porque asi serializaba Eloquent.
            $key = self::snake($key);

            if ($value instanceof Model) {
                $data[$key] = $value->toArray();
            } elseif (is_array($value)) {
                $data[$key] = array_map(
                    static fn ($item) => $item instanceof Model ? $item->toArray() : $item,
                    $value
                );
            } else {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    /** Convierte unNombreCamello en un_nombre_camello. */
    private static function snake(string $value): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $value));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Devuelve solo las claves indicadas, ya serializadas. Los
     * controladores lo usan para construir respuestas con el contrato
     * exacto que espera el frontend.
     *
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $all = $this->toArray();

        return array_intersect_key($all, array_flip($keys));
    }
}
