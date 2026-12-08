#!/usr/bin/env bash
#
# Instalacion de la plataforma.
#
#   bash scripts/setup.sh                  # instalacion de PRODUCCION en un VPS
#   bash scripts/setup.sh --dev            # desarrollo local (php -S, sin cambios de permisos)
#
# Opciones:
#   --forzar                   sobrescribe un .env existente (por defecto se respeta)
#   --url=https://dominio      APP_URL (o variable APP_URL)
#   --db-host=H --db-port=P    servidor MySQL           (DB_HOST, DB_PORT; por defecto 127.0.0.1:3306)
#   --db-name=N --db-user=U    base y usuario de la app (DB_DATABASE, DB_USERNAME)
#   --db-root-defaults=ARCHIVO archivo --defaults-extra-file con credenciales de un usuario
#                              MySQL con permiso para crear bases y usuarios (MYSQL_ROOT_DEFAULTS).
#                              Con el, el script crea la base y el usuario con permisos minimos.
#                              En Ubuntu como root puede usarse /etc/mysql/debian.cnf.
#   --sin-admin                no crea el super_admin al final
#   --trusted-proxies=LISTA    IPs o CIDR (coma) de los proxies de confianza (TRUSTED_PROXIES; por
#                              defecto 127.0.0.1,::1: nginx/Apache corre en el mismo VPS). Sin esto,
#                              toda IP llega como 127.0.0.1 y LOGIN_MAX_POR_IP afecta a todos juntos.
#   --ses-sns-topic-arn=ARN    tema(s) SNS autorizados para el webhook de SES (SES_SNS_TOPIC_ARN;
#                              opcional, formato arn:aws:sns:REGION:CUENTA:TEMA)
#   --sin-cron                 no instala deploy/cron/plataforma en /etc/cron.d/plataforma
#   --ayuda
#
# Variables de entorno equivalentes (para automatizar): APP_URL, DB_HOST, DB_PORT,
# DB_DATABASE, DB_USERNAME, DB_PASSWORD, MYSQL_ROOT_DEFAULTS, ADMIN_NOMBRE,
# ADMIN_EMAIL, ADMIN_PASSWORD, ADMIN_DOCUMENTO, FORZAR_ENV, TRUSTED_PROXIES, SES_SNS_TOPIC_ARN.
#
# Si el .env ya existe, TRUSTED_PROXIES se fija solo cuando esta vacia o ausente (y
# SES_SNS_TOPIC_ARN solo si se pasa por argumento y esta vacia); el resto del .env no se toca.
# Al final se ejecuta scripts/verificar-env-produccion.php y se muestra su resultado.
#
# Si ya existe un .env con APP_ENV distinto de production o APP_DEBUG=true, el
# script se detiene (un VPS de produccion no debe quedar en modo depuracion);
# para continuar de todos modos use FORZAR_ENV=1.
#
# La contrasena de la base de datos nunca se pasa por la linea de comandos:
# si no la da (DB_PASSWORD), se genera una aleatoria y queda solo en .env.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
APP="$(pwd)"

DEV=0
FORZAR=0
SIN_ADMIN=0
SIN_CRON=0
TRUSTED_PROXIES_ARG="${TRUSTED_PROXIES:-}"
SES_SNS_TOPIC_ARN_ARG="${SES_SNS_TOPIC_ARN:-}"
APP_URL="${APP_URL:-}"
DB_HOST="${DB_HOST:-}"
DB_PORT="${DB_PORT:-}"
DB_DATABASE="${DB_DATABASE:-}"
DB_USERNAME="${DB_USERNAME:-}"
DB_PASSWORD="${DB_PASSWORD:-}"
MYSQL_ROOT_DEFAULTS="${MYSQL_ROOT_DEFAULTS:-}"

paso() { printf '\n==> %s\n' "$*"; }
info() { printf '    %s\n' "$*"; }
aviso() { printf '    AVISO: %s\n' "$*" >&2; }
fallar() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

