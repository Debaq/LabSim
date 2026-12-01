#!/usr/bin/env python3
"""Capturas del panel del docente, por Chromium headless + DevTools.

Lo llama capturar_docente.sh con el servidor ya levantado y la base sembrada
(sembrar_portal.php + sembrar_docente.php). Mismo enfoque que
capturar_portal.py: recorte por tarjeta, plegables abiertos y sesión de la
docente entre páginas (public/fake_login_admin.php, solo en la copia).

    capturar_docente.py <url base> <dir salida> <dir perfil chromium> <json del sembrado> <dir de trabajo>

Variable LABSIM_SOLO=a,b saca solo esas capturas. Salida: <dir salida>/*.png.
"""

import asyncio
import base64
import json
import os
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.parse
import urllib.request

import websockets

BASE, SALIDA, PERFIL, SEMBRADO, TRABAJO = sys.argv[1:6]
D = json.load(open(SEMBRADO))
UID = D["docente"]
ANCHO = 1300
SOLO = set(filter(None, os.environ.get("LABSIM_SOLO", "").split(",")))
PDF_INFORME = os.environ.get(
    "LABSIM_INFORME_PDF",
    os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "..", "..", "web", "sitio", "conoce", "ejemplos", "labsim-informe-de-cierre.pdf"))


def puerto_libre() -> int:
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


class Cdp:
    """Lo mínimo de DevTools: mandar comandos y esperar eventos."""

    def __init__(self, ws):
        self.ws = ws
        self.n = 0
        self.eventos = []

    async def cmd(self, metodo, **params):
        self.n += 1
        mi = self.n
        await self.ws.send(json.dumps({"id": mi, "method": metodo, "params": params}))
        while True:
            msg = json.loads(await asyncio.wait_for(self.ws.recv(), 60))
            if msg.get("id") == mi:
                if "error" in msg:
                    raise RuntimeError(f"{metodo}: {msg['error']}")
                return msg.get("result", {})
            self.eventos.append(msg)

    async def esperar(self, evento, timeout=30):
        fin = time.time() + timeout
        while time.time() < fin:
            for i, e in enumerate(self.eventos):
                if e.get("method") == evento:
                    del self.eventos[i]
                    return e
            try:
                msg = json.loads(await asyncio.wait_for(self.ws.recv(), max(0.1, fin - time.time())))
            except asyncio.TimeoutError:
                break
            self.eventos.append(msg)
        raise TimeoutError(evento)

    async def ir(self, url, espera=0.6):
        self.eventos.clear()
        await self.cmd("Page.navigate", url=url)
        await self.esperar("Page.loadEventFired")
        await asyncio.sleep(espera)

    async def js(self, expr):
        r = await self.cmd("Runtime.evaluate", expression=expr, returnByValue=True, awaitPromise=True)
        if "exceptionDetails" in r:
            raise RuntimeError(f"JS: {r['exceptionDetails']}\n{expr}")
        return r["result"].get("value")

    async def ancho(self, ancho, alto=900, movil=False):
        await self.cmd("Emulation.setDeviceMetricsOverride", width=ancho, height=alto,
                       deviceScaleFactor=1, mobile=movil)

    async def foto(self, nombre, clip=None):
        """Página entera (clip=None) o el rectángulo {x,y,width,height}."""
        if clip is None:
            # Con la ventana alta (para los modales) la página mediría de más: se mide con una baja.
            ancho_v = await self.js("document.documentElement.clientWidth")
            await self.ancho(ancho_v, 600)
            alto = await self.js("Math.ceil(document.documentElement.scrollHeight)")
            await self.ancho(ancho_v, 2400)
            ancho = await self.js("document.documentElement.clientWidth")
            clip = {"x": 0, "y": 0, "width": ancho, "height": alto}
        clip = dict(clip, scale=1)
        r = await self.cmd("Page.captureScreenshot", format="png", clip=clip, captureBeyondViewport=True)
        ruta = os.path.join(SALIDA, nombre)
        with open(ruta, "wb") as f:
            f.write(base64.b64decode(r["data"]))
        print("  ", nombre)

    async def rect(self, expr_elementos, margen=12):
        """Rectángulo que junta los elementos que devuelve la expresión JS (lista)."""
        r = await self.js(f"""(() => {{
            const els = ({expr_elementos}).filter(Boolean);
            if (!els.length) return null;
            let x1 = 1e9, y1 = 1e9, x2 = 0, y2 = 0;
            for (const el of els) {{
                const b = el.getBoundingClientRect();
                x1 = Math.min(x1, b.left); y1 = Math.min(y1, b.top + scrollY);
                x2 = Math.max(x2, b.right); y2 = Math.max(y2, b.bottom + scrollY);
            }}
            return {{x: x1, y: y1, width: x2 - x1, height: y2 - y1}};
        }})()""")
        if r is None:
            raise RuntimeError(f"sin elementos: {expr_elementos}")
        x = max(0, r["x"] - margen)
        y = max(0, r["y"] - margen)
        ancho_pag = await self.js("document.documentElement.clientWidth")
        return {"x": x, "y": y, "width": min(r["x"] + r["width"] + margen, ancho_pag) - x,
                "height": r["y"] + r["height"] + margen - y}


