# Despliegue en un VPS (una instalación por campaña)

Guía paso a paso para poner en marcha una campaña nueva en su propio VPS Linux. Stack recomendado: **Ubuntu 24.04 LTS, nginx, PHP-FPM 8.3 y MySQL 8**. Apache está soportado (ver 7.b).

Todos los archivos de configuración citados están en `deploy/` y se copian al sistema; cada uno trae su propia cabecera con las instrucciones exactas.

Convenciones de esta guía: dominio `campana.ejemplo.com`, aplicación en `/var/www/plataforma`, usuario de despliegue `deploy`.

## 1. Dimensionar el VPS

| Uso | RAM | CPU | Disco |
|---|---|---|---|
| Campaña pequeña / pruebas | 2 GB | 2 vCPU | 40 GB |
| Campaña con Día D (recomendado) | **4 GB** | 2-4 vCPU | 80 GB SSD |
| Campaña grande o muchos tableros abiertos | **8 GB** | 4 vCPU | 160 GB SSD |

El disco crece por las fotos de actas (varias por mesa). Planifique el espacio con la cantidad de mesas esperada. La capacidad de PHP-FPM, que es el límite real del Día D, se explica en la sección 14.

### Dimensionamiento con datos medidos (campaña departamental frente a nacional)

Medido en la Fase J con una base sintética de escala nacional (120.000 mesas, 13.000 puestos, 240.000 actas, 1,1 GB) y carga HTTP concurrente; el detalle, las condiciones y lo que **no** se midió están en `docs/PRUEBAS-CARGA-Y-RECUPERACION.md`. Equipo de medición: un PC de escritorio de 8 hilos con Apache (mod_php), MySQL 8.4 y el generador de carga **en la misma máquina**, así que son cifras de una sola caja, no de un VPS.

| Medida (envío de acta, sin foto, opcache activo) | Valor medido |
|---|---|
| Una petición sola (sin cola) | p50 50 ms; 34 sentencias SQL (~36 ms de SQL) |
| Rendimiento con 10 a 60 envíos simultáneos | 73 a 90 actas/s (se satura: más concurrencia solo alarga la espera) |
| p95 con 8 / 10 / 20 / 25 simultáneos | 102 / 219 / 654 / 417 ms |
| p95 con 50 / 100 simultáneos (5.000 envíos) | 1.634 / 3.428 ms, **0 errores, 0 interbloqueos** |
| Con foto de 120 KB (20 simultáneos, 1.500 envíos) | 37 actas/s, p50 345 ms, p95 861 ms |
| Memoria de un proceso PHP que guarda una foto | 17 MB (1200x1600), 53 MB (12 Mpx) |
| Conexiones MySQL usadas a 100 simultáneos | 139 (una por petición en vuelo) |
| Fotos en disco | ~104 KB por acta (original + miniatura) |
| Base de datos | 1,1 GB con 240.000 actas (~4,6 KB por acta con índices) |

Demanda estimada (supuesto, **no medido**: 60 % de las actas llegan en los 90 minutos posteriores al cierre y el pico es 3 veces el promedio):

| Campaña | Mesas | Actas (2 cargos) | Pico estimado | Caja recomendada |
|---|---|---|---|---|
| Departamental pequeña (tipo Arauca) | ~700 | ~1.400 | < 1 acta/s | VPS de 4 GB / 2 vCPU: sobra |
| Departamental grande (la mayor de la prueba) | ~16.700 | ~33.000 | ~11 actas/s | 4 GB / 4 vCPU; el 8 GB da margen para tableros |
| Nacional | 120.000 | 240.000 | ~80 actas/s (sin foto) | **8 vCPU y 16 GB como mínimo**, MySQL en otra máquina o 16 vCPU; con foto la caja medida da 37/s, así que **no alcanza en una sola máquina** |

Reglas derivadas (úselas en lugar de las del cuadro anterior si la campaña es grande):

- **`pm.max_children` del pool principal** = actas por segundo del pico x segundos por petición + tableros. Un envío tarda ~0,1 s sin foto y ~0,3 s con foto: 80 actas/s con foto exigen ~24 procesos solo para envíos. Con 20 a 30 de margen para tableros y listados, **80 en un VPS de 8 GB** (50 MB por proceso) cubre una campaña nacional siempre que MySQL no se canse; en una departamental, 40 sobran.
- **`max_connections` de MySQL** >= `pm.max_children` del pool principal + 30 (pool SSE) + trabajadores de cola (1 cada uno) + 10 (cron, backup, administración). Departamental: el valor por defecto (151) alcanza. Nacional: **200**. Cada conexión del stream SSE ocupa un proceso PHP-FPM y una conexión MySQL mientras dura (cupo de 25 por instancia, sección 14).
- **`innodb_buffer_pool_size`** >= tamaño de la base: ~1,2 GB con 270.000 actas. Departamental: 1 GB. Nacional: 2 a 4 GB (con 128 MB, el valor por defecto de MySQL, las consultas del tablero se leen del disco).
- **Disco**: ~104 KB por acta de fotos. Nacional con foto en todas las actas: ~25 GB, **más cada copia de seguridad** (cada backup comprime todas las fotos): con `RETENCION_DIAS=14` son más de 300 GB. Baje la retención o use `RSYNC_DESTINO` con copia incremental (sección 10).
- **Opcache** con `validate_timestamps=1` (el de desarrollo) frente a `0` (producción): la prueba sin opcache dio 29 actas/s y la misma con opcache 56 a 90. Mantenga el `opcache.ini` de `deploy/php-fpm` (y recargue PHP-FPM tras cada actualización).
- **Tablero**: a escala nacional el panel de testigos (cobertura y llegadas) cuesta ~2,5 s al recalcularse y se comparte 30 s entre todos los usuarios (`CacheCorta`); la petición que lo renueva paga esos 2,5 s. Con departamento filtrado cuesta ~250 ms.

