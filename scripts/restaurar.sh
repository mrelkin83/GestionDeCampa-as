#!/usr/bin/env bash
#
# Restaura un backup creado con scripts/backup.sh.
#
#   bash scripts/restaurar.sh /var/backups/plataforma/2026-12-07_033000
#   bash scripts/restaurar.sh <directorio> --solo-bd           # no toca las fotos
#   bash scripts/restaurar.sh <directorio> --si-estoy-seguro   # sin pregunta (automatizacion)
#
# REEMPLAZA los datos actuales de la base indicada en .env. Pide escribir el
# nombre de la base como confirmacion. Pone la aplicacion en modo
# mantenimiento mientras restaura y la deja como estaba. Detiene los
# trabajadores de cola (plataforma-worker@*) durante la restauracion y los
# vuelve a arrancar al final. Si migrar.php falla, la aplicacion queda en modo
# mantenimiento y los trabajadores detenidos (error; revise a mano).
#
# El .env NO se restaura: el backup trae una copia en env.respaldo. Si va a
# restaurar en un servidor nuevo, copie de ahi la APP_KEY al .env ANTES, o las
# claves de API cifradas no se podran leer.
set -euo pipefail
umask 077

APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="${APP}/.env"

log() { printf '%s  %s\n' "$(date '+%F %T')" "$*"; }
fallar() { log "ERROR: $*" >&2; exit 1; }

ORIGEN="${1:-}"
[[ -n "${ORIGEN}" && -d "${ORIGEN}" ]] || fallar "Uso: restaurar.sh <directorio-del-backup> [--solo-bd] [--si-estoy-seguro]"
shift
SOLO_BD=0; SIN_PREGUNTA=0
for arg in "$@"; do
    case "${arg}" in
        --solo-bd) SOLO_BD=1 ;;
        --si-estoy-seguro) SIN_PREGUNTA=1 ;;
        *) fallar "Opcion desconocida: ${arg}" ;;
    esac
done

[[ -f "${ORIGEN}/COMPLETO" ]] || fallar "${ORIGEN} no es un backup completo (falta el archivo COMPLETO)."
[[ -f "${ORIGEN}/bd.sql.gz" ]] || fallar "Falta ${ORIGEN}/bd.sql.gz."
[[ -f "${ENV_FILE}" ]] || fallar "No existe ${ENV_FILE}."
command -v mysql >/dev/null || fallar "Falta el cliente mysql."

