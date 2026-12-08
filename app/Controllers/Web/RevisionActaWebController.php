<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Models\PrecountRecord;
use App\Services\ActaEstadoService;
use App\Services\ActaVersionObsoletaException;
use App\Services\Auditoria;
use App\Services\E14\LecturaActaService;
use App\Services\EvidenciaImagenService;
use App\Services\RevisionActaService;

/**
 * Pantalla de revision de un acta: foto con zoom, lo digitado por el
 * testigo y la lectura de la IA con las diferencias resaltadas.
 *
 * La interfaz web se autentica con la sesion y la API con token portador,
 * asi que la pagina no puede llamar a /api desde el navegador: sirve las
 * fotos y resuelve el acta por rutas propias que usan los mismos servicios
 * que la API (EvidenciaImagenService, ActaEstadoService), de modo que la
 * regla de negocio y los permisos son unos solos.
 */
final class RevisionActaWebController extends WebController
{
    public function __construct(
        private readonly RevisionActaService $revision = new RevisionActaService(),
        private readonly EvidenciaImagenService $imagenes = new EvidenciaImagenService(),
        private readonly ActaEstadoService $estados = new ActaEstadoService(),
        private readonly LecturaActaService $lecturas = new LecturaActaService()
    ) {
    }

    public function ver(Request $request, string $id): Response
    {
        $record = PrecountRecord::find((int) $id);

        if ($record === null) {
            return $this->conError('/dia-d', 'Esa acta no existe.');
        }

        $datos = $this->revision->datos(
            $record,
            static fn (int $evidenciaId, bool $miniatura): string => '/dia-d/evidencia/' . $evidenciaId . '/imagen'
                . ($miniatura ? '?miniatura=1' : '')
        );

        return $this->vista($request, 'pages/dashboard/revision-acta', [
            'titulo' => 'Revision de acta',
            'datos' => $datos,
        ]);
    }

    /** Foto de una evidencia, con el mismo control de acceso que la API. */
    public function imagen(Request $request, string $id): Response
    {
        return $this->imagenes->responder((int) $id, $request->user(), $request->integer('miniatura', 0) === 1);
    }

    /** Valida u observa el acta (misma accion que POST /api/internal/preconteo/acta/{id}/validar). */
    public function resolver(Request $request, string $id): Response
    {
        $record = PrecountRecord::find((int) $id);

        if ($record === null) {
            return $this->conError('/dia-d', 'Esa acta no existe.');
        }

        $datos = $this->validar($request, [
            'accion' => 'required|in:VALIDAR,OBSERVAR',
            'comentario' => 'nullable|string|max:1000',
        ]);

        if ($datos === null) {
            return $this->redirigir('/dia-d/acta/' . $id);
        }

        $comentario = isset($datos['comentario']) && trim((string) $datos['comentario']) !== ''
            ? trim((string) $datos['comentario'])
            : null;

        try {
            $estado = $this->estados->resolver($record, (string) $datos['accion'], $comentario);
        } catch (ActaVersionObsoletaException $e) {
            return $this->conError('/dia-d/acta/' . $id, $e->getMessage());
        }

        return $this->conExito(
            '/dia-d/acta/' . $id,
            $estado === PrecountRecord::ESTADO_VALIDADA ? 'Acta validada.' : 'Acta marcada como observada.'
        );
    }

    /** Lee el acta con IA a demanda (misma accion que POST /api/internal/preconteo/acta/{id}/leer-ia). */
    public function leerConIa(Request $request, string $id): Response
    {
        $record = PrecountRecord::find((int) $id);

        if ($record === null) {
            return $this->conError('/dia-d', 'Esa acta no existe.');
        }

        try {
            $encoladas = $this->lecturas->forzar($record);
        } catch (\RuntimeException $e) {
            return $this->conError('/dia-d/acta/' . $id, $e->getMessage());
        }

        Auditoria::registrar('acta.leer_ia', 'precount_record', (int) $record->getKey(), [
            'mesa_id' => (int) $record->getAttribute('polling_table_id'),
            'cargo_id' => (int) $record->getAttribute('election_position_id'),
            'fotos_encoladas' => $encoladas,
        ]);

        return $this->conExito(
            '/dia-d/acta/' . $id,
            $encoladas > 0 ? 'Lectura con IA encolada: aparecera en unos segundos.' : 'No hay fotos pendientes de leer con IA.'
        );
    }
}
