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

- Sin `--db-root-defaults` se asume que la base y el usuario ya existen y que sus datos están en `.env`. En ese caso, antes de instalar, ejecute como administrador de MySQL `SET PERSIST log_bin_trust_function_creators = 1;`: MySQL 8 trae el binlog activo y, sin ese ajuste, el usuario de la aplicación no puede crear los triggers de auditoría (`ERROR 1419`). Con `--db-root-defaults` el script lo fija solo.
- Requisitos previos del servidor: PHP 8.3 con `pdo_mysql`, `gd`, `mbstring`, `curl`, `xml`, `zip`, `intl` (y `exif`, recomendada), cliente y servidor MySQL 8 y `composer`. Instalación probada de punta a punta en un Ubuntu 24.04 limpio (instalación, reinstalación idempotente, login por API con token y backup).
- Si no se da `DB_PASSWORD`, se genera una aleatoria que queda solo en `.env` (permisos 640, grupo `www-data`).
- No sobrescribe un `.env` existente salvo `--forzar` (guarda copia `.env.bak.*`). Si el `.env` existente tiene `APP_ENV` distinto de `production` o `APP_DEBUG=true`, el script **se detiene** con un error; corrija el `.env` o ejecute con `FORZAR_ENV=1` si de verdad lo desea.
- **`APP_KEY`**: si falta o está vacía, `setup.sh` la genera (`base64:` + 32 bytes aleatorios) y la guarda en `.env`. Cifra las claves de API guardadas en Ajustes > IA. **Nunca la cambie después de instalar** (las claves ya cifradas quedarían ilegibles) y **respáldela**: `scripts/backup.sh` incluye una copia del `.env` (`env.respaldo`, permisos 600). Una `APP_KEY` existente jamás se sobrescribe.
- Las semillas (`database/seeds/`, en orden alfabético) traen los roles y permisos (01), los 33 departamentos (02) y los **1.122 municipios DANE** (03, fuente: DIVIPOLA del DANE; ver `database/seeds/data/README.md`). El importador DIVIPOL resuelve los municipios de la Registraduría por nombre contra ellos, así que no hay que cargarlos aparte. En una base que ya tiene tablas no se cargan solas: aplique `02_departamentos_dane.sql` y `03_municipios_dane.sql` con `mysql` (son idempotentes).
- Carga `schema.sql` y las semillas si la base está vacía; si una carga anterior quedó a medias, un reintento la completa (repite `schema.sql`, que es idempotente, hasta que existe `schema_migrations`, y siembra roles/permisos, departamentos y municipios cuando esas tablas están vacías). Luego `scripts/migrar.php`. Las migraciones son idempotentes: repasar las que ya vienen dentro de `schema.sql` no tiene efecto y solo las deja registradas.
- Para automatizar: `ADMIN_NOMBRE`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` (mínimo 12 caracteres), `ADMIN_DOCUMENTO` (opcional). Más tarde: `php scripts/crear-admin.php` (idempotente por correo; también sirve para restablecer la contraseña del administrador).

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

Ambas configuraciones envían la CSP como **`Content-Security-Policy-Report-Only`**, porque hay un `<script>` en línea en el tablero del Día D (`views/pages/dashboard/dia-d.php`) y atributos `style=""`. La política permite `'unsafe-inline'`, de modo que no rompe nada. Para ponerla en vigor, abra la aplicación con la consola del navegador, confirme que no hay violaciones y cambie el nombre de la cabecera a `Content-Security-Policy`.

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
cp deploy/cron/plataforma /etc/cron.d/plataforma && chmod 644 /etc/cron.d/plataforma
cp deploy/logrotate/plataforma /etc/logrotate.d/plataforma
logrotate -d /etc/logrotate.d/plataforma     # simulación
```

El cron programa el backup diario (03:30) y la limpieza del contador de intentos (`storage/cache/throttle/`, más de 1 día). Los registros de `storage/logs/*.log` se conservan 30 días comprimidos.

## 10. Backups y restauración

```bash
bash scripts/backup.sh                      # backup manual
```

Genera `BACKUP_DIR/AAAA-MM-DD_HHMMSS/` con `bd.sql.gz` (mysqldump `--single-transaction --routines --triggers`), `actas.tar.gz` (fotos de actas), `env.respaldo` (copia del `.env` con la `APP_KEY`, permisos 600; **no está cifrada**, así que proteja el destino remoto) y un archivo `COMPLETO` que marca que el backup terminó bien.

