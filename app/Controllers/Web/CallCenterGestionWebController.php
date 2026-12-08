<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\CallCenter\CampanaLlamadasService;
use App\Services\CallCenter\GuionLlamadaService;
use App\Services\CallCenter\SupervisionLlamadasService;
use App\Support\Descarga;

/**
 * Gestion del call center: campanas de llamadas, guiones y supervision. Exige callcenter.manage (lo aplican las rutas).
 * El CSV de supervision lleva telefonos solo si el usuario tiene crm.export.
 */
final class CallCenterGestionWebController extends LogisticaWebController
{
    public function __construct(
        private readonly CampanaLlamadasService $campanas = new CampanaLlamadasService(),
        private readonly GuionLlamadaService $guiones = new GuionLlamadaService(),
        private readonly SupervisionLlamadasService $supervision = new SupervisionLlamadasService()
    ) {
    }

    // ---- Campanas de llamadas ----

    public function campanas(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/callcenter/campanas', [
            'titulo' => 'Campanas de llamadas',
            'campanasLlamadas' => $this->campanas->listar($campanaId, $request->string('estado')),
            'estado' => $request->string('estado'),
        ]);
    }

    public function campanaNueva(Request $request): Response
    {
        return $this->formularioCampana($request, null);
    }

    public function campanaEditar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $registro = $this->campanas->obtener($campanaId, (int) $id);

        return $registro === null ? $this->noEncontrado() : $this->formularioCampana($request, $registro);
    }

    /** @param array<string, mixed>|null $registro */
    private function formularioCampana(Request $request, ?array $registro): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $db = Database::connection();
        $segmentos = array_map(
            static fn (array $s): array => ['valor' => (string) $s['id'], 'texto' => (string) $s['nombre']],
            $db->select('SELECT `id`, `nombre` FROM `segmentos` WHERE `campana_id` = ? ORDER BY `nombre` LIMIT 500', [$campanaId])
        );
        $municipios = array_map(
            static fn (array $m): array => ['valor' => (string) $m['id'], 'texto' => (string) $m['nombre']],
            $db->select(
                'SELECT DISTINCT m.`id`, m.`nombre` FROM `municipios` m JOIN `votantes` v ON v.`municipio_id` = m.`id` WHERE v.`campana_id` = ? AND v.`deleted_at` IS NULL ORDER BY m.`nombre` LIMIT 500',
                [$campanaId]
            )
        );

        return $this->vista($request, 'pages/callcenter/campana-form', [
            'titulo' => $registro === null ? 'Nueva campana de llamadas' : 'Editar campana de llamadas',
            'registro' => $registro,
            'segmentos' => $segmentos,
            'municipios' => $municipios,
            'guiones' => $this->guiones->opciones($campanaId),
        ]);
    }

    public function campanaGuardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->intentar($request, '/callcenter/campanas/nueva', function () use ($request, $campanaId): Response {
            $this->campanas->crear($campanaId, $request->all(), $this->usuarioId($request));

            return $this->conExito('/callcenter/campanas', 'Campana de llamadas creada. Quedo en borrador: activala cuando este lista.');
        });
    }

    public function campanaActualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->campanas->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        return $this->intentar($request, '/callcenter/campanas/' . (int) $id . '/editar', function () use ($request, $campanaId, $id): Response {
            $this->campanas->actualizar($campanaId, (int) $id, $request->all(), $this->usuarioId($request));

            return $this->conExito('/callcenter/campanas', 'Campana de llamadas actualizada.');
        });
    }

    public function campanaEstado(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->intentar($request, '/callcenter/campanas', function () use ($request, $campanaId, $id): Response {
            return $this->campanas->cambiarEstado($campanaId, (int) $id, $request->string('estado'))
                ? $this->conExito('/callcenter/campanas', 'Estado actualizado.')
                : $this->noEncontrado();
        });
    }

    // ---- Guiones ----

    public function guiones(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->vista($request, 'pages/callcenter/guiones', [
            'titulo' => 'Guiones de llamada',
            'guiones' => $this->guiones->listar($campanaId, $request->string('q')),
            'q' => $request->string('q'),
        ]);
    }

    public function guionNuevo(Request $request): Response
    {
        return $this->formularioGuion($request, null);
    }

    public function guionEditar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $g = $this->guiones->obtener($campanaId, (int) $id);

        return $g === null ? $this->noEncontrado() : $this->formularioGuion($request, $g);
    }

    /** @param array<string, mixed>|null $registro */
    private function formularioGuion(Request $request, ?array $registro): Response
    {
        return $this->vista($request, 'pages/callcenter/guion-form', [
            'titulo' => $registro === null ? 'Nuevo guion' : 'Editar guion',
            'registro' => $registro,
            'preguntasTexto' => $registro === null ? '' : GuionLlamadaService::preguntasATexto($registro['preguntas'] ?? []),
            'campos' => GuionLlamadaService::CAMPOS,
        ]);
    }

    public function guionGuardar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->intentar($request, '/callcenter/guiones/nuevo', function () use ($request, $campanaId): Response {
            $this->guiones->crear($campanaId, $request->all(), $this->usuarioId($request));

            return $this->conExito('/callcenter/guiones', 'Guion creado.');
        });
    }

    public function guionActualizar(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        if ($this->guiones->obtener($campanaId, (int) $id) === null) {
            return $this->noEncontrado();
        }

        return $this->intentar($request, '/callcenter/guiones/' . (int) $id . '/editar', function () use ($request, $campanaId, $id): Response {
            $this->guiones->actualizar($campanaId, (int) $id, $request->all(), $this->usuarioId($request));

            return $this->conExito('/callcenter/guiones', 'Guion actualizado.');
        });
    }

    public function guionActivo(Request $request, string $id): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        return $this->guiones->cambiarActivo($campanaId, (int) $id, $request->string('activo') === '1')
            ? $this->conExito('/callcenter/guiones', 'Guion actualizado.')
            : $this->noEncontrado();
    }

    // ---- Supervision ----

    public function supervision(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $cl = $request->integer('campana_llamada_id');

        return $this->vista($request, 'pages/callcenter/supervision', [
            'titulo' => 'Supervision del call center',
            'porCampana' => $this->supervision->porCampana($campanaId),
            'porOperador' => $this->supervision->porOperador($campanaId, $cl > 0 ? $cl : null),
            'opciones' => $this->campanas->opciones($campanaId),
            'filtroCampana' => $cl > 0 ? $cl : 0,
            'puedeTelefono' => $this->puede($request, 'crm.export'),
        ]);
    }

    public function exportar(Request $request): Response
    {
        $campanaId = $this->campanaOAviso($request);

        if ($campanaId instanceof Response) {
            return $campanaId;
        }

        $tipo = $request->string('tipo') === 'detalle' ? 'detalle' : 'resumen';
        $cl = $request->integer('campana_llamada_id');
        $csv = $this->supervision->exportarCsv($campanaId, $tipo, $this->puede($request, 'crm.export'), $this->usuarioId($request), $cl > 0 ? $cl : null);

        return Descarga::respuesta($csv, "supervision-callcenter-{$tipo}.csv", Descarga::MIME_CSV);
    }
}
