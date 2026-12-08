<?php
/**
 * Layout de la aplicacion: barra lateral, cabecera y contenido.
 *
 * Reproduce la estructura y las clases de Tailwind que tenian MainLayout,
 * Sidebar y Navbar en React. Lo que alli era estado de componente -el
 * menu abierto, los submenus desplegados- aqui lo resuelve el servidor
 * con la ruta actual, y lo poco que queda interactivo va en
 * assets/js/app.js.
 *
 * @var App\Core\View $this
 * @var App\Core\Model|null $usuario
 * @var list<App\Models\Campana> $campanas
 * @var App\Models\Campana|null $campana
 * @var string $ruta
 * @var string $rol
 */

/** Menu lateral. Mismo orden y mismos destinos que el Sidebar anterior. */
$menu = [
    ['titulo' => 'Tablero', 'icono' => 'tablero', 'href' => '/dashboard'],
    ['titulo' => 'Votantes', 'icono' => 'usuarios', 'href' => '/votantes', 'hijos' => [
        ['titulo' => 'Listado', 'href' => '/votantes'],
        ['titulo' => 'Segmentos', 'href' => '/segmentos'],
        ['titulo' => 'Bajas de comunicación', 'href' => '/votantes/bajas'],
    ]],
    ['titulo' => 'Eventos', 'icono' => 'calendario', 'href' => '/eventos'],
    ['titulo' => 'Comunicacion', 'icono' => 'mensaje', 'href' => '/comunicacion/templates', 'hijos' => [
        ['titulo' => 'Plantillas', 'href' => '/comunicacion/templates'],
        ['titulo' => 'Envios', 'href' => '/comunicacion/campanas'],
        ['titulo' => 'Mensajes', 'href' => '/comunicacion/mensajes'],
    ]],
    ['titulo' => 'Donaciones', 'icono' => 'regalo', 'href' => '/donaciones', 'hijos' => [
        ['titulo' => 'Donaciones', 'href' => '/donaciones'],
        ['titulo' => 'Donantes', 'href' => '/donantes'],
    ]],
    ['titulo' => 'Gastos', 'icono' => 'billetera', 'href' => '/gastos'],
    // Control financiero (entrega 4): cada opcion se ve solo con su permiso; sin ninguna, el grupo se oculta.
    ['titulo' => 'Finanzas', 'icono' => 'billetera', 'href' => '/finanzas/topes', 'ocultarSinHijos' => true, 'hijos' => [
        ['titulo' => 'Topes', 'href' => '/finanzas/topes', 'permiso' => 'finanzas.topes'],
        ['titulo' => 'Reporte CNE', 'href' => '/finanzas/reporte-cne', 'permiso' => 'finanzas.reporte_cne'],
    ]],
    ['titulo' => 'Analitica', 'icono' => 'grafico', 'href' => '/analytics', 'hijos' => [
        ['titulo' => 'Resumen', 'href' => '/analytics'],
        ['titulo' => 'Votantes', 'href' => '/analytics/votantes'],
        ['titulo' => 'Financiero', 'href' => '/analytics/financiero'],
        ['titulo' => 'Reportes', 'href' => '/analytics/reportes'],
    ]],
    ['titulo' => 'Dia D', 'icono' => 'bandera', 'href' => '/dia-d', 'hijos' => [
        ['titulo' => 'Tablero', 'href' => '/dia-d'],
        ['titulo' => 'Sala de situación', 'href' => '/dia-d/sala', 'permiso' => 'diad.tablero.view'],
        ['titulo' => 'Incidencias', 'href' => '/dia-d/incidencias', 'permiso' => 'diad.incidencias.view'],
        ['titulo' => 'Reclamaciones', 'href' => '/dia-d/reclamaciones', 'permiso' => 'diad.reclamaciones.view'],
        ['titulo' => 'Autenticidad E-14', 'href' => '/dia-d/autenticidad', 'permiso' => 'diad.actas.validate'],
        ['titulo' => 'Anomalías', 'href' => '/dia-d/anomalias', 'permiso' => 'diad.tablero.view'],
        ['titulo' => 'Conciliación', 'href' => '/dia-d/conciliacion', 'permiso' => 'diad.tablero.view'],
    ]],
    // Logistica del dia D (movilizacion): cada opcion se ve solo con su permiso; sin ninguna, el grupo se oculta.
    ['titulo' => 'Logística', 'icono' => 'bandera', 'href' => '/logistica/movilizacion', 'ocultarSinHijos' => true, 'hijos' => [
        ['titulo' => 'Movilización', 'href' => '/logistica/movilizacion', 'permiso' => 'movilizacion.view'],
        ['titulo' => 'Marcar votantes', 'href' => '/logistica/movilizacion/marcar', 'permiso' => 'movilizacion.marcar'],
        ['titulo' => 'Rutas', 'href' => '/logistica/rutas', 'permiso' => 'logistica.view'],
        ['titulo' => 'Vehículos', 'href' => '/logistica/vehiculos', 'permiso' => 'logistica.view'],
        ['titulo' => 'Conductores', 'href' => '/logistica/conductores', 'permiso' => 'logistica.view'],
        ['titulo' => 'Puntos de encuentro', 'href' => '/logistica/puntos-encuentro', 'permiso' => 'logistica.view'],
        ['titulo' => 'Combustible y reembolsos', 'href' => '/logistica/combustible', 'permiso' => 'logistica.view'],
        ['titulo' => 'Refrigerios', 'href' => '/logistica/refrigerios', 'permiso' => 'logistica.view'],
        ['titulo' => 'Recursos', 'href' => '/logistica/recursos', 'permiso' => 'logistica.view'],
        ['titulo' => 'Costos de logística', 'href' => '/logistica/costos', 'permiso' => 'logistica.view'],
    ]],
    // Equipo y territorio (entrega 3): voluntarios, equipos y puerta a puerta; cada opcion se ve solo con su permiso.
    ['titulo' => 'Equipo y territorio', 'icono' => 'usuarios', 'href' => '/voluntarios', 'ocultarSinHijos' => true, 'hijos' => [
        ['titulo' => 'Voluntarios', 'href' => '/voluntarios', 'permiso' => 'voluntarios.view'],
        ['titulo' => 'Equipos', 'href' => '/equipos', 'permiso' => 'equipos.view'],
        ['titulo' => 'Puerta a puerta', 'href' => '/brigadas/territorios', 'permiso' => 'brigadas.view'],
        ['titulo' => 'Avance de brigadas', 'href' => '/brigadas/avance', 'permiso' => 'brigadas.view'],
        ['titulo' => 'Mi brigada', 'href' => '/brigadas/mi-brigada', 'permiso' => 'brigadas.registrar'],
    ]],
    // Call center (entrega 5): cada opcion se ve solo con su permiso; sin ninguna, el grupo se oculta.
    ['titulo' => 'Call center', 'icono' => 'mensaje', 'href' => '/callcenter', 'ocultarSinHijos' => true, 'hijos' => [
        ['titulo' => 'Mi cola', 'href' => '/callcenter', 'permiso' => 'callcenter.operar'],
        ['titulo' => 'Campañas de llamadas', 'href' => '/callcenter/campanas', 'permiso' => 'callcenter.manage'],
        ['titulo' => 'Guiones', 'href' => '/callcenter/guiones', 'permiso' => 'callcenter.manage'],
        ['titulo' => 'Supervisión', 'href' => '/callcenter/supervision', 'permiso' => 'callcenter.manage'],
    ]],
    // Testigos (Fase C): el menu y cada opcion solo se ven con su permiso.
    ['titulo' => 'Testigos', 'icono' => 'usuarios', 'href' => '/gestion/testigos', 'permiso' => 'testigos.view', 'hijos' => [
        ['titulo' => 'Listado', 'href' => '/gestion/testigos'],
        ['titulo' => 'Importar', 'href' => '/gestion/testigos/importar', 'permiso' => 'testigos.manage'],
        ['titulo' => 'Cobertura', 'href' => '/gestion/testigos/cobertura'],
        ['titulo' => 'Credenciales', 'href' => '/gestion/testigos/credenciales'],
    ]],
    // Solo se muestra a quien tiene el permiso.
    ['titulo' => 'Importar DIVIPOL', 'icono' => 'subir', 'href' => '/electoral/importar', 'permiso' => 'electoral.importar'],
    ['titulo' => 'Elecciones', 'icono' => 'bandera', 'href' => '/electoral/elecciones', 'permiso' => 'electoral.configurar'],
    ['titulo' => 'Administración', 'icono' => 'usuarios', 'href' => '/ajustes/usuarios', 'ocultarSinHijos' => true, 'hijos' => [
        ['titulo' => 'Usuarios', 'href' => '/ajustes/usuarios', 'permiso' => 'usuarios.manage'],
        ['titulo' => 'Roles y permisos', 'href' => '/ajustes/roles', 'permiso' => 'usuarios.manage'],
        ['titulo' => 'Campaña', 'href' => '/ajustes/campana', 'permiso' => 'campana.edit'],
    ]],
    ['titulo' => 'Ajustes de IA', 'icono' => 'editar', 'href' => '/ajustes/ia', 'permiso' => 'ajustes.ia'],
    ['titulo' => 'Auditoria', 'icono' => 'ojo', 'href' => '/auditoria', 'permiso' => 'auditoria.view'],
];