## 2. DNS

Cree un registro `A` (y `AAAA` si hay IPv6) de `campana.ejemplo.com` hacia la IP del VPS. Espere a que resuelva (`dig +short campana.ejemplo.com`) antes de pedir el certificado.

## 3. Preparar el servidor

```bash
# Como root, en el VPS recién creado
apt update && apt -y upgrade
timedatectl set-timezone America/Bogota

# Usuario de despliegue con sudo, y acceso solo por llave SSH
adduser --disabled-password --gecos "" deploy
usermod -aG sudo,www-data deploy
mkdir -p /home/deploy/.ssh && cp ~/.ssh/authorized_keys /home/deploy/.ssh/ && chown -R deploy:deploy /home/deploy/.ssh
# Cuando entre como deploy sin problema: PermitRootLogin no y PasswordAuthentication no en /etc/ssh/sshd_config

# Cortafuegos
ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443/tcp && ufw --force enable

# Paquetes
apt -y install nginx mysql-server git unzip curl certbot logrotate rsync \
    php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-curl php8.3-gd \
    php8.3-xml php8.3-zip php8.3-intl composer
mysql_secure_installation
```

`php8.3-gd` y `exif` (incluida en `php8.3-common`) se usan para procesar las fotos de actas. Verifique: `php -m | grep -Ei 'pdo_mysql|mbstring|curl|gd|exif'`.

Opcional pero recomendable: `apt -y install fail2ban unattended-upgrades`.

## 4. Clonar el código

El despliegue se hace **siempre por `git clone`**. Los directorios del stack anterior (`backend-core/`, `backend-diad/`, `frontend-web/`, `app-movil-testigos/`, `pwa-testigos/`) no están en git y por tanto nunca llegan al VPS.

```bash
mkdir -p /var/www && chown deploy:www-data /var/www
sudo -u deploy git clone --branch main https://github.com/ORGANIZACION/REPO.git /var/www/plataforma
# Repositorio privado: use una deploy key de solo lectura.
```

## 5. Instalar con `setup.sh`

```bash
cd /var/www/plataforma
# Como root: crea la base, el usuario MySQL con permisos mínimos, .env, storage, migraciones y el super_admin.
sudo bash scripts/setup.sh \
    --url=https://campana.ejemplo.com \
    --db-name=plataforma --db-user=plataforma \
    --db-root-defaults=/etc/mysql/debian.cnf
```

- **Opciones de seguridad y cron**: `--trusted-proxies=LISTA` (IPs o CIDR separados por coma; por defecto `127.0.0.1,::1`, porque nginx/Apache corre en el mismo VPS), `--ses-sns-topic-arn=ARN` (opcional; formato `arn:aws:sns:REGION:CUENTA(12 dígitos):TEMA`) y `--sin-cron` (no instala el cron). Se validan antes de escribir nada. Si el `.env` ya existe, `TRUSTED_PROXIES` solo se fija cuando está vacía o ausente (y `SES_SNS_TOPIC_ARN` solo si se pasó por argumento y está vacío); el resto del `.env` no se toca. **No dejar `TRUSTED_PROXIES` vacía**: con nginx en el mismo VPS toda IP llega como `127.0.0.1` y el límite `LOGIN_MAX_POR_IP` afecta a todos los usuarios juntos.
- **Verificación del `.env`**: al final `setup.sh` ejecuta `php scripts/verificar-env-produccion.php` y muestra su resultado (los avisos no detienen la instalación; los `[ERROR]` se señalan con claridad al final). Puede ejecutarlo cuando quiera, también sobre otro archivo con `--env=RUTA`. **Nunca imprime valores**, solo el nombre de la variable, `OK`/`AVISO`/`ERROR` y el motivo; sale con código 1 si hay algún error. Comprueba: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` válida para el cifrado, `APP_URL` con https, `DB_PASSWORD` no vacía, `DB_MIGRATE_USERNAME`/`DB_MIGRATE_PASSWORD` presentes y distintos de los de la app, `TRUSTED_PROXIES` bien formada, `SES_SNS_TOPIC_ARN` (aviso si está vacío con SES/AWS configurado; error si está mal formado), `ACTAS_PATH` (aviso si está vacía o dentro de `public/`) y `CORS_ALLOWED_ORIGINS` sin `*`.
- **Cron**: como root, `setup.sh` instala `deploy/cron/plataforma` en `/etc/cron.d/plataforma` (permisos 644; sustituye la línea `APP=` por la ruta real del proyecto; si ya existía y es distinto guarda la anterior como `/etc/cron.d/plataforma.bak`, que cron ignora). La copia horaria del Día D queda **desactivada** (ver sección 10).
- Sin `--db-root-defaults` se asume que la base y el usuario ya existen y que sus datos están en `.env`. En ese caso, antes de instalar, ejecute como administrador de MySQL `SET PERSIST log_bin_trust_function_creators = 1;`: MySQL 8 trae el binlog activo y, sin ese ajuste, el usuario de la aplicación no puede crear los triggers de auditoría (`ERROR 1419`). Con `--db-root-defaults` el script lo fija solo.
- Requisitos previos del servidor: PHP 8.3 con `pdo_mysql`, `gd`, `mbstring`, `curl`, `xml`, `zip`, `intl` (y `exif`, recomendada), cliente y servidor MySQL 8 y `composer`. Instalación probada de punta a punta en un Ubuntu 24.04 limpio (instalación, reinstalación idempotente, login por API con token y backup).
- Si no se da `DB_PASSWORD`, se genera una aleatoria que queda solo en `.env` (permisos 640, grupo `www-data`).
- No sobrescribe un `.env` existente salvo `--forzar` (guarda copia `.env.bak.*`). Si el `.env` existente tiene `APP_ENV` distinto de `production` o `APP_DEBUG=true`, el script **se detiene** con un error; corrija el `.env` o ejecute con `FORZAR_ENV=1` si de verdad lo desea.
- **`APP_KEY`**: si falta o está vacía, `setup.sh` la genera (`base64:` + 32 bytes aleatorios) y la guarda en `.env`. Cifra las claves de API guardadas en Ajustes > IA. **Nunca la cambie después de instalar** (las claves ya cifradas quedarían ilegibles) y **respáldela**: `scripts/backup.sh` incluye una copia del `.env` (`env.respaldo`, permisos 600). Una `APP_KEY` existente jamás se sobrescribe.
- Las semillas (`database/seeds/`, en orden alfabético) traen los roles y permisos (01), los 33 departamentos (02) y los **1.122 municipios DANE** (03, fuente: DIVIPOLA del DANE; ver `database/seeds/data/README.md`). El importador DIVIPOL resuelve los municipios de la Registraduría por nombre contra ellos, así que no hay que cargarlos aparte. En una base que ya tiene tablas no se cargan solas: aplique `02_departamentos_dane.sql` y `03_municipios_dane.sql` con `mysql` (son idempotentes).
- Carga `schema.sql` y las semillas si la base está vacía; si una carga anterior quedó a medias, un reintento la completa (repite `schema.sql`, que es idempotente, hasta que existe `schema_migrations`, y siembra roles/permisos, departamentos y municipios cuando esas tablas están vacías). Luego `scripts/migrar.php`. Las migraciones son idempotentes: repasar las que ya vienen dentro de `schema.sql` no tiene efecto y solo las deja registradas.
- Para automatizar: `ADMIN_NOMBRE`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` (mínimo 12 caracteres), `ADMIN_DOCUMENTO` (opcional). Más tarde: `php scripts/crear-admin.php` (idempotente por correo; también sirve para restablecer la contraseña del administrador).

