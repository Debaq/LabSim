#!/bin/bash
# Tiempos del panel con la base fría: espera N s sin uso (por defecto 1200) y
# mide login, dashboard y Avance de los cursos 1 y 2. Las páginas que pasan de
# 2 s dejan su desglose en data/tiempos_lentos.log (consola.py leer tiempos_lentos.log).
# Uso: LABSIM_ADMIN_PASS=... scripts/carga/frio.sh [segundos]
set -e
B=https://tmeduca.org/labsim/backend/public/admin
J=$(mktemp); trap 'rm -f $J' EXIT
fmt='%{http_code} conn=%{time_connect} ttfb=%{time_starttransfer} total=%{time_total}\n'
sleep "${1:-1200}"
date -u
echo -n "login GET: "; curl -s -o /dev/null -c $J -b $J -w "$fmt" $B/login.php
echo -n "login POST: "; curl -s -o /dev/null -c $J -b $J -w "$fmt" --data-urlencode "username=${LABSIM_ADMIN_USER:-admin}" --data-urlencode "password=${LABSIM_ADMIN_PASS:?falta LABSIM_ADMIN_PASS}" $B/login.php
for p in dashboard.php "courses.php?id=1" "courses.php?id=1&tab=avance" "courses.php?id=2&tab=avance" dashboard.php; do
    echo -n "$p: "; curl -s --compressed -o /dev/null -c $J -b $J -w "$fmt" "$B/$p"
done
