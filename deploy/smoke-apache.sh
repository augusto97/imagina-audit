#!/bin/bash
# Prueba de humo del paquete en un Apache real, con sus .htaccess: el servidor
# de desarrollo de PHP los ignora y no ve los fallos que salen ahí.
#
#   bash deploy/smoke-apache.sh [carpeta del paquete]   (por defecto deploy/output)
#
# Necesita apache2 y libapache2-mod-php. No toca la carpeta: trabaja en una copia.
set -u
SRC="$(cd "${1:-$(dirname "$0")/output}" && pwd)"
PORT="${SMOKE_PORT:-8931}"; BASE="http://127.0.0.1:$PORT"
MODS="${APACHE_MODULES:-/usr/lib/apache2/modules}"
PHPMOD="$(ls "$MODS"/libphp*.so 2>/dev/null | tail -1)"
[ -n "$PHPMOD" ] || { echo "Falta libapache2-mod-php"; exit 2; }

T="$(mktemp -d /var/tmp/imagina-smoke.XXXXXX)"
trap 'apache2 -f "$T/httpd.conf" -k stop 2>/dev/null; sleep 1; rm -rf "$T"' EXIT
mkdir -p "$T/site" "$T/run" "$T/data"; cp -a "$SRC/." "$T/site/"
printf 'APP_ENV=production\nDB_DRIVER=sqlite\nDB_SQLITE_PATH=%s/data/audit.db\n' "$T" > "$T/site/.env"
chmod 755 "$T"; [ "$(id -u)" = 0 ] && chown -R www-data:www-data "$T"
{
  printf 'ServerRoot "%s"\nServerName 127.0.0.1\nListen 127.0.0.1:%s\nPidFile "%s/run/httpd.pid"\nErrorLog "%s/run/error.log"\nMutex "file:%s/run"\n' "$T" "$PORT" "$T" "$T" "$T"
  [ "$(id -u)" = 0 ] && printf 'User www-data\nGroup www-data\n'
  for m in mpm_prefork authz_core authz_host dir mime rewrite headers expires alias filter deflate setenvif env access_compat; do
    [ -f "$MODS/mod_$m.so" ] && printf 'LoadModule %s_module "%s/mod_%s.so"\n' "$m" "$MODS" "$m"
  done
  printf 'LoadModule php_module "%s"\nTypesConfig /etc/mime.types\nDocumentRoot "%s/site"\nDirectoryIndex index.html index.php\n' "$PHPMOD" "$T"
  printf '<Directory "%s/site">\n  AllowOverride All\n  Options FollowSymLinks\n  Require all granted\n</Directory>\n<FilesMatch "\\.php$">\n  SetHandler application/x-httpd-php\n</FilesMatch>\n' "$T"
} > "$T/httpd.conf"
apache2 -f "$T/httpd.conf" -k start || { cat "$T/run/error.log"; exit 2; }
for _ in $(seq 20); do curl -s --noproxy '*' -o /dev/null "$BASE/" && break; sleep 0.25; done

FAIL=0
ok()   { echo "  ok    $1"; }
bad()  { echo "  FALLA $1"; FAIL=1; }
is()   { [ "$2" = "$3" ] && ok "$1" || bad "$1 (esperado $3, llegó $2)"; }
code() { curl -s --noproxy '*' -o /dev/null -w '%{http_code}' "$@"; }
head_() { curl -s --noproxy '*' -D - -o /dev/null "$@" | tr -d '\r'; }
ID=00000000-0000-4000-8000-000000000000

echo "Paquete $(cat "$SRC/VERSION") en Apache:"
is "la portada abre" "$(code "$BASE/")" 200
is "una ruta de la app abre" "$(code "$BASE/admin/leads")" 200
is "el enlace de un informe abre" "$(code "$BASE/results/$ID")" 200
curl -s --noproxy '*' "$BASE/results/$ID" | grep -q '<script' && ok "el informe trae la app" || bad "el informe no trae la app"
is "el informe no bloquea sus propios scripts" "$(head_ "$BASE/results/$ID" | grep -ci "^content-security-policy:.*default-src 'none'")" 0
is "la API responde a otros dominios con una sola cabecera" "$(head_ -H 'Origin: https://otro.example' "$BASE/api/config.php" | grep -ci '^access-control-allow-origin:')" 1
is "permiso previo (OPTIONS) del widget" "$(code -X OPTIONS -H 'Origin: https://otro.example' -H 'Access-Control-Request-Method: POST' -H 'Access-Control-Request-Headers: content-type' "$BASE/api/audit.php")" 204
is "el permiso previo trae una sola cabecera" "$(head_ -X OPTIONS -H 'Origin: https://otro.example' "$BASE/api/audit.php" | grep -ci '^access-control-allow-origin:')" 1
is "la API sin extensión funciona" "$(code "$BASE/api/health")" 200
for p in .env lib/Database.php config/env.php database/migrations/0001_initial.sql cache/x.json logs/app.log data/audit.db storage/x; do
  c="$(code "$BASE/$p")"; case "$c" in 403|404) ok "/$p no se descarga";; *) bad "/$p responde $c";; esac
done
[ "$FAIL" = 0 ] && echo "Todo bien." || { echo "--- error.log"; tail -20 "$T/run/error.log"; }
exit $FAIL