**Configurar la IA de lectura del E-14 por consola (tras `setup.sh`).** `scripts/configurar-ia.php` hace lo mismo que Ajustes > IA, es idempotente por nombre de proveedor y no llama a la API de IA. La clave **nunca** va por argumento: se lee de la variable `IA_API_KEY` (o se pide en la terminal; sin terminal, solo con `--stdin`). Requiere `APP_KEY` en el `.env`.

```bash
IA_API_KEY='<SU-CLAVE-DE-API>' php scripts/configurar-ia.php \
    --nombre=MiProveedor --base-url=https://api.proveedor.example.com \
    --modelo=claude-sonnet-5-5 --respaldo-modelo=claude-opus-5-5 --activar
# precios opcionales (USD por millón de tokens): --precio-entrada= --precio-salida= --precio-respaldo-entrada= --precio-respaldo-salida=
php scripts/configurar-ia.php --listar      # id, nombre, modelo, activo, prioridad y solo los últimos 4 de la clave
```

`--respaldo-modelo` crea o actualiza un segundo proveedor `<nombre> (respaldo <MODELO>)` con la misma URL y clave y lo fija como respaldo con prioridad 1 (formato `anthropic`; los demás respaldos que hubiera pasan detrás). Si el proveedor ya existe y no se da clave, se conserva la guardada. El modelo por defecto es `claude-sonnet-5-5`. Luego pruebe la conexión desde Ajustes > IA y deje la lectura habilitada solo tras el banco de pruebas.

Edite `/var/www/plataforma/.env` y complete lo propio de la campaña: proveedores (Twilio, SES, WhatsApp), `GOOGLE_MAPS_API_KEY`, y para la IA de E-14 `ANTHROPIC_API_KEY` (deje `ANTHROPIC_E14_HABILITADA=false` hasta pasar el banco de pruebas; ver `scripts/evaluar-e14.php`).

**Fotos de actas fuera del directorio web (recomendado en producción):**

```bash
mkdir -p /var/lib/plataforma/actas && chown -R www-data:www-data /var/lib/plataforma
# en .env:  ACTAS_PATH=/var/lib/plataforma/actas
# y en el servicio de workers: añadir /var/lib/plataforma a ReadWritePaths
```

## 6. PHP-FPM

```bash
cp deploy/php-fpm/plataforma.conf /etc/php/8.3/fpm/pool.d/plataforma.conf
cp deploy/php-fpm/plataforma-sse.conf /etc/php/8.3/fpm/pool.d/plataforma-sse.conf   # pool aparte del stream SSE
cp deploy/php-fpm/opcache.ini     /etc/php/8.3/fpm/conf.d/90-plataforma-opcache.ini
rm -f /etc/php/8.3/fpm/pool.d/www.conf
php-fpm8.3 -t && systemctl reload php8.3-fpm
```

Revise `pm.max_children` según la RAM (sección 14). El pool escucha en `/run/php/plataforma.sock`.

## 7. Servidor web

### a) nginx (recomendado)

```bash
cp deploy/nginx/plataforma.conf /etc/nginx/sites-available/plataforma
cp deploy/nginx/plataforma-seguridad.conf /etc/nginx/snippets/plataforma-seguridad.conf
sed -i 's/campana.example.com/campana.ejemplo.com/g' /etc/nginx/sites-available/plataforma
ln -s /etc/nginx/sites-available/plataforma /etc/nginx/sites-enabled/plataforma
rm -f /etc/nginx/sites-enabled/default
```

**Certificado (primera vez).** El bloque 443 necesita el certificado para arrancar:

1. Comente el `server { listen 443 ... }` y deje solo el de 80. `nginx -t && systemctl reload nginx`.
2. `mkdir -p /var/www/certbot && certbot certonly --webroot -w /var/www/certbot -d campana.ejemplo.com`
3. Descomente el bloque 443. `nginx -t && systemctl reload nginx`.
4. La renovación es automática (`systemctl list-timers | grep certbot`). Pruébela con `certbot renew --dry-run` y agregue un hook de recarga: `echo 'systemctl reload nginx' > /etc/letsencrypt/renewal-hooks/deploy/nginx.sh && chmod +x /etc/letsencrypt/renewal-hooks/deploy/nginx.sh`.

La configuración solo sirve archivos estáticos desde `/assets/`, ejecuta únicamente `/index.php`, responde 404 a `/.git`, `/scripts`, `/docs`, `/app`, `/config`, `/storage`, `.env`, `*.sql`, `*.md`, etc., y trae un bloque especial sin buffer para el stream SSE (`/api/preconteo/stream`).

### b) Apache (alternativa)

```bash
a2enmod rewrite headers expires deflate proxy proxy_fcgi ssl http2 setenvif
cp deploy/apache/plataforma.conf /etc/apache2/sites-available/plataforma.conf
sed -i 's/campana.example.com/campana.ejemplo.com/g' /etc/apache2/sites-available/plataforma.conf
a2ensite plataforma && a2dissite 000-default && apachectl configtest && systemctl reload apache2
```

Las reglas de seguridad las aporta el `.htaccess` de la raíz (requiere `AllowOverride All`). Para HTTPS siga los mismos pasos de certbot de arriba.

### Content-Security-Policy

Ambas configuraciones (nginx vía `plataforma-seguridad.conf` y Apache vía `.htaccess`) envían la CSP **bloqueante** (`Content-Security-Policy`): `script-src 'self'` sin `'unsafe-inline'`, porque las vistas ya no llevan `<script>` en línea ni atributos `on*=` (la configuración del tablero del Día D viaja en atributos `data-*`, y las confirmaciones usan `data-confirmar`). `style-src` conserva `'unsafe-inline'` por los `style="width: N%"` de las barras de progreso. Al añadir una vista, no use scripts ni handlers en línea: ponga el código en `assets/js/` (la suite `AutorizacionRutasTest` falla si aparece uno). Si activa el mapa de Google, añada `https://maps.googleapis.com` y `https://maps.gstatic.com` a `script-src`, `img-src` y `connect-src`.

### Usuarios de MySQL: ejecución y migración

`scripts/setup.sh` (con `--db-root-defaults`) crea **dos** usuarios, para que un fallo de la aplicación no pueda alterar el esquema ni la auditoría:

| Usuario | Variables `.env` | Permisos | Lo usan |
|---|---|---|---|
| Ejecución | `DB_USERNAME` / `DB_PASSWORD` | `SELECT, INSERT, UPDATE, DELETE` por tabla y `EXECUTE`; sin DDL ni `TRIGGER` (no puede `DROP TRIGGER`); en `auditoria` solo `SELECT, INSERT` | la aplicación y los trabajadores |
| Migración (`<app>_migra`) | `DB_MIGRATE_USERNAME` / `DB_MIGRATE_PASSWORD` | DDL, triggers y `GRANT OPTION` sobre la base | `scripts/migrar.php`, `setup.sh`, `backup.sh`, `restaurar.sh` |

`scripts/migrar.php` se conecta con el usuario de migración si `DB_MIGRATE_USERNAME` está definido (si no, usa las credenciales normales: instalaciones locales de un solo usuario) y, al terminar, reajusta los permisos del usuario de ejecución tabla por tabla (`scripts/sincronizar-permisos-bd.php` hace solo eso). Como MySQL no permite quitar un privilegio de una tabla concedido a nivel de base, los permisos se dan por tabla y por eso se repiten tras cada migración. Si el usuario de ejecución ya existía con permisos amplios (instalación anterior), el primer `migrar.php` se los retira. Verificación: con el usuario de ejecución, `DROP TRIGGER auditoria_no_update`, `DELETE FROM auditoria` y `UPDATE auditoria ...` deben dar `ERROR 1142`.

Otras variables de seguridad: `TRUSTED_PROXIES` (`setup.sh` la fija a `127.0.0.1,::1` si falta; IPs o rangos CIDR de nginx/balanceador; se recorre `X-Forwarded-For` de derecha a izquierda y se toma la primera IP que no sea de confianza) y `SES_SNS_TOPIC_ARN` (sin él el webhook de SES rechaza todo y no autoconfirma suscripciones).

## 8. Trabajadores de cola (systemd)

Colas que usa la aplicación: `mensajes` (envío de SMS/correo/WhatsApp), `importaciones` (importadores DIVIPOL y de testigos) e `ia` (lectura de E-14) y `autenticidad` (QR, huella de la foto, EXIF y cotejo con el E-14 publicado; ver `docs/PLAN-TESTIGOS-PRECONTEO-IA.md`, Fase G5). No hay trabajos en la cola `default`: no necesita un trabajador para ella.

```bash
cp deploy/systemd/plataforma-worker@.service /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now plataforma-worker@mensajes plataforma-worker@importaciones plataforma-worker@autenticidad
systemctl enable --now plataforma-worker@ia-1 plataforma-worker@ia-2     # cola ia, 2 trabajadores
```

La instancia es el nombre de la cola; un sufijo `-N` permite varios trabajadores de la misma cola (`ia-1`, `ia-2`... todos consumen la cola `ia`). `deploy/bin/worker.sh` quita el sufijo y llama a `scripts/worker.php --cola=<cola>`.