for arg in "$@"; do
    case "${arg}" in
        --dev) DEV=1 ;;
        --forzar) FORZAR=1 ;;
        --sin-admin) SIN_ADMIN=1 ;;
        --sin-cron) SIN_CRON=1 ;;
        --trusted-proxies=*) TRUSTED_PROXIES_ARG="${arg#*=}" ;;
        --ses-sns-topic-arn=*) SES_SNS_TOPIC_ARN_ARG="${arg#*=}" ;;
        --url=*) APP_URL="${arg#*=}" ;;
        --db-host=*) DB_HOST="${arg#*=}" ;;
        --db-port=*) DB_PORT="${arg#*=}" ;;
        --db-name=*) DB_DATABASE="${arg#*=}" ;;
        --db-user=*) DB_USERNAME="${arg#*=}" ;;
        --db-root-defaults=*) MYSQL_ROOT_DEFAULTS="${arg#*=}" ;;
        --ayuda|-h|--help) sed -n '2,39p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) fallar "Opcion desconocida: ${arg} (use --ayuda)" ;;
    esac
done

# Validaciones de TRUSTED_PROXIES y SES_SNS_TOPIC_ARN: una sola definicion, la de
# App\Support\VerificadorEnvProduccion (la misma que usa verificar-env-produccion.php).
# Imprime el motivo (sin el valor) y devuelve 1 si no es valido.
validar_con_php() {
    command -v php >/dev/null || fallar "Falta PHP 8.2 o superior."
    VALIDAR_METODO="$1" VALIDAR_VALOR="$2" php -r '
        require "app/Core/Autoloader.php";
        (new App\Core\Autoloader())->addNamespace("App", "app")->register();
        $m = (string) getenv("VALIDAR_METODO");
        $r = App\Support\VerificadorEnvProduccion::$m((string) getenv("VALIDAR_VALOR"));
        if ($r !== null) { echo $r; exit(1); }
    '
}

if [[ -n "${TRUSTED_PROXIES_ARG}" ]]; then
    motivo="$(validar_con_php validarProxies "${TRUSTED_PROXIES_ARG}")"         || fallar "TRUSTED_PROXIES no es valida: ${motivo} (use IPs v4/v6 o CIDR separados por coma, sin espacios ni comillas)."
fi
if [[ -n "${SES_SNS_TOPIC_ARN_ARG}" ]]; then
    motivo="$(validar_con_php validarArnSns "${SES_SNS_TOPIC_ARN_ARG}")"         || fallar "SES_SNS_TOPIC_ARN no es valido: ${motivo}."
fi
TRUSTED_PROXIES_FINAL="${TRUSTED_PROXIES_ARG:-127.0.0.1,::1}"

INTERACTIVO=0
[[ -t 0 && -t 1 ]] && INTERACTIVO=1

TMP_FILES=()
limpiar() { local f; for f in "${TMP_FILES[@]:-}"; do [[ -n "${f}" ]] && rm -f "${f}"; done; return 0; }
trap limpiar EXIT

# Pregunta un dato si hay terminal; si no, usa el valor por defecto.
# uso: preguntar VARIABLE "Texto" "valor por defecto"
preguntar() {
    local var="$1" texto="$2" defecto="${3:-}" actual
    actual="${!var:-}"
    if [[ -n "${actual}" ]]; then return 0; fi
    if [[ "${INTERACTIVO}" -eq 1 ]]; then
        read -r -p "    ${texto}${defecto:+ [${defecto}]}: " actual
    fi
    printf -v "${var}" '%s' "${actual:-${defecto}}"
}

# Escribe CLAVE=valor en .env (reemplaza la linea o la anade). El valor
# viaja por entorno para que simbolos como \ o & no se interpreten.
fijar_env() {
    local clave="$1" valor="$2" tmp
    tmp="$(mktemp)"
    TMP_FILES+=("${tmp}")
    CLAVE="${clave}" VALOR="${valor}" awk '
        BEGIN { k = ENVIRON["CLAVE"]; v = ENVIRON["VALOR"]; hecho = 0 }
        index($0, k "=") == 1 { print k "=" v; hecho = 1; next }
        { print }
        END { if (!hecho) print k "=" v }
    ' .env > "${tmp}"
    cat "${tmp}" > .env
}

