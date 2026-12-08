#!/usr/bin/env bash
#
# Copia de seguridad: base de datos (mysqldump) + fotos de actas (tar).
#
#   bash scripts/backup.sh             # completo: base de datos + fotos + .env (diario)
#   bash scripts/backup.sh --solo-bd   # solo la base de datos, en BACKUP_DIR/horario/ (Dia D, cada hora)
#
# Configuracion por variables de entorno (todas opcionales):
#   BACKUP_DIR       destino local            (por defecto /var/backups/plataforma)
#   RETENCION_DIAS   dias que se conservan    (por defecto 14)
#   RETENCION_HORAS  horas que se conservan los respaldos de --solo-bd (por defecto 48)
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
#
# --solo-bd: solo el volcado de la base (verificado con gzip -t), sin fotos ni .env: las fotos ya
# quedan en el respaldo diario y en RSYNC_DESTINO, y comprimirlas cada hora llenaria el disco. Sale en
# BACKUP_DIR/horario/AAAA-MM-DD_HHMMSS/{bd.sql.gz,COMPLETO} con su propia retencion (RETENCION_HORAS) y
# su propio candado, asi que nunca choca con el respaldo diario. Se activa el Dia D con
# scripts/respaldo-dia-d.sh. Si se define RSYNC_DESTINO, tambien se sincroniza BACKUP_DIR completo.
set -euo pipefail
umask 077

SOLO_BD=0
for arg in "$@"; do
    case "${arg}" in
        --solo-bd) SOLO_BD=1 ;;
        --ayuda|-h|--help) sed -n '2,31p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) echo "Opcion desconocida: ${arg} (use --ayuda)" >&2; exit 1 ;;
    esac
done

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
RETENCION_HORAS="${RETENCION_HORAS:-48}"
[[ "${RETENCION_HORAS}" =~ ^[0-9]+$ && "${RETENCION_HORAS}" -ge 1 ]] || fallar "RETENCION_HORAS debe ser un entero >= 1."

ACTAS="${ACTAS_PATH:-$(leer_env ACTAS_PATH)}"
ACTAS="${ACTAS:-storage/uploads/actas}"
[[ "${ACTAS}" = /* ]] || ACTAS="${APP}/${ACTAS}"

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

# Evita dos backups simultaneos del mismo tipo. El horario (--solo-bd) usa otro candado: el diario
# no lo bloquea. Si el horario anterior sigue corriendo, este se omite sin error (llegara el siguiente).
if [[ "${SOLO_BD}" -eq 1 ]]; then
    mkdir -p "${BACKUP_DIR}/horario"
    chmod 700 "${BACKUP_DIR}/horario"
    exec 9>"${BACKUP_DIR}/.backup-horario.lock"
    if command -v flock >/dev/null; then
        flock -n 9 || { log "Ya hay un backup horario en curso: se omite esta ejecucion."; exit 0; }
    else
        log "Aviso: flock no esta disponible; no se evita la ejecucion simultanea."
    fi
else
    exec 9>"${BACKUP_DIR}/.backup.lock"
    if command -v flock >/dev/null; then
        flock -n 9 || fallar "Ya hay un backup en curso."
    else
        log "Aviso: flock no esta disponible; no se evita la ejecucion simultanea."
    fi
fi

# Archivo de credenciales temporal (600), borrado siempre al salir.
CNF="$(mktemp)"
if [[ "${SOLO_BD}" -eq 1 ]]; then
    DESTINO="${BACKUP_DIR}/horario/$(date '+%F_%H%M%S')"
else
    DESTINO="${BACKUP_DIR}/$(date '+%F_%H%M%S')"
fi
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

if [[ "${SOLO_BD}" -eq 0 ]]; then
    log "Copiando .env (incluye APP_KEY)"
    cp "${ENV_FILE}" "${DESTINO}/env.respaldo"
    chmod 600 "${DESTINO}/env.respaldo"
fi

if [[ "${SOLO_BD}" -eq 1 ]]; then
    log "Modo --solo-bd: se omiten las fotos de actas y el .env (estan en el respaldo diario)."
elif [[ -d "${ACTAS}" ]]; then
    log "Comprimiendo fotos de actas de ${ACTAS}"
    tar -czf "${DESTINO}/actas.tar.gz" -C "$(dirname "${ACTAS}")" "$(basename "${ACTAS}")"
else
    log "Aviso: ${ACTAS} no existe; se omite la copia de fotos."
fi

{
    echo "fecha=$(date '+%F %T')"
    echo "base=${DB_NAME}"
    if [[ "${SOLO_BD}" -eq 1 ]]; then echo "modo=solo-bd"; else echo "actas=${ACTAS}"; fi
    echo "version=$(git -C "${APP}" rev-parse --short HEAD 2>/dev/null || echo desconocida)"
} > "${DESTINO}/COMPLETO"

log "Backup listo en ${DESTINO} ($(du -sh "${DESTINO}" | cut -f1))"

# Retencion. Diario: backups con mas de N dias (sin tocar la carpeta horario/, que tiene la suya).
# Horario: solo dentro de horario/, con mas de N horas.
if [[ "${SOLO_BD}" -eq 1 ]]; then
    find "${BACKUP_DIR}/horario" -mindepth 1 -maxdepth 1 -type d -mmin "+$((RETENCION_HORAS * 60))" -exec rm -rf {} +
    log "Retencion horaria aplicada: ${RETENCION_HORAS} horas"
else
    find "${BACKUP_DIR}" -mindepth 1 -maxdepth 1 -type d ! -name horario -mtime "+${RETENCION_DIAS}" -exec rm -rf {} +
    log "Retencion aplicada: ${RETENCION_DIAS} dias"
fi

# Copia remota opcional.
if [[ -n "${RSYNC_DESTINO:-}" ]]; then
    command -v rsync >/dev/null || fallar "RSYNC_DESTINO definido pero rsync no esta instalado."
    log "Sincronizando con ${RSYNC_DESTINO}"
    rsync -a --delete -e "${RSYNC_SSH:-ssh}" "${BACKUP_DIR}/" "${RSYNC_DESTINO}"
    log "Copia remota terminada"
fi
