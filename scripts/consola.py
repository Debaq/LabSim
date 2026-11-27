#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Cliente de la consola remota del backend (api/consola.php).

El token se genera en el panel (Datos e IA -> Consola remota) y vence solo.
Lee LABSIM_CONSOLA_URL y LABSIM_CONSOLA_TOKEN de --env, del entorno o de
~/.config/labsim/consola.env (lo escribe scripts/labsim_token.sh).

    consola.py ping
    consola.py sql "SELECT id, username FROM users WHERE role = ?" -p '["student"]'
    consola.py script cambios.sql          (o "-" para stdin; una transaccion)
    consola.py esquema
    consola.py backup
    consola.py archivos tickets
    consola.py leer tickets/ticket_3.log.gz [-o salida]
    consola.py otoscopia 41 oi 0 foto.jpg [--recorte x,y,lado]   (fase 0 = la unica o la primera)
    consola.py rostro 41 cara.png [--persona id] [--recorte x,y,lado]
    consola.py biblioteca foto.jpg --nombre banco/ruta.jpg [--clase normal] [--notas texto]
                                           (a la base de otoscopias, sin clasificar)
    consola.py revocar                     (corta el token y borra el archivo)

Solo stdlib: no depende del entorno de la app.
"""
import argparse
import base64
import json
import os
import sys
import urllib.error
import urllib.request
from pathlib import Path

ENV_POR_DEFECTO = Path.home() / ".config" / "labsim" / "consola.env"


def _cargar_env(ruta: str | None) -> tuple[str, str, str | None]:
    valores = dict(os.environ)
    if not ruta and "LABSIM_CONSOLA_TOKEN" not in valores and ENV_POR_DEFECTO.is_file():
        ruta = str(ENV_POR_DEFECTO)
    if ruta:
        for linea in Path(ruta).read_text(encoding="utf-8").splitlines():
            if "=" in linea and not linea.lstrip().startswith("#"):
                k, v = linea.split("=", 1)
                valores[k.strip()] = v.strip()
    url = valores.get("LABSIM_CONSOLA_URL", "")
    token = valores.get("LABSIM_CONSOLA_TOKEN", "")
    if not url or not token:
        sys.exit("Sin token: correr scripts/labsim_token.sh <token> (o --env / entorno)")
    return url, token, ruta


def _llamar(url: str, token: str, cuerpo: dict) -> dict:
    req = urllib.request.Request(
        url,
        data=json.dumps(cuerpo).encode("utf-8"),
        headers={"Authorization": f"Bearer {token}", "Content-Type": "application/json"},
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=150) as resp:
            return json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError as e:
        texto = e.read().decode("utf-8", "replace")
        try:
            texto = json.loads(texto).get("error", texto)
        except ValueError:
            pass
        sys.exit(f"HTTP {e.code}: {texto}")


def _tabla(columnas: list, filas: list, ancho_max: int) -> str:
    def celda(v) -> str:
        s = "NULL" if v is None else str(v)
        s = s.replace("\n", "\\n")
        return s if len(s) <= ancho_max else s[: ancho_max - 1] + "…"

    texto = [[celda(c) for c in columnas]] + [[celda(v) for v in f] for f in filas]
    anchos = [max(len(f[i]) for f in texto) for i in range(len(columnas))]
    lineas = [" | ".join(v.ljust(anchos[i]) for i, v in enumerate(f)) for f in texto]
    lineas.insert(1, "-+-".join("-" * a for a in anchos))
    return "\n".join(lineas)


def _texto_de_html(html_txt: str) -> str:
    """El texto de una pagina, sin scripts ni estilos, una linea por bloque."""
    from html.parser import HTMLParser

    class _P(HTMLParser):
        BLOQUES = {"p", "div", "li", "tr", "h1", "h2", "h3", "h4", "summary", "br", "table", "section", "ul", "ol"}

        def __init__(self):
            super().__init__()
            self.partes, self.saltar = [], 0

        def handle_starttag(self, tag, attrs):
            if tag in ("script", "style"):
                self.saltar += 1
            elif tag in self.BLOQUES:
                self.partes.append("\n")
            elif tag in ("td", "th"):
                self.partes.append(" | ")

        def handle_endtag(self, tag):
            if tag in ("script", "style"):
                self.saltar -= 1

        def handle_data(self, data):
            if not self.saltar:
                self.partes.append(data)

    p = _P()
    p.feed(html_txt)
    lineas = [" ".join(l.split()) for l in "".join(p.partes).split("\n")]
    return "\n".join(l for l in lineas if l)


def main() -> None:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--env", help="archivo con LABSIM_CONSOLA_URL y LABSIM_CONSOLA_TOKEN")
    ap.add_argument("--json", action="store_true", help="respuesta cruda en JSON")
    ap.add_argument("--ancho", type=int, default=80, help="ancho maximo de celda en la tabla")
    sub = ap.add_subparsers(dest="cmd", required=True)
    s = sub.add_parser("sql")
    s.add_argument("sql")
    s.add_argument("-p", "--params", default="[]", help="JSON: lista para ?, objeto para :nombre")
    s = sub.add_parser("script")
    s.add_argument("archivo", help="archivo .sql o - para stdin")
    for nombre in ("ping", "esquema", "backup", "revocar"):
        sub.add_parser(nombre)
    s = sub.add_parser("archivos")
    s.add_argument("ruta", nargs="?", default="")
    s = sub.add_parser("leer")
    s.add_argument("ruta")
    s.add_argument("-o", "--salida", help="guardar en archivo en vez de imprimir")
    # Fotos: por el mismo camino que el panel. Sin recorte, el cuadrado
    # centrado mas grande de la imagen.
    s = sub.add_parser("otoscopia", help="sube la foto de otoscopia de un oido y fase")
    s.add_argument("case_id")
    s.add_argument("side", choices=("od", "oi"))
    s.add_argument("fase", type=int)
    s.add_argument("imagen")
    s.add_argument("--recorte", help="x,y,lado en pixeles de la imagen")
    s = sub.add_parser("rostro", help="sube la cara de una persona de la sala (sin --persona, el paciente)")
    s.add_argument("case_id")
    s.add_argument("imagen")
    s.add_argument("--persona", default="")
    s.add_argument("--recorte", help="x,y,lado en pixeles de la imagen")
    s = sub.add_parser("biblioteca", help="agrega una foto a la base de otoscopias (entra sin clasificar)")
    s.add_argument("imagen")
    s.add_argument("--nombre", required=True, help="identifica la foto; si ya esta en la base no se sube de nuevo")
    s.add_argument("--clase", default="", help="tipo: normal, perforacion, cerumen, oma, ome, ...")
    s.add_argument("--notas", default="")
    s = sub.add_parser("pagina", help="una pagina del panel (admin/...) o del portal del alumno (student/...), armada en el servidor")
    s.add_argument("ruta", help='p. ej. "admin/chat_detail.php?appointment_id=178&student_id=15"')
    s.add_argument("--alumno", type=int, default=0, help="id del alumno, para student/")
    s.add_argument("-o", "--salida", help="guardar el HTML (con los estilos del sitio enlazados) en vez de imprimir el texto")
    a = ap.parse_args()

    url, token, ruta_env = _cargar_env(a.env)
    if a.cmd == "sql":
        cuerpo = {"sql": a.sql, "params": json.loads(a.params)}
    elif a.cmd == "script":
        texto = sys.stdin.read() if a.archivo == "-" else Path(a.archivo).read_text(encoding="utf-8")
        cuerpo = {"script": texto}
    elif a.cmd in ("archivos", "leer"):
        cuerpo = {"accion": a.cmd, "ruta": a.ruta}
    elif a.cmd in ("otoscopia", "rostro"):
        cuerpo = {"accion": "foto", "tipo": a.cmd, "case_id": a.case_id,
                  "imagen": base64.b64encode(Path(a.imagen).read_bytes()).decode("ascii")}
        if a.cmd == "otoscopia":
            cuerpo.update(side=a.side, fase=a.fase)
        else:
            cuerpo["persona"] = a.persona
        if a.recorte:
            cuerpo["recorte"] = [float(v) for v in a.recorte.split(",")]
    elif a.cmd == "pagina":
        cuerpo = {"accion": "pagina", "ruta": a.ruta, "alumno": a.alumno}
    elif a.cmd == "biblioteca":
        cuerpo = {"accion": "foto", "tipo": "biblioteca", "nombre": a.nombre, "clase": a.clase, "notas": a.notas,
                  "imagen": base64.b64encode(Path(a.imagen).read_bytes()).decode("ascii")}
    else:
        cuerpo = {"accion": a.cmd}
    r = _llamar(url, token, cuerpo)

    if a.json:
        print(json.dumps(r, ensure_ascii=False, indent=2))
    elif a.cmd == "sql" and r.get("columnas"):
        print(_tabla(r["columnas"], r["filas"], a.ancho))
        extra = " (truncado)" if r.get("truncado") else ""
        print(f"\n{r['n']} fila(s){extra}, {r['ms']} ms")
    elif a.cmd in ("sql", "script"):
        print(f"{r['cambios']} fila(s) modificada(s), {r['ms']} ms")
    elif a.cmd == "revocar":
        if ruta_env == str(ENV_POR_DEFECTO):
            ENV_POR_DEFECTO.unlink(missing_ok=True)
        print("Token revocado")
    elif a.cmd == "esquema":
        for o in r["objetos"]:
            if o.get("sql"):
                print(o["sql"].strip() + ";\n")
    elif a.cmd == "archivos":
        for e in r["entradas"]:
            tam = "" if e["bytes"] is None else str(e["bytes"])
            print(f"{e['tipo']:7} {tam:>10}  {e['modificado']}  {e['nombre']}")
    elif a.cmd in ("otoscopia", "rostro"):
        donde = f"{r['side']} fase {r['fase']}" if a.cmd == "otoscopia" else (r["persona"] or "paciente")
        print(f"{a.cmd} del caso {r['case_id']} ({donde}) subida, {r['ancho']}x{r['alto']}")
    elif a.cmd == "biblioteca":
        print(f"#{r['id']} {'subida' if r['nuevo'] else 'ya estaba'}: {r['nombre']}")
    elif a.cmd == "pagina":
        if r.get("error_php"):
            print(f"ERROR PHP: {r['error_php']}", file=sys.stderr)
        if r.get("redirige"):
            print(f"(la pagina redirige a {r['redirige']})", file=sys.stderr)
        html_txt = r.get("html", "")
        if a.salida:
            # Los estilos y scripts del sitio quedan enlazados al servidor
            base = url.split("/api/")[0] + "/" + a.ruta.split("/")[0] + "/"
            Path(a.salida).write_text(html_txt.replace("<head>", f'<head><base href="{base}">', 1), encoding="utf-8")
            print(f"{r['bytes']} bytes, {r['ms']} ms -> {a.salida}")
        else:
            print(_texto_de_html(html_txt))
    elif a.cmd == "leer":
        datos = r["contenido"]
        crudo = base64.b64decode(datos) if r["codificacion"] == "base64" else datos.encode("utf-8")
        if a.salida:
            Path(a.salida).write_bytes(crudo)
            print(f"{len(crudo)} bytes -> {a.salida}")
        elif r["codificacion"] == "base64":
            sys.exit("Archivo binario: usar -o para guardarlo")
        else:
            sys.stdout.write(datos)
    else:
        print(json.dumps(r, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
