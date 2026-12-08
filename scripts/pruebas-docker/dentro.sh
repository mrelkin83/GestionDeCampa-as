#!/bin/bash
# Pasos del simulacro de recuperacion que se ejecutan DENTRO del contenedor (Ubuntu 24.04).
# Lo invoca simulacro-recuperacion.sh con `docker exec`; no esta pensado para usarse a mano.
#
#   dentro.sh instalar      setup.sh sobre la aplicacion de /var/www/plataforma
#   dentro.sh cargar        escenario sintetico + actas con foto real por HTTP
#   dentro.sh huella        guarda la huella (conteos, CRC, fotos) en /tmp/huella.json
#   dentro.sh backup        scripts/backup.sh
#   dentro.sh destruir      borra la BD y las fotos
#   dentro.sh restaurar [DIR] [--clave-desde=ruta]   restaura (y copia APP_KEY antes si se indica)
#   dentro.sh verificar     compara contra /tmp/huella.json, login/API y worker
set -uo pipefail

APP=/var/www/plataforma
BD=plataforma_carga
cd "$APP" 2>/dev/null || true

arrancar_mysql() {
    service mysql start >/dev/null 2>&1 || (mysqld_safe >/dev/null 2>&1 &)
    for _ in $(seq 1 60); do mysqladmin ping >/dev/null 2>&1 && return 0; sleep 1; done
    echo "MySQL no arranco"; return 1
}

servidor_http() {
    pkill -f "php -S 127.0.0.1:8000" >/dev/null 2>&1 || true
    (cd "$APP" && php -S 127.0.0.1:8000 -t "$APP" index.php >/tmp/srv.log 2>&1 &)
    sleep 2
}

case "${1:-}" in
instalar)
    arrancar_mysql || exit 1
    export APP_URL=http://localhost:8000 DB_DATABASE=$BD DB_USERNAME=plataforma MYSQL_ROOT_DEFAULTS=/etc/mysql/debian.cnf
    export ADMIN_NOMBRE="Admin Prueba" ADMIN_EMAIL=admin@prueba.test ADMIN_PASSWORD='ClaveSegura#2026' ADMIN_DOCUMENTO=1000000001
    t0=$(date +%s)
    bash scripts/setup.sh > /tmp/setup.log 2>&1; rc=$?
    echo "setup.sh salida=$rc en $(( $(date +%s) - t0 )) s"
    [ $rc -eq 0 ] || tail -20 /tmp/setup.log
    exit $rc
    ;;
cargar)
    arrancar_mysql || exit 1
    php scripts/generar-escenario-nacional.php --bd=$BD --sin-esquema --mesas=2000 --puestos=200 --testigos=2000 \
        --pct-actas=30 --pct-validadas=50 --tokens=400 > /tmp/generar.log 2>&1 || { tail -20 /tmp/generar.log; exit 1; }
    tail -3 /tmp/generar.log
    # Foto JPEG real (GD) para que haya archivos en disco con su hash.
    php -r '$i=imagecreatetruecolor(1200,1600); $b=imagecolorallocate($i,250,250,250); imagefill($i,0,0,$b);
        for($k=0;$k<400;$k++){ imagestring($i,3,mt_rand(0,1100),mt_rand(0,1580),(string)mt_rand(0,999),imagecolorallocate($i,mt_rand(0,120),mt_rand(0,120),mt_rand(0,120))); }
        imagejpeg($i,"/tmp/acta.jpg",80);'
    servidor_http
    php scripts/carga-http.php --url=http://127.0.0.1:8000 --modo=envios --envios=150 --concurrencia=4 \
        --foto=/tmp/acta.jpg --etiqueta=simulacro > /tmp/carga.log 2>&1
    php -r '$j=json_decode(substr(file_get_contents("/tmp/carga.log"),strpos(file_get_contents("/tmp/carga.log"),"{")),true); echo "envios con foto: ",json_encode($j["global"]["estados"] ?? $j)," actas_creadas=",$j["actas_creadas"] ?? "?","\n";'
    mysql -N -e "SELECT COUNT(*) FROM $BD.precount_evidence WHERE imagen_url <> 'pendiente' AND hash_imagen IS NOT NULL" | sed 's/^/evidencias con archivo (candidatas): /'
    ;;
huella)
    php scripts/huella-recuperacion.php --fotos > /tmp/huella.json && php -r '$j=json_decode(file_get_contents("/tmp/huella.json"),true); echo count($j["tablas"])," tablas, ",array_sum(array_column($j["tablas"],"filas"))," filas, ",count($j["triggers"])," triggers, fotos ",json_encode($j["fotos"]),"\n";'
    ;;
