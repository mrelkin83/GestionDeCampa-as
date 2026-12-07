# Archivo histórico

Los documentos de esta carpeta describen el **stack anterior** del proyecto (Laravel, NestJS, React, Ionic, Docker, despliegue en Contabo, PostgreSQL y Redis) y sus planes, resúmenes de sesión y auditorías. **No describen el sistema actual**: se conservan solo como referencia histórica y pueden contener instrucciones que ya no funcionan.

El sistema vigente es una aplicación PHP 8.2+ con MVC propio, MySQL 8, Tailwind y JavaScript vanilla, con una instalación por campaña en su propio VPS. Para él, consulte:

- [`../DISENO-MAESTRO.md`](../DISENO-MAESTRO.md): diseño maestro vigente.
- [`../DESPLIEGUE-VPS.md`](../DESPLIEGUE-VPS.md): instalación y operación en un VPS.
- [`../MIGRACION-PHP-PLAN.md`](../MIGRACION-PHP-PLAN.md): plan y estado de la migración a PHP.
- [`../PLAN-TESTIGOS-PRECONTEO-IA.md`](../PLAN-TESTIGOS-PRECONTEO-IA.md): plan de testigos, preconteo e IA para E-14.

Índice del README original del stack anterior: [`README-STACK-ANTERIOR.md`](README-STACK-ANTERIOR.md).

`monitoring/` (Prometheus, Grafana, Loki y Alertmanager sobre Docker) pertenece también al stack anterior.