// Modulos activables por instalacion (MODULOS_ACTIVOS): un modulo inactivo desaparece del menu. Mismo criterio
// que el Router, que responde 404 a sus rutas (App\Support\Modulos).
$menu = array_values(array_filter(
    $menu,
    static fn (array $item): bool => \App\Support\Modulos::rutaActiva($item['href'])
));

foreach ($menu as $i => $item) {
    if (isset($item['hijos'])) {
        $menu[$i]['hijos'] = array_values(array_filter(
            $item['hijos'],
            static fn (array $hijo): bool => \App\Support\Modulos::rutaActiva($hijo['href'])
        ));
    }
}

$menu = array_values(array_filter(
    $menu,
    static fn (array $item): bool => !isset($item['permiso'])
        || ($usuario !== null && $usuario->hasPermission($item['permiso']))
));

// Los submenus tambien pueden exigir un permiso propio.
foreach ($menu as $i => $item) {
    if (isset($item['hijos'])) {
        $menu[$i]['hijos'] = array_values(array_filter(
            $item['hijos'],
            static fn (array $hijo): bool => !isset($hijo['permiso'])
                || ($usuario !== null && $usuario->hasPermission($hijo['permiso']))
        ));
    }
}

// Un grupo marcado 'ocultarSinHijos' desaparece si el usuario no puede ver ninguna de sus opciones.
$menu = array_values(array_filter(
    $menu,
    static fn (array $item): bool => empty($item['ocultarSinHijos']) || ($item['hijos'] ?? []) !== []
));