- **`ia` es independiente a propósito**: la recepción de actas nunca depende de la IA. Si la IA se cae o se acumula, los testigos siguen enviando.
- Cuántos trabajadores `ia`: cada uno procesa un acta a la vez (30-90 s con razonamiento). Para 300 actas en una hora con picos, 4 trabajadores (`ia-1`..`ia-4`) es un punto de partida; ajuste según la profundidad de la cola y el tope de presupuesto (`ANTHROPIC_E14_PRESUPUESTO_USD_DIA`).
- Estado y logs: `systemctl status 'plataforma-worker@*'` y `journalctl -u 'plataforma-worker@*' -f`.
- Tras cada actualización de código se reinician (lo hace `actualizar.sh`).
- Si no usa systemd, el respaldo es cron con `--una-pasada` (ver `deploy/cron/plataforma`).

## 9. Cron y rotación de logs

```bash
# El cron ya lo instaló setup.sh (como root, sin --sin-cron). A mano:
cp deploy/cron/plataforma /etc/cron.d/plataforma && chmod 644 /etc/cron.d/plataforma   # y ajuste la línea APP=
cp deploy/logrotate/plataforma /etc/logrotate.d/plataforma
logrotate -d /etc/logrotate.d/plataforma     # simulación
```

El cron programa el backup diario (03:30), la pasada de anomalías y la limpieza del contador de intentos (`storage/cache/throttle/`, más de 1 día); la copia horaria de la base del Día D viene comentada (sección 10). Los registros de `storage/logs/*.log` se conservan 30 días comprimidos.

## 10. Backups y restauración

```bash
bash scripts/backup.sh                      # backup manual
```

Genera `BACKUP_DIR/AAAA-MM-DD_HHMMSS/` con `bd.sql.gz` (mysqldump `--single-transaction --routines --triggers`), `actas.tar.gz` (fotos de actas), `env.respaldo` (copia del `.env` con la `APP_KEY`, permisos 600; **no está cifrada**, así que proteja el destino remoto) y un archivo `COMPLETO` que marca que el backup terminó bien.

| Variable | Por defecto | Uso |
|---|---|---|
| `BACKUP_DIR` | `/var/backups/plataforma` | destino local |
| `RETENCION_DIAS` | `14` | días a conservar los backups completos |
| `RETENCION_HORAS` | `48` | horas a conservar los backups de `--solo-bd` (solo la subcarpeta `horario/`) |
| `ACTAS_PATH` | el de `.env` o `storage/uploads/actas` | fotos |
| `RSYNC_DESTINO` | vacío | copia remota, p. ej. `backup@otro-servidor:/backups/campana1/` |
| `RSYNC_SSH` | `ssh` | opciones, p. ej. `ssh -i /root/.ssh/backup_key` |

Defina las variables en `/etc/cron.d/plataforma` (línea `BACKUP_DIR=...`) si no usa los valores por defecto. **Un backup que está solo en el mismo VPS no es un backup**: configure `RSYNC_DESTINO` hacia otra máquina o proveedor.

**Copia horaria del Día D (`--solo-bd`).** `bash scripts/backup.sh --solo-bd` vuelca **solo la base de datos** (verificada con `gzip -t`), sin fotos ni `.env` (las fotos ya están en el diario y en `RSYNC_DESTINO`; comprimirlas cada hora llenaría el disco), en `BACKUP_DIR/horario/AAAA-MM-DD_HHMMSS/` y con retención propia (`RETENCION_HORAS`, 48 por defecto, aplicada solo a esa subcarpeta; la retención diaria no la toca). Usa su propio candado, así que no choca con el backup diario: si la copia horaria anterior sigue corriendo, la nueva se omite sin error. Para activarla o desactivarla en `/etc/cron.d/plataforma` (requiere root; idempotente):

```bash
bash scripts/respaldo-dia-d.sh estado        # código 0 si está activa, 3 si no
bash scripts/respaldo-dia-d.sh activar       # la víspera del Día D
bash scripts/respaldo-dia-d.sh desactivar    # al cerrar el escrutinio
```

**Recomendado: defina `RSYNC_DESTINO`** (línea `RSYNC_DESTINO=usuario@otro-servidor:/backups/campana1/` en `/etc/cron.d/plataforma`, encima de las tareas) para que cada copia horaria salga del VPS; sin ella el RPO de 1 hora solo protege contra errores lógicos, no contra la pérdida del servidor. Para restaurar desde una copia horaria: `bash scripts/restaurar.sh /var/backups/plataforma/horario/<carpeta> --solo-bd` (el `.env` y las fotos salen del backup diario más reciente). Prueba de escritorio: con `CRON_FILE=/ruta/de/prueba` el script opera sobre otro archivo sin pedir root.

Restaurar (reemplaza la base actual; pide escribir el nombre de la base):

```bash
bash scripts/restaurar.sh /var/backups/plataforma/2026-12-07_033000
bash scripts/restaurar.sh <directorio> --solo-bd        # sin tocar las fotos
```

Durante la restauración la aplicación queda en modo mantenimiento y los trabajadores `plataforma-worker@*` se detienen (se arrancan de nuevo al final). Si `migrar.php` falla, el script termina con error y deja la aplicación en mantenimiento. El `.env` no se restaura: en un servidor nuevo copie la `APP_KEY` de `env.respaldo` antes de usar la aplicación. **Pruebe una restauración completa en otro servidor antes del Día D.**

### Recuperación ante desastres — probado

