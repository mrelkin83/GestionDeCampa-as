<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Cifrado;
use App\Core\Database;
use Throwable;

/**
 * Logica de scripts/configurar-ia.php: deja un proveedor de IA (y, opcionalmente, uno de respaldo con
 * otro modelo) configurado desde la consola, usando los mismos servicios que Ajustes > IA. Es idempotente
 * por nombre de proveedor. No hace llamadas a la API de IA y nunca devuelve la clave en sus mensajes.
 */
final class ConfiguradorIaCli
{
    public function __construct(
        private readonly ProveedorIaService $proveedores,
        private readonly PreciosIaService $precios,
    ) {
    }

    /**
     * @param array{
     *   nombre: string, base_url?: ?string, formato?: ?string, modelo?: ?string, activar?: bool,
     *   respaldo_modelo?: ?string, precio_entrada?: ?float, precio_salida?: ?float,
     *   precio_respaldo_entrada?: ?float, precio_respaldo_salida?: ?float
     * } $o
     * @param string|null $clave API key en claro (null = conservar la existente)
     * @return list<string> lineas de resultado, sin secretos
     * @throws ProveedorIaException
     */
    public function aplicar(array $o, ?string $clave): array
    {
        $salida = [];
        $nombre = trim((string) ($o['nombre'] ?? ''));
        $baseUrl = $this->texto($o['base_url'] ?? null);
        $formato = $this->texto($o['formato'] ?? null);
        $modelo = $this->texto($o['modelo'] ?? null);
        $respaldoModelo = $this->texto($o['respaldo_modelo'] ?? null);
        $clave = $clave === null || trim($clave) === '' ? null : trim($clave);

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            throw new ProveedorIaException('--nombre es obligatorio (maximo 100 caracteres).', 422);
        }

        $nombreRespaldo = $respaldoModelo === null ? null : $nombre . ' (respaldo ' . $respaldoModelo . ')';

        if ($nombreRespaldo !== null && mb_strlen($nombreRespaldo) > 100) {
            throw new ProveedorIaException('El nombre del proveedor de respaldo supera 100 caracteres: acorte --nombre o el modelo.', 422);
        }

        foreach (['precio_entrada', 'precio_salida', 'precio_respaldo_entrada', 'precio_respaldo_salida'] as $k) {
            if (isset($o[$k]) && ((float) $o[$k] < 0 || (float) $o[$k] > 1_000_000)) {
                throw new ProveedorIaException("--{$k} debe estar entre 0 y 1000000 (USD por millon de tokens).", 422);
            }
        }

        if (($o['precio_respaldo_entrada'] ?? null) !== null || ($o['precio_respaldo_salida'] ?? null) !== null) {
            if ($respaldoModelo === null) {
                throw new ProveedorIaException('Los precios de respaldo requieren --respaldo-modelo.', 422);
            }
        }

        $existente = $this->buscar($nombre);

        if ($existente === null && $baseUrl === null) {
            throw new ProveedorIaException('El proveedor "' . $nombre . '" no existe: --base-url es obligatoria para crearlo.', 422);
        }

        if ($existente === null && $clave === null) {
            throw new ProveedorIaException('Falta la clave de API para crear el proveedor: use la variable de entorno IA_API_KEY (o stdin con --stdin).', 422);
        }

        if ($clave !== null && !Cifrado::disponible()) {
            throw new ProveedorIaException('Falta APP_KEY en el .env: es necesaria para guardar claves de API cifradas.', 422);
        }

