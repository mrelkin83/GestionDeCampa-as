<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Model;
use App\Core\Response;
use App\Models\PrecountEvidence;
use App\Models\PrecountValidation;

/**
 * Entrega las fotos de las actas con control de acceso.
 *
 * Es la unica puerta a las fotos: no existe ninguna ruta estatica. Pueden
 * verlas quienes validan actas (coordinacion, administracion) y el testigo
 * que reporto esa acta.
 */
final class EvidenciaImagenService
{
    public function puedeVer(Model $usuario, PrecountEvidence $evidencia): bool
    {
        if (method_exists($usuario, 'hasRole') && $usuario->hasRole('super_admin')) {
            return true;
        }

        if (method_exists($usuario, 'hasPermission') && $usuario->hasPermission('diad.actas.validate')) {
            return true;
        }

        $fila = Database::connection()->selectOne(
            'SELECT 1 AS ok FROM `precount_metadata`'
            . ' WHERE `precount_record_id` = ? AND `reportado_por_usuario_id` = ? LIMIT 1',
            [(int) $evidencia->getAttribute('precount_record_id'), (int) $usuario->getKey()]
        );

        return $fila !== null;
    }

    public function responder(int $evidenciaId, ?Model $usuario, bool $miniatura = false): Response
    {
        if ($usuario === null) {
            return Response::error('No autenticado.', 401);
        }

        $evidencia = PrecountEvidence::find($evidenciaId);

        if ($evidencia === null) {
            return Response::error('Evidencia no encontrada.', 404);
        }

        if (!$this->puedeVer($usuario, $evidencia)) {
            return Response::error('No tienes permiso para ver esta imagen.', 403);
        }

        // Integridad: la foto original debe seguir siendo la que se subio.
        if ($this->estaAlterada($evidencia)) {
            return Response::error('La foto del acta no supera la verificacion de integridad y no se entrega.', 409);
        }

        // Una acta sin miniatura sirve la imagen completa.
        $ruta = ($miniatura ? ActaAlmacen::rutaDe($evidencia, true) : null) ?? ActaAlmacen::rutaDe($evidencia);

        if ($ruta === null) {
            return Response::error('La imagen no esta disponible.', 404);
        }

        $contenido = file_get_contents($ruta);

        if ($contenido === false) {
            return Response::error('La imagen no esta disponible.', 404);
        }

        return Response::make($contenido, 200)->withHeaders([
            'Content-Type' => ActaAlmacen::mimeDe($ruta),
            'Content-Length' => (string) strlen($contenido),
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Compara el SHA-256 del archivo en disco con el hash guardado al subirlo.
     * Si difiere (o el original desaparecio) deja una alerta CRITICAL
     * EVIDENCIA_ALTERADA (una sola vez por acta) y una entrada de auditoria.
     */
    private function estaAlterada(PrecountEvidence $evidencia): bool
    {
        $hashGuardado = (string) $evidencia->getAttribute('hash_imagen');
        $original = ActaAlmacen::rutaDe($evidencia);

        // Sin hash guardado (evidencia antigua o fallida) o sin archivo: no hay con que comparar.
        if ($hashGuardado === '' || $original === null) {
            return false;
        }

        $actual = hash_file('sha256', $original);

        if ($actual !== false && hash_equals($hashGuardado, $actual)) {
            return false;
        }

        $recordId = (int) $evidencia->getAttribute('precount_record_id');
        $existe = PrecountValidation::where('precount_validations.precount_record_id', '=', $recordId)
            ->where('precount_validations.tipo', '=', 'EVIDENCIA_ALTERADA')
            ->exists();

        if (!$existe) {
            PrecountValidation::create([
                'precount_record_id' => $recordId,
                'tipo' => 'EVIDENCIA_ALTERADA',
                'severidad' => 'CRITICAL',
                'mensaje' => 'La foto del acta (evidencia ' . (int) $evidencia->getKey() . ') no coincide con el hash registrado al subirla.',
            ]);
        }

        Auditoria::registrar('evidencia.alterada', 'precount_evidence', (int) $evidencia->getKey(), [
            'acta_id' => $recordId,
            'hash_guardado' => $hashGuardado,
            'hash_actual' => $actual === false ? null : $actual,
        ]);

        return true;
    }
}
