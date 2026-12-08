<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Core\Database;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Municipio;

/**
 * Edicion de los datos generales de la campana activa (pantalla /ajustes/campana).
 *
 * Esta instalacion es de UNA campana (docs/DISENO-MAESTRO.md, secciones 3 y 9): aqui solo se edita la
 * existente; crear campanas sigue siendo una accion de la API reservada a super_admin. Los topes de gasto y
 * donacion NO se editan aqui: tienen su propia pantalla (Finanzas > Topes) con fuente normativa y auditoria.
 */
final class CampanaAdminService
{
    public const TIPOS_ELECCION = 'primera_vuelta,segunda_vuelta,consulta';

    public const ESTADOS = 'planificacion,activa,finalizada,suspendida';

    /** @return array<string, string> */
    public static function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:200',
            'candidato_nombre' => 'required|string|max:200',
            'candidato_documento' => 'nullable|string|max:20',
            'partido_politico' => 'nullable|string|max:150',
            'coalicion' => 'nullable|string|max:200',
            'slogan' => 'nullable|string|max:500',
            'cargo_electoral_id' => 'required|integer|exists:cargos_electorales,id',
            'tipo_eleccion' => 'required|in:' . self::TIPOS_ELECCION,
            'departamento_id' => 'nullable|integer|exists:departamentos,id',
            'municipio_id' => 'nullable|integer|exists:municipios,id',
            'fecha_eleccion' => 'required|date',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date',
            'estado' => 'required|in:' . self::ESTADOS,
            'contacto_email' => 'nullable|email|max:150',
            'contacto_telefono' => 'nullable|string|max:30',
            'contacto_direccion' => 'nullable|string|max:255',
            'contacto_web' => 'nullable|url|max:255',
        ];
    }

    public const MENSAJE_SEGUNDA_VUELTA = 'La segunda vuelta solo aplica a la Alcaldía Mayor de Bogotá.';

    /**
     * La segunda vuelta solo existe para la Alcaldía Mayor de Bogotá (C.P. art. 323, AL 03/2019): cargo de
     * alcaldía y municipio con código DIVIPOLA 11001. Excepción documentada: la Presidencia también tiene
     * segunda vuelta (art. 190), así que un cargo de tipo presidencial se admite.
     */
    public static function admiteSegundaVuelta(?int $cargoElectoralId, ?int $municipioId): bool
    {
        if ($cargoElectoralId === null) {
            return false;
        }

        $cargo = CargoElectoral::find($cargoElectoralId);

        if ($cargo === null) {
            return false;
        }

        if ((string) $cargo->getAttribute('tipo_eleccion') === 'presidencial') {
            return true;
        }

        $nombre = strtr(mb_strtolower((string) $cargo->getAttribute('nombre')), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);

        if (!str_contains($nombre, 'alcald') || $municipioId === null) {
            return false;
        }

        $municipio = Municipio::find($municipioId);

        return $municipio !== null && (string) $municipio->getAttribute('codigo') === '11001';
    }

    /**
     * Reglas que dependen de varios campos: municipio dentro del departamento y fin >= inicio.
     *
     * @param array<string, mixed> $datos ya validados
     * @return array<string, list<string>> errores por campo (vacio si todo bien)
     */
    public function validarRelaciones(array $datos): array
    {
        $errores = [];
        $depto = $this->entero($datos['departamento_id'] ?? null);
        $mpio = $this->entero($datos['municipio_id'] ?? null);

        if ($mpio !== null) {
            $municipio = Municipio::find($mpio);

            if ($municipio === null || ($depto !== null && (int) $municipio->getAttribute('departamento_id') !== $depto)) {
                $errores['municipio_id'][] = 'El municipio no pertenece al departamento elegido.';
            } elseif ($depto === null) {
                $errores['departamento_id'][] = 'Elige el departamento del municipio.';
            }
        }

        if (($datos['tipo_eleccion'] ?? null) === 'segunda_vuelta'
            && !self::admiteSegundaVuelta($this->entero($datos['cargo_electoral_id'] ?? null), $mpio)) {
            $errores['tipo_eleccion'][] = self::MENSAJE_SEGUNDA_VUELTA;
        }

        $inicio = (string) ($datos['fecha_inicio'] ?? '');
        $fin = (string) ($datos['fecha_fin'] ?? '');

        if ($inicio !== '' && $fin !== '' && strtotime($fin) < strtotime($inicio)) {
            $errores['fecha_fin'][] = 'La fecha final no puede ser anterior a la inicial.';
        }

        return $errores;
    }

    /**
     * Aplica los datos validados. Devuelve los campos que cambiaron (antes/despues; el documento del candidato
     * solo se indica como cambiado, sin su valor, para no esparcirlo en la auditoria).
     *
     * @param array<string, mixed> $datos
     * @return array<string, array{antes: mixed, despues: mixed}>
     */
    public function actualizar(Campana $campana, array $datos): array
    {
        $directos = [
            'nombre', 'candidato_nombre', 'candidato_documento', 'partido_politico', 'coalicion', 'slogan',
            'cargo_electoral_id', 'tipo_eleccion', 'departamento_id', 'municipio_id',
            'fecha_eleccion', 'fecha_inicio', 'fecha_fin', 'estado',
        ];

        $nuevo = [];
        $cambios = [];

        foreach ($directos as $campo) {
            $valor = $datos[$campo] ?? null;
            $valor = is_string($valor) && trim($valor) === '' ? null : (is_string($valor) ? trim($valor) : $valor);

            if (in_array($campo, ['cargo_electoral_id', 'departamento_id', 'municipio_id'], true)) {
                $valor = $this->entero($valor);
            }

            $antes = $campana->getAttribute($campo);
            $antes = $antes instanceof \DateTimeInterface ? $antes->format('Y-m-d') : $antes;

            if ((string) ($antes ?? '') !== (string) ($valor ?? '')) {
                $cambios[$campo] = $campo === 'candidato_documento'
                    ? ['antes' => '(oculto)', 'despues' => '(oculto)']
                    : ['antes' => $antes, 'despues' => $valor];
            }

            $nuevo[$campo] = $valor;
        }

        // Datos de contacto: viven en configuracion.contacto; el resto de la configuracion no se toca.
        $configuracion = $campana->getAttribute('configuracion');
        $configuracion = is_array($configuracion) ? $configuracion : [];
        $contactoAntes = is_array($configuracion['contacto'] ?? null) ? $configuracion['contacto'] : [];
        $contacto = [];

        foreach (['email', 'telefono', 'direccion', 'web'] as $clave) {
            $valor = trim((string) ($datos['contacto_' . $clave] ?? ''));

            if ($valor !== '') {
                $contacto[$clave] = $valor;
            }
        }

        if ($contacto !== $contactoAntes) {
            $cambios['contacto'] = ['antes' => $contactoAntes, 'despues' => $contacto];
        }

        if ($contacto === []) {
            unset($configuracion['contacto']);
        } else {
            $configuracion['contacto'] = $contacto;
        }

        $nuevo['configuracion'] = $configuracion === [] ? null : $configuracion;

        Database::connection()->transaction(static function () use ($campana, $nuevo): void {
            $campana->update($nuevo);
        });

        return $cambios;
    }

    /** @return array<string, string> datos de contacto actuales (claves email, telefono, direccion, web) */
    public static function contactoDe(Campana $campana): array
    {
        $configuracion = $campana->getAttribute('configuracion');
        $contacto = is_array($configuracion) && is_array($configuracion['contacto'] ?? null) ? $configuracion['contacto'] : [];

        return array_map('strval', $contacto);
    }

    private function entero(mixed $valor): ?int
    {
        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }
}