        // ---- Proveedor principal -------------------------------------------------------------
        if ($existente === null) {
            $id = $this->proveedores->crear([
                'nombre' => $nombre,
                'formato' => $formato ?? 'anthropic',
                'base_url' => $baseUrl,
                'api_key' => $clave,
                'modelo' => $modelo ?? ProveedorIaService::MODELO_DEFECTO,
                'activo' => true,
            ]);
            $salida[] = "Proveedor \"{$nombre}\" creado (id {$id}).";
        } else {
            $id = (int) $existente['id'];
            $datos = $existente['activo'] ? [] : ['activo' => true];

            foreach (['base_url' => $baseUrl, 'formato' => $formato, 'modelo' => $modelo, 'api_key' => $clave] as $campo => $valor) {
                // actualizar() marca como cambiado todo campo que recibe: solo se envia lo que difiere.
                if ($valor !== null && ($campo === 'api_key' || $valor !== (string) ($existente[$campo === 'base_url' ? 'base_url' : $campo] ?? ''))) {
                    $datos[$campo] = $valor;
                }
            }

            $cambios = $this->proveedores->actualizar($id, $datos);
            $salida[] = $cambios === []
                ? "Proveedor \"{$nombre}\" (id {$id}): sin cambios."
                : "Proveedor \"{$nombre}\" (id {$id}) actualizado: " . implode(', ', $cambios) . '.';

            if (in_array(ProveedorIaService::CAMBIO_CLAVE_BORRADA_POR_URL, $cambios, true)) {
                $salida[] = 'AVISO: la URL cambio de servidor y se borro la clave guardada; vuelva a ejecutar con IA_API_KEY.';
            }
        }

        $principal = $this->proveedores->obtenerPublico($id);
        $modeloPrincipal = (string) ($principal['modelo'] ?? '') !== '' ? (string) $principal['modelo'] : ProveedorIaService::MODELO_DEFECTO;

        if (($o['precio_entrada'] ?? null) !== null || ($o['precio_salida'] ?? null) !== null) {
            $this->precios->guardar($id, $modeloPrincipal, $this->numero($o['precio_entrada'] ?? null), $this->numero($o['precio_salida'] ?? null));
            $salida[] = "Precio de {$modeloPrincipal} guardado para \"{$nombre}\".";
        }

        if (!empty($o['activar'])) {
            $this->proveedores->activar($id);
            $salida[] = "\"{$nombre}\" es ahora el proveedor ACTIVO.";
        }

        // ---- Respaldo -------------------------------------------------------------------------
        if ($nombreRespaldo !== null && $respaldoModelo !== null) {
            if ((string) ($principal['formato'] ?? '') !== 'anthropic') {
                throw new ProveedorIaException('El respaldo exige el formato anthropic; "' . $nombre . '" usa otro.', 422);
            }

            $claveRespaldo = $clave;
            $existenteResp = $this->buscar($nombreRespaldo);

            if ($claveRespaldo === null && $existenteResp === null) {
                $claveRespaldo = $this->claveGuardada($id);

                if ($claveRespaldo === null) {
                    throw new ProveedorIaException('No hay clave para el respaldo: el proveedor principal no tiene clave guardada. Use IA_API_KEY.', 422);
                }
            }

            if ($claveRespaldo !== null && !Cifrado::disponible()) {
                throw new ProveedorIaException('Falta APP_KEY en el .env: es necesaria para guardar claves de API cifradas.', 422);
            }

            $urlPrincipal = (string) $principal['base_url'];

            if ($existenteResp === null) {
                $idResp = $this->proveedores->crear([
                    'nombre' => $nombreRespaldo,
                    'formato' => 'anthropic',
                    'base_url' => $urlPrincipal,
                    'api_key' => $claveRespaldo,
                    'modelo' => $respaldoModelo,
                    'activo' => true,
                ]);
                $salida[] = "Proveedor de respaldo \"{$nombreRespaldo}\" creado (id {$idResp}).";
            } else {
                $idResp = (int) $existenteResp['id'];
                $datos = [];

                foreach (['formato' => 'anthropic', 'base_url' => $urlPrincipal, 'modelo' => $respaldoModelo] as $campo => $valor) {
                    if ($valor !== (string) ($existenteResp[$campo] ?? '')) {
                        $datos[$campo] = $valor;
                    }
                }

                if (!$existenteResp['activo']) {
                    $datos['activo'] = true;
                }

                if ($claveRespaldo !== null) {
                    $datos['api_key'] = $claveRespaldo;
                }

                $cambios = $this->proveedores->actualizar($idResp, $datos);
                $salida[] = $cambios === []
                    ? "Proveedor de respaldo \"{$nombreRespaldo}\" (id {$idResp}): sin cambios."
                    : "Proveedor de respaldo \"{$nombreRespaldo}\" (id {$idResp}) actualizado: " . implode(', ', $cambios) . '.';
            }

            // Prioridad 1; los demas respaldos que ya hubiera conservan su orden detras de este.
            $otros = array_values(array_filter($this->proveedores->respaldoIds(), static fn (int $x): bool => $x !== $idResp));
            $this->proveedores->guardarRespaldo(array_merge([$idResp], $otros));
            $salida[] = "\"{$nombreRespaldo}\" fijado como respaldo con prioridad 1.";

            if (($o['precio_respaldo_entrada'] ?? null) !== null || ($o['precio_respaldo_salida'] ?? null) !== null) {
                $this->precios->guardar($idResp, $respaldoModelo, $this->numero($o['precio_respaldo_entrada'] ?? null), $this->numero($o['precio_respaldo_salida'] ?? null));
                $salida[] = "Precio de {$respaldoModelo} guardado para el respaldo.";
            }
        }