Se ensayó con `scripts/pruebas-docker/simulacro-recuperacion.sh` (contenedores Ubuntu 24.04 limpios; repítalo cuando cambie `backup.sh`, `restaurar.sh` o el esquema). Pasos reales: instalar con `setup.sh`, cargar un escenario (2.000 mesas, ~1.230 actas sintéticas y 150 actas enviadas por HTTP con foto real), tomar la huella, `backup.sh`, **borrar la base y las fotos**, `restaurar.sh --si-estoy-seguro`, y verificar.

| Qué se verificó (tras restaurar) | Resultado |
|---|---|
| Filas y suma CRC32 del contenido de **cada** tabla (68 tablas, 40.521 filas) | idénticas a las de antes del desastre |
| Triggers de auditoría (2) | presentes; `UPDATE` y `DELETE` sobre `auditoria` rechazados por el trigger |
| Fotos | 150 de 150 con SHA-256 igual a `precount_evidence.hash_imagen` (el resto de evidencias del escenario sintético nunca tuvo archivo y se comparó contra la huella previa) |
| Login y API | `POST /api/auth/login` 200 con token, `GET /api/auth/me` 200, `GET /api/preconteo/elecciones` 200 |
| Trabajadores | un trabajo de cola atendido por `scripts/worker.php` tras restaurar |
| Servidor **nuevo** (contenedor distinto, APP_KEY copiada de `env.respaldo` antes de restaurar) | los mismos resultados |

Tiempos medidos (base de 16 MB, 15,6 MB de fotos comprimidas; el tiempo de la base crece con su tamaño):

| Medida | Resultado |
|---|---|
| `backup.sh` | 1,6 s |
| `restaurar.sh` en el mismo servidor | 11,0 s (11,5 s hasta tener los servicios) |
| Restaurar + verificar (misma máquina) | 18,1 s |
| Servidor nuevo: `setup.sh` 25 s + `restaurar.sh` 12,6 s + verificar | **67,5 s** (sin contar aprovisionar la máquina ni instalar paquetes del sistema) |
| **Base de escala nacional** (1,1 GB, 269.000 actas): volcado | 23 s, 84 MB comprimido |
| **Base de escala nacional**: carga del volcado en MySQL | **517 s (8,6 min)** en el PC de la prueba (buffer pool de 2 GB, `innodb_flush_log_at_trx_commit=1`) |

**RTO** (tiempo hasta volver a operar): ~1 minuto con una base pequeña; **~10 minutos para una base nacional** (la carga del volcado domina) más el tiempo de desempaquetar las fotos (no medido a esa escala: ~104 KB por acta) y de aprovisionar un servidor si se perdió el anterior (típicamente 5 a 15 minutos con un VPS nuevo + `setup.sh`). Planifique 30 minutos como cifra honesta para un servidor perdido.

**RPO** (datos que se pueden perder): lo fija la frecuencia del backup. Con el cron por defecto (una vez al día, 03:30) es **de hasta 24 horas**; **inaceptable el Día D**. Active la copia horaria de la base (`bash scripts/respaldo-dia-d.sh activar`, que descomenta la línea `0 * * * * ... backup.sh --solo-bd`) desde la víspera hasta el cierre del escrutinio y desactívela después (`desactivar`): RPO de hasta 1 hora. No hay *binary logs* ni réplica configurados, por lo que no hay recuperación a un punto exacto en el tiempo; si el Día D exige RPO de minutos, añada una réplica MySQL o `log_bin` (no probado). La copia horaria no incluye fotos (`--solo-bd`), así que su costo de disco es solo el de la base por 48 horas; las fotos viajan en el backup diario y en `RSYNC_DESTINO`.

Defectos encontrados por el simulacro y corregidos:

- `scripts/setup.sh`: la comprobación de extensiones (`php -m | grep -q ...` con `pipefail`) fallaba **al azar** ("Faltan extensiones de PHP: curl") porque `grep -q` cierra la tubería y `php` muere por SIGPIPE; ocurrió en el segundo servidor del ensayo. Ahora se guarda la salida en una variable. Igual en `scripts/actualizar.sh` (`systemctl ... | grep -q`).
- Ninguna falla de `backup.sh` ni de `restaurar.sh` (DEFINER de triggers, privilegios del usuario de migración, `--events`, fotos): restauran completo con el usuario de migración de dos usuarios MySQL.

Lo que **no** cubre el ensayo: restaurar con `systemd` real (los contenedores no lo tienen; el script solo detiene/arranca `plataforma-worker@*` si existe), copias remotas con `RSYNC_DESTINO`, y bases de producción de GB.

## 11. Actualizar

```bash
sudo -u deploy bash /var/www/plataforma/scripts/actualizar.sh
```

Activa el modo mantenimiento, hace `git pull --ff-only`, `composer install --no-dev`, backup previo, migraciones, reinicia los trabajadores, recarga PHP-FPM y desactiva el mantenimiento. **Si algún paso falla, deja el mantenimiento activo** y lo avisa: corrija y repita, o revierta (`git reset --hard <versión anterior>` y `scripts/restaurar.sh`) y desactive con `php scripts/mantenimiento.php off`.

### Revertir a la versión anterior

`actualizar.sh` hace un backup antes de migrar; ese backup es el punto de retorno. Procedimiento (documentado; no se ejecutó en el simulacro):

```bash
php scripts/mantenimiento.php on
cd /var/www/plataforma
git fetch --tags && git checkout <tag-o-commit-anterior>      # la versión que funcionaba
composer install --no-dev --optimize-autoloader
# Solo si la versión nueva ejecutó migraciones (mire scripts/migrar.php o la tabla schema_migrations):
bash scripts/restaurar.sh /var/backups/plataforma/<backup-previo-a-la-actualizacion>
systemctl restart 'plataforma-worker@*' && systemctl reload php8.3-fpm
php scripts/mantenimiento.php off
```

