#!/usr/bin/env bash
#
# Copia de seguridad: base de datos (mysqldump) + fotos de actas (tar).
#
#   bash scripts/backup.sh
#
# Configuracion por variables de entorno (todas opcionales):
#   BACKUP_DIR       destino local            (por defecto /var/backups/plataforma)
#   RETENCION_DIAS   dias que se conservan    (por defecto 14)
#   ACTAS_PATH       directorio de fotos      (por defecto el de .env, o storage/uploads/actas)
#   RSYNC_DESTINO    copia remota opcional, p. ej. usuario@servidor:/backups/campana1/
#   RSYNC_SSH        opciones de ssh para rsync, p. ej. "ssh -i /root/.ssh/backup_key -p 2222"
#
# Las credenciales de MySQL se leen de .env y se pasan a mysqldump mediante un
# archivo temporal con permisos 600 (--defaults-extra-file), nunca por la
# linea de comandos, para que no aparezcan en `ps`.
#
# Tambien se copia el .env (permisos 600) como env.respaldo: contiene APP_KEY, y
# sin ella las claves de API cifradas en la base (Ajustes > IA) son irrecuperables.
# Esta copia NO esta cifrada: BACKUP_DIR es 700 y root, pero si la envia fuera del
# VPS (RSYNC_DESTINO) use un destino de confianza y con acceso restringido.
#
# Salida: BACKUP_DIR/AAAA-MM-DD_HHMMSS/{bd.sql.gz,actas.tar.gz,env.respaldo,COMPLETO}
set -euo pipefail
umask 077

APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="${APP}/.env"

log() { printf '%s  %s\n' "$(date '+%F %T')" "$*"; }
fallar() { log "ERROR: $*" >&2; exit 1; }

[[ -f "${ENV_FILE}" ]] || fallar "No existe ${ENV_FILE}."
command -v mysqldump >/dev/null || fallar "Falta mysqldump (paquete mysql-client)."

# Lee una clave de .env sin ejecutarlo (no hace 'source': un valor con
# espacios o simbolos no puede inyectar comandos).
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

BACKUP_DIR="${BACKUP_DIR:-/var/backups/plataforma}"
RETENCION_DIAS="${RETENCION_DIAS:-14}"
[[ "${RETENCION_DIAS}" =~ ^[0-9]+$ && "${RETENCION_DIAS}" -ge 1 ]] || fallar "RETENCION_DIAS debe ser un entero >= 1."

ACTAS="${ACTAS_PATH:-$(leer_env ACTAS_PATH)}"
ACTAS="${ACTAS:-storage/uploads/actas}"
[[ "${ACTAS}" = /* ]] || ACTAS="${APP}/${ACTAS}"

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

# Evita dos backups simultaneos.
exec 9>"${BACKUP_DIR}/.backup.lock"
if command -v flock >/dev/null; then
    flock -n 9 || fallar "Ya hay un backup en curso."
else
    log "Aviso: flock no esta disponible; no se evita la ejecucion simultanea."
fi

# Archivo de credenciales temporal (600), borrado siempre al salir.
CNF="$(mktemp)"
DESTINO="${BACKUP_DIR}/$(date '+%F_%H%M%S')"
limpiar() {
    rm -f "${CNF}"
    # Si el backup quedo a medias, no se deja un directorio incompleto.
    if [[ -n "${DESTINO:-}" && -d "${DESTINO}" && ! -f "${DESTINO}/COMPLETO" ]]; then
        rm -rf "${DESTINO}"
    fi
}
trap limpiar EXIT
chmod 600 "${CNF}"

escapar() { local s="${1//\\/\\\\}"; printf '%s' "${s//\"/\\\"}"; }
{
    echo "[client]"
    echo "host=\"$(escapar "${DB_HOST}")\""
    echo "port=${DB_PORT}"
    echo "user=\"$(escapar "${DB_USER}")\""
    echo "password=\"$(escapar "${DB_PASS}")\""
} > "${CNF}"

mkdir -p "${DESTINO}"

log "Volcando la base de datos '${DB_NAME}'"
# --single-transaction: copia consistente sin bloquear tablas InnoDB.
mysqldump --defaults-extra-file="${CNF}" \
    --single-transaction --routines --triggers --events \
    --default-character-set=utf8mb4 --no-tablespaces \
    "${DB_NAME}" | gzip -9 > "${DESTINO}/bd.sql.gz"
gzip -t "${DESTINO}/bd.sql.gz" || fallar "El volcado quedo corrupto."

log "Copiando .env (incluye APP_KEY)"
cp "${ENV_FILE}" "${DESTINO}/env.respaldo"
chmod 600 "${DESTINO}/env.respaldo"

if [[ -d "${ACTAS}" ]]; then
    log "Comprimiendo fotos de actas de ${ACTAS}"
    tar -czf "${DESTINO}/actas.tar.gz" -C "$(dirname "${ACTAS}")" "$(basename "${ACTAS}")"
else
    log "Aviso: ${ACTAS} no existe; se omite la copia de fotos."
fi

{
    echo "fecha=$(date '+%F %T')"
    echo "base=${DB_NAME}"
    echo "actas=${ACTAS}"
    echo "version=$(git -C "${APP}" rev-parse --short HEAD 2>/dev/null || echo desconocida)"
} > "${DESTINO}/COMPLETO"

log "Backup listo en ${DESTINO} ($(du -sh "${DESTINO}" | cut -f1))"

# Retencion: elimina backups con mas de N dias.
find "${BACKUP_DIR}" -mindepth 1 -maxdepth 1 -type d -mtime "+${RETENCION_DIAS}" -exec rm -rf {} +
log "Retencion aplicada: ${RETENCION_DIAS} dias"

# Copia remota opcional.
if [[ -n "${RSYNC_DESTINO:-}" ]]; then
    command -v rsync >/dev/null || fallar "RSYNC_DESTINO definido pero rsync no esta instalado."
    log "Sincronizando con ${RSYNC_DESTINO}"
    rsync -a --delete -e "${RSYNC_SSH:-ssh}" "${BACKUP_DIR}/" "${RSYNC_DESTINO}"
    log "Copia remota terminada"
fi
