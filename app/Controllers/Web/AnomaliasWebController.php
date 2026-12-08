<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\Anomalias\AnomaliasConsultaService;
use App\Services\Anomalias\AnomaliasDocumentosService;
use App\Services\Anomalias\AnomaliasService;
use App\Support\Descarga;

/**
 * Anomalias y conciliacion de resultados (Fase K).
 *
 * Ver exige diad.tablero.view o diad.actas.validate y cambiar el estado de una
 * anomalia exige diad.actas.validate; ambos se comprueban en la ruta. Son indicios
 * para revision humana: nada de aqui cambia el resultado del preconteo.
 */
final class AnomaliasWebController extends WebController
{
    public function __construct(
        private readonly AnomaliasConsultaService $consulta = new AnomaliasConsultaService(),
        private readonly AnomaliasDocumentosService $documentos = new AnomaliasDocumentosService()
    ) {
    }

    public function index(Request $request): Response
    {
        $filtros = AnomaliasConsultaService::filtrosAnomalias($request->only(['tipo', 'severidad', 'estado', 'municipio_id']));

        return $this->vista($request, 'pages/dashboard/anomalias', [
            'titulo' => 'Anomalías',
            'resumen' => $this->consulta->resumen(),
            'resultado' => $this->consulta->listar($filtros, $request->integer('page', 1)),
            'filtros' => $filtros,
            'tipos' => AnomaliasService::ETIQUETAS,
            'municipios' => $this->consulta->municipios(),
            'puedeRevisar' => $this->puedeValidar($request),
            'ruta' => '/dia-d/anomalias',
        ]);
    }

    public function revisar(Request $request, string $id): Response
    {
        $destino = $this->destino($request);

        try {
            $anomalia = $this->consulta->cambiarEstado(
                (int) $id,
                $request->string('estado'),
                $request->string('nota'),
                $request->user()
            );
        } catch (ValidationException $e) {
            $errores = $e->errors();

            return $this->conError($destino, (string) (reset($errores)[0] ?? 'Datos no válidos.'));
        }

        return $anomalia === null
            ? $this->conError($destino, 'Esa anomalía no existe.')
            : $this->conExito($destino, 'Anomalía actualizada.');
    }

    public function exportar(Request $request): Response
    {
        $filtros = AnomaliasConsultaService::filtrosAnomalias($request->only(['tipo', 'severidad', 'estado', 'municipio_id']));

        return Descarga::respuesta($this->documentos->anomaliasExcel($filtros), 'anomalias.xlsx', Descarga::MIME_XLSX);
    }

    public function conciliacion(Request $request): Response
    {
        $filtros = AnomaliasConsultaService::filtrosConciliacion($request->only(['estado', 'municipio_id']));

        return $this->vista($request, 'pages/dashboard/conciliacion', [
            'titulo' => 'Conciliación de resultados',
            'resumen' => $this->consulta->resumenConciliacion(),
            'resultado' => $this->consulta->listarConciliacion($filtros, $request->integer('page', 1)),
            'filtros' => $filtros,
            'municipios' => $this->consulta->municipios(),
            'ruta' => '/dia-d/conciliacion',
        ]);
    }

    public function exportarConciliacion(Request $request): Response
    {
        $filtros = AnomaliasConsultaService::filtrosConciliacion($request->only(['estado', 'municipio_id']));

        return Descarga::respuesta($this->documentos->conciliacionExcel($filtros), 'conciliacion.xlsx', Descarga::MIME_XLSX);
    }

    private function puedeValidar(Request $request): bool
    {
        $usuario = $request->user();

        return $usuario !== null && ($this->nombreDelRol($usuario) === 'super_admin' || $usuario->hasPermission('diad.actas.validate'));
    }

    /** Vuelve a la lista con los mismos filtros; solo se reconstruye la consulta, nunca se redirige a una URL ajena. */
    private function destino(Request $request): string
    {
        parse_str($request->string('volver'), $consulta);
        $permitidos = array_intersect_key($consulta, array_flip(['tipo', 'severidad', 'estado', 'municipio_id', 'page']));
        $permitidos = array_filter($permitidos, 'is_scalar');

        return '/dia-d/anomalias' . ($permitidos === [] ? '' : '?' . http_build_query($permitidos));
    }
}
