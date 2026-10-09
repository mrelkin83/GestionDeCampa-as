# Migración a PHP (POO) + MySQL sin frameworks

**Iniciada:** 9 de octubre de 2026
**Origen del encargo:** nota en la raíz del repositorio (`Nuevo Documento de texto.txt`)

> Migrar todo el proyecto a PHP (POO), MySQL, HTML + CSS3 TailwindCSS,
> JavaScript Vanilla, MVC modular limpio (sin frameworks), con `index.php`
> en la raíz, conservando el diseño, toda la lógica y cada funcionalidad.

---

## 1. Alcance real medido

| Capa original | Qué se reescribe |
|---|---|
| `backend-core` (Laravel 11 + **PostgreSQL**) | 35 modelos, 17 controladores, 6 servicios, 21 migraciones, auth Sanctum, roles/permisos, 147 tests |
| `frontend-web` (React 18 + Vite + TS) | 31 páginas, 21 componentes, contexts/hooks/lib |
| `pwa-testigos` (Vite PWA + TS) | 8 pantallas + capa offline (IndexedDB, SyncService) |
| `backend-diad` (NestJS) | WebSocket de preconteo, módulo `actas` |
| `app-movil-testigos` (Expo/React Native) | app Android nativa |

**Total: ~49.000 líneas en 333 archivos. ~110 endpoints. 47 tablas.**

### Hallazgo no previsto en la nota

La nota dice que el proyecto "está desarrollado en typescript". Es cierto para
4 de las 5 aplicaciones, pero **`backend-core` ya era PHP (Laravel) sobre
PostgreSQL**. Por tanto la migración incluye además un **cambio de motor de
base de datos, PostgreSQL → MySQL**, que la nota no menciona y que obliga a
traducir PostGIS y los constraints `CHECK`.

---

## 2. Decisiones de arquitectura

