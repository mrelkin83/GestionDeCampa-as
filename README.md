# Plataforma de gestión de campañas y control electoral

Aplicación web para campañas electorales colombianas: CRM de votantes, finanzas, comunicaciones, eventos, estructura electoral y, el día de la votación, recepción de actas E-14 por testigos (PWA) y preconteo en vivo con lectura asistida por IA.

Se despliega **una instalación por campaña** en su propio VPS; no es un SaaS multicliente.

## Stack

- PHP 8.2+ con MVC propio, sin frameworks (`app/`, `routes/`, `views/`, `config/`)
- MySQL 8 (`database/schema.sql`, semillas y migraciones incrementales)
- Tailwind CSS compilado (`assets/css/app.css`) y JavaScript vanilla
- PWA de testigos en `/testigos/`
- Cola de trabajos con trabajador propio (`scripts/worker.php`)
- Producción recomendada: Ubuntu 24.04, nginx, PHP-FPM 8.3, MySQL 8

## Levantar en local

```bash
bash scripts/setup.sh --dev     # crea .env, la base de datos y carga esquema y semillas
php scripts/crear-admin.php     # crea el usuario super_admin
php -S localhost:8000           # servidor de desarrollo
php scripts/worker.php          # (otra terminal) trabajador de la cola
```

Pruebas: `php tests/run.php` (usan la base de datos configurada; apunte `DB_CONNECTION=testing` a una base de pruebas, ver `config/database.php`).

CSS: `npm install && npm run css` (solo si se editan las vistas).

Migraciones: `php scripts/migrar.php` (`--estado` para ver el estado).

## Documentación

- [Diseño maestro vigente](docs/DISENO-MAESTRO.md)
- [Despliegue en un VPS](docs/DESPLIEGUE-VPS.md): instalación, operación, backups y checklist del día D
- [Plan de migración a PHP](docs/MIGRACION-PHP-PLAN.md)
- [Plan de testigos, preconteo e IA para E-14](docs/PLAN-TESTIGOS-PRECONTEO-IA.md)
- [Memoria de contexto del proyecto](MEMORIA_DE_CONTEXTO_DEL_PROYECTO.md)
- Documentación del stack anterior (histórica): [docs/archivo](docs/archivo/README.md)

## Estructura

| Carpeta | Contenido |
|---|---|
| `app/` | Núcleo, controladores, modelos, servicios, middleware |
| `routes/` | Rutas web y API |
| `views/` | Plantillas PHP |
| `assets/` | CSS, JavaScript e iconos |
| `database/` | Esquema, semillas y migraciones |
| `scripts/` | Utilidades de consola: migrar, worker, backup, actualizar, crear-admin, mantenimiento |
| `deploy/` | Configuración de nginx, Apache, PHP-FPM, systemd, cron y logrotate |
| `tests/` | Pruebas de integración |
