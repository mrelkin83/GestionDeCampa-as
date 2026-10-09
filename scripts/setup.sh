#!/usr/bin/env bash
#
# Puesta en marcha de la plataforma.
#
# Sustituye al script del stack anterior, que levantaba cinco
# aplicaciones con Docker, PostgreSQL y Redis. Ahora hace falta PHP 8.2 o
# superior y MySQL 8; nada mas.
#
#   bash scripts/setup.sh
#
set -euo pipefail

cd "$(dirname "$0")/.."

echo "==> Comprobando requisitos"
command -v php >/dev/null || { echo "Falta PHP 8.2 o superior."; exit 1; }
command -v mysql >/dev/null || echo "Aviso: no se encontro el cliente de mysql; crea la base a mano."

php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || { echo "Se necesita PHP 8.2 o superior."; exit 1; }

for extension in pdo_mysql mbstring json curl gd; do
    php -m | grep -qi "^${extension}$" || echo "Aviso: falta la extension de PHP '${extension}'."
done

echo "==> Configuracion"
if [ ! -f .env ]; then
    cp .env.example .env
    echo "    .env creado desde el ejemplo: ajusta las credenciales de MySQL."
fi

echo "==> Base de datos"
DB_NAME="$(grep -E '^DB_DATABASE=' .env | cut -d= -f2-)"
DB_USER="$(grep -E '^DB_USERNAME=' .env | cut -d= -f2-)"

if command -v mysql >/dev/null; then
    mysql -u "${DB_USER}" -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    mysql -u "${DB_USER}" "${DB_NAME}" < database/schema.sql
    mysql -u "${DB_USER}" "${DB_NAME}" < database/seeds/01_roles_permissions.sql
    echo "    Esquema y semillas aplicados."
fi

echo "==> Dependencias de PHP (dompdf y PhpSpreadsheet, para los reportes)"
if command -v composer >/dev/null; then
    composer install --no-dev --no-interaction
else
    echo "    Composer no esta instalado. La aplicacion arranca igual;"
    echo "    sin vendor/ solo dejan de funcionar los reportes en PDF y Excel."
fi

echo "==> Permisos de escritura"
mkdir -p storage/{logs,cache,uploads,reportes}
chmod -R 775 storage 2>/dev/null || true

echo
echo "Listo. Para levantar el servidor de desarrollo:"
echo "    php -S localhost:8000"
echo
echo "Y en otra terminal, el proceso trabajador de la cola:"
echo "    php scripts/worker.php"
echo
echo "Si vas a editar las vistas, recompila el CSS con:  npm install && npm run css"
