<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\Logistica\MovilizacionService;
use App\Support\Descarga;

/**
 * Tablero de movilizacion y marcador de "ya voto" del dia D.
 *
 * Ver el tablero y descargar pendientes exige movilizacion.view; marcar, "necesita transporte" e importar
 * cedulas exigen movilizacion.marcar (lo aplican las rutas). Se registra PARTICIPACION, nunca por quien voto.
 * Los endpoints /datos, /lista, /voto y /transporte devuelven JSON para el JavaScript de la pantalla
 * (tablero con refresco automatico y marcador pensado para el celular).
 */
final class MovilizacionWebController extends LogisticaWebController
{
    public function __construct(private readonly MovilizacionService $movilizacion = new MovilizacionService())
    {
    }

    /** @return array<string, mixed> */
    private function filtros(Request $request): array
    {
        return [
            'municipio_id' => $request->integer('municipio_id'),
            'zona_id' => $request->integer('zona_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'lider_id' => $request->integer('lider_id'),
            'fecha' => $request->string('fecha'),
        ];
    }

    public function tablero(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $filtros = $this->filtros($request);

        return $this->vista($request, 'pages/logistica/movilizacion/tablero', [
            'titulo' => 'Movilizacion del dia D',
            'resumen' => $this->movilizacion->resumenCorto($campanaId, $filtros),
            'catalogo' => $this->movilizacion->catalogoFiltros($campanaId),
            'filtros' => $this->movilizacion->filtros($filtros),
            'refresco' => max(30, min(60, (int) config('movilizacion.refresco_segundos', 45))),
            'puedeMarcar' => $this->puede($request, 'movilizacion.marcar'),
            'puedeCostos' => $this->puede($request, 'logistica.view'),
        ]);
    }

    /** Resumen en JSON: lo consulta el tablero cada 30 a 60 segundos. */
    public function datos(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        return Response::success($this->movilizacion->resumenCorto($campanaId, $this->filtros($request)));
    }

    public function pendientesCsv(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $csv = $this->movilizacion->exportarPendientesCsv($campanaId, $this->filtros($request), $this->usuarioId($request));

        return Descarga::respuesta($csv, 'pendientes-movilizacion.csv', Descarga::MIME_CSV);
    }

    public function marcar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $catalogo = $this->movilizacion->catalogoFiltros($campanaId);
        $puntos = (new \App\Services\Logistica\PuntoEncuentroService())->opciones($campanaId);

        return $this->vista($request, 'pages/logistica/movilizacion/marcar', [
            'titulo' => 'Marcar votantes',
            'catalogo' => $catalogo,
            'puntos' => array_map(
                static fn (\App\Core\Model $p): array => ['id' => (int) $p->getKey(), 'nombre' => (string) $p->getAttribute('nombre')],
                $puntos
            ),
            'filtros' => $this->movilizacion->filtros($this->filtros($request)),
        ]);
    }

    /** Lista paginada para el marcador (busqueda por cedula o nombre). */
    public function lista(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        $estado = $request->string('estado', 'pendientes');
        $estado = in_array($estado, ['pendientes', 'votaron', 'todos'], true) ? $estado : 'pendientes';

        return Response::paginated($this->movilizacion->listar(
            $campanaId,
            $this->filtros($request),
            $estado,
            $request->string('q'),
            max(1, $request->integer('page', 1)),
            max(1, min(50, $request->integer('por_pagina', (int) config('movilizacion.por_pagina', 20))))
        ));
    }

    /** Marca o desmarca "ya voto" (JSON). Cuerpo: ya_voto = true|false. Idempotente. */
    public function votar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        $datos = Validator::make($request->all(), ['ya_voto' => 'required|boolean'])->validate();
        $r = $this->movilizacion->marcarVoto(
            $campanaId,
            (int) $id,
            filter_var($datos['ya_voto'], FILTER_VALIDATE_BOOLEAN),
            $this->usuarioId($request),
            'web'
        );

        return $r === null ? Response::error('Votante no encontrado en esta campana.', 404) : Response::success($r);
    }

    /** Actualiza "necesita transporte" y el punto de encuentro (JSON). */
    public function transporte(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return Response::error('No tienes una campana activa.', 400);
        }

        $datos = Validator::make($request->all(), [
            'necesita_transporte' => 'required|boolean',
            'punto_encuentro_id' => 'nullable|integer',
        ])->validate();

        $r = $this->movilizacion->actualizarTransporte(
            $campanaId,
            (int) $id,
            filter_var($datos['necesita_transporte'], FILTER_VALIDATE_BOOLEAN),
            isset($datos['punto_encuentro_id']) ? (int) $datos['punto_encuentro_id'] : null,
            $this->usuarioId($request)
        );

        return $r === null ? Response::error('Votante no encontrado en esta campana.', 404) : Response::success($r);
    }

    /** Importa un CSV de cedulas que ya votaron. modo = simulacion (vista previa) o aplicar. */
    public function importar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $volver = '/logistica/movilizacion/marcar';

        return $this->intentar($request, $volver, function () use ($request, $campanaId, $volver): Response {
            if (!$request->hasFile('archivo')) {
                throw new \App\Core\ValidationException(['archivo' => ['Elige el archivo CSV con las cedulas.']]);
            }

            $archivo = (array) $request->file('archivo');
            $tmp = (string) ($archivo['tmp_name'] ?? '');
            $tamano = (int) ($archivo['size'] ?? 0);

            if ($tamano <= 0 || $tamano > 2 * 1024 * 1024) {
                throw new \App\Core\ValidationException(['archivo' => ['El archivo debe pesar menos de 2 MB.']]);
            }

            $contenido = (string) file_get_contents($tmp);
            $aplicar = $request->string('modo') === 'aplicar';
            $r = $this->movilizacion->importarYaVoto($campanaId, $contenido, $aplicar, $this->usuarioId($request));

            $resumen = "Cedulas leidas: {$r['leidas']} (validas {$r['validas']}, repetidas {$r['duplicadas']}, invalidas {$r['invalidas']}). "
                . "Encontradas en la campana: {$r['encontradas']}; ya estaban marcadas: {$r['ya_marcadas']}; no encontradas: {$r['no_encontradas']}. ";

            if ($aplicar) {
                return $this->conExito($volver, $resumen . "Marcadas como que ya votaron: {$r['marcadas']}.");
            }

            return $this->conExito($volver, 'SIMULACION, no se guardo nada. ' . $resumen . "Se marcarian: {$r['por_marcar']}. Repite con la opcion \"Aplicar\" para guardar.");
        });
    }
}