- **Sin migraciones nuevas** basta `git checkout` + recargar PHP-FPM + reiniciar trabajadores: la base no se toca.
- **Con migraciones** no se puede volver atrás solo con el código: la base ya tiene columnas, índices o tablas que el código viejo no conoce. Se restaura el backup previo, **y se pierden los datos escritos entre ese backup y la reversión** (en el Día D, por eso no se actualiza: congelar cambios, sección 14).
- Las migraciones de la Fase J (`2026_12_08_060_*`) solo añaden índices y columnas generadas: el código anterior las ignora y es seguro conservarlas.

El usuario que lo ejecute necesita ser dueño del repositorio y tener `sudo` sin contraseña para `systemctl` (o ejecutarlo como root con `git config --global --add safe.directory /var/www/plataforma`). Además debe poder escribir en `BACKUP_DIR`.

## 12. Modo mantenimiento

```bash
php scripts/mantenimiento.php on                 # activa
php scripts/mantenimiento.php on 190.1.2.3       # activa; esa IP sigue entrando
php scripts/mantenimiento.php off
php scripts/mantenimiento.php estado
```

Crea o borra `storage/mantenimiento.flag`. Mientras exista, `index.php` responde 503 con `Retry-After`: página simple en la web y JSON en `/api/`. Las IP permitidas se leen del propio archivo (una por línea). Avisa a los testigos antes: con la PWA sin conexión los envíos se reintentan solos, pero no conviene hacer mantenimiento durante la votación.

## 12.1 Módulos activables (`MODULOS_ACTIVOS`)

Cada instalación puede encender solo los módulos que usa. En `.env`:

```bash
# Ausente o vacía = TODOS los módulos. Ejemplo: solo CRM, comunicación y call center.
MODULOS_ACTIVOS=crm,comunicacion,callcenter
```

Claves válidas (`config/modulos.php`): `crm`, `eventos`, `comunicacion`, `finanzas`, `analytics`, `dia_d`, `testigos`, `logistica`, `voluntarios_brigadas`, `callcenter`.

- Un módulo inactivo desaparece del menú y sus rutas web y de API responden **404**.
- El núcleo no se puede desactivar: acceso, ajustes, auditoría, catálogo electoral, webhooks de proveedores y la baja del titular (`/baja/{token}`).
- Las claves desconocidas se ignoran; `php scripts/verificar-env-produccion.php` las señala como AVISO. Si ninguna clave es válida se activan todos los módulos (un error de tecleo no debe apagar la plataforma).
- Aplicar el cambio: editar `.env` y recargar PHP-FPM (`systemctl reload php8.3-fpm`) y reiniciar los trabajadores (`systemctl restart plataforma-worker@mensajes`, y los demás `plataforma-worker@...` que use).
- Desactivar un módulo **no borra sus datos ni sus tablas**; solo oculta las pantallas y la API. Los permisos de los roles se conservan.
- Para el Día D conviene dejar activos `testigos`, `dia_d` y, si hay movilización, `logistica`.

## 13. Checklist de seguridad

- [ ] `APP_ENV=production`, `APP_DEBUG=false` en `.env` (`setup.sh` lo hace)
- [ ] `.env` con permisos 640, dueño `root:www-data`; nunca en git
- [ ] HTTPS activo, redirección 80 a 443, HSTS presente (`curl -sI https://campana.ejemplo.com | grep -i strict`)
- [ ] `https://campana.ejemplo.com/.env`, `/.git/config`, `/composer.json`, `/scripts/backup.sh`, `/docs/` responden **404**
- [ ] Solo `/index.php` ejecuta PHP; `storage/` no es accesible por web
- [ ] SSH solo por llave, sin login de root; `ufw` activo (22, 80, 443); `fail2ban`
- [ ] MySQL escucha solo en 127.0.0.1 (`bind-address`); usuario de la app sin privilegios globales
- [ ] Contraseña del super_admin de 12+ caracteres, única; sin cuentas de prueba
- [ ] Backups funcionando **y restauración probada**; copia fuera del VPS
- [ ] Fotos de actas fuera del directorio web (`ACTAS_PATH`) con permisos solo para `www-data`
- [ ] `unattended-upgrades` activo; plan de actualización de PHP y MySQL
- [ ] Revisar la CSP (sección 7) y, si procede, activarla
- [ ] Clave de IA propia de esta campaña, con presupuesto diario (`ANTHROPIC_E14_PRESUPUESTO_USD_DIA`)

## 14. Checklist del Día D

**Una semana antes**

- [ ] Actualizar a la versión final (`actualizar.sh`) y **congelar** cambios hasta pasar el escrutinio
- [ ] Backup completo y restauración probada en un servidor de prueba
- [ ] `php scripts/verificar-env-produccion.php` sin `[ERROR]` (y sin avisos sin entender); `TRUSTED_PROXIES` fijada
- [ ] `RSYNC_DESTINO` definido en `/etc/cron.d/plataforma` y una copia remota comprobada
- [ ] Copia horaria activada la víspera: `bash scripts/respaldo-dia-d.sh activar` y `... estado` la muestra ACTIVA (desactivar al cerrar el escrutinio)
- [ ] Banco de pruebas de la IA pasado (`scripts/evaluar-e14.php`) y `ANTHROPIC_E14_HABILITADA` decidido
- [ ] Testigos con la PWA instalada, GPS y cámara probados, usuarios y mesas asignadas
- [ ] Certificado vigente (`certbot certificates`; caduca en más de 30 días)
- [ ] Espacio en disco (`df -h`) y en `/var/backups`

