#!/usr/bin/env bash
# Capturas del PANEL DEL DOCENTE (labsim_backend/public/admin/) para el manual,
# con datos INVENTADOS. Reproducible:
#
#   docs/manual/capturas/capturar_docente.sh [directorio de trabajo] [puerto]
#
# Variables opcionales:
#   LABSIM_SOLO=nombre1,nombre2   saca solo esas capturas (sin .png)
#   LABSIM_REUSAR=1               reutiliza un directorio de trabajo ya sembrado
#                                 (no vuelve a copiar ni a sembrar)
#   LABSIM_CAPTURAS_SALIDA=dir    cambia la carpeta de salida
#
# Qué hace:
#   1. Copia labsim_backend a un directorio de trabajo NUEVO (sin base, sin
#      config, sin informes): nunca toca la base de producción ni el
#      labsim_backend del repo.
#   2. Siembra con sembrar_portal.php (curso, alumna Valentina Rojas, cinco
#      atenciones) y con sembrar_docente.php (más alumnos, citas, objetivos,
#      programa, bandeja, OSCE...) dentro de un contenedor php:7.4-cli -- el
#      PHP del sistema no trae pdo_sqlite y el hosting corre 7.4.
#   3. Agrega a la COPIA public/fake_login_admin.php (abre la sesión de la
#      docente como login.php, sin contraseña). Solo existe en la copia.
#   4. Levanta el servidor PHP en un contenedor, saca las capturas con
#      capturar_docente.py (Chromium headless por DevTools) y lo detiene.
#
# Salida: docs/manual/img/docente/*.png y el informe de cierre de ejemplo
# (PDF) en web/sitio/conoce/ejemplos/ (ver capturar_docente.py).
# Requiere: podman, chromium, pdftoppm, magick, python3 con "websockets".
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
# El backend vive en su propio repo (Debaq/labsim-backend), al lado de este.
BACKEND="${LABSIM_BACKEND:-$(cd "$REPO/../labsim-backend" 2>/dev/null && pwd)}"
[ -d "$BACKEND/public" ] || { echo "No encuentro el backend: clona Debaq/labsim-backend junto a este repo o define LABSIM_BACKEND" >&2; exit 1; }
CAPTURAS="$REPO/docs/manual/capturas"
SALIDA="${LABSIM_CAPTURAS_SALIDA:-$REPO/docs/manual/img/docente}"
TRABAJO="${1:-$(mktemp -d "${TMPDIR:-/tmp}/labsim_docente.XXXXXX")}"
PUERTO="${2:-8796}"
IMAGEN="docker.io/library/php:7.4-cli"
NOMBRE="labsim-docente-manual-$PUERTO"

if [ -z "${LABSIM_REUSAR:-}" ]; then
    if [ -e "$TRABAJO/data/labsim.sqlite" ]; then
        echo "Ya hay una base en $TRABAJO: usa un directorio nuevo." >&2
        exit 1
    fi
    mkdir -p "$TRABAJO"
    echo "Copia de trabajo: $TRABAJO"

    rsync -a \
        --exclude 'data/*.sqlite*' --exclude 'config/config.php' \
        --exclude 'data/reports/*' --exclude 'data/patient_photos/*' \
        "$BACKEND/" "$TRABAJO/"

    cat > "$TRABAJO/config/config.php" <<'PHP'
<?php
return [
    'db' => ['path' => __DIR__ . '/../data/labsim.sqlite'],
    'sync_poll_seconds' => 15,
    'lti_jwks_cache_seconds' => 3600,
    'pairing_code_ttl_seconds' => 300,
];
PHP
    mkdir -p "$TRABAJO/_manual"
    cp "$CAPTURAS/sembrar_portal.php" "$CAPTURAS/sembrar_docente.php" "$CAPTURAS/casos_demo.json" "$TRABAJO/_manual/"
    SEMBRADO="$(podman run --rm -v "$TRABAJO:/app:Z" -w /app "$IMAGEN" \
        php _manual/sembrar_portal.php /app /app/_manual/casos_demo.json | tail -1)"
    echo "$SEMBRADO" > "$TRABAJO/_manual/portal.json"
    DOCENTE="$(podman run --rm -v "$TRABAJO:/app:Z" -w /app "$IMAGEN" \
        php _manual/sembrar_docente.php /app /app/_manual/casos_demo.json /app/_manual/portal.json)"
    echo "$DOCENTE" | tail -1 > "$TRABAJO/_manual/docente.json"
    echo "Sembrado: $(cat "$TRABAJO/_manual/docente.json" | head -c 300)..."

    # Fotos de otoscopía (JPEG: el php:7.4-cli no trae GD para el webp).
    mkdir -p "$TRABAJO/data/otoscopia_photos"
    for lado in od oi; do
        for caso in 33 34 36 37; do
            magick "$CAPTURAS/otoscopia/$lado.webp" -quality 90 "$TRABAJO/data/otoscopia_photos/${caso}_${lado}_0.jpg"
        done
    done

    # Base de otoscopías (las filas las siembra sembrar_docente.php).
    mkdir -p "$TRABAJO/data/otoscopia_biblioteca"
    for i in 1 2 3 4 5 6; do
        if [ $((i % 2)) = 1 ]; then cp "$CAPTURAS/otoscopia/od.webp" "$TRABAJO/data/otoscopia_biblioteca/$i.webp"
        else cp "$CAPTURAS/otoscopia/oi.webp" "$TRABAJO/data/otoscopia_biblioteca/$i.webp"; fi
    done
    cp "$CAPTURAS/fake_login_admin.php" "$CAPTURAS/fake_lti_docente.php" "$TRABAJO/public/"
fi

podman rm -f "$NOMBRE" >/dev/null 2>&1 || true
podman run -d --name "$NOMBRE" --network host -v "$TRABAJO:/app:Z" -w /app "$IMAGEN" \
    php -S "127.0.0.1:$PUERTO" -t public >/dev/null
trap 'podman rm -f "$NOMBRE" >/dev/null 2>&1 || true' EXIT
for _ in $(seq 1 50); do
    curl -fs -o /dev/null "http://127.0.0.1:$PUERTO/admin/login.php" && break
    sleep 0.2
done

mkdir -p "$SALIDA"
python3 "$CAPTURAS/capturar_docente.py" "http://127.0.0.1:$PUERTO" "$SALIDA" "$TRABAJO/_chromium" "$TRABAJO/_manual/docente.json" "$TRABAJO"
# Las tres capturas de la app (sesión de docente): sin servidor, con el entorno micromamba "labsim"
# (necesita PySide6 y pyqtgraph; ver capturar_app_docente.py).
APP_PY="${LABSIM_PYTHON:-$HOME/micromamba/envs/labsim/bin/python}"
if [ -x "$APP_PY" ]; then
    LABSIM_CAPTURAS_SALIDA="$SALIDA" "$APP_PY" "$CAPTURAS/capturar_app_docente.py" | grep png || true
else
    echo "Sin $APP_PY: faltan las capturas app-*.png (correr capturar_app_docente.py a mano)." >&2
fi
echo "Listo: $SALIDA"