# Ayudas JS para ubicar tarjetas y títulos por su texto.
JS_AYUDAS = r"""
window.tarjeta = (t) => [...document.querySelectorAll('.card')].find(c => {
    const h = c.querySelector('h2'); return h && h.textContent.trim().startsWith(t);
});
window.titulo = (t) => [...document.querySelectorAll('h1')].find(h => h.textContent.trim().startsWith(t));
window.siguiente = (el, sel) => { let n = el && el.nextElementSibling;
    while (n && !n.matches(sel)) n = n.nextElementSibling; return n; };
"""



JS_AYUDAS += r"""
window.porTexto = (sel, t) => [...document.querySelectorAll(sel)].find(e => e.textContent.trim().startsWith(t));
window.h2 = (t) => porTexto('h2', t);
window.cardDe = (t) => { const h = h2(t); return h ? h.closest('.card, section, .panel') || h.parentElement : null; };
"""


class Docente(Cdp):
    async def ir_admin(self, destino, espera=0.8):
        """Abre admin/<destino> con la sesión de la docente."""
        await self.ir(f"{BASE}/fake_login_admin.php?uid={UID}&to=" + urllib.parse.quote(destino, safe=""), espera)


async def abrir():
    puerto = puerto_libre()
    if os.path.exists(PERFIL):
        perfil = tempfile.mkdtemp(prefix="perfil_", dir=PERFIL)
    else:
        os.makedirs(PERFIL)
        perfil = PERFIL
    proc = subprocess.Popen([
        "chromium", "--headless=new", "--no-sandbox", "--disable-gpu", "--hide-scrollbars",
        "--force-color-profile=srgb", "--lang=es-CL", "--window-size=1300,1800",
        f"--remote-debugging-port={puerto}", f"--user-data-dir={perfil}", "about:blank",
    ], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    ws_url = None
    for _ in range(100):
        try:
            with urllib.request.urlopen(f"http://127.0.0.1:{puerto}/json/list", timeout=2) as r:
                paginas = [t for t in json.load(r) if t["type"] == "page"]
            if paginas:
                ws_url = paginas[0]["webSocketDebuggerUrl"]
                break
        except OSError:
            pass
        await asyncio.sleep(0.2)
    if not ws_url:
        raise RuntimeError("Chromium no levantó DevTools")
    return proc, ws_url


async def preparar(ws):
    c = Docente(ws)
    await c.cmd("Page.enable")
    await c.cmd("Network.enable")
    await c.cmd("Emulation.setEmulatedMedia", features=[{"name": "prefers-color-scheme", "value": "light"}])
    await c.ancho(ANCHO, 2400)
    await c.cmd("Page.addScriptToEvaluateOnNewDocument", source=JS_AYUDAS)
    return c


async def explorar(c, args):
    """capturar_docente.py ... ver <destino> <salida.png> [ancho]: una foto suelta para mirar."""
    global SALIDA
    destino, salida = args[0], args[1]
    if len(args) > 2:
        await c.ancho(int(args[2]))
    SALIDA = os.path.dirname(salida) or "."
    await c.ir_admin(destino, 1.2)
    print(await c.js("location.href"))
    await c.foto(os.path.basename(salida))


async def principal(c):
    await capturas(c)


def pdf_a_png(cookie, url, prefijo, paginas=1):
    req = urllib.request.Request(BASE + url, headers={"Cookie": cookie})
    with urllib.request.urlopen(req, timeout=120) as r:
        cuerpo = r.read()
    with tempfile.TemporaryDirectory() as tmp:
        pdf = os.path.join(tmp, 'x.pdf')
        open(pdf, 'wb').write(cuerpo)
        subprocess.run(['pdftoppm', '-png', '-r', '110', '-f', '1', '-l', '1', '-singlefile', pdf, os.path.join(tmp, 'p')], check=True)
        shutil.move(os.path.join(tmp, 'p.png'), os.path.join(SALIDA, prefijo + '.png'))
    print('  ', prefijo + '.png')


async def main():
    proc, ws_url = await abrir()
    try:
        async with websockets.connect(ws_url, max_size=64 * 2**20) as ws:
            c = await preparar(ws)
            if len(sys.argv) > 6 and sys.argv[6] == "ver":
                await explorar(c, sys.argv[7:])
            else:
                await principal(c)
    finally:
        proc.terminate()
        try:
            proc.wait(10)
        except subprocess.TimeoutExpired:
            proc.kill()


# ---------------------------------------------------------------- capturas
FALLAS = []
CITA = D["citas"]
ALU = D["alumnos"]
ATT = D["att"]
OSCE = D.get("osce", {})
CURSO = D["curso"]


def quiero(nombre):
    return not SOLO or nombre in SOLO


JS_TARJETAS = r"""
window.C = (t) => { // la .card más chica cuyo texto empieza con t
    const m = [...document.querySelectorAll('.card')].filter(c => c.textContent.trim().replace(/\s+/g, ' ').startsWith(t));
    return m.find(c => !m.some(o => o !== c && c.contains(o))) || null;
};
window.TXT = (sel, t) => [...document.querySelectorAll(sel)].find(e => e.textContent.trim().replace(/\s+/g, ' ').startsWith(t)) || null;
window.DESPEGAR = () => { document.querySelectorAll('body *').forEach(e => {
    if (e.closest('header, .modal-backdrop')) return;
    const p = getComputedStyle(e).position; if (p === 'sticky' || p === 'fixed') e.style.position = 'static'; }); };
window.TABS = (k) => { const b = document.querySelector('.tab-btn[data-tab="' + k + '"]'); if (b) b.click(); return !!b; };
"""


async def hacer(c, nombre, fn):
    if not quiero(nombre):
        return
    try:
        await fn()
    except Exception as e:  # una captura rota no frena las demás
        FALLAS.append(nombre)
        print("  FALLA", nombre, "->", str(e)[:300])


async def tarj(c, nombre, *exprs, margen=12, espera=0.0):
    """Recorte de las tarjetas (expresiones JS) que se juntan en un rectángulo."""
    if espera:
        await asyncio.sleep(espera)
    await c.foto(nombre + ".png", await c.rect("[" + ", ".join(exprs) + "]", margen))


async def capturas(c):
    await c.cmd("Page.addScriptToEvaluateOnNewDocument", source=JS_TARJETAS)
    A = c.ir_admin

    # --- sin sesión ---------------------------------------------------------
    async def login():
        await c.cmd("Network.clearBrowserCookies")
        await c.ir(f"{BASE}/admin/login.php")
        await tarj(c, "login", "document.querySelector('h1')", "document.querySelector('.card')", margen=30)
    await hacer(c, "login", login)

    # --- Guía rápida / Parte I ---------------------------------------------
    async def lti():
        await c.cmd("Network.clearBrowserCookies")
        await c.cmd("Page.navigate", url=f"{BASE}/fake_lti_docente.php")
        for _ in range(100):
            await asyncio.sleep(0.2)
            if "lti/launch.php" in (await c.js("location.href")) and await c.js("document.readyState") == "complete":
                break
        await asyncio.sleep(2.0)
        await c.foto("lti-docente-ir-plataforma.png")
    await hacer(c, "lti-docente-ir-plataforma", lti)

    async def vincular():
        await A(f"courses.php?link_platform={D['plataforma2']}&link_context=AUD302")
        await tarj(c, "curso-vincular-aviso", "TXT('.card', 'Vincular') || C('Vincular')")
    await hacer(c, "curso-vincular-aviso", vincular)

    async def menu():
        await A("dashboard.php")
        await tarj(c, "menu-superior", "document.querySelector('header')", margen=0)
    await hacer(c, "menu-superior", menu)

    async def en_foco():
        await A("dashboard.php")
        await c.js("""(() => { const s = document.querySelector('header select'); s.size = s.options.length;
            s.style.position = 'absolute'; s.style.zIndex = 99; s.style.height = 'auto'; })()""")
        await c.foto("curso-en-foco.png", {"x": 740, "y": 0, "width": 560, "height": 140})
    await hacer(c, "curso-en-foco", en_foco)

    async def perfil():
        await A("perfil.php")
        await c.foto("perfil.png")
    await hacer(c, "perfil", perfil)

    async def dash():
        await A(f"dashboard.php?curso={CURSO}")
        await c.foto("dashboard-general.png")
        await tarj(c, "dashboard-atendiendo", "C('Atendiendo ahora')", "C('Últimas atenciones cerradas')")
    await hacer(c, "dashboard-general", dash)
    if quiero("dashboard-atendiendo") and not quiero("dashboard-general"):
        await A(f"dashboard.php?curso={CURSO}")
        await tarj(c, "dashboard-atendiendo", "C('Atendiendo ahora')", "C('Últimas atenciones cerradas')")

    # --- Parte II: cursos ---------------------------------------------------
    async def cursos():
        await A("courses.php")
        await c.foto("cursos-lista.png")
    await hacer(c, "cursos-lista", cursos)

    async def resumen():
        await A(f"courses.php?id={CURSO}&tab=resumen")
        await c.foto("curso-resumen.png")
    await hacer(c, "curso-resumen", resumen)

    async def avance():
        await A(f"courses.php?id={CURSO}&tab=avance")
        await asyncio.sleep(0.5)
        await tarj(c, "curso-avance-kpis", "document.querySelector('.kpis-curso')")
        await tarj(c, "curso-avance-necesitan", "C('Necesitan atención')", "C('Lo que más le cuesta')")
        await tarj(c, "curso-avance-alumnos", "C('Alumnos (')")
        await c.js("(() => { const d = TXT('summary', 'Por alumno'); if (d) d.parentElement.open = true; })()")
        await tarj(c, "curso-avance-audiometria", "C('Audiometría del curso')")
        await tarj(c, "curso-avance-agenda", "C('Agenda con duración')")
        await tarj(c, "curso-objetivos", "C('Objetivos de aprendizaje')")
        await c.js("(() => { const d = TXT('summary', '+ Pegar desde el programa'); if (d) d.parentElement.open = true; })()")
        await tarj(c, "curso-programa", "C('Programa de la asignatura')")
    if any(quiero(n) for n in ("curso-avance-kpis", "curso-avance-necesitan", "curso-avance-alumnos", "curso-avance-audiometria",
                                "curso-avance-agenda", "curso-objetivos", "curso-programa")):
        await hacer(c, next(n for n in ("curso-avance-kpis", "curso-avance-necesitan", "curso-avance-alumnos", "curso-avance-audiometria",
                                         "curso-avance-agenda", "curso-objetivos", "curso-programa") if quiero(n)), avance)

    async def personas():
        await A(f"courses.php?id={CURSO}&tab=personas")
        await c.foto("curso-personas.png")
    await hacer(c, "curso-personas", personas)

    async def params():
        await A(f"courses.php?id={CURSO}&tab=parametros")
        await c.foto("curso-parametros.png", await c.rect("[document.querySelector('.tab-content, main')]", 0)) if False else await c.foto("curso-parametros.png")
        await tarj(c, "curso-parametros-secretaria", "C('Avisos de la secretaria en la agenda')")
    await hacer(c, "curso-parametros", params)

    async def agenda_curso():
        await A(f"courses.php?id={CURSO}&tab=agenda")
        await tarj(c, "curso-agenda", "C('Próximos 30 días')")
    await hacer(c, "curso-agenda", agenda_curso)

    async def vinculos():
        await A(f"courses.php?id={CURSO}&tab=vinculos")
        await c.foto("curso-vinculos.png")
    await hacer(c, "curso-vinculos", vinculos)

    # --- Parte III: fichas --------------------------------------------------
    async def fichas():
        await A("patients.php")
        await c.foto("fichas-carpetas.png")
        await c.ancho(1600, 2400)
        await A("patients.php?folder=todas")
        await c.foto("fichas-lista.png")
        await c.js("document.querySelectorAll('details.row-menu')[3].open = true")
        await asyncio.sleep(0.3)
        await tarj(c, "fichas-menu-fila", "document.querySelectorAll('details.row-menu')[3].closest('tr')", "document.querySelector('details.row-menu[open] .row-menu-dropdown')")
        await c.ancho(ANCHO, 2400)
    if any(quiero(n) for n in ("fichas-carpetas", "fichas-lista", "fichas-menu-fila")):
        await hacer(c, next(n for n in ("fichas-carpetas", "fichas-lista", "fichas-menu-fila") if quiero(n)), fichas)

    async def caso(nombre, ident, tab, *exprs):
        async def f():
            await A(f"case_create.php?edit={ident}")
            await c.js(f"TABS('{tab}')")
            await c.js("DESPEGAR()")
            await asyncio.sleep(0.8)
            await tarj(c, nombre, *(exprs or (f"document.querySelector('.tab-panel[data-tab=\"{tab}\"]')",)))
        await hacer(c, nombre, f)

    async def armado_nuevo():
        await A("case_create.php")
        await c.js("TABS('armado')")
        await c.js("DESPEGAR()")
        await asyncio.sleep(0.5)
        await c.foto("caso-armado-rapido.png", await c.rect("[document.querySelector('.tabs'), document.querySelector('.tab-panel.active')]"))
    await hacer(c, "caso-armado-rapido", armado_nuevo)
    async def pestanas():
        await A("case_create.php?edit=33")
        await tarj(c, "caso-pestanas", "document.querySelector('.tabs')")
    await hacer(c, "caso-pestanas", pestanas)
    await caso("caso-armado-cuadro", 33, "armado", "C('El cuadro clínico')")
    await caso("caso-paciente", 37, "paciente")
    await caso("caso-sala", 35, "sala")
    await caso("caso-perfil", 38, "perfil")
    await caso("caso-audiometria", 38, "audiometria", "document.querySelector('.tab-panel[data-tab=\"audiometria\"] .card')",
               "[...document.querySelectorAll('.tab-panel[data-tab=\"audiometria\"] .card')].find(c => c.textContent.trim().startsWith('Acumetr'))")
    await caso("caso-otoscopia", 36, "otoscopia")
    await caso("caso-timpanometria", 39, "timpanometria")
    await caso("caso-abr", 41, "abr", "...[...document.querySelectorAll('.tab-panel[data-tab=\"abr\"] > .card')].slice(0, 2)")
    await caso("caso-eoa", 34, "eoas")
    await caso("caso-vemp", 42, "vemp")
    await caso("caso-tinnitus", 37, "tinnitus")
    async def nariz():
        await A("case_create.php?edit=33")
        await c.js("TABS('nariz')")
        await c.js("DESPEGAR(); document.querySelector('.tab-panel[data-tab=nariz] input[type=checkbox]').click()")
        await asyncio.sleep(0.6)
        await tarj(c, "caso-nariz", "document.querySelector('.tab-panel[data-tab=\"nariz\"]')")
    await hacer(c, "caso-nariz", nariz)
    await caso("caso-anamnesis", 40, "anamnesis")
    await caso("caso-anamnesis-prueba", 40, "anamnesis", "C('Probar conversación')")
    await caso("caso-resumen", 43, "resumen")

    async def importar():
        await A("case_import.php")
        await c.foto("caso-importar.png")
    await hacer(c, "caso-importar", importar)

    async def base_oto():
        await A("case_create.php?edit=36")
        await c.js("TABS('otoscopia')")
        await asyncio.sleep(0.5)
        await c.js("document.querySelector('.otoscopia-elegir-base').click()")
        await asyncio.sleep(1.5)
        await c.js("document.querySelector('header').style.display = 'none'")
        await c.foto("base-otoscopia-selector.png", await c.rect("[document.querySelector('#otoscopia-base-modal > *')]"))
    await hacer(c, "base-otoscopia-selector", base_oto)

    # PDF de la ficha: se baja con la sesión y se pasa a PNG
    async def pdfs():
        await A("dashboard.php")
        galletas = (await c.cmd("Network.getCookies", urls=[BASE]))["cookies"]
        cookie = "; ".join(f"{g['name']}={g['value']}" for g in galletas)
        if quiero("ficha-pdf-docente"):
            pdf_a_png(cookie, "/admin/case_sheet_pdf.php?id=36", "ficha-pdf-docente")
        if quiero("ficha-pdf-estudio"):
            pdf_a_png(cookie, "/admin/case_sheet_pdf.php?id=36&modo=estudio", "ficha-pdf-estudio")
    if quiero("ficha-pdf-docente") or quiero("ficha-pdf-estudio"):
        await hacer(c, "ficha-pdf-docente", pdfs)

    # --- Parte IV: agenda ---------------------------------------------------
    async def agenda():
        await A(f"agenda.php?curso={CURSO}&month={dia_mes()}")
        await c.foto("agenda-calendario.png")
    await hacer(c, "agenda-calendario", agenda)

    async def nueva():
        await A("agenda.php?new=1")
        await asyncio.sleep(0.6)
        await c.js("document.querySelector('header').style.display = 'none'")

        await c.foto("agenda-nueva-cita-selector.png", await c.rect("[document.querySelector('.modal-box')]"))
    await hacer(c, "agenda-nueva-cita-selector", nueva)

    async def formulario():
        await A("agenda.php?schedule=37")
        await c.js("document.querySelector('header').style.display = 'none'")
        await c.foto("agenda-cita-formulario.png", await c.rect("[document.querySelector('.modal-box')]"))
    await hacer(c, "agenda-cita-formulario", formulario)

    async def choque():
        await A("agenda.php?schedule=37")
        fecha = D["fecha_choque"]
        await c.js(f"""(() => {{ const f = document.querySelector('.modal-box form[method=post]');
            f.querySelector('[name=fecha]').value = '{fecha}'; f.querySelector('[name=hora]').value = '16:00';
            const m = f.querySelector('[name=assign_mode]'); const cs = f.querySelector('[name=course_id]');
            if (cs) {{ cs.value = '{CURSO}'; cs.dispatchEvent(new Event('change')); }}
            if (m) {{ m.value = 'student'; m.dispatchEvent(new Event('change')); }}
            setTimeout(() => {{ const st = f.querySelector('[name=assigned_student_id]'); st.value = '{ALU['valentina']}'; f.submit(); }}, 400); }})()""")
        await c.esperar("Page.loadEventFired")
        await asyncio.sleep(0.8)
        if os.environ.get("LABSIM_DEBUG"):
            print((await c.js("document.body.innerText"))[:900])
        await c.js("document.querySelector('header').style.display = 'none'; document.querySelector('.modal-box').style.transform = 'translateY(120px)'")
        await c.foto("agenda-choque.png", await c.rect("[TXT('div, p', 'Ese horario'), document.querySelector('.modal-box')]"))
    await hacer(c, "agenda-choque", choque)

    async def historial():
        await A("agenda.php?history=36#historial")
        await tarj(c, "agenda-historial", "C('Historial del caso 36')")
    await hacer(c, "agenda-historial", historial)

    # --- Parte V: dashboard, alumnos, atenciones ----------------------------
    async def dcita():
        await A(f"dashboard.php?appointment_id={CITA['hernan']}")
        await c.foto("dashboard-cita.png")
        await A(f"dashboard.php?appointment_id={CITA['hoy']}")
        await c.foto("dashboard-cita-acciones.png", await c.rect("[document.querySelector('#student-" + str(ALU['camila']) + "'), document.querySelector('#student-" + str(ALU['daniela']) + "')]"))
    await hacer(c, "dashboard-cita", dcita)

    async def alumno():
        await A(f"student.php?id={ALU['valentina']}")
        await c.foto("alumno-ficha.png", await c.rect("[document.querySelector('main h1, h1'), C('Para mirar'), document.querySelector('.kpis, .kpi-row')]"))
        await tarj(c, "alumno-tecnica", "C('Técnica en el tiempo')", "C('Por examen')", "C('Lo que más le cuesta')")
        await tarj(c, "alumno-atenciones", "C('Atenciones (')")
    await hacer(c, "alumno-ficha", alumno)

    async def atencion():
        u = f"chat_detail.php?appointment_id={CITA['w2']}&student_id={ALU['valentina']}"
        await A(u)
        await c.foto("atencion-resumen.png", await c.rect("[document.querySelector('h1'), document.querySelector('.falta-grave')]"))
    await hacer(c, "atencion-resumen", atencion)

    async def registro():
        await A(f"chat_detail.php?appointment_id={CITA['hernan']}&student_id={ALU['valentina']}")
        await tarj(c, "atencion-comentarios", "C('Registro del alumno')")
        await c.js("(() => { const b = [...document.querySelectorAll('button, summary')].find(x => /^(⋯|…|\\.\\.\\.)$/.test(x.textContent.trim())); if (b) b.click(); })()")
        await tarj(c, "atencion-registro", "C('Registro del alumno')")
        await tarj(c, "atencion-conversacion", "C('Conversación con el paciente')")
        await c.js("[...document.querySelectorAll('details')].filter(d => d.textContent.trim().startsWith('Audiometría')).forEach(d => d.open = true)")
        await tarj(c, "atencion-tecnica", "C('Técnica de la atención')")
    if any(quiero(n) for n in ("atencion-comentarios", "atencion-registro", "atencion-conversacion", "atencion-tecnica")):
        await hacer(c, next(n for n in ("atencion-comentarios", "atencion-registro", "atencion-conversacion", "atencion-tecnica") if quiero(n)), registro)

    async def versiones():
        await A(f"report_versions.php?report_id={D['informes']['abr_carolina']}")
        await c.foto("informe-versiones.png")
    await hacer(c, "informe-versiones", versiones)

    async def bandeja():
        await A(f"inbox_send.php?curso={CURSO}")
        await tarj(c, "bandeja-enviar", "C('Enviar mensaje')")
        await tarj(c, "bandeja-recibidos", "C('Mensajes recibidos')", "C('Recibidos por los alumnos')", "C('Mensajes enviados')")
    await hacer(c, "bandeja-enviar", bandeja)
    if quiero("bandeja-recibidos") and not quiero("bandeja-enviar"):
        await A(f"inbox_send.php?curso={CURSO}")
        await tarj(c, "bandeja-recibidos", "C('Mensajes recibidos')", "C('Recibidos por los alumnos')", "C('Mensajes enviados')")

    async def como():
        await A(f"ver_como.php?id={ALU['valentina']}")
        await asyncio.sleep(0.8)
        await c.foto("ver-como-alumno.png", {"x": 0, "y": 0, "width": ANCHO, "height": 700})
    await hacer(c, "ver-como-alumno", como)

    # --- Informe de cierre ----------------------------------------------------
    async def informe():
        await A(f"course_informe.php?id={CURSO}&version=interna")
        await asyncio.sleep(1.0)
        ancho = await c.js("document.documentElement.clientWidth")
        x = max(0, (ancho - 1050) // 2)
        await c.foto("informe-cierre-barra.png", {"x": x, "y": 15, "width": 1050, "height": 235})
        await c.foto("informe-cierre-hoja1.png", {"x": x, "y": 15, "width": 1050, "height": 1500})
        r = await c.js("""(() => { const t = (s) => [...document.querySelectorAll('h1,h2,h3,h4')].find(h => h.textContent.trim().startsWith(s));
            const a = t('3. Resultados de aprendizaje'), b = t('4. ');
            return a && b ? [a.getBoundingClientRect().top + scrollY, b.getBoundingClientRect().top + scrollY] : null; })()""")
        if r is None:
            raise RuntimeError("no encontré la sección 3 del informe")
        await c.foto("informe-cierre-programa.png", {"x": x, "y": r[0] - 20, "width": 1050, "height": r[1] - r[0] + 10})
    await hacer(c, "informe-cierre-barra", informe)

    async def informe_pdf():
        # Informe de ejemplo para la web: versión "para presentar" (E01, E02...), impreso a PDF.
        await A(f"course_informe.php?id={CURSO}&version=presentar")
        await asyncio.sleep(1.5)
        await c.js("window.Chart && Object.values(Chart.instances).forEach(ch => { ch.options.animation = false; ch.update('none'); })")
        r = await c.cmd("Page.printToPDF", printBackground=True, preferCSSPageSize=True, marginTop=0.4, marginBottom=0.4,
                        marginLeft=0.4, marginRight=0.4, paperWidth=8.27, paperHeight=11.69)
        os.makedirs(os.path.dirname(os.path.abspath(PDF_INFORME)), exist_ok=True)
        with open(PDF_INFORME, "wb") as f:
            f.write(base64.b64decode(r["data"]))
        print("  PDF:", os.path.abspath(PDF_INFORME))
    if not SOLO or "informe-pdf" in SOLO:
        await hacer(c, "informe-pdf", informe_pdf)

    # --- Parte VI: OSCE -------------------------------------------------------
    async def oscelista():
        await A("osce.php")
        await c.foto("osce-lista.png")
    await hacer(c, "osce-lista", oscelista)

    async def osce_borrador():
        await A(f"osce.php?id={OSCE['borrador']}")
        await tarj(c, "osce-resumen-horario", "C('Resumen')")
        await tarj(c, "osce-estaciones", "C('Estaciones (orden del circuito)')")
    await hacer(c, "osce-resumen-horario", osce_borrador)
    if quiero("osce-estaciones") and not quiero("osce-resumen-horario"):
        await A(f"osce.php?id={OSCE['borrador']}")
        await tarj(c, "osce-estaciones", "C('Estaciones (orden del circuito)')")

    async def estacion(nombre, orden, osce_id):
        async def f():
            e = await c.js(f"fetch('{BASE}/admin/osce.php?id={osce_id}').then(r => r.text()).then(t => (t.match(/osce_estacion\\.php\\?id=(\\d+)/g) || []))")
            ids = sorted({int(x.split('=')[1]) for x in e})
            await A(f"osce_estacion.php?id={ids[orden]}")
            await asyncio.sleep(0.5)
            await c.foto(nombre + ".png")
        await hacer(c, nombre, f)
    await estacion("osce-estacion-pauta", 0, OSCE.get("borrador", 0))
    await estacion("osce-estacion-preguntas", 1, OSCE.get("borrador", 0))

    async def tarjetas():
        await A(f"osce.php?id={OSCE['borrador']}&tarjetas=1")
        await c.foto("osce-tarjetas.png", {"x": 0, "y": 0, "width": ANCHO, "height": 1100})
    await hacer(c, "osce-tarjetas", tarjetas)

    async def vivo():
        await A(f"osce_vivo.php?id={OSCE['en_curso']}")
        await asyncio.sleep(1.5)
        await c.foto("osce-vivo.png")
    await hacer(c, "osce-vivo", vivo)

    async def evaluar():
        e = await c.js(f"fetch('{BASE}/admin/osce.php?id={OSCE['en_curso']}').then(r => r.text()).then(t => (t.match(/osce_estacion\\.php\\?id=(\\d+)/g) || []))")
        ids = sorted({int(x.split('=')[1]) for x in e})
        await c.ancho(800, 1100)
        await A(f"osce_evaluar.php?estacion={ids[0]}")
        await asyncio.sleep(1.5)
        await c.foto("osce-evaluar-tablet.png", {"x": 0, "y": 0, "width": 800, "height": 1400})
        await c.ancho(ANCHO, 2400)
    await hacer(c, "osce-evaluar-tablet", evaluar)

    async def revision():
        e = await c.js(f"fetch('{BASE}/admin/osce.php?id={OSCE['publicado']}').then(r => r.text()).then(t => (t.match(/osce_estacion\\.php\\?id=(\\d+)/g) || []))")
        ids = sorted({int(x.split('=')[1]) for x in e})
        await A(f"osce_revision.php?estacion={ids[1]}")
        await asyncio.sleep(0.5)
        await c.foto("osce-revision.png")
    await hacer(c, "osce-revision", revision)

    async def replicas():
        await A(f"osce_replicas.php?id={OSCE['publicado']}")
        await c.foto("osce-replicas.png")
    await hacer(c, "osce-replicas", replicas)

    async def personas_lista():
        await A(f"courses.php?id={CURSO}&tab=personas")
        await c.js("""(() => { const t = document.querySelector('textarea[name=bulk_students]');
            t.closest('details') && (t.closest('details').open = true);
            t.value = 'ana.molina, Ana Molina Reyes\\nluis.prieto, Luis Prieto Gómez, ClaveLuis2026\\npaz.contreras';
            t.form.submit(); })()""")
        await c.esperar("Page.loadEventFired")
        await asyncio.sleep(0.8)
        await tarj(c, "curso-personas-lista", "[...document.querySelectorAll('th')].find(t => t.textContent.trim() === 'Resultado').closest('.card')")
    await hacer(c, "curso-personas-lista", personas_lista)

    async def pruebas():
        await A(f"courses.php?id={CURSO}&tab=pruebas")
        await c.js("document.querySelector('form input[value=generate_demo_code]').form.submit()")
        await c.esperar("Page.loadEventFired")
        await asyncio.sleep(0.6)
        await tarj(c, "curso-pruebas", "C('Área de pruebas')", "document.querySelector('.flash, .alert, .notice, .msg-ok')")
    await hacer(c, "curso-pruebas", pruebas)

    print("Fallas:", FALLAS or "ninguna")


def dia_mes():
    return time.strftime("%Y-%m")


if __name__ == "__main__":
    asyncio.run(asyncio.wait_for(main(), 900))