| Variable | Por defecto | Uso |
|---|---|---|
| `BACKUP_DIR` | `/var/backups/plataforma` | destino local |
| `RETENCION_DIAS` | `14` | días a conservar |
| `ACTAS_PATH` | el de `.env` o `storage/uploads/actas` | fotos |
| `RSYNC_DESTINO` | vacío | copia remota, p. ej. `backup@otro-servidor:/backups/campana1/` |
| `RSYNC_SSH` | `ssh` | opciones, p. ej. `ssh -i /root/.ssh/backup_key` |

Defina las variables en `/etc/cron.d/plataforma` (línea `BACKUP_DIR=...`) si no usa los valores por defecto. **Un backup que está solo en el mismo VPS no es un backup**: configure `RSYNC_DESTINO` hacia otra máquina o proveedor.

Restaurar (reemplaza la base actual; pide escribir el nombre de la base):

```bash
bash scripts/restaurar.sh /var/backups/plataforma/2026-12-07_033000
bash scripts/restaurar.sh <directorio> --solo-bd        # sin tocar las fotos
```

Durante la restauración la aplicación queda en modo mantenimiento y los trabajadores `plataforma-worker@*` se detienen (se arrancan de nuevo al final). Si `migrar.php` falla, el script termina con error y deja la aplicación en mantenimiento. El `.env` no se restaura: en un servidor nuevo copie la `APP_KEY` de `env.respaldo` antes de usar la aplicación. **Pruebe una restauración completa en otro servidor antes del Día D.**

## 11. Actualizar

```bash
sudo -u deploy bash /var/www/plataforma/scripts/actualizar.sh
```

Activa el modo mantenimiento, hace `git pull --ff-only`, `composer install --no-dev`, backup previo, migraciones, reinicia los trabajadores, recarga PHP-FPM y desactiva el mantenimiento. **Si algún paso falla, deja el mantenimiento activo** y lo avisa: corrija y repita, o revierta (`git reset --hard <versión anterior>` y `scripts/restaurar.sh`) y desactive con `php scripts/mantenimiento.php off`.

El usuario que lo ejecute necesita ser dueño del repositorio y tener `sudo` sin contraseña para `systemctl` (o ejecutarlo como root con `git config --global --add safe.directory /var/www/plataforma`). Además debe poder escribir en `BACKUP_DIR`.

## 12. Modo mantenimiento

```bash
php scripts/mantenimiento.php on                 # activa
php scripts/mantenimiento.php on 190.1.2.3       # activa; esa IP sigue entrando
php scripts/mantenimiento.php off
php scripts/mantenimiento.php estado
```

Crea o borra `storage/mantenimiento.flag`. Mientras exista, `index.php` responde 503 con `Retry-After`: página simple en la web y JSON en `/api/`. Las IP permitidas se leen del propio archivo (una por línea). Avisa a los testigos antes: con la PWA sin conexión los envíos se reintentan solos, pero no conviene hacer mantenimiento durante la votación.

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
- [ ] Banco de pruebas de la IA pasado (`scripts/evaluar-e14.php`) y `ANTHROPIC_E14_HABILITADA` decidido
- [ ] Testigos con la PWA instalada, GPS y cámara probados, usuarios y mesas asignadas
- [ ] Certificado vigente (`certbot certificates`; caduca en más de 30 días)
- [ ] Espacio en disco (`df -h`) y en `/var/backups`

**Capacidad del stream SSE.** Cada tablero abierto mantiene un proceso de PHP-FPM ocupado hasta 5 minutos. Fórmula: `max_children = (RAM - sistema - MySQL - trabajadores) / RAM_por_proceso`. Valores de partida con 50 MB por proceso:

| VPS | `pm.max_children` | Tableros SSE simultáneos razonables |
|---|---|---|
| 4 GB | 40 | ~25 |
| 8 GB | 80 | ~55 |

Mida el consumo real de un proceso (`ps --no-headers -o rss -C php-fpm8.3 | awk '{s+=$1;n++} END{print s/n/1024 " MB"}'`) y recalcule. Una pantalla por sala de situación, no una por persona. nginx limita además a 10 conexiones SSE por IP.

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

