<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Logistica\CostoLogisticoService;
use App\Services\Logistica\Formato;

/**
 * Base de las pantallas de costos de logistica (combustible, reembolsos, refrigerios).
 *
 * Ver exige logistica.view; crear y editar, logistica.manage; aprobar o rechazar, logistica.aprobar (lo aplican las
 * rutas). Aprobar crea un gasto, asi que ademas exige gastos.edit, el permiso que el modulo de Gastos usa para aprobar.
 * Un registro de otra campana es 404.
 */
abstract class CostoLogisticoWebController extends LogisticaWebController
{
    abstract protected function servicio(): CostoLogisticoService;

    /** Ruta base: '/logistica/combustible'. */
    abstract protected function base(): string;

    /** Carpeta de la vista del formulario: 'combustible'. */
    abstract protected function carpeta(): string;

    /** @return array{singular: string, plural: string, descripcion: string, nuevo: string, vacio: string} */
    abstract protected function textos(): array;

    /** @return list<array{titulo: string, clase?: string}> columnas sin la de acciones */
    abstract protected function columnas(): array;

    /**
     * @param array<string, mixed> $f
     * @return list<mixed> celdas de la fila (texto o ['html' => ...] ya escapado), sin la de acciones
     */
    abstract protected function fila(array $f): array;

    /**
     * Campos del filtro de la lista.
     *
     * @return list<array{nombre: string, etiqueta: string, tipo: string, opciones?: list<array{valor: string, texto: string}>}>
     */
    abstract protected function camposFiltro(int $campanaId): array;

    /**
     * @param array<string, mixed> $resultado
     * @return list<string> frases con los totales del filtro
     */
    abstract protected function totalesTexto(array $resultado): array;

    /**
     * Datos extra del formulario (listas de vehiculos, conductores...).
     *
     * @param array<string, mixed>|null $registro
     * @return array<string, mixed>
     */
    protected function datosFormulario(int $campanaId, ?array $registro): array
    {
        return [];
    }

    /** Texto de cumplimiento que se muestra arriba de la lista (null si no aplica). */
    protected function aviso(): ?string
    {
        return null;
    }

    /** HTML extra sobre la lista (por ejemplo, las sugerencias de refrigerios). */
    protected function extraLista(Request $request, int $campanaId): string
    {
        return '';
    }

    /**
     * Pestanas de navegacion entre pantallas hermanas (combustible y reembolsos).
     *
     * @return list<array{href: string, texto: string}>
     */
    protected function pestanas(): array
    {
        return [];
    }

    /** Columna que guarda el estado del costo. */
    protected function columnaEstado(): string
    {
        return 'estado';
    }

    /**
     * Acciones adicionales de una fila (cambios de estado de la entrega, etc.).
     *
     * @param array<string, mixed> $f
     */
    protected function accionesExtra(array $f, bool $puedeGestionar): string
    {
        return '';
    }

    /** @return array<string, string> */
    protected function leerFiltros(Request $request, int $campanaId): array
    {
        $filtros = [];

        foreach ($this->camposFiltro($campanaId) as $campo) {
            $filtros[$campo['nombre']] = $request->string($campo['nombre']);
        }

        return $filtros;
    }

    public function index(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->leerFiltros($request, $campanaId);
        $resultado = $this->servicio()->listar($campanaId, $filtros, max(1, $request->integer('page', 1)), 20);
        $puedeGestionar = $this->puede($request, 'logistica.manage');
        $puedeAprobar = $this->puede($request, 'logistica.aprobar');
        $puedeAprobarGasto = $puedeAprobar && $this->puede($request, 'gastos.edit');

        $filas = [];

        foreach ($resultado['data'] as $f) {
            $fila = $this->fila($f);
            $fila[] = ['html' => $this->acciones($f, $puedeGestionar, $puedeAprobar, $puedeAprobarGasto)];
            $filas[] = $fila;
        }

        $t = $this->textos();

        return $this->vista($request, 'pages/logistica/costos/lista', [
            'titulo' => $t['plural'],
            'descripcion' => $t['descripcion'],
            'base' => $this->base(),
            'nuevoTexto' => $t['nuevo'],
            'vacioTexto' => $t['vacio'],
            'puedeGestionar' => $puedeGestionar,
            'aviso' => $this->aviso(),
            'pestanas' => $this->pestanas(),
            'rutaActual' => $this->base(),
            'extra' => $this->extraLista($request, $campanaId),
            'filtrosDef' => $this->camposFiltro($campanaId),
            'filtros' => $filtros,
            'columnas' => array_merge($this->columnas(), [['titulo' => 'Acciones']]),
            'filas' => $filas,
            'meta' => $resultado['meta'],
            'totales' => $this->totalesTexto($resultado),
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
            'prefill' => $request->only(['vehiculo_id', 'ruta_id', 'fecha', 'puesto_votacion_id', 'cantidad_planeada', 'destinatarios', 'notas']),
            'base' => $this->base(),
        ] + $this->datosFormulario($campanaId, null));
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

            return $this->conExito($this->base(), $this->textos()['singular'] . ' registrado.');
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

        if ((string) $registro[$this->columnaEstado()] !== 'registrada') {
            return $this->conError($this->base(), 'Este registro ya fue aprobado o rechazado y no se edita.');
        }

        return $this->vista($request, 'pages/logistica/' . $this->carpeta() . '/form', [
            'titulo' => 'Editar ' . mb_strtolower($this->textos()['singular']),
            'registro' => $registro,
            'prefill' => [],
            'base' => $this->base(),
        ] + $this->datosFormulario($campanaId, $registro));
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

    public function aprobar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        // Aprobar crea un gasto: se exige tambien el permiso con el que Gastos aprueba.
        if (!$this->puede($request, 'gastos.edit')) {
            return Response::error('Aprobar crea un gasto de campana: ademas de aprobar logistica necesitas el permiso gastos.edit.', 403);
        }

        return $this->intentar($request, $this->base(), function () use ($campanaId, $id, $request): Response {
            $r = $this->servicio()->aprobar($campanaId, (int) $id, (int) $this->usuarioId($request));

            if ($r === null) {
                return $this->noEncontrado();
            }

            $gasto = '#' . (int) $r['fila']['gasto_id'];

            return $this->conExito(
                $this->base(),
                $r['creado']
                    ? "Aprobado. Se creo el gasto {$gasto} pendiente de aprobacion en Gastos."
                    : "Ya estaba aprobado: el gasto {$gasto} ya existia y no se duplico."
            );
        });
    }