Las tres primeras fueron delegadas explícitamente por el usuario ("decide tú
lo más conveniente para el proyecto").

| # | Decisión | Por qué |
|---|---|---|
| 1 | **Composer sí, frameworks no.** Autoloader PSR-4 propio para el código del proyecto; Composer solo para `dompdf` y `phpoffice/phpspreadsheet`. | Reportes ya genera PDF/Excel reales y la nota manda conservar cada funcionalidad. Escribir un generador de PDF a mano la degradaría. El autoloader propio permite que la aplicación arranque sin `vendor/`. |
| 2 | **Preconteo en vivo por SSE + polling**, no WebSocket. | PHP sin frameworks no tiene servidor WebSocket; SSE no exige demonio persistente y funciona en hosting compartido. Elimina `backend-diad` y con él el pendiente de `bull`/`multer`. |
| 3 | **App móvil Android → PWA instalable**, fusionada en `pwa-testigos`. | Deja un solo stack y cierra dos pendientes de despliegue (credenciales EAS y Google Maps nativo). |
| 4 | **Tailwind compilado con el CLI *standalone***, conservando `tailwind.config.cjs`. | Conserva el diseño original exactamente; un binario de compilación de CSS no es un framework de aplicación. |
| 5 | **bcrypt se mantiene** como algoritmo de contraseñas. | `password_verify()` valida los hashes `$2y$` que Laravel ya generó: ningún usuario tiene que restablecer su contraseña. |
| 6 | **Formato de token compatible con Sanctum** (`{id}|{secreto}`, se guarda solo el SHA-256). | Los tokens ya emitidos siguen siendo válidos tras la migración. |

---

## 3. Estructura del proyecto

```
index.php              <- front controller en la raíz (lo pide la nota)
.htaccess              <- reescritura + cabeceras de seguridad
composer.json
config/                <- app, database, auth, services, cors
app/
  Core/                <- el "framework" propio
    Autoloader, Env, Config, App, Router, Route, PendingGroup,
    Request, Response, Middleware, Controller,
    Database, QueryBuilder, Expression, Model, Relations/*,
    Auth, Hash, Validator, View, Dates, Logger, ExceptionHandler
  Middleware/          <- auth, active, role, permission, campana, throttle, cors
  Models/
  Controllers/{Api,Web}/
  Services/
  Support/helpers.php
routes/{api,web}.php
views/{layouts,components,pages}/
assets/{css,js}/
database/{schema.sql,seeds/}
storage/{logs,reportes,uploads,cache}/
tests/
```

---

## 4. Avance

### Fase 1 — Núcleo. **Completada y verificada**

Las clases de `app/Core` más 7 middleware. El mini-ORM reproduce la superficie
de Eloquent (`where`, `with`, `paginate`, relaciones, soft deletes, casts,
accesores) para que la lógica migrada se lea igual que antes.

Verificado: 45 archivos sin errores de sintaxis; el kernel despacha
peticiones reales devolviendo 200/404/405 con el sobre JSON correcto y la zona
horaria `America/Bogota`.

### Fase 2 — Base de datos MySQL. **Completada y verificada**

`database/schema.sql` traduce las 21 migraciones (con las 7 de corrección ya
aplicadas sobre la definición final de cada tabla).

Verificado contra MySQL 8.4: **49 tablas, 88 claves ajenas, 242 índices,
32 columnas JSON, 5 columnas espaciales con SRID 4326**, sin un solo error.

Diferencias por motor, deliberadas y documentadas en el propio archivo:

- **PostGIS → soporte espacial nativo.** Las columnas geométricas se conservan
  (`MULTIPOLYGON`/`POINT`, SRID 4326) pero **sin índice espacial**: MySQL exige
  que una columna indexada espacialmente sea `NOT NULL` y estas son opcionales.
  Se añadió un índice `(latitud, longitud)` en `puestos_votacion`, que es lo que
  realmente usa la búsqueda de puestos cercanos.
- **`CHECK` de estado → `ENUM` nativo.** El `ENUM` de `precount_records.estado`
  ya incluye `REPORTADA`.

### Fase 3 — Autenticación y autorización. **Completada y verificada**

Modelos `Role`, `User`, `Campana`, `CargoElectoral`; `AuthController`,
`RoleController`; semilla de roles y permisos; rutas `/api/auth/*`, `/api/roles`.

**41 de 41 pruebas de extremo a extremo correctas**, cubriendo los tres niveles
de autorización del sistema: rol global, permisos granulares con comodín, y
acceso por campaña a través de la pivote `campana_user`. Incluye las
regresiones de seguridad: token falso → 401, token revocado → 401, usuario
desactivado → 403 aun con token válido, testigo → 403 en ruta de super_admin,
y el sexto intento de login → 429.

### Fase 4-5 (en curso) — Estructura electoral. **Completada y verificada**

Modelos `Departamento`, `Municipio`, `ZonaElectoral`, `PuestoVotacion`, `Mesa`;
controladores y las 12 rutas de `/api/electoral/*`. **47 de 47 pruebas correctas.**

Tres traducciones de motor resueltas aquí:

- **Columnas geométricas.** El modelo base declara sus columnas geométricas: al
  leer se convierten a texto con `ST_AsText` y al escribir se interpretan con
  `ST_GeomFromText`, así que el código sigue trabajando con cadenas
  `POINT(lng lat)` como con PostGIS. Se conserva la derivación automática de la
  geometría del puesto desde su latitud/longitud.
- **Búsqueda por proximidad sin PostGIS.** `ST_DWithin`/`ST_Distance` pasan a la
  fórmula del semiverseno sobre latitud/longitud, con prefiltro por recuadro que
  sí usa el índice. Verificado: a 5 km encuentra 2 puestos, descarta el de 30 km
  y el sin coordenadas; distancias de 0 m y ~2000 m.
- **`ILIKE` → `LIKE`**, equivalente bajo la coteja `utf8mb4_unicode_ci`.

También corrigió un defecto propio del validador: por HTTP todo llega como
cadena, así que `min`/`max` medían longitud de texto en vez de valor numérico
(`"200"` pasaba un `max:90`). Ahora el modo se decide por las reglas del campo,
como en Laravel. Afectaba a toda validación numérica de la API.

### Fases pendientes

| Fase | Contenido | Estado |
|---|---|---|
| 4 | 26 modelos restantes (de 35; hechos 9) | Pendiente |
| 5 | 12 controladores de API restantes (~95 endpoints) | Pendiente |
| 6 | 6 servicios (Analytics, Reportes, Agregados, SES, Twilio, WhatsApp) | Pendiente |
| 7 | Vistas: 31 páginas + 21 componentes en plantillas PHP + Tailwind + JS vanilla | Pendiente |
| 8 | PWA de testigos (incluida la absorción de la app Android) | Pendiente |
| 9 | Preconteo en vivo por SSE + proceso trabajador de la cola | Pendiente |
| 10 | Suite de tests (equivalente a los 147 + 18 + 57 actuales) | Pendiente |
| 11 | Retiro de las 5 aplicaciones antiguas | Pendiente |

---

## 5. Comportamientos del original que se conservan a propósito

Son rarezas detectadas al migrar. **No se corrigen**, porque una migración no
es un rediseño; se dejan registradas para que sean decisión de producto.

1. **El rol `analista` no concede nada.** Su permiso es `*.view`, con el comodín
   al principio, y la comprobación de permisos solo reconoce el comodín al final
   (`modulo.*`). Era así antes de la migración.
2. **`mesa_cargo_status.mesa_id` y `precount_records.polling_table_id` no tienen
   clave ajena.** Cualquier entero se acepta. El esquema original tampoco las
   declaraba.
3. **Resolución implícita de campaña.** Cuando la petición no trae `campana_id`
   se usa la primera campaña del usuario, porque el frontend nunca tuvo un
   selector de campaña.

---

## 6. Pendientes de despliegue, reevaluados

| Pendiente original | Estado tras la migración |
|---|---|
| §2.1 Credenciales EAS / Play Store | **Se cierra por decisión 3**: la app Android pasa a PWA instalable, no hay build nativo que firmar. |
| §2.2 `bull`/`multer` vulnerables | **Se cierra por decisión 2**: `backend-diad` desaparece; la cola pasa a la tabla `jobs` con un trabajador PHP propio. |
| §2.3 `composer audit` sin correr | **Resuelto.** Ejecutado el 9/10/2026 con el Composer de Laragon: **53 avisos en 16 paquetes** (2 CRITICAL, varios HIGH). 14 de los 16 son dependencias de Laravel/Symfony que la migración elimina. De las 2 librerías que sí se conservan se fijaron versiones ya corregidas: `dompdf ^3.1.6` y `phpoffice/phpspreadsheet ^5.9` (la `^2.3` propuesta inicialmente estaba dentro del rango vulnerable HIGH). |
| §2.4 Google Maps nativo en Android | **Se cierra por decisión 3**: el mapa pasa a la PWA y usa la API web de Google Maps. |

---

## 7. Cómo levantar lo que ya existe

```bash
# 1. Base de datos
mysql -u root -e "CREATE DATABASE gestion_campanas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root gestion_campanas < database/schema.sql
mysql -u root gestion_campanas < database/seeds/01_roles_permissions.sql

# 2. Configuración
cp .env.example .env     # y ajustar credenciales de MySQL

# 3. Servidor de desarrollo
php -S localhost:8000

# 4. Comprobación
curl http://localhost:8000/api/health
```

`vendor/` todavía no es necesario: el autoloader propio cubre todo el código
actual. Hará falta `composer install` al llegar a la fase 6 (reportes PDF/Excel).
