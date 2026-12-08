<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Logistica\CatalogoLogisticaService;

/**
 * Base de las pantallas CRUD de los catalogos de logistica (vehiculos, conductores, puntos de encuentro).
 *
 * Leer exige logistica.view y escribir logistica.manage (lo aplican las rutas). Un id de otra campana es 404.
 * Las bajas son logicas: el boton "Dar de baja" solo cambia el estado a inactivo.
 */
abstract class CatalogoLogisticaWebController extends LogisticaWebController
{
    abstract protected function servicio(): CatalogoLogisticaService;

    /** Ruta base: '/logistica/vehiculos'. */
    abstract protected function base(): string;

    /** Carpeta de las vistas del formulario: 'vehiculos'. */
    abstract protected function carpeta(): string;

    /** @return array{singular: string, plural: string, descripcion: string, nuevo: string} */
    abstract protected function textos(): array;

    /** @return list<array{titulo: string, clase?: string}> */
    abstract protected function columnas(): array;

    /** @return list<mixed> celdas de la fila (texto o ['html' => ...] ya escapado) */
    abstract protected function fila(Model $registro): array;

    /**
     * Datos extra para el formulario (listas de municipios, etc.).
     *
     * @return array<string, mixed>
     */
    protected function datosFormulario(int $campanaId): array
    {
        return [];
    }

    /**
     * Datos extra que solo tiene un registro ya creado (por ejemplo, los costos de un vehiculo).
     *
     * @return array<string, mixed>
     */
    protected function datosRegistro(int $campanaId, Model $registro): array
    {
        return [];
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = ['estado' => $request->string('estado'), 'q' => $request->string('q')];
        $resultado = $this->servicio()->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20);
        $puedeGestionar = $this->puede($request, 'logistica.manage');
        $base = $this->base();
        $csrf = Session::token();

        $filas = [];

        foreach ($resultado['data'] as $registro) {
            $fila = $this->fila($registro);

            if ($puedeGestionar) {
                $id = (int) $registro->getKey();
                $activo = (string) $registro->getAttribute('estado') === 'activo';
                $fila[] = ['html' => '<div class="flex flex-wrap items-center gap-3">'
                    . '<a href="' . e($base . '/' . $id . '/editar') . '" class="text-sm font-medium text-primary-700 hover:underline">Editar</a>'
                    . '<form method="post" action="' . e($base . '/' . $id . '/estado') . '"'
                    . ($activo ? ' data-confirmar="' . e('Dar de baja este registro? No se borra: queda inactivo y se puede reactivar.') . '"' : '') . '>'
                    . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
                    . '<input type="hidden" name="estado" value="' . ($activo ? 'inactivo' : 'activo') . '">'
                    . '<button type="submit" class="text-sm font-medium ' . ($activo ? 'text-red-600' : 'text-green-700') . ' hover:underline">'
                    . ($activo ? 'Dar de baja' : 'Reactivar') . '</button></form></div>'];
            }
        }

        $columnas = $this->columnas();

        if ($puedeGestionar) {
            $columnas[] = ['titulo' => 'Acciones'];
        }

        $t = $this->textos();

        return $this->vista($request, 'pages/logistica/catalogo-index', [
            'titulo' => $t['plural'],
            'descripcion' => $t['descripcion'],
            'base' => $base,
            'nuevoTexto' => $t['nuevo'],
            'puedeGestionar' => $puedeGestionar,
            'columnas' => $columnas,
            'filas' => $filas,
            'meta' => $resultado['meta'],
            'filtros' => $filtros,
        ]);
    }

    public function crear(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/logistica/' . $this->carpeta() . '/form', [
            'titulo' => $this->textos()['nuevo'],
            'registro' => null,
            'base' => $this->base(),
        ] + $this->datosFormulario($campanaId));
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, $this->servicio()->reglas());

        if ($datos === null) {
            return $this->redirigir($this->base() . '/nuevo');
        }

        return $this->intentar($request, $this->base() . '/nuevo', function () use ($campanaId, $datos, $request): Response {
            $this->servicio()->crear($campanaId, $datos, $this->usuarioId($request));

            return $this->conExito($this->base(), $this->textos()['singular'] . ' creado.');
        });
    }

    public function editar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $registro = $this->servicio()->obtener($campanaId, (int) $id);

        if ($registro === null) {
            return $this->noEncontrado();
        }

        return $this->vista($request, 'pages/logistica/' . $this->carpeta() . '/form', [
            'titulo' => 'Editar ' . mb_strtolower($this->textos()['singular']),
            'registro' => $registro,
            'base' => $this->base(),
        ] + $this->datosRegistro($campanaId, $registro) + $this->datosFormulario($campanaId));
    }

    public function actualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->servicio()->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        $datos = $this->validar($request, $this->servicio()->reglas());

        if ($datos === null) {
            return $this->redirigir($this->base() . '/' . (int) $id . '/editar');
        }

        return $this->intentar($request, $this->base() . '/' . (int) $id . '/editar', function () use ($campanaId, $id, $datos, $request): Response {
            $this->servicio()->actualizar($campanaId, (int) $id, $datos, $this->usuarioId($request));

            return $this->conExito($this->base(), $this->textos()['singular'] . ' actualizado.');
        });
    }

    public function estado(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, ['estado' => 'required|in:activo,inactivo']);

        if ($datos === null) {
            return $this->redirigir($this->base());
        }

        $registro = $this->servicio()->cambiarEstado($campanaId, (int) $id, (string) $datos['estado']);

        if ($registro === null) {
            return $this->noEncontrado();
        }

        return $this->conExito($this->base(), $datos['estado'] === 'inactivo' ? 'Dado de baja.' : 'Reactivado.');
    }
}
