#!/usr/bin/env bash
#
# Envoltorio del trabajador de cola para systemd.
#
# Recibe el nombre de la INSTANCIA de systemd y lo traduce a la cola:
#   mensajes   -> --cola=mensajes
#   ia-1, ia-2 -> --cola=ia          (el sufijo -N solo distingue procesos
#                                     de la misma cola; varios trabajadores
#                                     pueden consumir una cola a la vez)
#
# scripts/worker.php recibe la cola tal cual y no se modifica.
#
# Uso:  deploy/bin/worker.sh <instancia> [opciones de worker.php...]
set -euo pipefail

instancia="${1:?Falta el nombre de la instancia (p. ej. ia-1)}"
shift

# Quita un sufijo numerico final: ia-2 -> ia, importaciones-10 -> importaciones.
cola="${instancia%-[0-9]*}"

if [[ ! "${cola}" =~ ^[a-z0-9_]+$ ]]; then
    echo "Nombre de cola no valido: '${cola}'" >&2
    exit 64
fi

app="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

exec php "${app}/scripts/worker.php" --cola="${cola}" "$@"
