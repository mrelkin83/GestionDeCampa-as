-- =====================================================================
-- Roles y permisos base del sistema
-- =====================================================================
--
-- Traduccion literal de RolesAndPermissionsSeeder del sistema anterior.
-- Los valores de `permissions` se conservan tal cual porque de ellos
-- depende la autorizacion ya existente.
--
-- Nota sobre el rol 'analista': su permiso '*.view' usa el comodin al
-- principio, y la comprobacion de permisos solo reconoce el comodin al
-- final ('modulo.*'). Es decir, '*.view' no concede nada hoy. Se conserva
-- igual para no alterar el comportamiento durante la migracion; corregirlo
-- es una decision de producto, no de traduccion.
-- =====================================================================

INSERT INTO `roles` (`name`, `display_name`, `description`, `permissions`, `is_active`, `created_at`, `updated_at`) VALUES
('super_admin', 'Super Administrador',
 'Acceso total al sistema, gestion de multiples campanas',
 '["*"]', 1, NOW(), NOW()),

('admin_campana', 'Administrador de Campana',
 'Acceso completo a su campana asignada',
 '["campana.*","crm.*","comunicacion.*","eventos.*","donaciones.*","reportes.*","diad.actas.validate","diad.actas.create","diad.actas.view","diad.tablero.view","electoral.importar","electoral.configurar","testigos.view","testigos.manage","auditoria.view","ajustes.ia","diad.incidencias.view","diad.incidencias.manage","diad.reclamaciones.view","diad.reclamaciones.manage","logistica.*","movilizacion.*","usuarios.manage","finanzas.topes","finanzas.reporte_cne","voluntarios.*","equipos.*","brigadas.*","callcenter.*"]', 1, NOW(), NOW()),

('coordinador', 'Coordinador Territorial',
 'Gestion territorial, lideres y votantes de su zona',
 '["crm.view","crm.edit","eventos.view","eventos.create","comunicacion.view","diad.actas.validate","diad.actas.create","diad.actas.view","diad.tablero.view","testigos.view","testigos.manage","diad.incidencias.view","diad.incidencias.manage","diad.reclamaciones.view","diad.reclamaciones.manage","logistica.*","movilizacion.*","voluntarios.*","equipos.*","brigadas.*","callcenter.*"]', 1, NOW(), NOW()),

('operador_call_center', 'Operador Call Center',
 'Registro de contactos y actualizacion de votantes',
 '["crm.view","crm.edit","comunicacion.view","movilizacion.view","movilizacion.marcar","callcenter.operar"]', 1, NOW(), NOW()),

('analista', 'Analista',
 'Solo visualizacion de datos y reportes',
 '["*.view","reportes.*","diad.tablero.view","diad.incidencias.view","diad.reclamaciones.view","logistica.view","movilizacion.view","voluntarios.view","equipos.view","brigadas.view"]', 1, NOW(), NOW()),

('testigo', 'Testigo Electoral',
 'Acceso solo a la aplicacion de Dia D para reportar actas',
 '["diad.actas.create","diad.actas.view"]', 1, NOW(), NOW()),

('juridico', 'Abogado / Apoderado',
 'Gestiona las reclamaciones presentadas ante los jurados de votacion',
 '["diad.reclamaciones.view","diad.reclamaciones.manage","diad.incidencias.view","diad.actas.view","diad.tablero.view"]', 1, NOW(), NOW()),

('brigadista', 'Brigadista',
 'Registra visitas puerta a puerta en los territorios de sus equipos; no ve el CRM ni datos de otras personas',
 '["brigadas.registrar"]', 1, NOW(), NOW());