        return $salida;
    }

    /**
     * Tabla de proveedores. Solo muestra los ultimos 4 caracteres de la clave, jamas la clave.
     *
     * @return list<string>
     */
    public function listar(): array
    {
        $filas = $this->proveedores->listar();

        if ($filas === []) {
            return ['No hay proveedores de IA configurados.'];
        }

        $lineas = [sprintf('%-4s %-40s %-26s %-10s %-6s %-7s %-9s %s', 'ID', 'NOMBRE', 'MODELO', 'FORMATO', 'ACTIVO', 'ELEGIDO', 'RESPALDO', 'CLAVE')];

        foreach ($filas as $f) {
            $ultimos = $f['tiene_clave'] ? '…' . substr((string) $f['api_key_mascara'], -4) : '(sin clave)';
            $lineas[] = sprintf(
                '%-4d %-40s %-26s %-10s %-6s %-7s %-9s %s',
                $f['id'],
                mb_substr((string) $f['nombre'], 0, 40),
                mb_substr((string) ($f['modelo'] ?? ''), 0, 26),
                $f['formato'],
                $f['activo'] ? 'si' : 'no',
                $f['seleccionado'] ? 'si' : 'no',
                $f['prioridad_respaldo'] === null ? '-' : (string) $f['prioridad_respaldo'],
                $ultimos
            );
        }

        return $lineas;
    }

    /** @return array<string, mixed>|null */
    private function buscar(string $nombre): ?array
    {
        foreach ($this->proveedores->listar() as $f) {
            if (strcasecmp((string) $f['nombre'], $nombre) === 0) {
                return $f;
            }
        }

        return null;
    }

    /** Clave en claro de un proveedor ya guardado (para reutilizarla en el respaldo), o null. */
    private function claveGuardada(int $id): ?string
    {
        $fila = Database::connection()->selectOne('SELECT `api_key_cifrada` FROM `ia_proveedores` WHERE `id` = ?', [$id]);
        $cifrada = (string) ($fila['api_key_cifrada'] ?? '');

        if ($cifrada === '') {
            return null;
        }

        try {
            return Cifrado::descifrar($cifrada);
        } catch (Throwable) {
            throw new ProveedorIaException('No se pudo descifrar la clave guardada (APP_KEY distinta). Use IA_API_KEY.', 422);
        }
    }

    private function texto(mixed $v): ?string
    {
        $t = is_scalar($v) ? trim((string) $v) : '';

        return $t === '' ? null : $t;
    }

    private function numero(mixed $v): ?float
    {
        return $v === null || $v === '' ? null : (float) $v;
    }
}
