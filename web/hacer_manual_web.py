#!/usr/bin/env python3
"""Versión web de los manuales de LabSim, para tmeduca.org/labsim/manual/.

    /usr/bin/python web/hacer_manual_web.py estudiante|docente [...]

Lee docs/manual/manual-<cual>.md (el mismo markdown del PDF) y escribe
web/sitio/manual/<cual>/index.html con índice lateral y buscador, las
capturas pasadas a WebP en img/ y el PDF al lado si ya está armado
(docs/manual/hacer_pdf.py). Necesita `markdown` y `pillow`.
"""
import html
import re
import shutil
import sys
import pathlib

import markdown
from PIL import Image

RAIZ = pathlib.Path(__file__).resolve().parents[1]
MANUAL = RAIZ / "docs" / "manual"
SITIO = RAIZ / "web" / "sitio"
TITULOS = {"estudiante": "Manual del estudiante", "docente": "Manual del docente"}
OTRO = {"estudiante": "docente", "docente": "estudiante"}


def slug(texto: str) -> str:
    t = re.sub(r"<[^>]+>", "", texto).lower()
    t = t.translate(str.maketrans("áéíóúüñ", "aeiouun"))
    return re.sub(r"[^a-z0-9]+", "-", t).strip("-")[:60]


def armar(cual: str) -> None:
    md = (MANUAL / f"manual-{cual}.md").read_text(encoding="utf-8")
    salida = SITIO / "manual" / cual
    if salida.exists():
        shutil.rmtree(salida)
    (salida / "img").mkdir(parents=True)

    cuerpo = markdown.markdown(md, extensions=["tables", "fenced_code"])

    # Capturas: cada img/... del manual pasa a WebP (más liviano) al lado de la página.
    def webp(m):
        src = m[1]
        origen = MANUAL / src
        if not origen.is_file():
            return m[0]
        destino = salida / pathlib.Path(src).with_suffix(".webp")
        destino.parent.mkdir(parents=True, exist_ok=True)
        if not destino.exists():
            im = Image.open(origen)
            im = im.convert("RGBA" if im.mode in ("RGBA", "LA", "P") else "RGB")
            if im.width > 1600:
                im = im.resize((1600, round(im.height * 1600 / im.width)), Image.LANCZOS)
            im.save(destino, "WEBP", quality=84, method=6)
        w, h = Image.open(destino).size
        rel = destino.relative_to(salida).as_posix()
        return f'src="{rel}" width="{w}" height="{h}" loading="lazy"'
    cuerpo = re.sub(r'src="(img/[^"]+\.(?:png|jpe?g|webp))"', webp, cuerpo)

    # Una imagen sola en su párrafo va como figura con su pie; varias, en fila.
    IMG = re.compile(r'<img alt="([^"]*)" ([^>]*?) ?/?>')

    def parrafo(m):
        imgs = IMG.findall(m[0])
        figs = "".join(f'<figure><img alt="{html.escape(a, quote=True)}" {r}><figcaption>{a}</figcaption></figure>'
                       for a, r in imgs)
        return figs if len(imgs) == 1 else f'<div class="fila">{figs}</div>'
    cuerpo = re.sub(r"<p>(?:\s*<img [^>]+>\s*)+</p>", parrafo, cuerpo)

    # Preámbulo (título, bajada, autores, aviso) aparte; el cuadro de contenido
    # lo reemplaza el índice lateral.
    corte = cuerpo.index("<h1>", cuerpo.index("</h1>"))
    preambulo, resto = cuerpo[:corte], cuerpo[corte:]
    titulo = re.search(r"<h1>(.*?)</h1>", preambulo, re.S)[1]
    bajada = re.search(r"</h1>\s*<p>(.*?)</p>", preambulo, re.S)[1]
    autores = re.findall(r"<li>(.*?)</li>", re.search(r"<strong>Autores</strong></p>\s*<ul>(.*?)</ul>", preambulo, re.S)[1])
    casa = re.search(r"<strong>Autores</strong></p>\s*<ul>.*?</ul>\s*<p>(.*?)</p>", preambulo, re.S)[1]
    aviso = re.search(r"(<blockquote>.*?</blockquote>)", preambulo, re.S)
    aviso = aviso[1] if aviso else ""

    # Índice: partes (h1) y secciones (h2), con ancla.
    indice, usados = [], set()

    def ancla(m):
        nivel, texto = m[1], m[2]
        base = slug(texto) or "s"
        a, n = base, 2
        while a in usados:
            a, n = f"{base}-{n}", n + 1
        usados.add(a)
        indice.append((nivel, a, re.sub(r"<[^>]+>", "", texto)))
        return f'<h{nivel} id="{a}">{texto}</h{nivel}>'
    resto = re.sub(r"<h([12])>(.*?)</h\1>", ancla, resto)

    # Secciones envueltas para el buscador: cada h2 con lo que sigue hasta el próximo h1/h2.
    resto = re.sub(r'(<h2 id="[^"]+">.*?)(?=<h[12] id=|\Z)', r'<section class="sec">\1</section>', resto, flags=re.S)

    toc, abierta = [], False
    for nivel, a, texto in indice:
        if nivel == "1":
            if abierta:
                toc.append("</ul></li>")
            toc.append(f'<li class="parte"><a href="#{a}">{html.escape(texto)}</a><ul>')
            abierta = True
        else:
            toc.append(f'<li><a href="#{a}">{html.escape(texto)}</a></li>')
    if abierta:
        toc.append("</ul></li>")

    pdf = MANUAL / f"manual-{cual}.pdf"
    boton_pdf = ""
    if pdf.is_file():
        shutil.copy2(pdf, salida / f"labsim-manual-{cual}.pdf")
        mb = pdf.stat().st_size / 1e6
        boton_pdf = f'<a class="boton" href="labsim-manual-{cual}.pdf" download>Descargar PDF · {mb:.0f} MB</a>'

    pagina = PLANTILLA.format(
        titulo=html.escape(TITULOS[cual]), titulo_md=titulo, bajada=bajada,
        autores=" · ".join(autores), casa=casa, aviso=aviso, toc="".join(toc), cuerpo=resto,
        boton_pdf=boton_pdf, otro=OTRO[cual], otro_titulo=TITULOS[OTRO[cual]].replace("Manual", "manual"))
    (salida / "index.html").write_text(pagina, encoding="utf-8")
    n = sum(1 for _ in (salida / "img").rglob("*.webp"))
    print(f"{salida / 'index.html'}  ({len(indice)} títulos, {n} imágenes{', con PDF' if boton_pdf else ', sin PDF'})")