INSERT INTO `permissions` (`module`, `action`, `resource`, `name`, `description`, `created_at`, `updated_at`) VALUES
-- CRM
('crm', 'view', 'votantes', 'crm.votantes.view', 'Ver listado de votantes', NOW(), NOW()),
('crm', 'create', 'votantes', 'crm.votantes.create', 'Crear nuevos votantes', NOW(), NOW()),
('crm', 'edit', 'votantes', 'crm.votantes.edit', 'Editar votantes', NOW(), NOW()),
('crm', 'delete', 'votantes', 'crm.votantes.delete', 'Eliminar votantes', NOW(), NOW()),
('crm', 'export', 'votantes', 'crm.votantes.export', 'Exportar votantes', NOW(), NOW()),
-- Comunicacion
('comunicacion', 'view', 'campanas', 'comunicacion.campanas.view', 'Ver campanas de comunicacion', NOW(), NOW()),
('comunicacion', 'create', 'campanas', 'comunicacion.campanas.create', 'Crear campanas de comunicacion', NOW(), NOW()),
('comunicacion', 'send', 'sms', 'comunicacion.sms.send', 'Enviar SMS', NOW(), NOW()),
('comunicacion', 'send', 'email', 'comunicacion.email.send', 'Enviar correos', NOW(), NOW()),
('comunicacion', 'send', 'whatsapp', 'comunicacion.whatsapp.send', 'Enviar WhatsApp', NOW(), NOW()),
-- Eventos
('eventos', 'view', 'eventos', 'eventos.eventos.view', 'Ver eventos', NOW(), NOW()),
('eventos', 'create', 'eventos', 'eventos.eventos.create', 'Crear eventos', NOW(), NOW()),
('eventos', 'edit', 'eventos', 'eventos.eventos.edit', 'Editar eventos', NOW(), NOW()),
-- Donaciones
('donaciones', 'view', 'donaciones', 'donaciones.donaciones.view', 'Ver donaciones', NOW(), NOW()),
('donaciones', 'create', 'donaciones', 'donaciones.donaciones.create', 'Registrar donaciones', NOW(), NOW()),
('donaciones', 'export', 'reportes_cne', 'donaciones.reportes_cne.export', 'Exportar reportes CNE', NOW(), NOW()),
-- Dia D
('diad', 'view', 'actas', 'diad.actas.view', 'Ver actas', NOW(), NOW()),
('diad', 'create', 'actas', 'diad.actas.create', 'Crear o reportar actas', NOW(), NOW()),
('diad', 'validate', 'actas', 'diad.actas.validate', 'Validar actas', NOW(), NOW()),
('diad', 'view', 'tablero', 'diad.tablero.view', 'Ver el tablero del dia D', NOW(), NOW()),
('diad', 'view', 'incidencias', 'diad.incidencias.view', 'Ver las incidencias reportadas por los testigos', NOW(), NOW()),
('diad', 'manage', 'incidencias', 'diad.incidencias.manage', 'Atender, asignar y resolver incidencias', NOW(), NOW()),
('diad', 'view', 'reclamaciones', 'diad.reclamaciones.view', 'Ver y exportar las reclamaciones ante jurados', NOW(), NOW()),
('diad', 'manage', 'reclamaciones', 'diad.reclamaciones.manage', 'Gestionar reclamaciones: abogado, nota juridica y cierre', NOW(), NOW()),
-- Electoral
('electoral', 'importar', 'divipol', 'electoral.importar', 'Importar la division politica electoral (DIVIPOL)', NOW(), NOW()),
('electoral', 'configurar', 'elecciones', 'electoral.configurar', 'Configurar elecciones, cargos y candidatos', NOW(), NOW()),
-- Testigos
('testigos', 'view', 'testigos', 'testigos.view', 'Ver testigos, cobertura, llegadas y credenciales', NOW(), NOW()),
('testigos', 'manage', 'testigos', 'testigos.manage', 'Registrar, importar, editar y asignar testigos', NOW(), NOW()),
-- Auditoria
('auditoria', 'view', 'auditoria', 'auditoria.view', 'Consultar la auditoria de acciones sensibles', NOW(), NOW()),
-- Logistica y movilizacion del dia D
('logistica', 'view', 'logistica', 'logistica.view', 'Ver vehiculos, conductores, puntos de encuentro y rutas de transporte', NOW(), NOW()),
('logistica', 'manage', 'logistica', 'logistica.manage', 'Gestionar vehiculos, conductores, puntos de encuentro, rutas y viajes', NOW(), NOW()),
('movilizacion', 'view', 'movilizacion', 'movilizacion.view', 'Ver el tablero de movilizacion del dia D', NOW(), NOW()),
('movilizacion', 'marcar', 'movilizacion', 'movilizacion.marcar', 'Marcar quien ya voto y quien necesita transporte', NOW(), NOW()),
('logistica', 'aprobar', 'logistica', 'logistica.aprobar', 'Aprobar o rechazar cargas de combustible, reembolsos y costos de refrigerios', NOW(), NOW()),
-- Administracion y finanzas (entrega 4)
('usuarios', 'manage', 'usuarios', 'usuarios.manage', 'Crear y editar usuarios, asignar campanas, restablecer claves y cerrar sesiones; ver roles y permisos', NOW(), NOW()),
('finanzas', 'topes', 'finanzas', 'finanzas.topes', 'Definir los topes de gasto y los limites de donacion de la campana', NOW(), NOW()),
('finanzas', 'reporte_cne', 'finanzas', 'finanzas.reporte_cne', 'Generar el libro de ingresos y gastos y marcar registros como reportados', NOW(), NOW()),
-- Voluntarios, equipos y puerta a puerta (entrega 3)
('voluntarios', 'view', 'voluntarios', 'voluntarios.view', 'Ver voluntarios y sus fichas', NOW(), NOW()),
('voluntarios', 'manage', 'voluntarios', 'voluntarios.manage', 'Crear, editar, importar y exportar voluntarios; convertir votantes en voluntarios y conductores', NOW(), NOW()),
('equipos', 'view', 'equipos', 'equipos.view', 'Ver equipos de trabajo, sus miembros y su cobertura', NOW(), NOW()),
('equipos', 'manage', 'equipos', 'equipos.manage', 'Crear y editar equipos y administrar sus miembros', NOW(), NOW()),
('brigadas', 'view', 'brigadas', 'brigadas.view', 'Ver territorios de puerta a puerta y el tablero de avance', NOW(), NOW()),
('brigadas', 'manage', 'brigadas', 'brigadas.manage', 'Crear y asignar territorios de puerta a puerta y registrar visitas en cualquiera', NOW(), NOW()),
('brigadas', 'registrar', 'brigadas', 'brigadas.registrar', 'Registrar visitas en los territorios de los equipos propios (pantalla Mi brigada)', NOW(), NOW()),
-- Call center y bajas de comunicacion (entrega 5)
('callcenter', 'operar', 'callcenter', 'callcenter.operar', 'Operar la cola de llamadas: pedir la siguiente llamada y registrar su resultado', NOW(), NOW()),
('callcenter', 'manage', 'callcenter', 'callcenter.manage', 'Crear campanas de llamadas y guiones, y ver la supervision del call center', NOW(), NOW()),
-- Ajustes
('ajustes', 'ia', 'ia', 'ajustes.ia', 'Configurar el proveedor de IA, su clave y el modelo de lectura del E-14', NOW(), NOW());
