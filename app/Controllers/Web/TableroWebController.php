<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\AgregadosService;
use App\Services\ResultadosPreconteoService;
use App\Services\TerritorioTableroService;

/**
 * Apoyo del tablero del Dia D: selector de territorio en cascada y sala de situacion.
 *
 * Todas las rutas exigen sesion y el permiso diad.tablero.view (se declara en routes/web.php). Los datos de
 * resultados salen de ResultadosPreconteoService, el mismo servicio de la API publica y del flujo SSE.
 */
final class TableroWebController extends WebController
{
    public function __construct(
        private readonly TerritorioTableroService $territorio = new TerritorioTableroService(),
        private readonly ResultadosPreconteoService $resultados = new ResultadosPreconteoService()
    ) {
    }

    /** GET /dia-d/territorio?nivel=&padre=&padre_tipo=&cargo= : opciones del selector en cascada. */
    public function territorio(Request $request): Response
    {
        $nivel = $request->string('nivel', '');

        if (!in_array($nivel, TerritorioTableroService::NIVELES, true)) {
            return Response::json(['success' => true, 'data' => []]);
        }

        $padre = $request->integer('padre', 0);
        $cargo = $request->integer('cargo', 0);
        $padreTipo = $request->string('padre_tipo', '');

        return Response::json([
            'success' => true,
            'data' => $this->territorio->opciones(
                $nivel,
                $padre > 0 ? $padre : null,
                $padreTipo === 'comuna' ? 'comuna' : 'municipio',
                $cargo > 0 ? $cargo : null
            ),
        ]);
    }

    /** GET /dia-d/sala : pantalla completa para proyectar (todas las corporaciones de la eleccion). */
    public function sala(Request $request): Response
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));
        $eleccion = $this->eleccion($request);
        [$ambito, $ambitoId] = $this->ambito($request, $campana?->getAttribute('departamento_id') === null ? null : (int) $campana->getAttribute('departamento_id'));

        return $this->vistaSuelta('pages/dashboard/sala', [
            'titulo' => 'Sala de situación',
            'eleccion' => $eleccion,
            'ambito' => $ambito,
            'ambitoId' => $ambitoId,
            'cadena' => $ambitoId > 0 ? $this->territorio->cadena($ambito, $ambitoId) : [],
        ]);
    }

    /** GET /dia-d/sala/datos : una sola respuesta con todos los cargos del territorio (sondeo cada 5-10 s). */
    public function salaDatos(Request $request): Response
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));
        $eleccion = $this->eleccion($request);
        [$ambito, $ambitoId] = $this->ambito($request, $campana?->getAttribute('departamento_id') === null ? null : (int) $campana->getAttribute('departamento_id'));

        if ($eleccion === null || $ambitoId <= 0) {
            return Response::json(['success' => true, 'data' => ['cargos' => [], 'scope_nombre' => null, 'actualizado' => null]]);
        }

        return Response::json(['success' => true, 'data' => $this->resultados->sala((int) $eleccion['id'], $ambito, $ambitoId)]);
    }

    /**
     * La eleccion pedida (?eleccion=) o la activa.
     *
     * @return array{id: int, nombre: string}|null
     */
    private function eleccion(Request $request): ?array
    {
        $pedida = $request->integer('eleccion', 0);
        $fila = $pedida > 0
            ? Database::connection()->selectOne('SELECT `id`, `nombre` FROM `elections` WHERE `id` = ?', [$pedida])
            : Database::connection()->selectOne('SELECT `id`, `nombre` FROM `elections` WHERE `activa` = 1 ORDER BY `fecha` DESC LIMIT 1');

        return $fila === null ? null : ['id' => (int) $fila['id'], 'nombre' => (string) $fila['nombre']];
    }

    /**
     * El ambito pedido o, si no hay, el departamento de la campana.
     *
     * @return array{0: string, 1: int}
     */
    private function ambito(Request $request, ?int $departamentoCampana): array
    {
        $ambito = $request->string('scope_type', '');
        $id = $request->integer('scope_id', 0);

        if (in_array($ambito, AgregadosService::AMBITOS, true) && $id > 0) {
            return [$ambito, $id];
        }

        return $departamentoCampana !== null && $departamentoCampana > 0 ? ['DEPARTAMENTO', $departamentoCampana] : ['DEPARTAMENTO', 0];
    }
}