    public function rechazar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $datos = $this->validar($request, ['motivo' => 'required|string|max:500']);

        if ($datos === null) {
            return $this->conError($this->base(), 'Escribe el motivo del rechazo.');
        }

        return $this->intentar($request, $this->base(), function () use ($campanaId, $id, $datos, $request): Response {
            $fila = $this->servicio()->rechazar($campanaId, (int) $id, (string) $datos['motivo'], (int) $this->usuarioId($request));

            return $fila === null ? $this->noEncontrado() : $this->conExito($this->base(), 'Rechazado. No se creo ningun gasto.');
        });
    }

    /**
     * Celda de acciones: editar, aprobar, rechazar (con motivo) o el enlace al gasto.
     *
     * @param array<string, mixed> $f
     */
    private function acciones(array $f, bool $puedeGestionar, bool $puedeAprobar, bool $puedeAprobarGasto): string
    {
        $id = (int) $f['id'];
        $base = $this->base();
        $csrf = Session::token();
        $estado = (string) $f[$this->columnaEstado()];
        $html = '<div class="flex flex-col items-start gap-2">';

        if ($estado === 'registrada') {
            $html .= '<div class="flex flex-wrap items-center gap-3">';

            if ($puedeGestionar) {
                $html .= '<a href="' . e($base . '/' . $id . '/editar') . '" class="text-sm font-medium text-primary-700 hover:underline">Editar</a>';
            }

            if ($puedeAprobarGasto) {
                $html .= '<form method="post" action="' . e($base . '/' . $id . '/aprobar') . '" data-confirmar="'
                    . e('Aprobar crea un gasto pendiente de aprobacion en Gastos. Continuar?') . '">'
                    . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
                    . '<button type="submit" class="rounded-lg bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700">Aprobar</button></form>';
            }

            $html .= '</div>';

            if ($puedeAprobar) {
                $html .= '<details class="text-sm"><summary class="cursor-pointer font-medium text-red-600">Rechazar</summary>'
                    . '<form method="post" action="' . e($base . '/' . $id . '/rechazar') . '" class="mt-2 flex flex-wrap items-center gap-2">'
                    . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
                    . '<input type="text" name="motivo" required maxlength="500" placeholder="Motivo del rechazo" class="w-48 rounded-lg border border-gray-300 px-2 py-1.5 text-sm">'
                    . '<button type="submit" class="rounded-lg border border-red-300 px-3 py-1.5 text-sm text-red-600 hover:bg-red-50">Rechazar</button></form></details>';
            }
        } elseif ($estado === 'rechazada' && !empty($f['motivo_rechazo'])) {
            $html .= '<span class="max-w-xs text-xs text-gray-500">Motivo: ' . e((string) $f['motivo_rechazo']) . '</span>';
        } elseif (!empty($f['gasto_id'])) {
            $html .= '<a href="/gastos" class="text-xs text-primary-700 hover:underline">Gasto #' . (int) $f['gasto_id']
                . ($f['gasto_estado'] !== null ? ' (' . e((string) $f['gasto_estado']) . ')' : '') . '</a>';
        }

        $html .= $this->accionesExtra($f, $puedeGestionar);

        return $html . '</div>';
    }

    /**
     * Opciones de selector a partir de filas de la base o modelos.
     *
     * @param list<mixed> $filas
     * @param callable(mixed): string $texto
     * @return list<array{valor: string, texto: string}>
     */
    protected static function opciones(array $filas, callable $texto): array
    {
        return array_map(static function (mixed $f) use ($texto): array {
            $id = $f instanceof \App\Core\Model ? $f->getKey() : $f['id'];

            return ['valor' => (string) $id, 'texto' => $texto($f)];
        }, $filas);
    }

    /** @return list<array{valor: string, texto: string}> estados de un costo para el filtro */
    protected static function opcionesEstadoCosto(): array
    {
        return array_map(
            static fn (string $e): array => ['valor' => $e, 'texto' => Formato::etiquetaCosto($e)],
            CostoLogisticoService::ESTADOS
        );
    }

    /** Insignia del estado de un costo. */
    protected static function insigniaCosto(string $estado): string
    {
        return self::insignia(Formato::etiquetaCosto($estado), Formato::varianteCosto($estado));
    }
}
