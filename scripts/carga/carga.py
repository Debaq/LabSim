#!/usr/bin/env python3
"""Prueba de carga de LabSim: 200 alumnos simulados con la cuenta demo_curso_1.

Uso (ver scripts/carga/LEEME.md):
  python3 scripts/carga/preparar.py DIR        # token nuevo + DIR/token_crear.sql y DIR/limpiar.sql
  python3 scripts/consola.py script DIR/token_crear.sql
  LABSIM_ADMIN_PASS=... python3 -u scripts/carga/carga.py DIR
  python3 scripts/consola.py script DIR/limpiar.sql

Fases (en este orden, la más agresiva al final):
  1. inicio  : 200 alumnos abren la app en 10 s (sync completo, mis atenciones, bandeja, práctica libre).
  2. practico: 3 min de práctico; cada alumno sincroniza, sube logs y mira la bandeja cada ~60 s
               (los logs, 5 veces más seguido que la app real) y el docente abre el panel cada 20 s.
  3. estres  : peticiones seguidas con 10, 25, 50, 100 y 200 a la vez, 20 s cada escalón;
               se corta si fallan más del 10 %.
No toca: subir informes, acciones de atención ni el chat con IA (cuesta y cambia datos).
"""
import json
import random
import statistics
import sys
import threading
import time
from collections import Counter, defaultdict
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone

import os

import requests

BASE = "https://tmeduca.org/labsim/backend/public"
DIR = sys.argv[1]
TOKEN = open(f"{DIR}/token.txt").read().strip()
N = 200
TIMEOUT = 60

resultados = defaultdict(list)   # fase -> [(endpoint, segundos, código)]
candado = threading.Lock()


def anotar(fase, ep, t, cod):
    with candado:
        resultados[fase].append((ep, t, cod))


def pedir(s, fase, ep, metodo="GET", **kw):
    t0 = time.monotonic()
    try:
        r = s.request(metodo, BASE + ep, timeout=TIMEOUT, **kw)
        cod = r.status_code
        r.content
    except requests.RequestException as e:
        cod = type(e).__name__
    anotar(fase, ep.split("?")[0], time.monotonic() - t0, cod)
    return cod


def sesion_alumno():
    s = requests.Session()
    s.headers["Authorization"] = f"Bearer {TOKEN}"
    s.mount("https://", requests.adapters.HTTPAdapter(pool_connections=2, pool_maxsize=2))
    return s


def lote_logs():
    ahora = datetime.now(timezone.utc)
    return {"entries": [{"ts": (ahora - timedelta(seconds=150 - i)).strftime("%Y-%m-%d %H:%M:%S"),
                         "action": "prueba_carga",
                         "payload": {"i": i, "modulo": "audiometria", "frecuencia": 1000, "nivel": 40, "oido": "OD",
                                     "respuesta": bool(i % 2), "nota": "x" * 80}} for i in range(150)]}


def hace(seg):
    return (datetime.now(timezone.utc) - timedelta(seconds=seg)).strftime("%Y-%m-%d %H:%M:%S")


# ---------------------------------------------------------------- fase 1
def alumno_inicio(i):
    time.sleep(random.uniform(0, 10))
    s = sesion_alumno()
    pedir(s, "inicio", "/api/sync.php", params={"since": "1970-01-01 00:00:00"})
    pedir(s, "inicio", "/api/my_attendances.php")
    pedir(s, "inicio", "/api/inbox.php")
    pedir(s, "inicio", "/api/practica.php")


# ---------------------------------------------------------------- fase 2
FIN_PRACTICO = None


def alumno_practico(i):
    s = sesion_alumno()
    time.sleep(random.uniform(0, 60))
    while time.monotonic() < FIN_PRACTICO:
        pedir(s, "practico", "/api/sync.php", params={"since": hace(90)})
        pedir(s, "practico", "/api/logs_batch.php", "POST", json=lote_logs())
        pedir(s, "practico", "/api/inbox.php")
        time.sleep(random.uniform(50, 70))


