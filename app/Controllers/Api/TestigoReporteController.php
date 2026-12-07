<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\TestigoPerfil;
use App\Services\CoberturaService;
use App\Services\TestigoDocumentosService;
use App\Support\Descarga;

/**
 * Cobertura, credenciales y listado para la Registraduria (Fase C3 y C5).
 * Todo exige testigos.view; emitir codigos de acceso en las credenciales
 * (que cambia la clave de cada testigo) exige ademas testigos.manage.
 */
final class TestigoReporteController extends Controller
{
    public function __construct(
        private readonly CoberturaService $cobertura = new CoberturaService(),
        private readonly TestigoDocumentosService $documentos = new TestigoDocumentosService()
    ) {
    }

    /** Cobertura por departamento, municipio o puesto segun los filtros. */
    public function cobertura(Request $request): Response
    {
        return $this->success($this->cobertura->cobertura($this->resolveCampanaId($request), $this->filtrosCobertura($request)));
    }

    public function coberturaExcel(Request $request): Response
    {
        $datos = $this->cobertura->cobertura($this->resolveCampanaId($request), $this->filtrosCobertura($request));

        return Descarga::respuesta($this->documentos->coberturaExcel($datos), 'cobertura-testigos.xlsx', Descarga::MIME_XLSX);
    }

    /** Excel de testigos y asignaciones para postularlos ante la Registraduria (columnas en config/testigos.php). */
    public function listadoRegistraduria(Request $request): Response
    {
        $contenido = $this->documentos->listadoRegistraduria($this->resolveCampanaId($request), [
            'departamento_id' => $request->integer('departamento_id'),
            'municipio_id' => $request->integer('municipio_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'tipo' => $request->string('tipo'),
            'estado' => $request->string('estado'),
        ]);

        return Descarga::respuesta($contenido, 'testigos-registraduria.xlsx', Descarga::MIME_XLSX);
    }

    /** Credencial PDF de un testigo. Con con_codigo=1 emite un codigo de acceso nuevo (testigos.manage). */
    public function credencial(Request $request, string $id): Response
    {
        $perfil = TestigoPerfil::find((int) $id);

        if ($perfil === null) {
            throw new HttpException('Testigo no encontrado.', 404);
        }

        $campanaId = (int) $perfil->getAttribute('campana_id');
        $usuario = $this->user($request);

        if (!method_exists($usuario, 'hasAccessToCampana') || !$usuario->hasAccessToCampana($campanaId)) {
            throw new HttpException('No tienes acceso a esta campana.', 403);
        }

        $credenciales = $this->documentos->credenciales($campanaId, ['testigo_id' => (int) $perfil->getKey()]);
        $pdf = $this->documentos->pdfCredenciales($campanaId, $credenciales, $this->emitirCodigos($request));

        return Descarga::respuesta($pdf, 'credencial-' . $perfil->getAttribute('cedula') . '.pdf', Descarga::MIME_PDF);
    }

    /** Credenciales masivas, una por pagina: por puesto_id, municipio_id o departamento_id. */
    public function credenciales(Request $request): Response
    {
        $campanaId = $this->resolveCampanaId($request);
        $credenciales = $this->documentos->credenciales($campanaId, [
            'puesto_id' => $request->integer('puesto_id'),
            'municipio_id' => $request->integer('municipio_id'),
            'departamento_id' => $request->integer('departamento_id'),
            'tipo' => $request->string('tipo'),
        ]);

        return Descarga::respuesta(
            $this->documentos->pdfCredenciales($campanaId, $credenciales, $this->emitirCodigos($request)),
            'credenciales-testigos.pdf',
            Descarga::MIME_PDF
        );
    }

    /** @return array<string, mixed> */
    private function filtrosCobertura(Request $request): array
    {
        return [
            'departamento_id' => $request->integer('departamento_id'),
            'municipio_id' => $request->integer('municipio_id'),
            'puesto_id' => $request->integer('puesto_id'),
            'nivel' => $request->string('nivel'),
            'solo_pendientes' => $request->boolean('solo_pendientes'),
            'orden' => $request->string('orden', 'nombre'),
        ];
    }

    /** Pedir codigos cambia la clave de cada testigo: solo quien gestiona testigos. */
    private function emitirCodigos(Request $request): bool
    {
        if (!$request->boolean('con_codigo')) {
            return false;
        }

        $usuario = $this->user($request);

        if (!method_exists($usuario, 'hasPermission') || !$usuario->hasPermission('testigos.manage')) {
            throw new HttpException('Emitir codigos de acceso exige el permiso testigos.manage.', 403);
        }

        return true;
    }
}
