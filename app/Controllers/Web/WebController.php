<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Model;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Core\View;
use App\Models\Campana;

/**
 * Base de los controladores de la interfaz web.
 *
 * Los de la API devuelven JSON; estos devuelven HTML renderizado en el
 * servidor y redirecciones. Comparten los modelos y los servicios, de
 * modo que la logica de negocio vive en un solo sitio y no se duplica
 * entre las dos superficies.
 */
abstract class WebController
{
    /**
     * Renderiza una pagina dentro del layout de la aplicacion.
     *
     * @param array<string, mixed> $datos
     */
    protected function vista(Request $request, string $plantilla, array $datos = []): Response
    {
        $usuario = $request->user();
        $campanas = $this->campanasDelUsuario($usuario);
        $campanaActiva = $this->campanaActiva($request, $campanas);

        $comunes = [
            'usuario' => $usuario,
            'rol' => $this->nombreDelRol($usuario),
            'campanas' => $campanas,
            'campana' => $campanaActiva,
            'campanaId' => $campanaActiva === null ? null : (int) $campanaActiva->getKey(),
            'ruta' => $request->path(),
            'csrf' => Session::token(),
            'flash' => Session::tomarFlash(),
            'old' => Session::tomarOld(),
            'errores' => Session::tomarErrores(),
        ];

        return Response::html(View::render($plantilla, $datos + $comunes));
    }

    /** Renderiza una pagina sin layout de aplicacion (entrada, errores). */
    protected function vistaSuelta(string $plantilla, array $datos = []): Response
    {
        return Response::html(View::render($plantilla, $datos + [
            'csrf' => Session::token(),
            'flash' => Session::tomarFlash(),
            'old' => Session::tomarOld(),
            'errores' => Session::tomarErrores(),
        ]));
    }

    protected function redirigir(string $destino): Response
    {
        return Response::redirect($destino);
    }

    /** Redirige con un mensaje de exito. */
    protected function conExito(string $destino, string $mensaje): Response
    {
        Session::flash('exito', $mensaje);

        return Response::redirect($destino);
    }

    /** Redirige con un mensaje de error. */
    protected function conError(string $destino, string $mensaje): Response
    {
        Session::flash('error', $mensaje);

        return Response::redirect($destino);
    }

    /**
     * Valida el formulario. Si falla, guarda los datos y los errores en la
     * sesion y devuelve null, para que el controlador redirija de vuelta y
     * el formulario se repueble con lo que la persona ya habia escrito.
     *
     * @param array<string, string|list<string>> $reglas
     * @return array<string, mixed>|null
     */
    protected function validar(Request $request, array $reglas): ?array
    {
        try {
            return Validator::make($request->all(), $reglas)->validate();
        } catch (ValidationException $e) {
            Session::recordarFormulario($request->except(['_token', 'password']), $e->errors());

            return null;
        }
    }

    /**
     * Campanas a las que el usuario tiene acceso. Un super_admin ve todas.
     *
     * @return list<Campana>
     */
    protected function campanasDelUsuario(?Model $usuario): array
    {
        if ($usuario === null) {
            return [];
        }

        if ($this->nombreDelRol($usuario) === 'super_admin') {
            /** @var list<Campana> $todas */
            $todas = Campana::query()->orderBy('campanas.nombre')->get();

            return $todas;
        }

        /** @var list<Campana> $propias */
        $propias = $usuario->campanas()
            ->wherePivot('is_active', true)
            ->orderBy('campanas.nombre')
            ->get();

        return $propias;
    }

    /**
     * Campana sobre la que se esta trabajando.
     *
     * Se puede fijar con ?campana_id= y queda recordada en la sesion, de
     * modo que la eleccion sobrevive a la navegacion. Si no hay nada
     * elegido se toma la primera, que es lo que hacia el frontend anterior
     * -nunca tuvo selector-; la diferencia es que aqui si lo hay.
     *
     * @param list<Campana> $campanas
     */
    protected function campanaActiva(Request $request, array $campanas): ?Campana
    {
        if ($campanas === []) {
            return null;
        }

        $pedida = $request->input('campana_id');

        if (is_numeric($pedida)) {
            foreach ($campanas as $campana) {
                if ((int) $campana->getKey() === (int) $pedida) {
                    Session::put('_campana_id', (int) $pedida);

                    return $campana;
                }
            }
        }

        $recordada = Session::get('_campana_id');

        if (is_numeric($recordada)) {
            foreach ($campanas as $campana) {
                if ((int) $campana->getKey() === (int) $recordada) {
                    return $campana;
                }
            }
        }

        return $campanas[0];
    }

    /** Id de la campana activa, o null si el usuario no tiene ninguna. */
    protected function campanaId(Request $request): ?int
    {
        $campana = $this->campanaActiva($request, $this->campanasDelUsuario($request->user()));

        return $campana === null ? null : (int) $campana->getKey();
    }

    protected function nombreDelRol(?Model $usuario): string
    {
        if ($usuario === null) {
            return '';
        }

        $rol = $usuario->role;

        return $rol instanceof Model ? (string) $rol->getAttribute('name') : '';
    }

    /** Indica si el usuario puede ejecutar acciones de direccion de campana. */
    protected function esDireccion(?Model $usuario): bool
    {
        return in_array($this->nombreDelRol($usuario), ['admin_campana', 'super_admin'], true);
    }

    /** Comprueba que el usuario tenga acceso a la campana del modelo. */
    protected function puedeVer(Request $request, Model $modelo): bool
    {
        $usuario = $request->user();

        if ($usuario === null) {
            return false;
        }

        if ($this->nombreDelRol($usuario) === 'super_admin') {
            return true;
        }

        return method_exists($usuario, 'hasAccessToCampana')
            && $usuario->hasAccessToCampana((int) $modelo->getAttribute('campana_id'));
    }
}