def docente_practico():
    s = requests.Session()
    pedir(s, "login_docente", "/admin/login.php")
    pedir(s, "login_docente", "/admin/login.php", "POST", data={"username": os.environ.get("LABSIM_ADMIN_USER", "admin"), "password": os.environ["LABSIM_ADMIN_PASS"]})
    while time.monotonic() < FIN_PRACTICO:
        for ep in ("/admin/dashboard.php", "/admin/courses.php?id=1&tab=avance", "/admin/courses.php?id=2&tab=avance"):
            pedir(s, "panel_docente", ep)
        time.sleep(20)


# ---------------------------------------------------------------- fase 3
def estres(conc, seg=20):
    fase = f"estres_{conc}"
    fin = time.monotonic() + seg

    def bucle(_):
        s = sesion_alumno()
        eps = ["/api/sync.php", "/api/my_attendances.php", "/api/inbox.php"]
        k = random.randrange(3)
        while time.monotonic() < fin:
            ep = eps[k % 3]
            k += 1
            pedir(s, fase, ep, params={"since": hace(90)} if ep == "/api/sync.php" else None)

    with ThreadPoolExecutor(conc) as ex:
        list(ex.map(bucle, range(conc)))
    return fase


# ---------------------------------------------------------------- informe
def resumen(fase, dur=None):
    filas = resultados[fase]
    if not filas:
        return f"{fase}: sin datos"
    ts = sorted(t for _, t, _ in filas)
    cods = Counter(c for _, _, c in filas)
    ok = sum(v for c, v in cods.items() if c in (200, 302))
    q = lambda p: ts[min(len(ts) - 1, int(p * len(ts)))]
    linea = (f"{fase:16s} n={len(filas):5d} ok={100 * ok / len(filas):5.1f}% "
             f"p50={statistics.median(ts):6.2f}s p95={q(0.95):6.2f}s max={ts[-1]:6.2f}s")
    if dur:
        linea += f" {len(filas) / dur:5.1f} pet/s"
    malos = {str(c): v for c, v in cods.items() if c not in (200, 302)}
    if malos:
        linea += f" fallos={malos}"
    por_ep = defaultdict(list)
    for ep, t, _ in filas:
        por_ep[ep].append(t)
    det = "\n".join(f"    {ep:38s} n={len(v):4d} p50={statistics.median(v):6.2f}s max={max(v):6.2f}s" for ep, v in sorted(por_ep.items()))
    return linea + "\n" + det


def tasa_error(fase):
    filas = resultados[fase]
    return sum(1 for _, _, c in filas if c not in (200, 302)) / max(1, len(filas))


def main():
    print("inicio", datetime.now(timezone.utc).strftime("%H:%M:%S UTC"), flush=True)
    s = sesion_alumno()
    r = s.get(BASE + "/api/my_attendances.php", timeout=30)
    if r.status_code != 200:
        print("el token no sirve:", r.status_code, r.text[:200])
        return

    t0 = time.monotonic()
    with ThreadPoolExecutor(N) as ex:
        list(ex.map(alumno_inicio, range(N)))
    print(resumen("inicio", time.monotonic() - t0), flush=True)
    if tasa_error("inicio") > 0.10:
        print("corto: más del 10 % de fallos al inicio")
        return

    global FIN_PRACTICO
    FIN_PRACTICO = time.monotonic() + 180
    t0 = time.monotonic()
    with ThreadPoolExecutor(N + 1) as ex:
        ex.submit(docente_practico)
        list(ex.map(alumno_practico, range(N)))
    dur = time.monotonic() - t0
    print(resumen("practico", dur), flush=True)
    print(resumen("panel_docente"), flush=True)
    if tasa_error("practico") > 0.10:
        print("corto: más del 10 % de fallos en el práctico")
        return

    for conc in (10, 25, 50, 100, 200):
        time.sleep(5)
        t0 = time.monotonic()
        fase = estres(conc)
        print(resumen(fase, time.monotonic() - t0), flush=True)
        if tasa_error(fase) > 0.10:
            print(f"corto en {conc} a la vez: más del 10 % de fallos")
            break
    print("fin", datetime.now(timezone.utc).strftime("%H:%M:%S UTC"))
    with open(f"{DIR}/resultados.json", "w") as f:
        json.dump({k: v for k, v in resultados.items()}, f)


if __name__ == "__main__":
    main()
