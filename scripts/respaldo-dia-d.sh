#!/usr/bin/env bash
#
# Activa o desactiva la copia HORARIA de la base de datos del Dia D en el cron.
#
#   bash scripts/respaldo-dia-d.sh activar      # descomenta la linea horaria (backup.sh --solo-bd)
#   bash scripts/respaldo-dia-d.sh desactivar   # la vuelve a comentar (tras el escrutinio)
#   bash scripts/respaldo-dia-d.sh estado       # informa si esta activa (codigo 0) o no (codigo 3)
#
# Edita /etc/cron.d/plataforma (instalado por scripts/setup.sh), por lo que activar y desactivar
# requieren root. Variable opcional: CRON_FILE=ruta, para operar sobre otro archivo (pruebas); en ese
# caso no se exige root. Es idempotente: repetir la orden no cambia nada.
set -euo pipefail

CRON_FILE="${CRON_FILE:-/etc/cron.d/plataforma}"
# La linea horaria: minuto 0 de cada hora, ejecutando backup.sh con --solo-bd.
PATRON_ACTIVA='^0 \* \* \* \* root .*backup\.sh --solo-bd'
PATRON_COMENTADA='^#0 \* \* \* \* root .*backup\.sh --solo-bd'

fallar() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

uso() { sed -n '2,11p' "$0" | sed 's/^# \{0,1\}//'; }

accion="${1:-}"
case "${accion}" in
    activar|desactivar|estado) ;;
    --ayuda|-h|--help) uso; exit 0 ;;
    *) uso >&2; exit 1 ;;
esac

[[ -f "${CRON_FILE}" ]] || fallar "No existe ${CRON_FILE}. Ejecute scripts/setup.sh (instala el cron) o copie deploy/cron/plataforma."

if [[ "${accion}" != "estado" && "${CRON_FILE}" == "/etc/cron.d/plataforma" && "$(id -u)" -ne 0 ]]; then
    fallar "Se necesita root para modificar ${CRON_FILE} (use sudo)."
fi

activa=0; comentada=0
grep -Eq "${PATRON_ACTIVA}" "${CRON_FILE}" && activa=1
grep -Eq "${PATRON_COMENTADA}" "${CRON_FILE}" && comentada=1

if [[ "${activa}" -eq 0 && "${comentada}" -eq 0 ]]; then
    fallar "No se encontro la linea horaria (backup.sh --solo-bd) en ${CRON_FILE}. Reinstale el cron: copie deploy/cron/plataforma."
fi

# Reescribe el archivo en el mismo inodo (cat >) para conservar propietario y permisos.
reescribir() {
    local tmp; tmp="$(mktemp)"
    trap 'rm -f "${tmp}"' RETURN
    sed -E "$1" "${CRON_FILE}" > "${tmp}"
    cat "${tmp}" > "${CRON_FILE}"
}

case "${accion}" in
    estado)
        if [[ "${activa}" -eq 1 ]]; then
            echo "Copia horaria del Dia D: ACTIVA (${CRON_FILE})"
            exit 0
        fi
        echo "Copia horaria del Dia D: desactivada (${CRON_FILE})"
        exit 3
        ;;
    activar)
        if [[ "${activa}" -eq 1 ]]; then
            echo "Ya estaba ACTIVA: sin cambios."
        else
            reescribir 's/^#(0 \* \* \* \* root .*backup\.sh --solo-bd)/\1/'
            echo "Copia horaria del Dia D ACTIVADA: base de datos cada hora en BACKUP_DIR/horario/."
            echo "Recuerde definir RSYNC_DESTINO en el cron para que salga del VPS, y desactivarla al terminar el escrutinio."
        fi
        ;;
    desactivar)
        if [[ "${activa}" -eq 0 ]]; then
            echo "Ya estaba desactivada: sin cambios."
        else
            reescribir 's/^(0 \* \* \* \* root .*backup\.sh --solo-bd)/#\1/'
            echo "Copia horaria del Dia D desactivada (queda el respaldo diario de las 03:30)."
        fi
        ;;
esac
