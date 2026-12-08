<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auditoria;
use App\Services\CortacircuitosIa;
use App\Services\E14\PoliticaLecturaIa;
use App\Services\PreciosIaService;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;
use App\Services\ProveedorNube;
use App\Services\SaludIaService;
use RuntimeException;

/**
 * Ajustes del proveedor de IA que lee el E-14: proveedores, clave cifrada,
 * modelos disponibles y prueba de conexion. Todas las rutas exigen el permiso
 * ajustes.ia (middleware).
 *
 * La clave NUNCA sale en una respuesta ni en la auditoria: solo una mascara
 * ("sk-...a3f9") y si hay o no una guardada.
 */
final class AjustesIaController extends Controller
{
    public function __construct(
        private readonly ProveedorIaService $proveedores = new ProveedorIaService(),
        private readonly PreciosIaService $precios = new PreciosIaService(),
        private readonly CortacircuitosIa $circuito = new CortacircuitosIa(),
        private readonly SaludIaService $salud = new SaludIaService(),
        private readonly PoliticaLecturaIa $politica = new PoliticaLecturaIa()
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->success($this->estado());
    }

    public function crearProveedor(Request $request): Response
    {
        $datos = $this->validate($request, $this->reglas(true, (string) $request->input('formato', 'anthropic')));

        try {
            $id = $this->proveedores->crear($this->normalizar($datos));
        } catch (ProveedorIaException | RuntimeException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.proveedor.crear', 'ia_proveedor', $id, [
            'nombre' => (string) $datos['nombre'],
            'formato' => (string) $datos['formato'],
            'region' => $datos['region'] ?? null,
            'clave_guardada' => $this->hayClave($datos),
        ]);

