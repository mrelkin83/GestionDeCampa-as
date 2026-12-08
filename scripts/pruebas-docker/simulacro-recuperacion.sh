#!/bin/bash
# Simulacro de recuperacion ante desastres en contenedores Ubuntu 24.04.
#
#   bash scripts/pruebas-docker/simulacro-recuperacion.sh [--mantener] [--help]
#
# Que hace (todo con scripts del proyecto, como en un VPS real):
#   1. Construye la imagen base limpia (Dockerfile.base) si no existe.
#   2. Contenedor A: instala con scripts/setup.sh, carga un escenario sintetico con actas y
#      fotos reales por HTTP, toma la huella (conteos y CRC por tabla, triggers, SHA-256 de
#      las fotos frente a precount_evidence) y ejecuta scripts/backup.sh.
#   3. DESTRUYE la base y las fotos de A y restaura con scripts/restaurar.sh EN EL MISMO
#      contenedor; verifica contra la huella, login/API y un trabajo de cola. Mide el RTO.
#   4. Contenedor B (NUEVO, servidor limpio): instala, copia APP_KEY del respaldo, restaura el
#      backup de A y verifica igual. Mide el RTO de servidor nuevo.
#   5. Borra contenedores y volumenes (salvo con --mantener). La imagen base se conserva;
#      se borra con: docker rmi plataforma-base
#
# Solo usa contenedores propios (nombres plataforma-sim-*). No toca ninguna base del anfitrion.
# Requiere Docker. Salida: lineas con los tiempos medidos; el informe resumido va a
# scripts/pruebas-docker/ultimo-simulacro.txt.
set -uo pipefail
# Git Bash en Windows convertiria las rutas /var/... de docker exec/cp: se desactiva.
export MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL="*"

if [[ "${1:-}" == "--help" || "${1:-}" == "-h" ]]; then sed -n 2,19p "$0"; exit 0; fi
MANTENER=0; [[ "${1:-}" == "--mantener" ]] && MANTENER=1

AQUI="$(cd "$(dirname "$0")" && pwd)"
RAIZ="$(cd "${AQUI}/../.." && pwd)"
SALIDA="${AQUI}/ultimo-simulacro.txt"
TMP="${AQUI}/.tmp-simulacro-$$"
rm -rf "${TMP}"; mkdir -p "${TMP}"
TMPW="$(cygpath -m "${TMP}" 2>/dev/null || echo "${TMP}")"
A=plataforma-sim-a
B=plataforma-sim-b
: > "${SALIDA}"

log() { echo "$*" | tee -a "${SALIDA}"; }
t() { date +%s.%N; }
dif() { awk "BEGIN{printf \"%.1f\", $(date +%s.%N) - $1}"; }
en() { local c="$1"; shift; docker exec "$c" bash /prueba/dentro.sh "$@"; }

limpiar() {
    if [[ ${MANTENER} -eq 0 ]]; then docker rm -f "${A}" "${B}" >/dev/null 2>&1 || true; fi
    rm -rf "${TMP}"
}
trap limpiar EXIT

command -v docker >/dev/null || { echo "Falta Docker."; exit 1; }
docker image inspect plataforma-base >/dev/null 2>&1 \
    || docker build -q -t plataforma-base -f "${AQUI}/Dockerfile.base" "${AQUI}" >/dev/null || exit 1

# Copia de la aplicacion: solo lo que se despliega (sin .git, datos reales, secretos, node_modules).
(cd "${RAIZ}" && tar --exclude='scripts/pruebas-docker/ultimo-simulacro.txt' -cf "${TMP}/app.tar" app assets config database deploy routes scripts views composer.json composer.lock index.php .htaccess .env.example 2>/dev/null)
cp "${AQUI}/dentro.sh" "${TMP}/dentro.sh"

arrancar() {
    docker rm -f "$1" >/dev/null 2>&1 || true
    docker run -d --name "$1" plataforma-base sleep infinity >/dev/null
    docker exec "$1" mkdir -p /var/www/plataforma /prueba
    docker cp "${TMPW}/app.tar" "$1:/prueba/app.tar"
    docker cp "${TMPW}/dentro.sh" "$1:/prueba/dentro.sh"
    docker exec "$1" bash -c 'tar -xf /prueba/app.tar -C /var/www/plataforma && cd /var/www/plataforma && (composer install --no-dev -q >/dev/null 2>&1 || true); mkdir -p storage'
}

log "== Simulacro de recuperacion $(date '+%F %T') =="
log "--- Contenedor A: instalacion, datos, huella y backup ---"
arrancar "${A}"
T=$(t); en "${A}" instalar | tee -a "${SALIDA}"
en "${A}" cargar | tee -a "${SALIDA}"
en "${A}" huella | tee -a "${SALIDA}"
en "${A}" backup | tee -a "${SALIDA}"
FOTOS_ANTES=$(docker exec "${A}" bash -c 'find /var/www/plataforma/storage -type f -name "*.jpg" -o -type f -name "*.webp" -o -type f -name "*.png" | wc -l')
log "archivos de imagen en disco antes del desastre: ${FOTOS_ANTES}"

log "--- Desastre en A: se borran la BD y las fotos ---"
en "${A}" destruir | tee -a "${SALIDA}"
log "--- Restauracion EN EL MISMO contenedor (RTO = restaurar.sh + verificacion) ---"
T=$(t)
en "${A}" restaurar | tee -a "${SALIDA}"
log "RTO restauracion misma maquina (solo restaurar.sh + arranque de servicios): $(dif "$T") s"
en "${A}" verificar | tee -a "${SALIDA}"
log "RTO hasta verificado (misma maquina): $(dif "$T") s"

log "--- Contenedor B NUEVO: servidor limpio ---"
BK=$(docker exec "${A}" bash -c 'ls -d /var/backups/plataforma/*/ | tail -1')
docker cp "${A}:${BK%/}" "${TMPW}/backup" >/dev/null
docker cp "${A}:/tmp/huella.json" "${TMPW}/huella.json" >/dev/null
T=$(t)
arrancar "${B}"
en "${B}" instalar | tee -a "${SALIDA}"
docker exec "${B}" mkdir -p /var/backups/plataforma /tmp
docker cp "${TMPW}/backup" "${B}:/var/backups/plataforma/backup"
docker cp "${TMPW}/huella.json" "${B}:/tmp/huella.json"
# La APP_KEY del servidor nuevo debe ser la del respaldo (cifra las claves de API de la BD).
docker exec "${B}" bash -c 'cd /var/www/plataforma && K=$(grep "^APP_KEY=" /var/backups/plataforma/backup/env.respaldo) && sed -i "s#^APP_KEY=.*#${K}#" .env && grep -c "^APP_KEY=base64:" .env | sed "s/^/APP_KEY copiada del respaldo: /"' | tee -a "${SALIDA}"
# Fotos del contenedor nuevo: se parte de cero (setup.sh no crea actas).
en "${B}" restaurar /var/backups/plataforma/backup | tee -a "${SALIDA}"
en "${B}" verificar | tee -a "${SALIDA}"
log "RTO servidor nuevo (instalar + restaurar + verificar, sin aprovisionar la maquina): $(dif "$T") s"
log "== Fin =="