// El brigadista solo trabaja en Mi brigada: el resto del menu no es suyo (el servidor tambien lo redirige).
if ($usuario !== null && $usuario->esSoloBrigadista()) {
    $menu = array_values(array_filter($menu, static fn (array $item): bool => $item['titulo'] === 'Equipo y territorio'));
}

/** Un destino esta activo si la ruta coincide o cuelga de el. */
$activo = static function (string $href) use ($ruta): bool {
    return $ruta === $href || str_starts_with($ruta, $href . '/');
};

$padreActivo = static function (array $item) use ($activo): bool {
    if ($activo($item['href'])) {
        return true;
    }

    foreach ($item['hijos'] ?? [] as $hijo) {
        if ($activo($hijo['href'])) {
            return true;
        }
    }

    return false;
};
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e($titulo ?? 'Plataforma Electoral') ?></title>
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">

<nav class="fixed top-0 z-50 w-full border-b border-gray-200 bg-white">
    <div class="flex h-16 items-center justify-between px-4 lg:px-6">
        <div class="flex items-center gap-3">
            <button type="button" data-menu-toggle
                    class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 lg:hidden"
                    aria-label="Abrir el menu">
                <?= $this->include('components/icono', ['nombre' => 'menu', 'clase' => 'h-6 w-6']) ?>
            </button>
            <a href="/dashboard" class="flex items-center gap-2">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary-600 text-sm font-bold text-white">PE</span>
                <span class="hidden text-lg font-semibold text-gray-900 sm:block">Plataforma Electoral</span>
            </a>
        </div>

        <div class="flex items-center gap-3">
            <?php if (count($campanas) > 1): ?>
                <form method="get" action="<?= $this->e($ruta) ?>" class="hidden sm:block">
                    <label class="sr-only" for="campana-activa">Campana activa</label>
                    <select id="campana-activa" name="campana_id" data-autoenviar
                            class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-700">
                        <?php foreach ($campanas as $opcion): ?>
                            <option value="<?= (int) $opcion->getKey() ?>"
                                <?= $campana !== null && $opcion->getKey() === $campana->getKey() ? 'selected' : '' ?>>
                                <?= $this->e($opcion->getAttribute('nombre')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php elseif ($campana !== null): ?>
                <span class="hidden rounded-lg bg-gray-100 px-3 py-1.5 text-sm text-gray-600 sm:block">
                    <?= $this->e($campana->getAttribute('nombre')) ?>
                </span>
            <?php endif; ?>

            <div class="relative" data-menu-usuario>
                <button type="button"
                        class="flex items-center gap-2 rounded-lg p-1.5 text-sm hover:bg-gray-100"
                        data-menu-usuario-boton>
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700">
                        <?= $this->e(mb_substr((string) ($usuario?->getAttribute('first_name') ?? '?'), 0, 1)) ?>
                    </span>
                    <span class="hidden text-left sm:block">
                        <span class="block font-medium text-gray-900"><?= $this->e($usuario?->getAttribute('full_name')) ?></span>
                        <span class="block text-xs text-gray-500"><?= $this->e(str_replace('_', ' ', $rol)) ?></span>
                    </span>
                </button>
                <div class="absolute right-0 mt-2 hidden w-48 rounded-lg border border-gray-200 bg-white py-1 shadow-lg"
                     data-menu-usuario-panel>
                    <a href="/perfil" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Mi perfil</a>
                    <a href="/configuracion" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Configuracion</a>
                    <form method="post" action="/logout">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50">
                            Salir
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</nav>

<aside data-sidebar
       class="fixed left-0 top-0 z-40 h-screen w-64 -translate-x-full border-r border-gray-200 bg-white pt-16 transition-transform lg:translate-x-0">
    <div class="h-full overflow-y-auto px-3 pb-4 pt-4">
        <ul class="space-y-1 font-medium">
            <?php foreach ($menu as $item): ?>
                <?php $esActivo = $padreActivo($item); ?>
                <li>
                    <?php if (isset($item['hijos'])): ?>
                        <details <?= $esActivo ? 'open' : '' ?> class="group">
                            <summary class="flex cursor-pointer items-center rounded-lg p-2 text-gray-900 hover:bg-gray-100 <?= $esActivo ? 'bg-primary-50 text-primary-700' : '' ?>">
                                <?= $this->include('components/icono', [
                                    'nombre' => $item['icono'],
                                    'clase' => 'h-5 w-5 ' . ($esActivo ? 'text-primary-600' : 'text-gray-500'),
                                ]) ?>
                                <span class="ml-3 flex-1"><?= $this->e($item['titulo']) ?></span>
                                <?= $this->include('components/icono', ['nombre' => 'chevron', 'clase' => 'h-4 w-4 transition group-open:rotate-90']) ?>
                            </summary>
                            <ul class="mt-1 space-y-1 pl-6">
                                <?php foreach ($item['hijos'] as $hijo): ?>
                                    <li>
                                        <a href="<?= $this->e($hijo['href']) ?>"
                                           class="flex items-center rounded-lg p-2 text-sm text-gray-900 hover:bg-gray-100 <?= $ruta === $hijo['href'] ? 'bg-primary-100 font-medium text-primary-700' : '' ?>">
                                            <?= $this->e($hijo['titulo']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php else: ?>
                        <a href="<?= $this->e($item['href']) ?>"
                           class="flex items-center rounded-lg p-2 text-gray-900 hover:bg-gray-100 <?= $esActivo ? 'bg-primary-50 text-primary-700' : '' ?>">
                            <?= $this->include('components/icono', [
                                'nombre' => $item['icono'],
                                'clase' => 'h-5 w-5 ' . ($esActivo ? 'text-primary-600' : 'text-gray-500'),
                            ]) ?>
                            <span class="ml-3"><?= $this->e($item['titulo']) ?></span>
                        </a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</aside>

<div data-sidebar-fondo class="fixed inset-0 z-30 hidden bg-gray-900/40 lg:hidden"></div>

<main class="pt-16 lg:ml-64">
    <div class="px-4 py-6 lg:px-8">
        <?= $this->include('components/alertas', ['flash' => $flash]) ?>

        <?php if ($campana === null): ?>
            <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Tu usuario no tiene ninguna campana asignada. Pide a la direccion que te asigne una para poder trabajar.
            </div>
        <?php endif; ?>

        <?= $this->yieldSection('content') ?>
    </div>

    <footer class="border-t border-gray-200 px-4 py-6 text-center text-xs text-gray-400 lg:px-8">
        Plataforma Electoral Colombia &middot; Datos protegidos por la Ley 1581 de 2012
    </footer>
</main>

<script src="<?= asset('assets/js/app.js') ?>" defer></script>
<?= $this->yieldSection('scripts') ?>
</body>
</html>