leer_env() {
    local valor
    valor="$(grep -E "^$1=" .env | tail -n1 | cut -d= -f2- || true)"
    valor="${valor%$'\r'}"
    if [[ "${valor}" =~ ^\"(.*)\"$ || "${valor}" =~ ^\'(.*)\'$ ]]; then valor="${BASH_REMATCH[1]}"; fi
    printf '%s' "${valor}"
}

aleatorio() {
    if command -v openssl >/dev/null 2>&1; then openssl rand -hex 16
    else head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n'; fi
}

# Crea un archivo de credenciales (600) para pasar usuario y clave al cliente
# mysql sin exponerlos en `ps`.
crear_cnf() {
    local f; f="$(mktemp)"
    TMP_FILES+=("${f}")
    chmod 600 "${f}"
    {
        echo "[client]"
        echo "host=\"$1\""
        echo "port=$2"
        echo "user=\"$3\""
        echo "password=\"$4\""
    } > "${f}"
    printf '%s' "${f}"
}

# ---------------------------------------------------------------------
paso "Comprobando requisitos"
command -v php >/dev/null || fallar "Falta PHP 8.2 o superior."
php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || fallar "Se necesita PHP 8.2 o superior (hay $(php -r 'echo PHP_VERSION;'))."
info "PHP $(php -r 'echo PHP_VERSION;')"

# php -m va a una variable: con "php -m | grep -q" y pipefail, grep cierra la tuberia al primer
# acierto, php muere por SIGPIPE y la comprobacion fallaba al azar (visto en el simulacro de recuperacion).
MODULOS_PHP="$(php -m)"
FALTAN=()
for ext in pdo_mysql mbstring json curl gd; do
    grep -qix "${ext}" <<<"${MODULOS_PHP}" || FALTAN+=("${ext}")
done
if [[ "${#FALTAN[@]}" -gt 0 ]]; then
    if [[ "${DEV}" -eq 1 ]]; then
        aviso "faltan extensiones de PHP: ${FALTAN[*]}"
    else
        fallar "Faltan extensiones de PHP: ${FALTAN[*]}  (Ubuntu: apt install php8.3-mysql php8.3-mbstring php8.3-curl php8.3-gd php8.3-xml php8.3-zip)"
    fi
fi
grep -qix exif <<<"${MODULOS_PHP}" || aviso "falta la extension 'exif' (recomendada: corrige la orientacion de las fotos de actas; apt install php8.3-exif / php-common)."

HAY_MYSQL=1
command -v mysql >/dev/null || HAY_MYSQL=0
if [[ "${HAY_MYSQL}" -eq 0 ]]; then
    [[ "${DEV}" -eq 1 ]] && aviso "no se encontro el cliente mysql; cree la base a mano." \
        || fallar "Falta el cliente de MySQL (apt install mysql-client)."
fi

HAY_COMPOSER=1
command -v composer >/dev/null || HAY_COMPOSER=0
if [[ "${HAY_COMPOSER}" -eq 0 && "${DEV}" -eq 0 ]]; then
    fallar "Falta composer (necesario para los reportes PDF y Excel)."
fi

# ---------------------------------------------------------------------
paso "Configuracion (.env)"
if [[ -f .env && "${FORZAR}" -eq 0 ]]; then
    info ".env ya existe: se respeta (use --forzar para regenerarlo)."
    if [[ "${DEV}" -eq 0 && "${FORZAR_ENV:-0}" != "1" ]]; then
        ENV_ACTUAL="$(leer_env APP_ENV)"
        DEBUG_ACTUAL="$(leer_env APP_DEBUG)"
        if [[ "${ENV_ACTUAL}" != "production" || "${DEBUG_ACTUAL,,}" == "true" || "${DEBUG_ACTUAL}" == "1" ]]; then
            fallar ".env existente con APP_ENV='${ENV_ACTUAL}' y APP_DEBUG='${DEBUG_ACTUAL}': un VPS de produccion necesita APP_ENV=production y APP_DEBUG=false. Corrijalo en .env o ejecute con FORZAR_ENV=1 para continuar de todos modos."
        fi
    fi
else
    [[ -f .env.example ]] || fallar "No se encontro .env.example."
    [[ -f .env && "${FORZAR}" -eq 1 ]] && { cp .env ".env.bak.$(date +%s)"; info "Copia del .env anterior guardada como .env.bak.*"; }
    cp .env.example .env

    if [[ "${DEV}" -eq 1 ]]; then
        fijar_env APP_ENV local
        fijar_env APP_DEBUG true
        info ".env creado desde el ejemplo (modo desarrollo, APP_ENV=local): ajuste las credenciales de MySQL."
    else
        preguntar APP_URL "URL publica de la aplicacion (https://...)" ""
        [[ "${APP_URL}" =~ ^https?://[^[:space:]]+$ ]] || fallar "APP_URL no es valida (ejemplo: https://campana.ejemplo.com). Use --url=..."
        preguntar DB_HOST "Servidor MySQL" "127.0.0.1"
        preguntar DB_PORT "Puerto MySQL" "3306"
        preguntar DB_DATABASE "Nombre de la base de datos" "plataforma"
        preguntar DB_USERNAME "Usuario de la base de datos" "plataforma"
        [[ -n "${DB_PASSWORD}" ]] || { DB_PASSWORD="$(aleatorio)"; info "Contrasena de base de datos generada (queda solo en .env)."; }

        [[ "${DB_DATABASE}" =~ ^[A-Za-z0-9_]+$ ]] || fallar "DB_DATABASE solo admite letras, numeros y guion bajo."
        [[ "${DB_USERNAME}" =~ ^[A-Za-z0-9_]+$ ]] || fallar "DB_USERNAME solo admite letras, numeros y guion bajo."
        [[ "${DB_PORT}" =~ ^[0-9]+$ ]] || fallar "DB_PORT debe ser numerico."
        # Estos caracteres romperian el .env o el SQL de creacion del usuario.
        case "${DB_PASSWORD}" in
            *\"*|*\'*|*\\*|*\$*|*\`*|*$'\n'*) fallar "DB_PASSWORD no puede contener comillas, barra invertida, \$ ni saltos de linea." ;;
        esac

        fijar_env APP_ENV production
        fijar_env APP_DEBUG false
        fijar_env APP_URL "${APP_URL}"
        fijar_env DB_HOST "${DB_HOST}"
        fijar_env DB_PORT "${DB_PORT}"
        fijar_env DB_DATABASE "${DB_DATABASE}"
        fijar_env DB_USERNAME "${DB_USERNAME}"
        fijar_env DB_PASSWORD "\"${DB_PASSWORD}\""
        info ".env creado con APP_ENV=production y APP_DEBUG=false."
    fi
fi

# APP_KEY cifra las claves de API guardadas en la base (app/Core/Cifrado.php:
# 'base64:' + 32 bytes aleatorios). Solo se genera si falta o esta vacia; una
# existente NUNCA se sobrescribe: cambiarla vuelve ilegibles las claves cifradas.
if [[ -z "$(leer_env APP_KEY)" ]]; then
    fijar_env APP_KEY "base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    info "APP_KEY generada en .env. RESPALDELA (scripts/backup.sh incluye el .env): sin ella las claves cifradas se pierden."
else
    info "APP_KEY ya definida: se conserva."
fi

# Proxies de confianza: nginx/Apache corre en el mismo VPS, asi que sin esto toda IP llega como
# 127.0.0.1 y el limite de intentos de login (LOGIN_MAX_POR_IP) afecta a todos juntos. Solo se
# fija si falta o esta vacia; un valor ya definido se respeta. En --dev (php -S, sin proxy) solo
# se toca si se pidio con --trusted-proxies.
if [[ "${DEV}" -eq 0 || -n "${TRUSTED_PROXIES_ARG}" ]]; then
    if [[ -z "$(leer_env TRUSTED_PROXIES)" ]]; then
        fijar_env TRUSTED_PROXIES "${TRUSTED_PROXIES_FINAL}"
        info "TRUSTED_PROXIES fijada a ${TRUSTED_PROXIES_FINAL}."
    else
        info "TRUSTED_PROXIES ya definida: se conserva."
        [[ -z "${TRUSTED_PROXIES_ARG}" || "$(leer_env TRUSTED_PROXIES)" == "${TRUSTED_PROXIES_ARG}" ]]             || aviso "TRUSTED_PROXIES del .env difiere del argumento; no se modifica (edite el .env o use --forzar)."
    fi
fi
if [[ -n "${SES_SNS_TOPIC_ARN_ARG}" ]]; then
    if [[ -z "$(leer_env SES_SNS_TOPIC_ARN)" ]]; then
        fijar_env SES_SNS_TOPIC_ARN "${SES_SNS_TOPIC_ARN_ARG}"
        info "SES_SNS_TOPIC_ARN fijado."
    else
        info "SES_SNS_TOPIC_ARN ya definido: se conserva."
    fi
fi

# Permisos del .env: solo el propietario y el grupo del servidor web.
chmod 640 .env 2>/dev/null || true
if [[ "${DEV}" -eq 0 && "$(id -u)" -eq 0 ]] && id www-data >/dev/null 2>&1; then
    chown root:www-data .env
fi

# A partir de aqui se usan SIEMPRE los valores del .env (existente o nuevo).
DB_HOST="$(leer_env DB_HOST)"; DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="$(leer_env DB_PORT)"; DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="$(leer_env DB_DATABASE)"
DB_USERNAME="$(leer_env DB_USERNAME)"
DB_PASSWORD="$(leer_env DB_PASSWORD)"
[[ -n "${DB_DATABASE}" && -n "${DB_USERNAME}" ]] || fallar "DB_DATABASE o DB_USERNAME estan vacios en .env."

# Dos usuarios MySQL (solo con --db-root-defaults, es decir, produccion):
#  - DB_USERNAME ejecuta la app: SELECT/INSERT/UPDATE/DELETE/EXECUTE por tabla, sin DDL ni
#    TRIGGER (no puede DROP TRIGGER sobre la auditoria) y solo SELECT/INSERT sobre `auditoria`.
#  - DB_MIGRATE_USERNAME (<app>_migra) tiene DDL y lo usan solo setup.sh, migrar.php, backup.sh
#    y restaurar.sh. Sin --db-root-defaults (desarrollo / base ya creada) se usa un solo usuario.
DB_MIGRATE_USERNAME="$(leer_env DB_MIGRATE_USERNAME)"
DB_MIGRATE_PASSWORD="$(leer_env DB_MIGRATE_PASSWORD)"
if [[ -n "${MYSQL_ROOT_DEFAULTS}" && "${DEV}" -eq 0 ]]; then
    [[ -n "${DB_MIGRATE_USERNAME}" ]] || DB_MIGRATE_USERNAME="${DB_USERNAME}_migra"
    [[ -n "${DB_MIGRATE_PASSWORD}" ]] || { DB_MIGRATE_PASSWORD="$(aleatorio)"; info "Contrasena del usuario de migracion generada (queda solo en .env)."; }
    [[ "${DB_MIGRATE_USERNAME}" =~ ^[A-Za-z0-9_]+$ && "${#DB_MIGRATE_USERNAME}" -le 32 ]] || fallar "DB_MIGRATE_USERNAME solo admite letras, numeros y guion bajo (maximo 32)."
    case "${DB_MIGRATE_PASSWORD}" in
        *\"*|*\'*|*\\*|*\$*|*\`*|*$'\n'*) fallar "DB_MIGRATE_PASSWORD no puede contener comillas, barra invertida, \$ ni saltos de linea." ;;
    esac
    [[ "${DB_MIGRATE_USERNAME}" != "${DB_USERNAME}" ]] || fallar "DB_MIGRATE_USERNAME debe ser distinto de DB_USERNAME."
    fijar_env DB_MIGRATE_USERNAME "${DB_MIGRATE_USERNAME}"
    fijar_env DB_MIGRATE_PASSWORD "\"${DB_MIGRATE_PASSWORD}\""
fi

# ---------------------------------------------------------------------
paso "Dependencias de PHP"
if [[ "${HAY_COMPOSER}" -eq 1 ]]; then
    if [[ "${DEV}" -eq 1 ]]; then
        composer install --no-dev --no-interaction
    else
        composer install --no-dev --optimize-autoloader --no-interaction
    fi
else
    info "Composer no esta instalado. La aplicacion arranca igual; sin vendor/"
    info "solo dejan de funcionar los reportes en PDF y Excel y la lectura del QR del E-14 (autenticidad)."
fi

# ---------------------------------------------------------------------
paso "Base de datos"
if [[ "${HAY_MYSQL}" -eq 0 ]]; then
    info "Sin cliente mysql: se omite la creacion de la base de datos."
else
    if [[ -n "${MYSQL_ROOT_DEFAULTS}" ]]; then
        [[ -r "${MYSQL_ROOT_DEFAULTS}" ]] || fallar "No se puede leer ${MYSQL_ROOT_DEFAULTS}."
        [[ "${DB_PASSWORD}" != *\'* && "${DB_PASSWORD}" != *\\* ]] || fallar "DB_PASSWORD contiene caracteres no admitidos."
        case "${DB_HOST}" in
            127.0.0.1|localhost|::1) HOST_USUARIO="localhost" ;;
            *) HOST_USUARIO="${DB_USER_HOST:-%}" ;;
        esac
        info "Creando base '${DB_DATABASE}' y usuario '${DB_USERNAME}'@'${HOST_USUARIO}' con permisos minimos"
        # El SQL viaja por stdin: la contrasena no aparece en `ps`.
        mysql --defaults-extra-file="${MYSQL_ROOT_DEFAULTS}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'${HOST_USUARIO}' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USERNAME}'@'${HOST_USUARIO}' IDENTIFIED BY '${DB_PASSWORD}';
-- Usuario de MIGRACION: DDL, triggers y GRANT OPTION (para reajustar los permisos del usuario
-- de ejecucion tras cada migracion). Solo lo usan setup.sh, migrar.php, backup.sh y restaurar.sh.
CREATE USER IF NOT EXISTS '${DB_MIGRATE_USERNAME}'@'${HOST_USUARIO}' IDENTIFIED BY '${DB_MIGRATE_PASSWORD}';
ALTER USER '${DB_MIGRATE_USERNAME}'@'${HOST_USUARIO}' IDENTIFIED BY '${DB_MIGRATE_PASSWORD}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES,
      CREATE ROUTINE, ALTER ROUTINE, EXECUTE, TRIGGER, EVENT, SHOW VIEW, CREATE VIEW
      ON \`${DB_DATABASE}\`.* TO '${DB_MIGRATE_USERNAME}'@'${HOST_USUARIO}' WITH GRANT OPTION;
-- Usuario de EJECUCION: sin DDL ni TRIGGER. Aqui solo EXECUTE; scripts/migrar.php retira cualquier
-- concesion amplia anterior (instalaciones previas) y aplica los permisos por tabla
-- (SELECT/INSERT/UPDATE/DELETE, y solo SELECT/INSERT en auditoria) al terminar de migrar.
GRANT EXECUTE ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'${HOST_USUARIO}';
FLUSH PRIVILEGES;
-- MySQL 8 trae el binlog activo: sin esto un usuario sin SUPER no puede crear
-- los triggers de auditoria (ERROR 1419) ni en schema.sql ni en migraciones.
-- El VPS es exclusivo de la plataforma, asi que se fija de forma persistente.
SET PERSIST log_bin_trust_function_creators = 1;
SQL
    elif [[ "${DEV}" -eq 1 ]]; then
        CNF_APP="$(crear_cnf "${DB_HOST}" "${DB_PORT}" "${DB_USERNAME}" "${DB_PASSWORD}")"
        mysql --defaults-extra-file="${CNF_APP}" -e "CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    else
        info "Sin --db-root-defaults: se asume que la base y el usuario ya existen."
    fi

    CNF_APP="$(crear_cnf "${DB_HOST}" "${DB_PORT}" "${DB_USERNAME}" "${DB_PASSWORD}")"
    mysql --defaults-extra-file="${CNF_APP}" "${DB_DATABASE}" -e "SELECT 1" >/dev/null 2>&1 \
        || fallar "No se pudo conectar a MySQL con las credenciales de .env (${DB_USERNAME}@${DB_HOST}:${DB_PORT}/${DB_DATABASE})."

    # Con dos usuarios, el esquema y las semillas se cargan con el de migracion (DDL).
    if [[ -n "${DB_MIGRATE_USERNAME}" ]]; then
        CNF_APP="$(crear_cnf "${DB_HOST}" "${DB_PORT}" "${DB_MIGRATE_USERNAME}" "${DB_MIGRATE_PASSWORD}")"
        mysql --defaults-extra-file="${CNF_APP}" "${DB_DATABASE}" -e "SELECT 1" >/dev/null 2>&1 \
            || fallar "No se pudo conectar a MySQL con el usuario de migracion (${DB_MIGRATE_USERNAME}@${DB_HOST}:${DB_PORT}/${DB_DATABASE})."
    fi

    consulta() { mysql --defaults-extra-file="${CNF_APP}" -N -B "${DB_DATABASE}" -e "$1" 2>/dev/null || echo 0; }
    sql_archivo() { mysql --defaults-extra-file="${CNF_APP}" --default-character-set=utf8mb4 "${DB_DATABASE}" < "$1"; }

    # Idempotencia: si una carga anterior se corto a medias, el esquema existe
    # pero pueden faltar semillas; un reintento las completa en vez de saltarselas.
    # El orden alfabetico es el correcto: 01 roles y permisos, 02 departamentos DANE,
    # 03 los 1.122 municipios DANE (necesita los departamentos). La carpeta data/ solo
    # trae los CSV de origen y no entra en el patron *.sql.
    # Una tabla que aun no existe cuenta como 0 filas.
    TABLAS="$(consulta "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")"
    # schema.sql es idempotente (IF NOT EXISTS, INSERT ... WHERE NOT EXISTS) y su
    # ultima sentencia crea schema_migrations: si falta, la carga no termino.
    TIENE_MARCA="$(consulta "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'schema_migrations'")"
    if [[ "${TABLAS}" -eq 0 ]]; then
        info "Base vacia: cargando schema.sql"
        sql_archivo database/schema.sql
    elif [[ "${TIENE_MARCA}" -eq 0 ]]; then
        info "La carga previa de schema.sql quedo a medias (${TABLAS} tablas, sin schema_migrations): se repite."
        sql_archivo database/schema.sql
    else
        info "La base ya tiene ${TABLAS} tablas: no se recarga schema.sql."
    fi

    N_ROLES="$(consulta "SELECT COUNT(*) FROM roles")"
    N_PERMISOS="$(consulta "SELECT COUNT(*) FROM permissions")"
    N_DEPTOS="$(consulta "SELECT COUNT(*) FROM departamentos")"
    N_MUNIS="$(consulta "SELECT COUNT(*) FROM municipios")"

    # 01 no es idempotente (INSERT simple): solo se aplica con ambas tablas vacias.
    if [[ "${N_ROLES}" -eq 0 && "${N_PERMISOS}" -eq 0 ]]; then
        info "Sembrando roles y permisos"
        sql_archivo database/seeds/01_roles_permissions.sql
    elif [[ "${N_ROLES}" -eq 0 || "${N_PERMISOS}" -eq 0 ]]; then
        fallar "Semilla de roles/permisos incompleta (roles=${N_ROLES}, permissions=${N_PERMISOS}). Vacie ambas tablas y repita, o recree la base."
    else
        info "Roles y permisos ya sembrados."
    fi

    # 02 y 03 son idempotentes (INSERT IGNORE / ON DUPLICATE KEY UPDATE).
    if [[ "${N_DEPTOS}" -eq 0 || "${N_MUNIS}" -eq 0 ]]; then
        info "Sembrando departamentos y municipios DANE"
        sql_archivo database/seeds/02_departamentos_dane.sql
        sql_archivo database/seeds/03_municipios_dane.sql
    else
        info "Departamentos y municipios ya sembrados."
    fi

    # schema.sql ya trae el contenido de las migraciones, pero no las deja
    # registradas en schema_migrations. Las migraciones son idempotentes
    # (IF NOT EXISTS, MODIFY, guardas JSON_CONTAINS...), asi que migrar.php
    # las repasa una vez sin efecto y las registra.
    paso "Migraciones"
    php scripts/migrar.php
fi

# ---------------------------------------------------------------------
paso "Directorios y permisos de storage/"
mkdir -p storage/logs storage/cache/throttle storage/uploads/actas storage/reportes
if [[ "${DEV}" -eq 1 ]]; then
    chmod -R 775 storage 2>/dev/null || true
elif [[ "$(id -u)" -eq 0 ]] && id www-data >/dev/null 2>&1; then
    chown -R www-data:www-data storage
    find storage -type d -exec chmod 2775 {} +
    find storage -type f -exec chmod 664 {} +
    info "storage/ pertenece a www-data."
else
    chmod -R ug+rwX storage 2>/dev/null || true
    aviso "no se ejecuto como root: ajuste a mano  chown -R www-data:www-data storage"
fi

# ---------------------------------------------------------------------
# Cron (deploy/cron/plataforma -> /etc/cron.d/plataforma). Solo en produccion y como root. La ruta
# de la aplicacion (linea APP=) se sustituye por la real. La copia horaria del Dia D queda DESACTIVADA
# (se activa con scripts/respaldo-dia-d.sh); si el cron instalado ya la tenia activa, se conserva.
CRON_DESTINO="${CRON_DESTINO:-/etc/cron.d/plataforma}"
if [[ "${DEV}" -eq 0 ]]; then
    paso "Tareas programadas (cron)"
    if [[ "${SIN_CRON}" -eq 1 ]]; then
        info "Omitido (--sin-cron)."
    elif [[ "$(id -u)" -ne 0 && "${CRON_DESTINO}" == "/etc/cron.d/plataforma" ]]; then
        aviso "no se ejecuto como root: instale el cron a mano  cp deploy/cron/plataforma /etc/cron.d/plataforma  (y ajuste APP=)."
    elif [[ ! -f deploy/cron/plataforma ]]; then
        aviso "no se encontro deploy/cron/plataforma."
    else
        CRON_NUEVO="$(mktemp)"
        TMP_FILES+=("${CRON_NUEVO}")
        RUTA_APP="${APP}" awk '/^APP=/ { print "APP=" ENVIRON["RUTA_APP"]; next } { print }' deploy/cron/plataforma > "${CRON_NUEVO}"
        if [[ -f "${CRON_DESTINO}" ]] && grep -Eq '^0 \* \* \* \* root .*--solo-bd' "${CRON_DESTINO}"; then
            CRON_FILE="${CRON_NUEVO}" bash scripts/respaldo-dia-d.sh activar >/dev/null
            info "La copia horaria del Dia D estaba ACTIVA: se mantiene activa."
        fi
        if [[ -f "${CRON_DESTINO}" ]] && cmp -s "${CRON_NUEVO}" "${CRON_DESTINO}"; then
            info "${CRON_DESTINO} ya esta al dia."
        else
            if [[ -f "${CRON_DESTINO}" ]]; then
                cp -p "${CRON_DESTINO}" "${CRON_DESTINO}.bak"
                info "Copia del cron anterior en ${CRON_DESTINO}.bak (cron ignora archivos con punto; puede borrarla)."
            fi
            install -m 644 -o root -g root "${CRON_NUEVO}" "${CRON_DESTINO}" 2>/dev/null                 || { cp "${CRON_NUEVO}" "${CRON_DESTINO}" && chmod 644 "${CRON_DESTINO}"; }
            info "Cron instalado en ${CRON_DESTINO} (APP=${APP})."
        fi
        info "Respaldo diario 03:30 activo. La copia horaria de la base queda desactivada: el Dia D ejecute"
        info "    bash scripts/respaldo-dia-d.sh activar     (y 'desactivar' al terminar el escrutinio)"
    fi
fi

# ---------------------------------------------------------------------
if [[ "${SIN_ADMIN}" -eq 0 && "${HAY_MYSQL}" -eq 1 ]]; then
    paso "Usuario administrador (super_admin)"
    if [[ "${INTERACTIVO}" -eq 1 || ( -n "${ADMIN_EMAIL:-}" && -n "${ADMIN_PASSWORD:-}" ) ]]; then
        php scripts/crear-admin.php
    else
        info "Sin terminal ni ADMIN_EMAIL/ADMIN_PASSWORD: ejecute despues  php scripts/crear-admin.php"
    fi
fi

# ---------------------------------------------------------------------
if [[ "${DEV}" -eq 0 ]]; then
    paso "Verificacion del .env de produccion"
    set +e
    php scripts/verificar-env-produccion.php
    VERIF_CODIGO=$?
    set -e
    if [[ "${VERIF_CODIGO}" -ne 0 ]]; then
        printf '\n!!! ERROR: el .env NO esta listo para produccion (ver [ERROR] arriba). Corrijalo y vuelva a ejecutar:\n!!!        php scripts/verificar-env-produccion.php\n' >&2
    fi
fi

# ---------------------------------------------------------------------
if [[ "${DEV}" -eq 1 ]]; then
    cat <<EOF

Listo (modo desarrollo). Para levantar el servidor:
    php -S localhost:8000
Y en otra terminal, el trabajador de la cola:
    php scripts/worker.php
Si edita las vistas, recompile el CSS con:  npm install && npm run css
EOF
else
    cat <<EOF

Instalacion terminada en ${APP}

Siguientes pasos (guia completa: docs/DESPLIEGUE-VPS.md):
  1. Servidor web: nginx  (deploy/nginx/plataforma.conf)  o  Apache (deploy/apache/plataforma.conf)
  2. PHP-FPM:      deploy/php-fpm/plataforma.conf, deploy/php-fpm/plataforma-sse.conf (pool del stream SSE) y deploy/php-fpm/opcache.ini
  3. HTTPS:        certbot certonly --webroot -w /var/www/certbot -d SU.DOMINIO
  4. Trabajadores: cp deploy/systemd/plataforma-worker@.service /etc/systemd/system/
                   systemctl enable --now plataforma-worker@mensajes plataforma-worker@importaciones plataforma-worker@autenticidad plataforma-worker@anomalias plataforma-worker@ia-1
  5. Cron:         instalado por este script en /etc/cron.d/plataforma (salvo --sin-cron o sin root).
                   Dia D: bash scripts/respaldo-dia-d.sh activar   (copia horaria de la BD; 'desactivar' al final)
  6. Logrotate:    cp deploy/logrotate/plataforma /etc/logrotate.d/plataforma
  7. Backups:      bash scripts/backup.sh   (compruebe una restauracion de prueba)
  8. Verifique:    curl -fsS ${APP_URL:-https://SU.DOMINIO}/api/health
EOF
fi
