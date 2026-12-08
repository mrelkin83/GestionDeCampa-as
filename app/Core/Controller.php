<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Controlador base.
 *
 * Reune los helpers que repetian todos los controladores de la API:
 * construir el sobre de respuesta, validar la entrada y resolver la
 * campana sobre la que opera la peticion comprobando el acceso del
 * usuario (la barrera multi-campana del sistema).
 */
abstract class Controller
{
    protected function success(mixed $data = null, ?string $message = null, int $status = 200): Response
    {
        return Response::success($data, $message, $status);
    }

    protected function created(mixed $data = null, ?string $message = null): Response
    {
        return Response::created($data, $message);
    }

    /** @param array<string, list<string>> $errors */
    protected function error(string $message, int $status = 400, array $errors = []): Response
    {
        return Response::error($message, $status, $errors);
    }

    protected function notFound(string $message = 'Recurso no encontrado.'): Response
    {
        return Response::error($message, 404);
    }

    protected function forbidden(string $message = 'No tienes permiso para realizar esta accion.'): Response
    {
        return Response::error($message, 403);
    }

    /**
     * Defensa en profundidad: comprueba el permiso dentro del controlador
     * aunque la ruta ya lo exija con middleware. super_admin pasa siempre;
     * con varios permisos basta uno.
     *
     * @throws HttpException 403 si el usuario no lo tiene
     */
    protected function autorizar(Request $request, string ...$permisos): void
    {
        $user = $this->user($request);

        if (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) {
            return;
        }

        foreach ($permisos as $permiso) {
            if (method_exists($user, 'hasPermission') && $user->hasPermission($permiso)) {
                return;
            }
        }

        throw new HttpException('No tienes permiso para realizar esta accion.', 403);
    }

    /** @param array{data: list<mixed>, meta: array<string, int>} $paginated */
    protected function paginated(array $paginated, ?string $message = null): Response
    {
        return Response::paginated($paginated, $message);
    }

    /**
     * Valida y devuelve los datos limpios. Lanza ValidationException, que
     * el manejador global convierte en un 422 con los errores por campo.
     *
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages
     * @return array<string, mixed>
     */
    protected function validate(Request $request, array $rules, array $messages = []): array
    {
        return Validator::make($request->all(), $rules, $messages)->validate();
    }

    protected function user(Request $request): Model
    {
        $user = $request->user();

        if ($user === null) {
            // No deberia ocurrir: estas rutas van detras del middleware de
            // autenticacion. Es una red de seguridad explicita.
            throw new HttpException('No autenticado.', 401);
        }

        return $user;
    }

    /**
     * Resuelve la campana sobre la que opera la peticion y verifica que el
     * usuario tenga acceso a ella.
     *
     * Toma campana_id del cuerpo, la query o la ruta. Si no viene y el
     * usuario tiene campanas asignadas, usa la primera: es el
     * comportamiento que ya tenia el sistema mientras el frontend no
     * ofrece un selector de campana.
     *
     * @throws HttpException 400 si no hay campana resoluble, 403 si no hay acceso
     */
    protected function resolveCampanaId(Request $request): int
    {
        $user = $this->user($request);

        $campanaId = $request->route('campana_id')
            ?? $request->input('campana_id');

        if ($campanaId === null || $campanaId === '') {
            $campanaId = $this->firstCampanaId($user);
        }

        if ($campanaId === null || !is_numeric($campanaId)) {
            throw new HttpException('Debe especificar campana_id.', 400);
        }

        $campanaId = (int) $campanaId;

        if (!$this->userHasCampanaAccess($user, $campanaId)) {
            throw new HttpException('No tienes acceso a esta campana.', 403);
        }

        return $campanaId;
    }

    private function firstCampanaId(Model $user): ?int
    {
        if (!method_exists($user, 'campanas')) {
            return null;
        }

        /** @var mixed $relation */
        $relation = $user->campanas();

        if (!$relation instanceof QueryBuilder) {
            return null;
        }

        $ids = $relation->pluck('campanas.id');
        $first = $ids[0] ?? null;

        return is_numeric($first) ? (int) $first : null;
    }

    private function userHasCampanaAccess(Model $user, int $campanaId): bool
    {
        if (method_exists($user, 'hasAccessToCampana')) {
            return (bool) $user->hasAccessToCampana($campanaId);
        }

        return false;
    }

    /**
     * Lee los parametros de paginacion de la query string, acotando
     * per_page para que un cliente no pueda pedir la tabla completa.
     *
     * @return array{0: int, 1: int} [perPage, page]
     */
    protected function paginationParams(Request $request, int $default = 15): array
    {
        $perPage = $request->integer('per_page', $default);
        $perPage = max(1, min($perPage, 200));

        return [$perPage, max(1, $request->integer('page', 1))];
    }
}