**Capacidad del stream SSE.** El stream público (`/api/preconteo/stream`) corre en un **pool de PHP-FPM propio** (`plataforma-sse`, socket `/run/php/plataforma-sse.sock`, `pm.max_children = 30`), de modo que un pico de tableros abiertos o un ataque no deja sin procesos al envío de actas. Cada tablero abierto mantiene un proceso de ese pool hasta 120 s (`PRECONTEO_STREAM_DURACION`). Defensas en capas:

- nginx: `limit_conn` de 5 por IP y 28 globales por servidor para esa ruta (responde 503); debe quedar por debajo de `max_children` del pool SSE.
- Aplicación: tope de `PRECONTEO_STREAM_MAX_CLIENTES` (25) conexiones simultáneas por instancia; el excedente recibe `503` con `Retry-After`, y el tablero cae a sondeo de `/api/preconteo/resultados` con espera creciente (5 s hasta 60 s). Los resultados se calculan una vez cada `PRECONTEO_STREAM_TTL` (3 s) y se comparten por archivo en `storage/cache/preconteo-stream`: N clientes no hacen N consultas.
- **Apache**: en producción se recomienda nginx; con Apache use el mismo pool SSE (ya configurado en `deploy/apache/plataforma.conf`), active `mod_reqtimeout` y limite conexiones por IP en un cortafuegos (nftables `ct count`) o ponga nginx/Cloudflare delante.

Si se subiera el pool a más procesos, suba también `PRECONTEO_STREAM_MAX_CLIENTES` y el `limit_conn` global. Fórmula del pool principal: `max_children = (RAM - sistema - MySQL - trabajadores) / RAM_por_proceso`. Valores de partida con 50 MB por proceso:

| VPS | `pm.max_children` | Tableros SSE simultáneos razonables |
|---|---|---|
| 4 GB | 40 | ~25 |
| 8 GB | 80 | ~55 |

Mida el consumo real de un proceso (`ps --no-headers -o rss -C php-fpm8.3 | awk '{s+=$1;n++} END{print s/n/1024 " MB"}'`) y recalcule. Una pantalla por sala de situación, no una por persona.

**Prueba de carga (48 horas antes, en una instalación espejo o en horario sin tráfico real).** Con `ab` o `k6` desde otra máquina:

```bash
# Envíos de actas concurrentes (ajuste URL y token a un usuario de prueba)
k6 run --vus 100 --duration 2m prueba-actas.js
# Tableros SSE abiertos a la vez: abra N conexiones al stream y verifique que
# las peticiones normales siguen respondiendo en menos de 1 s
```

Mientras corre, vigile: `systemctl status php8.3-fpm` (aviso `server reached pm.max_children` en `/var/log/php8.3-fpm.log` o el log del pool), `uptime`, `free -m`, `mysqladmin processlist`.

**El día**

- [ ] Workers `ia` arriba: `systemctl status 'plataforma-worker@ia-*'`; ajustar cantidad según la cola pendiente
- [ ] Sin mantenimiento programado ni `actualizar.sh` hasta cerrar
- [ ] Backup manual justo antes de abrir mesas y otro al cierre
- [ ] Monitoreo básico (ver abajo), alguien de guardia con acceso SSH

**Monitoreo básico con `/api/health`**

```bash
curl -fsS https://campana.ejemplo.com/api/health        # responde success:true
```

Programe una comprobación externa (UptimeRobot, Healthchecks.io o un `cron` desde otro servidor) cada minuto contra `/api/health`, con aviso por correo o mensaje. Durante el modo mantenimiento responde 503. Complementos: `df -h` (disco), `systemctl --failed`, `journalctl -u 'plataforma-worker@*' --since "10 min ago"` y `tail -f /var/www/plataforma/storage/logs/app-$(date +%F).log`.

Nota: `/api/health` hoy confirma que PHP responde; no comprueba la base de datos ni la cola (ver pendientes de integración en el reporte de esta fase).

## 15. Ensayo previo al Día D

La carpeta `datos/` (E-14 reales de Arauca 2023) y `e14.zip` **no se despliegan**: están fuera de git y las reglas de nginx/Apache las responden con 404. Solo existen en la máquina de desarrollo o en un VPS de ensayo al que usted las copie.

**1. Pruebas automáticas** (desarrollo o CI, nunca en producción: usan una base `*_test` aparte):

```bash
php scripts/preparar-bd-pruebas.php && php tests/run.php
```

**2. Simulacro del Día D** (`scripts/simulacro-dia-d.php`). Requiere `datos/e14_2023` y **aborta con `APP_ENV=production`**: ejecútelo en un VPS de ensayo/staging clonado o en local, **nunca contra la base de producción**.

```bash
php scripts/simulacro-dia-d.php --preparar --importar-mesas --ejecutar --modo=http     --url=https://staging.ejemplo.com --concurrencia=20 --leer-ia-fake --informe
php scripts/simulacro-dia-d.php --limpiar        # borra los datos del simulacro
```

Opciones: `--preparar`, `--importar-mesas`, `--ejecutar`, `--modo=http`, `--url=...`, `--concurrencia=N`, `--leer-ia-fake` (lector de IA simulado, sin gasto), `--informe`, `--limpiar`. Resultado de referencia en un PC de escritorio: 675 mesas, concurrencia 20, unas 30 actas/s, p50 de 0,56 s y todas las verificaciones en OK. Un VPS pequeño dará cifras distintas: úselas para dimensionar `pm.max_children` y los trabajadores.

**3. Evaluación de la IA** (hace llamadas reales de pago, aprox. USD 0,70):

```bash
php scripts/generar-banco-e14.php
php scripts/evaluar-e14.php --confirmar-costo
```

Active la lectura (`ANTHROPIC_E14_HABILITADA=true`) solo si la exactitud es **>= 99 %** y hay **0 errores con seguridad** (lecturas equivocadas que la IA daba por seguras).

