#!/usr/bin/env bash
#
# Actualiza una instalacion en produccion a la ultima version de la rama actual.
#
#   bash scripts/actualizar.sh
#
# Secuencia:
#   1. modo mantenimiento ON
#   2. git pull --ff-only
#   3. composer install --no-dev
#   4. backup previo de la base de datos
#   5. php scripts/migrar.php
#   6. reinicio de los trabajadores (systemd) y recarga de php-fpm
#   7. modo mantenimiento OFF
#
# Si cualquier paso falla, el sitio queda en mantenimiento (no se sirve una
# version a medio actualizar) y se indica como proseguir. Corrija la causa y
# vuelva a ejecutar el script, o desactive el mantenimiento a mano con:
#   php scripts/mantenimiento.php off
#
# Variables opcionales:
#   MANT_IPS="1.2.3.4 5.6.7.8"   IP que siguen viendo el sitio durante la actualizacion
#   BACKUP_DIR, RETENCION_DIAS   ver scripts/backup.sh (por defecto /var/backups/plataforma:
#                                si el usuario no puede escribir ahi, ejecute como root o
#                                defina BACKUP_DIR)
#   SIN_BACKUP=1                 omite el backup previo (no recomendado)
#
# Ejecutelo con el usuario propietario del repositorio; para reiniciar servicios
# usa sudo si no es root (requiere sudo sin contrasena para systemctl).
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
APP="$(pwd)"

log() { printf '%s  %s\n' "$(date '+%F %T')" "$*"; }

SUDO=""
if [[ "$(id -u)" -ne 0 ]]; then
    SUDO="sudo -n"
fi

# shellcheck disable=SC2086
mantenimiento() { php scripts/mantenimiento.php "$@"; }

fallo() {
    local codigo=$?
    echo >&2
    log "ERROR: la actualizacion fallo (codigo ${codigo}) en la linea ${BASH_LINENO[0]}: ${BASH_COMMAND}" >&2
    log "El sitio SIGUE EN MANTENIMIENTO. Corrija la causa y vuelva a ejecutar scripts/actualizar.sh," >&2
    log "o restaure el estado anterior (git reset / scripts/restaurar.sh) y ejecute:  php scripts/mantenimiento.php off" >&2
    exit "${codigo}"
}
trap fallo ERR

[[ -f .env ]] || { echo "No hay .env: esta no es una instalacion configurada." >&2; exit 1; }
command -v git >/dev/null || { echo "Falta git." >&2; exit 1; }
command -v composer >/dev/null || { echo "Falta composer." >&2; exit 1; }

# Cambios locales sin confirmar harian fallar o ensuciar el pull.
if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    echo "Hay cambios locales sin confirmar en el repositorio; resuelvalos antes de actualizar:" >&2
    git status --short --untracked-files=no >&2
    exit 1
fi

VERSION_ANTES="$(git rev-parse --short HEAD)"

log "1/7 Activando modo mantenimiento"
# shellcheck disable=SC2086
mantenimiento on ${MANT_IPS:-}

log "2/7 Descargando cambios (git pull --ff-only)"
git pull --ff-only

log "3/7 Dependencias de PHP"
composer install --no-dev --optimize-autoloader --no-interaction

if [[ "${SIN_BACKUP:-0}" == "1" ]]; then
    log "4/7 Backup omitido (SIN_BACKUP=1)"
else
    log "4/7 Backup previo"
    bash scripts/backup.sh
fi

log "5/7 Migraciones"
php scripts/migrar.php

log "6/7 Reiniciando servicios"
if command -v systemctl >/dev/null 2>&1; then
    # Trabajadores de cola: se reinician para que carguen el codigo nuevo.
    if [[ -n "$(systemctl list-units --all --plain --no-legend 'plataforma-worker@*')" ]]; then
        ${SUDO} systemctl restart 'plataforma-worker@*'
        log "    trabajadores reiniciados"
    else
        log "    (no hay trabajadores plataforma-worker@* en systemd)"
    fi

    # php-fpm: recarga para vaciar OPcache (validate_timestamps=0).
    FPM="$(systemctl list-units --all --plain --no-legend 'php*-fpm.service' | awk '{print $1}' | head -n1)"
    if [[ -n "${FPM}" ]]; then
        ${SUDO} systemctl reload "${FPM}"
        log "    ${FPM} recargado"
    else
        log "    (no se encontro un servicio php*-fpm)"
    fi
else
    log "    (sin systemd: reinicie los trabajadores y php-fpm a mano)"
fi

log "7/7 Desactivando modo mantenimiento"
mantenimiento off

log "Actualizacion terminada: ${VERSION_ANTES} -> $(git rev-parse --short HEAD)"