PLANTILLA = """<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{titulo} — LabSim</title>
<meta name="description" content="{bajada}">
<meta name="theme-color" content="#5D1049">
<link rel="icon" href="../../img/icono_app.png">
<link rel="stylesheet" href="../manual.css">
</head>
<body>
<header class="barra">
  <a class="marca" href="../../"><img src="../../img/icono_app.png" alt="">LabSim</a>
  <span class="cual">{titulo}</span>
  <button class="menu-movil" type="button" aria-expanded="false" aria-controls="indice">Índice</button>
  {boton_pdf}
</header>
<div class="marco">
  <nav id="indice" class="indice" aria-label="Contenido">
    <input type="search" id="buscar" placeholder="Buscar en el manual…" aria-label="Buscar en el manual">
    <p id="sin-resultados" hidden>Sin resultados.</p>
    <ul>{toc}</ul>
    <a class="otro" href="../{otro}/">Ver el {otro_titulo} →</a>
  </nav>
  <main class="contenido">
    <div class="portada">
      <div class="kicker">{titulo}</div>
      <h1 class="titulo">{titulo_md}</h1>
      <p class="bajada">{bajada}</p>
      <p class="autores">{autores}<br><span>{casa}</span></p>
      {aviso}
    </div>
    {cuerpo}
  </main>
</div>
<dialog class="lupa" id="lupa"><button type="button" aria-label="Cerrar">×</button><img alt=""><p></p></dialog>
<script src="../manual.js"></script>
</body>
</html>
"""

if __name__ == "__main__":
    for cual in sys.argv[1:] or ["estudiante", "docente"]:
        if cual not in TITULOS:
            sys.exit("Uso: hacer_manual_web.py estudiante|docente")
        if not (MANUAL / f"manual-{cual}.md").is_file():
            print(f"(sin docs/manual/manual-{cual}.md: se salta)")
            continue
        armar(cual)