backup)
    export BACKUP_DIR=/var/backups/plataforma
    t0=$(date +%s.%N)
    bash scripts/backup.sh > /tmp/backup.log 2>&1; rc=$?
    echo "backup.sh salida=$rc en $(awk "BEGIN{printf \"%.1f\", $(date +%s.%N) - $t0}") s"
    tail -5 /tmp/backup.log
    ls -la "$(ls -d /var/backups/plataforma/*/ | tail -1)"
    exit $rc
    ;;
destruir)
    pkill -f "php -S 127.0.0.1:8000" >/dev/null 2>&1 || true
    ACTAS=$(php -r 'require "app/Core/Autoloader.php"; (new App\Core\Autoloader())->addNamespace("App","app")->addFile("app/Support/helpers.php")->register(); App\Core\App::boot(getcwd()); echo App\Services\ActaAlmacen::directorio();' 2>/dev/null)
    echo "directorio de fotos: ${ACTAS:-?}"
    mysql -e "DROP DATABASE IF EXISTS $BD"
    [ -n "${ACTAS:-}" ] && [ -d "$ACTAS" ] && find "$ACTAS" -type f -delete
    echo "fotos restantes: $(find "${ACTAS:-/nonexistent}" -type f 2>/dev/null | wc -l); BD existe: $(mysql -N -e "SHOW DATABASES LIKE '$BD'" | wc -l)"
    ;;
restaurar)
    shift
    DIR="${1:-$(ls -d /var/backups/plataforma/*/ | tail -1)}"
    arrancar_mysql || exit 1
    t0=$(date +%s.%N)
    bash scripts/restaurar.sh "$DIR" --si-estoy-seguro > /tmp/restaurar.log 2>&1; rc=$?
    echo "restaurar.sh salida=$rc en $(awk "BEGIN{printf \"%.1f\", $(date +%s.%N) - $t0}") s"
    tail -8 /tmp/restaurar.log
    exit $rc
    ;;
verificar)
    arrancar_mysql || exit 1
    echo "--- huella (conteos, CRC por tabla, triggers, SHA-256 de fotos) ---"
    php scripts/huella-recuperacion.php --fotos --comparar=/tmp/huella.json; rc=$?
    servidor_http
    echo "--- login y API ---"
    php -r '
      $post=function($u,$d,$h=[]){return stream_context_create(["http"=>["method"=>"POST","header"=>implode("\r\n",array_merge(["Content-Type: application/json","Accept: application/json"],$h)),"content"=>json_encode($d),"ignore_errors"=>true]]);};
      $r=file_get_contents("http://127.0.0.1:8000/api/auth/login",false,$post("",["email"=>"admin@prueba.test","password"=>"ClaveSegura#2026"]));
      $j=json_decode($r,true); $t=$j["data"]["token"]??$j["token"]??null; echo "login: ",$http_response_header[0]," ",$t?"token":"SIN TOKEN","\n";
      if($t){ $c=stream_context_create(["http"=>["header"=>"Authorization: Bearer $t\r\nAccept: application/json","ignore_errors"=>true]]);
        foreach(["/api/auth/me","/api/preconteo/elecciones"] as $u){ file_get_contents("http://127.0.0.1:8000".$u,false,$c); echo $u,": ",$http_response_header[0],"\n"; } }'
    echo "--- workers: un trabajo de cola atendido por worker.php ---"
    REC=$(mysql -N -e "SELECT id FROM $BD.precount_records ORDER BY id LIMIT 1")
    php -r 'require "app/Core/Autoloader.php"; (new App\Core\Autoloader())->addNamespace("App","app")->addFile("app/Support/helpers.php")->register(); App\Core\App::boot(getcwd()); echo "job ", App\Core\Queue::push("preconteo:recalcular-agregados", ["record_id"=>(int) $argv[1]], "default"), " encolado
";' "$REC" 2>&1 | head -3
    echo "pendientes antes: $(mysql -N -e "SELECT COUNT(*) FROM $BD.jobs WHERE queue='default'")"
    timeout 60 php scripts/worker.php --cola=default --una-pasada 2>&1 | tail -3
    echo "pendientes despues: $(mysql -N -e "SELECT COUNT(*) FROM $BD.jobs WHERE queue='default'")"
    exit $rc
    ;;
*)
    sed -n 2,13p "$0"
    exit 2
    ;;
esac
