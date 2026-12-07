<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auditoria;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;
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
    public function __construct(private readonly ProveedorIaService $proveedores = new ProveedorIaService())
    {
    }

    public function index(Request $request): Response
    {
        return $this->success($this->estado());
    }

    public function crearProveedor(Request $request): Response
    {
        $datos = $this->validate($request, $this->reglas(true));

        try {
            $id = $this->proveedores->crear($this->normalizar($datos));
        } catch (ProveedorIaException | RuntimeException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.proveedor.crear', 'ia_proveedor', $id, [
            'nombre' => (string) $datos['nombre'],
            'formato' => (string) $datos['formato'],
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

        $datos = $this->validate($request, $this->reglas(false));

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
        try {
            $resultado = $this->proveedores->probar((int) $id);
        } catch (ProveedorIaException $e) {
            return $this->falla($e);
        }

        Auditoria::registrar('ia.proveedor.probar', 'ia_proveedor', (int) $id, ['ok' => $resultado['ok'], 'modelos' => $resultado['modelos']]);

        return $this->success($resultado);
    }

    public function general(Request $request): Response
    {
        $datos = $this->validate($request, [
            'e14_habilitada' => 'sometimes|boolean',
            'tope_diario_usd' => 'sometimes|nullable|numeric|min:0|max:100000',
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

        return $this->success($this->estado(), 'Ajustes guardados.');
    }

    /** @return array{proveedores: list<array<string, mixed>>, generales: array<string, mixed>} */
    private function estado(): array
    {
        return ['proveedores' => $this->proveedores->listar(), 'generales' => $this->proveedores->generales()];
    }

    /** @return array<string, string> */
    private function reglas(bool $creando): array
    {
        $obligatorio = $creando ? 'required' : 'sometimes|required';

        return [
            'nombre' => $obligatorio . '|string|max:100',
            'formato' => $obligatorio . '|in:anthropic,openai',
            'base_url' => $obligatorio . '|string|max:255',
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

        return $datos;
    }

    /** @param array<string, mixed> $datos */
    private function hayClave(array $datos): bool
    {
        return is_string($datos['api_key'] ?? null) && trim((string) $datos['api_key']) !== '';
    }

    private function falla(RuntimeException $e): Response
    {
        $estado = $e instanceof ProveedorIaException ? $e->estado : 422;

        return $this->error($e->getMessage(), $estado);
    }
}