        return $this->created(['proveedor' => $this->proveedores->obtenerPublico($id)], 'Proveedor creado.');
    }

    public function actualizarProveedor(Request $request, string $id): Response
    {
        $id = (int) $id;

        if ($this->proveedores->obtenerPublico($id) === null) {
            return $this->notFound('Proveedor no encontrado.');
        }

        $datos = $this->validate($request, $this->reglas(false, (string) $request->input('formato', '')));

        try {
            $cambios = $this->proveedores->actualizar($id, $this->normalizar($datos));
        } catch (ProveedorIaException | RuntimeException $e) {
            return $this->falla($e);
        }

        if ($cambios !== []) {
            Auditoria::registrar('ia.proveedor.actualizar', 'ia_proveedor', $id, ['campos' => $cambios]);
        }

        $datosRespuesta = ['proveedor' => $this->proveedores->obtenerPublico($id)];

        if (in_array(ProveedorIaService::CAMBIO_CLAVE_BORRADA_POR_URL, $cambios, true)) {
            $datosRespuesta['aviso'] = ProveedorIaService::AVISO_URL_CAMBIO;
        }

        return $this->success($datosRespuesta, 'Proveedor actualizado.');
    }

    public function activar(Request $request, string $id): Response
    {
        $id = (int) $id;
        $antes = $this->proveedores->generales()['proveedor_activo_id'];

        $usuario = $request->user();

        try {
            $this->proveedores->activar($id, $usuario === null ? null : (int) $usuario->getKey());
        } catch (ProveedorIaException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.proveedor.activar', 'ia_proveedor', $id, ['anterior' => $antes]);

        $estado = $this->estado();
        $motivo = $estado['generales']['e14']['motivo_bloqueo'];

        return $this->success(
            $estado,
            $motivo === null ? 'Proveedor activado.' : 'Proveedor activado, pero la lectura del E-14 queda deshabilitada: ' . $motivo
        );
    }

    public function modelos(Request $request, string $id): Response
    {
        $refrescar = filter_var($request->query('refrescar', false), FILTER_VALIDATE_BOOLEAN);

        try {
            return $this->success($this->proveedores->listarModelos((int) $id, $refrescar));
        } catch (ProveedorIaException $e) {
            return $this->falla($e);
        }
    }

    public function probar(Request $request, string $id): Response
    {
        // En bedrock/vertex la llamada real (de unos pocos tokens) solo se hace si el usuario la pide.
        $conLlamada = filter_var($request->input('llamada', false), FILTER_VALIDATE_BOOLEAN);

        try {
            $resultado = $this->proveedores->probar((int) $id, $conLlamada);
        } catch (ProveedorIaException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.proveedor.probar', 'ia_proveedor', (int) $id, ['ok' => $resultado['ok'], 'modelos' => $resultado['modelos'], 'llamada' => $conLlamada]);

        return $this->success($resultado);
    }

    public function general(Request $request): Response
    {
        $datos = $this->validate($request, [
            'e14_habilitada' => 'sometimes|boolean',
            'tope_diario_usd' => 'sometimes|nullable|numeric|min:0|max:100000',
            'politica_lectura' => 'sometimes|in:' . implode(',', PoliticaLecturaIa::POLITICAS),
            'muestra_porcentaje' => 'sometimes|integer|min:1|max:100',
        ]);

        $antes = $this->proveedores->generales();
        $habilitada = array_key_exists('e14_habilitada', $datos) ? filter_var($datos['e14_habilitada'], FILTER_VALIDATE_BOOLEAN) : null;
        $tope = array_key_exists('tope_diario_usd', $datos) ? (float) ($datos['tope_diario_usd'] ?? 0) : null;
        $usuario = $request->user();

        $this->proveedores->guardarGenerales($habilitada, $tope, $usuario === null ? null : (int) $usuario->getKey());

        Auditoria::registrar('ia.general.actualizar', 'ajustes', null, [
            'e14_habilitada' => ['antes' => $antes['e14_habilitada'], 'despues' => $habilitada],
            'tope_diario_usd' => ['antes' => $antes['tope_diario_usd'], 'despues' => $tope],
        ]);

        // Politica de lectura (todas | alertas | muestra): cambio auditado con el valor anterior.
        if (array_key_exists('politica_lectura', $datos) || array_key_exists('muestra_porcentaje', $datos)) {
            $antesPolitica = $this->politica->configuracion();
            $nuevaPolitica = array_key_exists('politica_lectura', $datos) ? (string) $datos['politica_lectura'] : null;
            $nuevoPorcentaje = array_key_exists('muestra_porcentaje', $datos) ? (int) $datos['muestra_porcentaje'] : null;

            $this->politica->guardar($nuevaPolitica, $nuevoPorcentaje, $usuario === null ? null : (int) $usuario->getKey());

            Auditoria::registrar('ia.politica_lectura.actualizar', 'ajustes', null, [
                'politica' => ['antes' => $antesPolitica['politica'], 'despues' => $this->politica->configuracion()['politica']],
                'muestra_porcentaje' => ['antes' => $antesPolitica['muestra_porcentaje'], 'despues' => $this->politica->configuracion()['muestra_porcentaje']],
            ]);
        }

        return $this->success($this->estado(), 'Ajustes guardados.');
    }

    /**
     * Cadena de respaldo (D4): $orden son ids de proveedores en el orden en que se usan
     * cuando falla el activo. Una lista vacia deja la cadena sin respaldos.
     */
    public function respaldo(Request $request): Response
    {
        $datos = $this->validate($request, ['orden' => 'sometimes|array']);
        $orden = array_values(array_map('intval', (array) ($datos['orden'] ?? [])));
        $antes = $this->proveedores->respaldoIds();

        try {
            $this->proveedores->guardarRespaldo($orden);
        } catch (ProveedorIaException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.respaldo.actualizar', 'ia_proveedor', null, ['antes' => $antes, 'despues' => $this->proveedores->respaldoIds()]);

        return $this->success($this->estado(), 'Cadena de respaldo guardada.');
    }

    /** Precio por proveedor + modelo (D4). Sin precios (los dos vacios) borra la sobrescritura. */
    public function precio(Request $request): Response
    {
        $datos = $this->validate($request, [
            'proveedor_id' => 'required|integer|min:1',
            'modelo' => 'required|string|max:150',
            'precio_entrada_millon' => 'sometimes|nullable|numeric|min:0',
            'precio_salida_millon' => 'sometimes|nullable|numeric|min:0',
        ]);

        $entrada = ($datos['precio_entrada_millon'] ?? null) === null || $datos['precio_entrada_millon'] === '' ? null : (float) $datos['precio_entrada_millon'];
        $salida = ($datos['precio_salida_millon'] ?? null) === null || $datos['precio_salida_millon'] === '' ? null : (float) $datos['precio_salida_millon'];

        try {
            $this->precios->guardar((int) $datos['proveedor_id'], (string) $datos['modelo'], $entrada, $salida);
        } catch (ProveedorIaException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.precio.actualizar', 'ia_proveedor', (int) $datos['proveedor_id'], [
            'modelo' => (string) $datos['modelo'],
            'entrada' => $entrada,
            'salida' => $salida,
        ]);

        return $this->success($this->estado(), 'Precio guardado.');
    }

    /** Cierra a mano el cortacircuitos de un proveedor (el administrador sabe que ya volvio). */
    public function restablecerCircuito(Request $request, string $id): Response
    {
        $this->circuito->restablecer((int) $id);
        Auditoria::registrar('ia.circuito.restablecer', 'ia_proveedor', (int) $id > 0 ? (int) $id : null);

        return $this->success($this->estado(), 'Cortacircuitos restablecido.');
    }

    /** @return array<string, mixed> */
    private function estado(): array
    {
        $proveedores = $this->proveedores->listar();
        $ids = array_map(static fn (array $p): int => (int) $p['id'], $proveedores);

        return [
            'proveedores' => $proveedores,
            'generales' => $this->proveedores->generales(),
            // Politica de lectura (que actas se leen con IA) y su estimacion con datos reales.
            'politica_lectura' => $this->politica->configuracion() + ['estimacion' => $this->politica->estimacion()],
            // D4: orden del respaldo, estado de cada cortacircuitos y precios por modelo.
            'respaldo' => $this->proveedores->respaldoIds(),
            'circuitos' => $this->salud->circuitos(array_merge([0], $ids)),
            'precios' => [
                'sobrescritos' => $this->precios->listar(),
                'defecto' => $this->precios->defectos(),
                'modelos_conocidos' => $this->precios->modelosConocidos(),
                'conservador' => $this->precios->conservador(),
            ],
            'salud' => $this->salud->resumen(),
        ];
    }

    /** @return array<string, string> */
    private function reglas(bool $creando, string $formato = ''): array
    {
        $obligatorio = $creando ? 'required' : 'sometimes|required';
        // Bedrock y Vertex no tienen URL base: el host sale de la region validada.
        $urlBase = ProveedorNube::esNube($formato) ? 'sometimes|nullable' : $obligatorio;

        return [
            'nombre' => $obligatorio . '|string|max:100',
            'formato' => $obligatorio . '|in:anthropic,openai,bedrock,vertex',
            'base_url' => $urlBase . '|string|max:255',
            'region' => 'sometimes|nullable|string|max:40',
            'proyecto' => 'sometimes|nullable|string|max:120',
            'variante' => 'sometimes|nullable|in:mantle,runtime',
            'aws_access_key_id' => 'sometimes|nullable|string|max:128',
            'aws_secret_access_key' => 'sometimes|nullable|string|max:128',
            'aws_session_token' => 'sometimes|nullable|string|max:4096',
            'cuenta_servicio_json' => 'sometimes|nullable|string|max:20000',
            'api_key' => 'sometimes|nullable|string|max:300',
            'borrar_clave' => 'sometimes|boolean',
            'modelo' => 'sometimes|nullable|string|max:150',
            'precio_entrada_millon' => 'sometimes|nullable|numeric|min:0',
            'precio_salida_millon' => 'sometimes|nullable|numeric|min:0',
            'soporta_fallback' => 'sometimes|boolean',
            'soporta_output_config' => 'sometimes|boolean',
            'soporta_saldo' => 'sometimes|boolean',
            'activo' => 'sometimes|boolean',
        ];
    }

    /**
     * Convierte los booleanos que llegan como texto y descarta la clave vacia
     * (una clave vacia significa "no tocar", nunca "borrar").
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        foreach (['borrar_clave', 'soporta_fallback', 'soporta_output_config', 'soporta_saldo', 'activo'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $datos[$campo] = filter_var($datos[$campo], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (!$this->hayClave($datos)) {
            unset($datos['api_key']);
        }

        // Una credencial vacia significa "no tocar", nunca "borrar".
        foreach (['aws_access_key_id', 'aws_secret_access_key', 'aws_session_token', 'cuenta_servicio_json'] as $campo) {
            if (array_key_exists($campo, $datos) && (!is_string($datos[$campo]) || trim($datos[$campo]) === '')) {
                unset($datos[$campo]);
            }
        }

        return $datos;
    }

    /** @param array<string, mixed> $datos */
    private function hayClave(array $datos): bool
    {
        foreach (['api_key', 'aws_access_key_id', 'aws_secret_access_key', 'aws_session_token', 'cuenta_servicio_json'] as $campo) {
            if (is_string($datos[$campo] ?? null) && trim((string) $datos[$campo]) !== '') {
                return true;
            }
        }

        return false;
    }

    private function falla(RuntimeException $e): Response
    {
        $estado = $e instanceof ProveedorIaException ? $e->estado : 422;

        return $this->error($e->getMessage(), $estado);
    }
}
