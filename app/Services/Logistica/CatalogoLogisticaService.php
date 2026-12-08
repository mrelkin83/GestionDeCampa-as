<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Model;
use App\Core\ValidationException;
use App\Services\Auditoria;
use PDOException;

/**
 * Base de los catalogos de logistica (vehiculos, conductores, puntos de encuentro).
 *
 * Todo se filtra por la campana: un id de otra campana es "no encontrado" (el controlador responde 404).
 * Las bajas son logicas (estado 'inactivo'): hay rutas que apuntan a estos registros y no se pierde historia.
 */
abstract class CatalogoLogisticaService
{
    /** @return class-string<Model> */
    abstract protected function modelo(): string;

    /** Nombre corto para la auditoria: 'vehiculo', 'conductor', 'punto_encuentro'. */
    abstract protected function entidad(): string;

    /** @return list<string> columnas de texto sobre las que busca el filtro 'q' */
    abstract protected function columnasBusqueda(): array;

    abstract protected function columnaOrden(): string;

    /** Reglas de validacion de formulario (altas y ediciones) */
    abstract public function reglas(): array;

    /**
     * Normaliza los datos validados antes de guardarlos.
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    protected function normalizar(array $datos): array
    {
        return array_map(static fn (mixed $v): mixed => LogisticaSupport::limpiar($v), $datos);
    }

    /**
     * Reglas de negocio (unicidad, pertenencia a la campana). Lanza ValidationException (422).
     *
     * @param array<string, mixed> $datos
     */
    protected function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
    }

    /**
     * @param array<string, mixed> $filtros estado, q
     * @return array{data: list<Model>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $modelo = $this->modelo();
        $query = $modelo::query()->where('campana_id', '=', $campanaId);

        $estado = (string) ($filtros['estado'] ?? '');

        if (in_array($estado, ['activo', 'inactivo'], true)) {
            $query->where('estado', '=', $estado);
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $columnas = $this->columnasBusqueda();

            $query->where(static function ($sub) use ($columnas, $like): void {
                foreach ($columnas as $i => $columna) {
                    $i === 0 ? $sub->where($columna, 'like', $like) : $sub->orWhere($columna, 'like', $like);
                }
            });
        }

        /** @var array{data: list<Model>, meta: array<string, int>} $resultado */
        $resultado = $query->orderBy($this->columnaOrden())->paginate($porPagina, $pagina);

        return $resultado;
    }

    public function obtener(int $campanaId, int $id): ?Model
    {
        $modelo = $this->modelo();

        $registro = $modelo::query()
            ->where('id', '=', $id)
            ->where('campana_id', '=', $campanaId)
            ->first();

        return $registro instanceof Model ? $registro : null;
    }

    /**
     * Registros activos para los selectores. Si se pasa $incluirId, ese tambien se incluye aunque este inactivo
     * (para no perderlo al editar).
     *
     * @return list<Model>
     */
    public function opciones(int $campanaId, ?int $incluirId = null): array
    {
        $modelo = $this->modelo();
        $query = $modelo::query()->where('campana_id', '=', $campanaId);

        if ($incluirId === null) {
            $query->where('estado', '=', 'activo');
        } else {
            $query->where(static function ($sub) use ($incluirId): void {
                $sub->where('estado', '=', 'activo')->orWhere('id', '=', $incluirId);
            });
        }

        /** @var list<Model> $filas */
        $filas = $query->orderBy($this->columnaOrden())->limit(1000)->get();

        return $filas;
    }

    /** @param array<string, mixed> $datos */
    public function crear(int $campanaId, array $datos, ?int $userId = null): Model
    {
        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, null);

        $modelo = $this->modelo();

        try {
            $registro = $modelo::create($datos + ['campana_id' => $campanaId, 'estado' => 'activo']);
        } catch (PDOException $e) {
            throw $this->comoValidacion($e);
        }

        Auditoria::registrar('logistica.' . $this->entidad() . '.crear', $this->entidad(), (int) $registro->getKey(), [
            'campana_id' => $campanaId,
        ]);

        return $registro;
    }

    /**
     * @param array<string, mixed> $datos
     * @return Model|null null si no existe en esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $userId = null): ?Model
    {
        $registro = $this->obtener($campanaId, $id);

        if ($registro === null) {
            return null;
        }

        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, $id);

        // Nunca se cambia de campana ni de estado por aqui (el estado tiene su propia accion).
        unset($datos['campana_id'], $datos['estado']);

        try {
            $registro->update($datos);
        } catch (PDOException $e) {
            throw $this->comoValidacion($e);
        }

        Auditoria::registrar('logistica.' . $this->entidad() . '.actualizar', $this->entidad(), $id, [
            'campana_id' => $campanaId,
            'campos' => array_keys($datos),
        ]);

        return $registro;
    }

    /** Baja o alta logica. Devuelve null si no existe en esta campana. */
    public function cambiarEstado(int $campanaId, int $id, string $estado): ?Model
    {
        if (!in_array($estado, ['activo', 'inactivo'], true)) {
            throw new ValidationException(['estado' => ['El estado debe ser activo o inactivo.']]);
        }

        $registro = $this->obtener($campanaId, $id);

        if ($registro === null) {
            return null;
        }

        if ((string) $registro->getAttribute('estado') !== $estado) {
            $registro->update(['estado' => $estado]);

            Auditoria::registrar(
                'logistica.' . $this->entidad() . ($estado === 'inactivo' ? '.desactivar' : '.activar'),
                $this->entidad(),
                $id,
                ['campana_id' => $campanaId]
            );
        }

        return $registro;
    }

    /** Convierte un choque de unicidad de la base (carrera) en un error 422 legible. */
    protected function comoValidacion(PDOException $e): PDOException|ValidationException
    {
        if ((string) $e->getCode() === '23000') {
            return new ValidationException(['_' => ['Ya existe un registro con esos datos en la campana.']]);
        }

        return $e;
    }
}
