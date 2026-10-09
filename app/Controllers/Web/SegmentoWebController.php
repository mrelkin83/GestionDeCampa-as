<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Models\Segmento;
use App\Models\Votante;

/**
 * Segmentos de votantes.
 *
 * Un segmento dinamico se recalcula aplicando sus criterios; uno estatico
 * mantiene la lista que se edite a mano. El recalculo reutiliza el mismo
 * servicio que la API, de modo que los criterios se interpretan igual en
 * las dos superficies.
 */
final class SegmentoWebController extends WebController
{
    public function index(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        $segmentos = [];

        if ($campanaId !== null) {
            $query = Segmento::query();
            Segmento::scopeCampana($query, $campanaId);
            $segmentos = $query->orderBy('segmentos.nombre')->get();
        }

        return $this->vista($request, 'pages/segmentos/index', [
            'titulo' => 'Segmentos',
            'segmentos' => $segmentos,
        ]);
    }

    public function crear(Request $request): Response
    {
        return $this->vista($request, 'pages/segmentos/form', ['titulo' => 'Nuevo segmento']);
    }

    public function guardar(Request $request): Response
    {
        $campanaId = $this->campanaId($request);

        if ($campanaId === null) {
            return $this->conError('/segmentos', 'No tienes una campana activa.');
        }

        $datos = $this->validar($request, [
            'nombre' => 'required|string|max:100',
            'descripcion' => 'nullable|string|max:500',
            'tipo' => 'required|in:dinamico,estatico',
            'intencion_voto' => 'nullable|in:a_favor,en_contra,indeciso,sin_definir',
            'es_lider' => 'nullable|boolean',
        ]);

        if ($datos === null) {
            return $this->redirigir('/segmentos/nuevo');
        }

        $esDinamico = $datos['tipo'] === 'dinamico';
        $criterios = [];

        // Los criterios del formulario son los dos mas usados; la API
        // acepta el conjunto completo para quien los arme a mano.
        if (!empty($datos['intencion_voto'])) {
            $criterios['intencion_voto'] = $datos['intencion_voto'];
        }

        if (!empty($datos['es_lider'])) {
            $criterios['es_lider'] = true;
        }

        if ($esDinamico && $criterios === []) {
            return $this->conError('/segmentos/nuevo', 'Un segmento dinamico necesita al menos un criterio.');
        }

        $segmento = Segmento::create([
            'campana_id' => $campanaId,
            'created_by_id' => $request->user()?->getKey(),
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'criterios' => $criterios === [] ? null : $criterios,
            'es_dinamico' => $esDinamico,
            'total_votantes' => 0,
        ]);

        if ($esDinamico) {
            $this->recalcular($segmento);
        }

        return $this->conExito('/segmentos', 'Segmento creado.');
    }

    public function recalcularSegmento(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null || !$this->puedeVer($request, $segmento)) {
            return $this->conError('/segmentos', 'Ese segmento no existe o no es de tu campana.');
        }

        if (!(bool) $segmento->getAttribute('es_dinamico')) {
            return $this->conError('/segmentos', 'Solo los segmentos dinamicos se recalculan.');
        }

        $total = $this->recalcular($segmento);

        return $this->conExito('/segmentos', "Segmento recalculado: {$total} votantes.");
    }

    public function borrar(Request $request, string $id): Response
    {
        $segmento = Segmento::find((int) $id);

        if ($segmento === null || !$this->puedeVer($request, $segmento)) {
            return $this->conError('/segmentos', 'Ese segmento no existe o no es de tu campana.');
        }

        $segmento->delete();

        return $this->conExito('/segmentos', 'Segmento eliminado.');
    }

    /** Rehace la pertenencia del segmento y devuelve cuantos votantes quedaron. */
    private function recalcular(Segmento $segmento): int
    {
        $criterios = $segmento->getAttribute('criterios');
        $criterios = is_array($criterios) ? $criterios : [];

        $query = Votante::query();
        Votante::scopeCampana($query, (int) $segmento->getAttribute('campana_id'));

        if (isset($criterios['intencion_voto'])) {
            Votante::scopeIntencionVoto($query, (string) $criterios['intencion_voto']);
        }

        if (!empty($criterios['es_lider'])) {
            Votante::scopeLideres($query);
        }

        $ids = array_map('intval', $query->pluck('votantes.id'));

        $segmento->votantes()->sync($ids);
        $segmento->update(['total_votantes' => count($ids)]);

        return count($ids);
    }
}