leer_env() {
    local clave="$1" valor
    valor="$(grep -E "^${clave}=" "${ENV_FILE}" | tail -n1 | cut -d= -f2- || true)"
    valor="${valor%$'\r'}"
    if [[ "${valor}" =~ ^\"(.*)\"$ || "${valor}" =~ ^\'(.*)\'$ ]]; then
        valor="${BASH_REMATCH[1]}"
    fi
    printf '%s' "${valor}"
}

DB_HOST="$(leer_env DB_HOST)"; DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="$(leer_env DB_PORT)"; DB_PORT="${DB_PORT:-3306}"
DB_NAME="$(leer_env DB_DATABASE)"
DB_USER="$(leer_env DB_USERNAME)"
DB_PASS="$(leer_env DB_PASSWORD)"
# Volcar triggers/rutinas o recrear la base exige mas que el usuario de ejecucion: se usa el
# usuario de migracion (DB_MIGRATE_*) si existe; si no, el normal (instalacion de un solo usuario).
if [[ -n "$(leer_env DB_MIGRATE_USERNAME)" ]]; then
    DB_USER="$(leer_env DB_MIGRATE_USERNAME)"
    DB_PASS="$(leer_env DB_MIGRATE_PASSWORD)"
fi
[[ -n "${DB_NAME}" && -n "${DB_USER}" ]] || fallar "DB_DATABASE o DB_USERNAME vacios en .env."

ACTAS="${ACTAS_PATH:-$(leer_env ACTAS_PATH)}"
ACTAS="${ACTAS:-storage/uploads/actas}"
[[ "${ACTAS}" = /* ]] || ACTAS="${APP}/${ACTAS}"

echo "Se restaurara el backup:"
sed 's/^/    /' "${ORIGEN}/COMPLETO"
echo
echo "ATENCION: esto reemplaza los datos actuales de la base '${DB_NAME}' en ${DB_HOST}:${DB_PORT}."
[[ "${SOLO_BD}" -eq 1 ]] || echo "          Tambien reemplaza las fotos de actas en ${ACTAS}."

if [[ "${SIN_PREGUNTA}" -ne 1 ]]; then
    read -r -p "Para continuar escriba el nombre de la base de datos (${DB_NAME}): " respuesta
    [[ "${respuesta}" == "${DB_NAME}" ]] || fallar "Confirmacion incorrecta. No se hizo nada."
fi

gzip -t "${ORIGEN}/bd.sql.gz" || fallar "El volcado esta corrupto."

CNF="$(mktemp)"
FLAG="${APP}/storage/mantenimiento.flag"
HABIA_FLAG=0; [[ -f "${FLAG}" ]] && HABIA_FLAG=1
trap 'rm -f "${CNF}"' EXIT
chmod 600 "${CNF}"
escapar() { local s="${1//\\/\\\\}"; printf '%s' "${s//\"/\\\"}"; }
{
    echo "[client]"
    echo "host=\"$(escapar "${DB_HOST}")\""
    echo "port=${DB_PORT}"
    echo "user=\"$(escapar "${DB_USER}")\""
    echo "password=\"$(escapar "${DB_PASS}")\""
} > "${CNF}"

php "${APP}/scripts/mantenimiento.php" on >/dev/null 2>&1 || true
log "Modo mantenimiento activado"

# Detener los trabajadores de cola: no deben escribir en la base mientras se
# hace DROP/restore. Se guardan los nombres de las instancias activas para
# arrancar exactamente esas al final (un 'start' con comodin no alcanza a las
# instancias detenidas).
WORKERS_ACTIVOS=()
if command -v systemctl >/dev/null 2>&1; then
    while read -r unidad _; do
        [[ -n "${unidad}" ]] && WORKERS_ACTIVOS+=("${unidad}")
    done < <(systemctl list-units --plain --no-legend --state=active 'plataforma-worker@*' 2>/dev/null || true)
    if [[ "${#WORKERS_ACTIVOS[@]}" -gt 0 ]]; then
        log "Deteniendo trabajadores: ${WORKERS_ACTIVOS[*]}"
        systemctl stop "${WORKERS_ACTIVOS[@]}" || log "Aviso: no se pudieron detener todos los trabajadores."
    fi
fi

log "Recreando la base '${DB_NAME}'"
mysql --defaults-extra-file="${CNF}" -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

log "Cargando datos"
gunzip -c "${ORIGEN}/bd.sql.gz" | mysql --defaults-extra-file="${CNF}" --default-character-set=utf8mb4 "${DB_NAME}"

if [[ "${SOLO_BD}" -ne 1 && -f "${ORIGEN}/actas.tar.gz" ]]; then
    log "Restaurando fotos de actas en ${ACTAS}"
    mkdir -p "${ACTAS}"
    tar -xzf "${ORIGEN}/actas.tar.gz" -C "$(dirname "${ACTAS}")"
    if id www-data >/dev/null 2>&1; then
        chown -R www-data:www-data "${ACTAS}" 2>/dev/null || true
    fi
fi

# Aplica migraciones posteriores al backup (si el codigo es mas nuevo).
if ! php "${APP}/scripts/migrar.php"; then
    log "ERROR: migrar.php fallo. La aplicacion SIGUE en modo mantenimiento y los trabajadores quedan detenidos; corrija y ejecute:" >&2
    log "       php ${APP}/scripts/migrar.php && php ${APP}/scripts/mantenimiento.php off && systemctl start ${WORKERS_ACTIVOS[*]:-'plataforma-worker@<cola>'}" >&2
    exit 1
fi

if [[ "${#WORKERS_ACTIVOS[@]}" -gt 0 ]]; then
    log "Arrancando trabajadores: ${WORKERS_ACTIVOS[*]}"
    systemctl start "${WORKERS_ACTIVOS[@]}" || log "Aviso: no se pudieron arrancar todos los trabajadores; revise systemctl status."
fi

if [[ "${HABIA_FLAG}" -eq 0 ]]; then
    php "${APP}/scripts/mantenimiento.php" off >/dev/null 2>&1 || true
    log "Modo mantenimiento desactivado"
fi
log "Restauracion terminada"
