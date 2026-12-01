"""Capturas de la app de escritorio para los manuales (docs/manual/).

    micromamba run -n labsim python docs/manual/capturas/capturar_app.py [nombre ...]

Abre las ventanas reales de LabSim sin pantalla (QT_QPA_PLATFORM=offscreen),
con los pacientes de práctica (casos inventados de casos_demo.json) y sin
red: todo lo que va al servidor se reemplaza por dobles, la cola de
acciones no se toca y los datos locales van a una carpeta temporal. Sin
argumentos saca todas; con nombres, solo esas.

Las imágenes quedan en docs/manual/img/estudiante/.
"""
import json
import os
import pathlib
import sys
import tempfile

RAIZ = pathlib.Path(__file__).resolve().parents[3]
SALIDA = pathlib.Path(os.environ.get("LABSIM_CAPTURAS_SALIDA") or RAIZ / "docs" / "manual" / "img" / "estudiante")
CASOS = json.loads((pathlib.Path(__file__).with_name("casos_demo.json")).read_text(encoding="utf-8"))

os.environ["QT_QPA_PLATFORM"] = "offscreen"
os.environ["LABSIM_DATA_DIR"] = tempfile.mkdtemp(prefix="labsim-manual-")
os.chdir(RAIZ)  # context.get_resource() usa rutas relativas a la raíz
sys.path.insert(0, str(RAIZ / "src"))
_OUT = sys.__stdout__

# Sin red, a nivel de requests: ninguna llamada de ningún módulo llega a un
# servidor (este equipo puede tener una sesión real en session.json).
import requests  # noqa: E402


def _sin_red(*a, **k):
    raise requests.ConnectionError("capturas del manual: sin red")


requests.Session.request = _sin_red
requests.request = _sin_red
requests.get = requests.post = _sin_red

from PySide6.QtCore import QPoint, QTimer  # noqa: E402
from PySide6.QtWidgets import QApplication, QWidget  # noqa: E402

from core.base import context  # noqa: E402,F401  (crea la QApplication)
import core.app_layout as app_layout  # noqa: E402

# El layout sale de la copia local, sin pedirlo al servidor.
def _layout_actual():
    """La copia local puede venir de antes de que se soltaran los equipos de nariz y sueño: se
    pone como lo deja labsim_backend/src/Layout.php (cajas 4 y 5 activas, equipos en 'pre')."""
    import copy
    d = copy.deepcopy(app_layout.load_cache())
    d["BOXS"]["Box_4"][0] = True
    d["BOXS"]["Box_5"][0] = True
    for codigo in ("RS", "RM", "RA", "OLF", "PRICK", "ESP", "PSG", "CPAP"):
        if codigo in d["APP"]:
            d["APP"][codigo][5] = "pre"
    return d


app_layout.fetch_layout = lambda url: _layout_actual()
app_layout.last_source = "network"

import main  # noqa: E402
from core import registro  # noqa: E402
from backend.shedule_sync import AgendaEntry  # noqa: E402
import agenda.Agenda as agenda_mod  # noqa: E402
from core import inbox as inbox_mod  # noqa: E402
from core import mis_pacientes as mis_mod  # noqa: E402

APP = QApplication.instance()


class _ColaMuda:
    """La cola de acciones real escribe en logs.db y después se sube: acá no."""
    def push(self, *a, **k):
        pass

    def set_usuario(self, *a, **k):
        pass


main.LOCAL_LOG_QUEUE = _ColaMuda()
main.MainWindow._logged_in_client = lambda self: None
main.MainWindow._start_log_uploader = lambda self: None
main.MainWindow._start_sync_thread = lambda self: None
main.MainWindow._subir_pendientes_en_fondo = lambda self: None

HOY = agenda_mod.QDate.currentDate().toString("dd-MM-yy")
PACIENTES = [  # (case_id, hora, estado)
    ("33", "08:30", "atendido"), ("34", "09:15", "atendiendo"), ("36", "10:00", None),
    ("38", "11:00", None), ("39", "12:00", None),
]


def _caso(cid):
    return CASOS[cid]


def _agenda():
    filas = {}
    for i, (cid, hora, estado) in enumerate(PACIENTES):
        snap = _caso(cid)["paciente_snapshot"]
        nombre, apellido = snap["nombre"].split()[0], snap["apellido"]
        filas[str(100 + i)] = AgendaEntry(
            fecha=HOY, hora=hora, nombre=nombre, apellido=apellido, rut=snap["rut"],
            fecha_nac=snap["fecha_nac"], procedimiento="Audiometría + impedanciometría", case_id=cid,
            atencion={ALUMNO["user"]: {"estado": estado}} if estado else {})
    return {"agenda_1": filas}


_ESTADO = {}


class _SheduleFalso:
    """La agenda del alumno, en memoria: atender la marca acá y no en el servidor."""
    def __init__(self, *a, **k):
        if not _ESTADO:
            _ESTADO.update(_agenda())
        self.data = _ESTADO

    def get(self):
        return self.data

    def set(self, data):
        self.data = data


class _CasosFalsos:
    def get_cases(self, *a, **k):
        return {cid: dict(d, box=d.get("box", "Box_1")) for cid, d in CASOS.items()}


PRACTICA = [dict(id=i + 1, case_id=cid, procedimiento="Audiometría + impedanciometría", show_study_sheet=True,
                 curso="Audiología aplicada ETMP176", nombre=_caso(cid)["paciente_snapshot"]["nombre"].split()[0],
                 apellido=_caso(cid)["paciente_snapshot"]["apellido"], rut=_caso(cid)["paciente_snapshot"]["rut"],
                 fecha_nac=_caso(cid)["paciente_snapshot"]["fecha_nac"], intentos=n,
                 ultimo="2026-10-08 20:00:00" if n else None, ultimo_cerrado=None, abierto=None)
            for i, (cid, n) in enumerate([("33", 0), ("34", 2), ("35", 0), ("36", 1), ("37", 0),
                                          ("38", 0), ("39", 0), ("40", 0), ("41", 0), ("42", 0)])]

agenda_mod.Shedule = _SheduleFalso
agenda_mod.lista_practica = lambda: [dict(x) for x in PRACTICA]
agenda_mod.iniciar_practica = lambda pid: {}
inbox_mod.inbox_list = lambda *a, **k: []
main.Shedule = _SheduleFalso
main.CasesOffline = _CasosFalsos
# Atender baja el estado completo del servidor (agenda + casos) si no hay uno
# en memoria: acá lo arman los dobles de arriba, que ignoran lo que reciben.
main.estado_en_memoria = lambda: {}
main.estado_completo = lambda: {}
agenda_mod.estado_en_memoria = lambda: {}
agenda_mod.CasesOffline = _CasosFalsos
main.MainWindow._subir_logs_ahora = lambda self: None
main.MainWindow._recuperar_informes = lambda self, key: None
main.MainWindow.sync_ahora = lambda self: False
main.MainWindow._encolar_atencion = lambda self, key, accion, entry: True  # "atendiendo" no sale a ningún lado

ALUMNO = {"user": "valentina.rojas", "name": "Valentina Rojas", "permission": 444, "prefs": {},
          "modules": ["A", "W", "Z", "ABR", "AABR", "VEMP", "EOAS", "CVOICE", "AGENDA", "CHAT", "AC",
                      "OT", "INBOX", "FICHA", "EVOLUCION", "MIS_PACIENTES", "PREVIO",
                      "RS", "RM", "RA", "OLF", "PRICK", "ESP", "PSG", "CPAP"]}


def procesar(n=6):
    """Deja que Qt haga lo pendiente, incluidos los deleteLater(): sin
    eso, al cambiar de sección los botones de la anterior seguían en la
    foto (en la app se borran al volver al bucle de eventos)."""
    from PySide6.QtCore import QCoreApplication, QEvent
    for _ in range(n):
        APP.processEvents()
        QCoreApplication.sendPostedEvents(None, QEvent.DeferredDelete)


def guardar(widget, nombre):
    procesar()
    SALIDA.mkdir(parents=True, exist_ok=True)
    ruta = SALIDA / f"{nombre}.png"
    widget.grab().save(str(ruta))
    print(f"  {ruta}", file=_OUT)


def recortar(w, nombre, rect):
    """Guarda solo un pedazo de la ventana (sin el área gris vacía)."""
    from PySide6.QtCore import QRect
    procesar()
    r = QRect(*rect).intersected(w.rect())
    SALIDA.mkdir(parents=True, exist_ok=True)
    ruta = SALIDA / f"{nombre}.png"
    w.grab().copy(r).save(str(ruta))
    print(f"  {ruta}", file=_OUT)


def rect_de(w, widget, margen=0):
    p = widget.mapTo(w, QPoint(0, 0))
    return (p.x() - margen, p.y() - margen, widget.width() + 2 * margen, widget.height() + 2 * margen)


def esperar(segundos):
    """Deja correr el bucle de eventos (los hilos de fondo entregan por señales)."""
    import time
    t0 = time.time()
    while time.time() - t0 < segundos:
        procesar(2)
        time.sleep(0.02)


BARRA = 62  # título + barra de botones


def ventana_principal(ancho=1280, alto=760):
    _ESTADO.clear()  # cada captura parte con la agenda del día sin tocar
    w = main.MainWindow()
    main.Preferences.get_style(w)
    w.show()
    procesar()
    w.setMinimumSize(ancho, alto)
    w.resize(ancho, alto)
    procesar()
    return w


def entrar(w, datos=None):
    """Lo que pasa al ingresar: se abre el login y llega el usuario."""
    w.toggle_login()
    procesar()
    w._data_login(dict(datos or ALUMNO))
    procesar()


CAPTURAS = {}


def captura(fn):
    CAPTURAS[fn.__name__] = fn
    return fn


@captura
def sala_de_espera():
    w = ventana_principal()
    entrar(w)
    recortar(w, "barra-sala", (0, 0, w.width(), BARRA))
    w.close()


def abrir(w, nombre):
    """Abre la subventana como el botón de la barra."""
    w.activate_auto(nombre)
    procesar()
    return w.subw[nombre]


def agenda_lista(w):
    frame = abrir(w, "AGENDA")
    ag = frame.obj
    ag.refresh_async = ag.refresh
    ag._pedir_practica = lambda: ag._on_practica_fetched(agenda_mod.lista_practica())
    ag.refresh()
    procesar()
    return frame, ag


def fila_de(ag, apellido):
    for r in range(ag.tableWidget.rowCount()):
        for c in range(ag.tableWidget.columnCount()):
            item = ag.tableWidget.item(r, c)
            if item is not None and item.text() == apellido:
                return r
    raise LookupError(apellido)


def _turnos_demo():
    """La agenda relativa al ingreso, como la arma core/agenda_relativa: cada
    paciente con su turno y su llegada a la sala de espera (minutos desde ahora)."""
    from datetime import datetime, timedelta
    ahora = datetime.now().replace(microsecond=0)
    agenda_ = _ESTADO["agenda_1"]
    plan = {"100": (-55, -63), "101": (-30, -38), "102": (-5, -12), "103": (12, -3), "104": (32, 17)}
    for key, (turno, llegada) in plan.items():
        e = agenda_[key]
        e.duracion_min = 25
        e.turno_inicio = ahora + timedelta(minutes=turno)
        e.turno_fin = e.turno_inicio + timedelta(minutes=25)
        e.llegada = ahora + timedelta(minutes=llegada)
    snap = _caso("37")["paciente_snapshot"]
    agenda_["105"] = AgendaEntry(
        fecha=HOY, hora="12:30", nombre=snap["nombre"].split()[0], apellido=snap["apellido"], rut=snap["rut"],
        fecha_nac=snap["fecha_nac"], procedimiento="Audiometría + impedanciometría", case_id="37",
        atencion={}, duracion_min=25, continua_de=100)


@captura
def agenda():
    w = ventana_principal()
    entrar(w)
    _turnos_demo()
    frame, ag = agenda_lista(w)
    ag.tableWidget.selectRow(fila_de(ag, "Contreras Lagos"))
    procesar()
    guardar(frame, "agenda")
    ag.tableWidget.selectRow(fila_de(ag, "Rivas Henríquez"))
    procesar()
    guardar(frame, "agenda-en-sala")
    ag.btn_practica.setChecked(True)
    procesar()
    ag.tableWidget.selectRow(fila_de(ag, "Muñoz Sepúlveda"))
    # Más ancha que la agenda (940 px): con el panel de capítulos al lado, la
    # tabla de práctica no muestra Nacimiento y sale la barra horizontal.
    sub = subventana(frame)
    sub.setMinimumWidth(1180)
    sub.resize(1180, sub.height())
    procesar()
    guardar(frame, "practica-libre")
    w.close()


def atendiendo(cid="38", datos=None, grande=False):
    """La ventana con una atención abierta del paciente `cid` de la agenda."""
    w = ventana_principal(*((1600, 1000) if grande else (1280, 760)))
    entrar(w, datos)
    frame, ag = agenda_lista(w)
    key = next((k for k, e in _ESTADO["agenda_1"].items() if e.case_id == cid), None)
    if key is None:  # paciente que no está en la agenda del día: se le agrega la cita
        snap = _caso(cid)["paciente_snapshot"]
        key = str(200 + int(cid))
        _ESTADO["agenda_1"][key] = AgendaEntry(
            fecha=HOY, hora="12:00", nombre=snap["nombre"].split()[0], apellido=snap["apellido"],
            rut=snap["rut"], fecha_nac=snap["fecha_nac"], procedimiento="EOA+PEATC", case_id=cid, atencion={})
        ag.refresh()
    # Una sola atención abierta a la vez: la de ejemplo de la agenda (Carolina)
    # se libera salvo que sea la elegida.
    for k, e in _ESTADO["agenda_1"].items():
        if k != key and (e.atencion.get(ALUMNO["user"]) or {}).get("estado") == "atendiendo":
            e.atencion = {}
    # Llegó a la hora: la cita era hace dos minutos.
    _ESTADO["agenda_1"][key].hora = agenda_mod.QTime.currentTime().addSecs(-120).toString("HH:mm")
    if w.data_current_key is not None and str(w.data_current_key) != str(key):
        w.data_current_key = None   # la atención de ejemplo de la agenda no se arrastra
        w.paciente_actual = None
    w.atender_paciente(key)
    procesar()
    w.lbl_cronometro.setText("00:12:34")
    ag.refresh()
    ag.tableWidget.selectRow(fila_de(ag, _caso(cid)["paciente_snapshot"]["apellido"]))
    procesar()
    return w, frame, ag


@captura
def atencion():
    w, frame, ag = atendiendo()
    x, y, ancho, alto = rect_de(w, frame, 10)
    recortar(w, "atendiendo", (0, 0, w.width(), y + alto))
    recortar(w, "barra-estado", (0, w.height() - 26, w.width() // 2, 26))
    w.close()


import agenda.ChatPaciente as chat_mod  # noqa: E402
from core import secretaria as secretaria_mod  # noqa: E402
from core import configuracion as configuracion_mod  # noqa: E402
from core.preferencias import preferencias  # noqa: E402
from PySide6.QtWidgets import QTabWidget, QMessageBox  # noqa: E402


def _sala(cid):
    out = []
    for p in _caso(cid)["Sala"]["personas"]:
        rol = p["rol"]
        etiqueta = p["nombre"] if p.get("es_paciente") else f"{p['nombre'].split()[0]} ({'Esposa' if rol == 'conyuge' else rol.capitalize()})"
        out.append({"id": p["id"], "nombre": p["nombre"], "rol": rol, "etiqueta": etiqueta,
                    "es_paciente": bool(p.get("es_paciente")), "informante": bool(p.get("informante"))})
    return out


chat_mod.sala_del_caso = lambda cid, *a, **k: _sala(cid)
chat_mod.foto_paciente = lambda *a, **k: None


@captura
def ficha_y_chat():
    w, frame, ag = atendiendo("36")
    ag.btn_ver_ficha.click()
    procesar()
    guardar(w.subw["FICHA"], "ficha-clinica")
    w.abrir_chat_paciente()
    procesar(20)
    chat = w.subw["CHAT"].obj
    chat._aplicar_sala(_sala("36"))
    chat._burbuja_usuario("Buenos días, don Hernán. ¿Qué lo trae por acá?")
    chat._burbuja_persona("p1", "Hernán", "Buenos días. Mire, la verdad yo escucho bien, pero mi señora insiste en que viniera.")
    chat._burbuja_persona("a1", "Gladys (Esposa)", "Es que pone la tele fortísimo y en los almuerzos no entiende nada de lo que le dicen los nietos.")
    chat._burbuja_usuario("¿Siente algún ruido o zumbido en los oídos?")
    chat._burbuja_persona("p1", "Hernán", "Un siseo, en los dos oídos, más que nada cuando está todo en silencio.")
    procesar()
    guardar(subventana(w.subw["CHAT"]), "chat")
    # Sin respuesta del servidor: tras el reintento automático queda el botón.
    chat._burbuja_usuario("¿Desde cuándo nota que escucha menos?")
    chat._mensaje_pendiente = "¿Desde cuándo nota que escucha menos?"
    chat._intentos = chat.REINTENTOS_AUTOMATICOS
    chat._on_fallo(chat._case_id, chat._mensaje_pendiente, "sin conexión")
    procesar()
    guardar(subventana(w.subw["CHAT"]), "chat-reintentar")
    w.close()


@captura
def evolucion():
    w, frame, ag = atendiendo("38")
    ag.btn_atender.click()
    procesar()
    evo = w.subw["EVOLUCION"]
    from PySide6.QtWidgets import QPlainTextEdit, QTextEdit
    caja = evo.obj.findChild(QPlainTextEdit) or evo.obj.findChild(QTextEdit)
    caja.setPlainText("Paciente de 46 años, consulta por crisis de vértigo con plenitud aural y zumbido en OI. "
                      "Se realiza audiometría tonal con enmascaramiento, logoaudiometría, pruebas supraliminares "
                      "e impedanciometría.")
    evo.resize(520, 430)
    guardar(evo, "evolucion")
    w.close()


@captura
def karime():
    w, frame, ag = atendiendo("38")
    sec = w.secretaria
    sec.avisar("Raúl Saavedra ya llegó y está en la sala de espera. ¿Le falta mucho?")
    procesar()
    import time
    t0 = time.time()
    while time.time() - t0 < 0.6:
        procesar()
    aviso = sec._avisos[-1]
    x, y, ancho, alto = rect_de(w, aviso, 16)
    recortar(w, "karime", (x - 200, y - 40, ancho + 200, alto + 56))
    w.close()


INBOX = [
    {"id": 2, "remitente": "OIRS (simulada)", "asunto": "Sugerencia de mejora sobre tu atención", "leido": False,
     "created_at": "2026-10-08 18:40", "tipo_label": "Sugerencia de mejora",
     "aviso": "Mensaje simulado: lo escribe el paciente virtual del caso según cómo se sintió tratado. Es parte del ejercicio para practicar el trato, no es un reclamo real ni queda en ningún registro fuera de LabSim.",
     "cuerpo": "La señorita fue amable, pero me hizo muchas preguntas seguidas y no me explicó para qué era cada examen. "
               "Me habría gustado saber al final qué tenía que hacer."},
    {"id": 1, "remitente": "Docente", "asunto": "Bienvenida a la práctica libre", "leido": True,
     "created_at": "2026-10-07 09:00", "tipo_label": "Mensaje docente",
     "cuerpo": "Ya están disponibles los pacientes de práctica. Pueden atenderlos las veces que quieran."},
]
inbox_mod.inbox_list = lambda *a, **k: [dict(x) for x in INBOX]
inbox_mod.inbox_marcar_leido = lambda *a, **k: None


@captura
def bandeja():
    w = ventana_principal()
    entrar(w)
    frame = abrir(w, "INBOX")
    frame.obj.refresh()
    frame.obj.tabla.selectRow(0) if hasattr(frame.obj, "tabla") else None
    procesar()
    guardar(frame, "bandeja-oirs")
    w.close()


mis_mod.mis_atenciones = lambda: [
    {"appointment_id": 101, "case_id": "34", "nombre": "Carolina", "apellido": "Muñoz Sepúlveda",
     "fecha": "08-10-26", "hora": "20:00", "hora_real": "20:02", "updated_at": "2026-10-08 20:41",
     "procedimiento": "Audiometría + impedanciometría", "practica": True, "n_chat_messages": 14,
     "stats": {"n_sessions": 3, "total_duration_s": 2410, "avg_delta_s": 6.2, "long_pauses": 2, "no_pause_actions": 11},
     "nota": "Hipoacusia conductiva moderada OD. Se sugiere evaluación por otorrinolaringología.",
     "evolucion_comments": [{"comment": "Bien la conclusión. Falta mencionar el resultado de la impedanciometría.",
                             "teacher_name": "Docente", "created_at": "2026-10-09 10:15"}],
     "ficha_estudio": True},
    {"appointment_id": 100, "case_id": "33", "nombre": "Tomás", "apellido": "Fuentes Riquelme",
     "fecha": "07-10-26", "hora": "18:30", "procedimiento": "Audiometría + impedanciometría", "practica": True},
]
mis_mod.mi_conversacion = lambda cita: [
    {"role": "user", "content": "Hola, ¿cómo está? ¿Qué la trae por acá?", "created_at": "20:03"},
    {"role": "assistant", "content": "Hola. Desde mi segundo embarazo escucho menos por el oído derecho, y tengo un zumbido.", "created_at": "20:03",
     "comments": [{"comment": "Buena pregunta abierta para partir.", "teacher_name": "Docente", "created_at": "2026-10-09 10:12"}]},
] if cita == 101 else []
mis_mod.mis_informes = lambda cita: [{"tipo": "EOA", "updated_at": "2026-10-08 20:30", "data": {}},
                                     {"tipo": "ABR", "updated_at": "2026-10-08 20:38", "data": {}}] if cita == 101 else []
mis_mod.Shedule = _SheduleFalso
mis_mod.CasesOffline = _CasosFalsos
mis_mod.estado_completo = lambda: {}


@captura
def mis_pacientes():
    w = ventana_principal()
    entrar(w)
    frame = abrir(w, "MIS_PACIENTES")
    mp = frame.obj
    mp._cargar(mp._leer_todo())
    esperar(0.8)
    for i, nombre in enumerate(["mis-pacientes", None, None, "mis-pacientes-examenes"]):
        mp.tabs.setCurrentIndex(i)
        if nombre:
            guardar(frame, nombre)
    w.close()


@captura
def configuracion():
    preferencias().cargar({})
    d = configuracion_mod.ConfiguracionDialog()
    main.Preferences.get_style(d)
    d.show()
    for i, nombre in enumerate(["config-atajos", None, "config-reportar"]):
        d.nav.setCurrentRow(i)
        if nombre == "config-reportar":
            # Sin la tabla "Qué se envía": trae el nombre y los datos de este equipo
            recortar(d, nombre, (0, 0, d.width(), int(d.height() * 0.5)))
        elif nombre:
            guardar(d, nombre)
    d.close()


@captura
def sesion_vencida():
    w = ventana_principal()
    entrar(w)

    def sacar():
        m = QApplication.activeModalWidget()
        if m is not None:
            m._esperado = True
            guardar(m, "sesion-vencida")
            m.done(0)
    QTimer.singleShot(300, sacar)
    try:
        w._sesion_perdida("vencida")
    except Exception:
        pass
    procesar()
    w.close()


import numpy as np  # noqa: E402
from PySide6.QtWidgets import QPushButton  # noqa: E402


def subventana(frame):
    """La QMdiSubWindow que envuelve al marco: se ve con el tamaño del layout,
    como en la app."""
    from PySide6.QtWidgets import QMdiSubWindow
    sub = frame
    while sub is not None and not isinstance(sub, QMdiSubWindow):
        sub = sub.parentWidget()
    return sub or frame


def mover(frame, x, y):
    from PySide6.QtWidgets import QMdiSubWindow
    sub = frame
    while sub is not None and not isinstance(sub, QMdiSubWindow):
        sub = sub.parentWidget()
    (sub or frame).move(x, y)
    procesar()


def ir_a_box(w, texto):
    for b in w.findChildren(QPushButton):
        if b.text() == texto and b.isVisible():
            b.click()
            procesar()
            return
    raise LookupError(texto)


@captura
def audiometro():
    w, frame, ag = atendiendo("38")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    recortar(w, "barra-audiologia", (0, 0, w.width(), BARRA))
    fa = abrir(w, "A")
    a = fa.obj.audiometro
    a.lbl_int_ch0.setText("40 dB HL")
    a.lbl_int_ch1.setText("60 dB HL")
    a.lbl_output_ch1.setText("Izquierda")
    a.lbl_stimOn_ch0.setStyleSheet("background-color: rgb(170,170,255);")
    a.response.upHand()
    # Elegida sin click: el click la dice por el talkback.
    comandos = fa.obj.comandos
    comandos.botones["colocar_fonos"].setChecked(True)
    comandos._pintar(comandos.botones["colocar_fonos"])
    guardar(fa, "audiometro-con-comandos")
    guardar(a, "audiometro")
    w.close()


@captura
def listas_de_palabras():
    w, frame, ag = atendiendo("38")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    fa = abrir(w, "A")
    fa.obj.audiometro.speech()   # Habla en un canal: Logoaudiometría
    guardar(fa, "listas-de-palabras")
    w.close()


def _z_montado(fz, oido="OD"):
    """El impedanciómetro con la sonda puesta (oliva que sella) en `oido` y el
    fono contra en el otro: sin eso la pantalla dice SONDA ABIERTA."""
    from impedanciometria.montaje import CONTRA, OLIVAS_MM, SONDA
    v = fz.obj
    if hasattr(v, "paciente"):
        v.paciente._elegir_oliva(OLIVAS_MM[len(OLIVAS_MM) // 2])
        v.paciente.poner(SONDA, oido)
        v.paciente.poner(CONTRA, "OI" if oido == "OD" else "OD")
        procesar()
    return getattr(v, "z", v)


@captura
def impedanciometro():
    w, frame, ag = atendiendo("34")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    fz = abrir(w, "Z")
    z = _z_montado(fz, "OD")
    z.new = [False, False]
    z.refresh()
    procesar()
    guardar(fz, "impedanciometro-timpanograma")
    w.close()
    # Reflejos con una curva de ejemplo: Ménière, OD sano, ipsi a 90 dB
    w, frame, ag = atendiendo("38")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    fz = abrir(w, "Z")
    z = _z_montado(fz, "OD")
    z.show_screen(z.Z_reflex)
    z.dial.setValue(90)
    z.reflex_stimulus()
    while z.time_reflex.isActive():
        z.reflex_animate()
    z.reflex_tone.stop()
    procesar()
    guardar(fz, "impedanciometro-reflejos")
    w.close()


@captura
def impedanciometro_decay_etf():
    w, frame, ag = atendiendo("38")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    fz = abrir(w, "Z")
    # Decay en OI (reflejo presente, se sostiene)
    z = _z_montado(fz, "OI")
    z.show_screen(z.Z_decay)
    z.dial.setValue(95)
    z.decay_stimulus()
    while z.time_decay.isActive():
        z.decay_animate()
    z.reflex_tone.stop()
    guardar(fz, "impedanciometro-decay")
    # ETF, membrana íntegra: reposo, +400 y tragar, -400 y tragar
    z = _z_montado(fz, "OD")
    z.show_screen(z.Z_etf)
    z.Z_etf.set_prueba("integra")
    for maniobra in ("reposo", "positiva", "negativa"):
        z.etf_maniobra(maniobra)
    guardar(fz, "impedanciometro-etf")
    w.close()
    # ETF, membrana perforada: el caso de otitis crónica con la ficha de un
    # oído perforado y trompa permeable (dato de ejemplo para el manual).
    CASOS["41"]["ETF"] = ["Normal", "Permeable"]
    try:
        w, frame, ag = atendiendo("41")
        frame.hide()
        ir_a_box(w, "Box Audiología")
        fz = abrir(w, "Z")
        z = _z_montado(fz, "OI")
        z.show_screen(z.Z_etf)
        z.Z_etf.set_prueba("perforada")
        z.dial.setValue(-200)
        z.etf_pressure = -200
        z.Z_etf.set_pressure(-200)
        z.etf_perforada()
        while z.time_etf.isActive():
            z.etf_animate()
        procesar()
        guardar(fz, "impedanciometro-etf-perforada")
        w.close()
    finally:
        CASOS["41"]["ETF"] = ["Normal", "Disfunción tubaria"]


@captura
def ot_ac():
    from PySide6.QtTest import QTest
    from PySide6.QtCore import Qt
    w, frame, ag = atendiendo("41")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    fo = abrir(w, "AC")
    v = fo.obj
    o = v.otoscopia
    carpeta = pathlib.Path(__file__).with_name("otoscopia")
    o._on_fotos_listas(o._case_id_pedido, (carpeta / "od.webp").read_bytes(), (carpeta / "oi.webp").read_bytes())
    procesar()
    cab = v.cabeza
    # Otoscopio en el conducto derecho
    v.elegir_herramienta("otoscopia")
    cab.mirar_oido("od")
    procesar()
    c = cab._centro_conducto("od")
    pt = QPoint(int(c.x()), int(c.y())) if c is not None else QPoint(cab.width() // 2, cab.height() // 2)
    print("  centro:", c, cab.size(), cab.herramienta, file=_OUT)
    from PySide6.QtGui import QMouseEvent
    from PySide6.QtCore import QEvent, QPointF
    for d in (0, 3):
        pos = QPointF(pt.x() + d, pt.y() + d)
        cab.mouseMoveEvent(QMouseEvent(QEvent.Type.MouseMove, pos, cab.mapToGlobal(pos),
                                       Qt.MouseButton.NoButton, Qt.MouseButton.NoButton, Qt.KeyboardModifier.NoModifier))
        esperar(0.3)
    print("  conducto:", cab._conducto, file=_OUT)
    guardar(subventana(fo), "ot-ac-otoscopio")
    cab._salir()
    # Diapasón apoyado en la mastoides derecha
    v.elegir_herramienta("diapason")
    cab.mirar_oido("od")
    procesar()
    ac = v.acumetria
    ac.btn_golpear.click() if hasattr(ac, "btn_golpear") else None
    procesar()
    w_, h_ = cab.width(), cab.height()
    hallado = False
    for fx in (0.47, 0.45, 0.49, 0.43, 0.41):
        for fy in (0.56, 0.6, 0.52, 0.64, 0.48):
            QTest.mouseClick(cab, Qt.MouseButton.LeftButton, Qt.KeyboardModifier.NoModifier,
                             QPoint(int(w_ * fx), int(h_ * fy)))
            procesar()
            if ac._apoyo and ac._apoyo.get("zona") != "mastoides":
                ac._retirar()
            if ac._apoyo and ac._apoyo.get("zona") == "mastoides":
                hallado = True
                break
        if hallado:
            break
    print("  apoyo:", ac._apoyo, file=_OUT)
    esperar(0.5)
    guardar(subventana(fo), "ot-ac-diapason")
    # Informe: marcas en la otoscopía y los diapasones
    v.tabs.setCurrentIndex(1)
    o.informe.from_dict({"od": {"cae": ["cae_normal"]},
                         "oi": {"cuadrantes": {"pars_flaccida": ["retraction", "cholesteatoma"]},
                                "cae": ["cae_otorrhea"], "observaciones": "Otorrea escasa en el conducto."}})
    procesar()
    guardar(subventana(fo), "ot-ac-informe")
    w.close()


def _pico(grafico, curva, desde, hasta, maximo=True):
    x, y = grafico.data[curva]["ipsi_xy"]
    x, y = np.asarray(x), np.asarray(y)
    m = (x >= desde) & (x <= hasta)
    i = np.argmax(y[m]) if maximo else np.argmin(y[m])
    return float(x[m][i])


def _abr_listo(cid, prueba="ABR"):
    w, frame, ag = atendiendo(cid, grande=True)
    frame.hide()
    ir_a_box(w, "Box Electrofisiología")
    recortar(w, "barra-electrofisiologia", (0, 0, w.width(), BARRA))
    fa = abrir(w, "ABR")
    v = fa.obj
    if prueba != "ABR":
        v.control.cb_test.setCurrentText(prueba)
    # Un registro bien configurado (al alumno le toca armarlo: arranca con
    # tasa y promediaciones al azar). El ECochG trae su estándar de docente.
    if prueba == "ABR":
        v.control.set_data({"stim": "Click", "pol": "Alternada", "int": 80, "rate": 21.1,
                            "filter_passhigh": "100", "filter_down": "3000", "average": 2000})
    else:
        v.docente = True
        v.apply_standard_setup(prueba)
        v.docente = False
    procesar()
    return w, fa, v


def _registrar(v, intensidad, lado="OD"):
    v.control.cb_side.setCurrentIndex(v.control.cb_side.findText(lado))
    v.control.sb_intencity.setValue(intensidad)
    v.control.start_capture()
    for _ in range(800):
        v.capture()
        if v.state_capture != "record":
            break


@captura
def abr():
    w, fa, v = _abr_listo("33")
    # Sin electrodos no hay registro: el montaje de libro, como lo deja el alumno.
    v.montaje.de_libro(1)
    procesar()
    guardar(fa, "abr-electrodos")
    v.tabWidget.setCurrentWidget(v.abr)
    procesar()
    for intensidad in (80, 60, 40, 20):
        _registrar(v, intensidad, "OD")
    for intensidad in (80, 40):
        _registrar(v, intensidad, "OI")
    for _ in range(15):
        v.refresh_eeg()
    v.btn_scale_plus.click()
    v.btn_scale_plus.click()
    # Ondas marcadas en todas las curvas de los dos oídos, como lo haría el
    # alumno: la latencia crece al bajar la intensidad (ventana corrida
    # ~0,4 ms cada 20 dB) y bajo 60 dB solo se marca la V. Así el gráfico de
    # Latencia/Intensidad tiene puntos y no solo la banda normativa.
    for g in (v.graph_r, v.graph_l):
        for curva, intensidad in sorted(g.curve_int.items(), key=lambda kv: -kv[1]):
            corrimiento = max(0, 80 - intensidad) / 20 * 0.4
            ondas = {"I": (1.2, 2.0), "III": (3.3, 4.2), "V": (5.2, 6.4)} if intensidad >= 60 else {"V": (5.2, 6.4)}
            lado = "0" if g is v.graph_r else "1"
            g.active_curve(curva)
            for onda, (a, b) in ondas.items():
                # Como el alumno: cursor A sobre el pico y clic en las celdas
                # de latencia y amplitud de la tabla (measure_action anota en
                # la memoria y dibuja la marca).
                g.inf_a.setPos((_pico(g, curva, a + corrimiento, b + corrimiento), 0))
                procesar()
                v.measure_action({lado: {f"{onda}_L": None}})
                v.measure_action({lado: {f"{onda}_A": None}})
    v.graph_r.active_curve(max(v.graph_r.curve_int, key=lambda k: v.graph_r.curve_int[k]))
    procesar()
    guardar(fa, "abr")
    v.tabWidget.setCurrentIndex(1) if hasattr(v, "tabWidget") else None
    for tabs in fa.findChildren(QTabWidget):
        textos = [tabs.tabText(i) for i in range(tabs.count())]
        if "Latencia/Intensidad" in textos:
            tabs.setCurrentIndex(textos.index("Latencia/Intensidad"))
            guardar(fa, "abr-latencia-intensidad")
            tabs.setCurrentIndex(textos.index("Conclusiones"))
            v.report.text_edit_1.setPlainText("Ondas I, III y V presentes y reproducibles en OD a 80 dB nHL.")
            guardar(fa, "abr-conclusiones")
            tabs.setCurrentIndex(0)
    w.close()


@captura
def abr_avanzados():
    from abr.AbrAdvanceSettings import AbrAdvanceSettings
    w, fa, v = _abr_listo("33")
    d = AbrAdvanceSettings(v.technical, "ABR", v)
    main.Preferences.get_style(d)
    d.show()
    for tabs in d.findChildren(QTabWidget):
        for i in range(tabs.count()):
            tabs.setCurrentIndex(i)
            guardar(d, f"abr-avanzados-{i + 1}")
        break
    d.close()
    w.close()


@captura
def ecochg():
    w, fa, v = _abr_listo("38", "ECochG")
    v.control.sb_prom.setValue(1500)
    v.tabWidget.setCurrentWidget(v.abr)
    _registrar(v, 90, "OI")
    g = v.graph_l
    curva = max(g.curve_int, key=lambda k: g.curve_int[k])
    g.act_curve = curva
    x, y = g.data[curva]["ipsi_xy"]
    x, y = np.asarray(x), np.asarray(y)
    ap = v.last_metadata.get("ecochg_ap_lat") or float(x[np.argmin(y[(x > 0.8) & (x < 2.5)]) + np.argmax(x > 0.8)])
    from abr import ecochg as ec
    base = float(np.mean(y[x < 0.25]))
    i_pa = int(np.argmin(np.abs(x - ap)))
    cruces = np.where(y[i_pa:] >= base)[0]
    puestas = [("BL", 0.15), ("PS", ap - ec.SP_SHOULDER_MS), ("PA", ap)]
    if len(cruces):
        puestas.append(("FIN", float(x[i_pa + cruces[0]])))
    for marca, lat in puestas:
        g.current_lat = lat
        g.create_marks(marca)
    procesar()
    guardar(fa, "ecochg")
    w.close()


@captura
def aabr():
    w, frame, ag = atendiendo("33", grande=True)
    frame.hide()
    ir_a_box(w, "Box Electrofisiología")
    rn = dict(_caso("35"), nombre="RN Soto", edad=0, edad_horas=30)
    fa = abrir(w, "AABR")
    a = fa.obj
    a.la_super(rn, 7)
    a.start()
    procesar()
    if a.corriendo:
        a.probe.fit_quality = 0.9
        a._sonda_lista()
        if a.corriendo:
            a._fase_registro()
            for _ in range(3000):
                if not a.corriendo:
                    break
                a._tick()
    procesar()
    guardar(fa, "aabr")
    w.close()


def _correr_oae(panel, lado):
    for b in panel.findChildren(QPushButton):
        if b.text() == lado:
            b.click()
    panel._on_start()
    panel._run_capture()
    for _ in range(3000):
        if not panel._anim_timer.isActive():
            break
        panel._anim_tick()
    procesar()


@captura
def eoa():
    w, frame, ag = atendiendo("34", grande=True)
    frame.hide()
    ir_a_box(w, "Box Electrofisiología")
    fe = abrir(w, "EOAS")
    o = fe.obj
    _correr_oae(o.teoae_panel, "OI")
    guardar(fe, "eoa-teoae")
    o.tabs.setCurrentIndex(1)
    _correr_oae(o.dpoae_panel, "OD")
    _correr_oae(o.dpoae_panel, "OI")
    guardar(fe, "eoa-dpoae")
    o.tabs.setCurrentIndex(o.tabs.count() - 1)
    procesar()
    guardar(fe, "eoa-informe")
    w.close()


@captura
def vemp():
    w, frame, ag = atendiendo("38", grande=True)
    frame.hide()
    ir_a_box(w, "Box Electrofisiología")
    fv = abrir(w, "VEMP")
    v = fv.obj
    for lado in ("OD", "OI"):
        (v.control.btn_od if lado == "OD" else v.control.btn_oi).click()
        procesar()
        aju = v.control.ajustes()
        reg = v.sesion.nuevo(aju, v.motor.eje(aju.subtipo))
        reg.acumular(v.motor.lote(aju, 60.0, 200))
        reg.terminado = True
        v.trazas[reg.lado].agregar(reg)
        for pico, lat in (("p13", 13.0), ("n23", 23.0)):
            plat, amp = reg.pico_cercano(lat, pico)
            v._marcar(reg.nombre, pico, plat, amp)
    v._refrescar_tabla()
    v._refrescar_analisis()
    procesar()
    guardar(fv, "vemp")
    w.close()


@captura
def ingreso():
    """El ingreso con código (enlaces de abajo) y la página de usuario, que trae Probar conexión."""
    from core.h_win import FrameSubMdi
    w = ventana_principal()
    w.toggle_login()
    procesar()
    login = next(f for f in w.findChildren(FrameSubMdi) if f.isVisible())
    obj = login.obj if hasattr(login, "obj") else login
    pag = obj.findChild(QWidget, "") if False else None
    x, y, ancho, alto = rect_de(w, login, 24)
    recortar(w, "login", (x, y - 24, ancho, alto + 24))
    obj.mostrar_pagina(obj.PAGINA_USUARIO)
    procesar()
    x, y, ancho, alto = rect_de(w, login, 24)
    recortar(w, "login-usuario", (x, y - 24, ancho, alto + 24))
    w.close()


@captura
def probar_conexion():
    from core import soporte
    texto = ("Prueba de red hacia labsim.example (2026-12-01 18:02:11 UTC)\n"
             "DNS: 41 ms → 203.0.113.10\n"
             "Conexión nueva 1: tcp 38 ms, tls 112 ms\nConexión nueva 2: tcp 37 ms, tls 109 ms\n"
             "Conexión nueva 3: tcp 40 ms, tls 118 ms\n"
             "Conexión ya abierta: 5/5 ok · promedio 44 ms\n"
             "Ping: 0 % perdidos de 4, promedio 36 ms\nRed normal hacia el servidor.")
    claves = {"red_dns": "41 ms → 203.0.113.10", "red_conexiones_nuevas": "3/3 ok",
              "red_resumen": "Red normal hacia el servidor."}
    soporte._medir_red = lambda: (claves, texto)
    d = soporte.DialogoPruebaRed()
    d.show()
    esperar(1.2)
    guardar(d, "probar-conexion")
    d.close()


@captura
def barras_nuevas():
    w, frame, ag = atendiendo("36")
    frame.hide()
    ir_a_box(w, "Box Rinología")
    recortar(w, "barra-rinologia", (0, 0, w.width(), BARRA))
    ir_a_box(w, "Laboratorio de sueño")
    recortar(w, "barra-sueno", (0, 0, w.width(), BARRA))
    w.close()


@captura
def examen_previo():
    """Lo que trae el paciente: 'Informe no adjunto' en la ficha, el papel que entrega en el chat y la hoja."""
    from core import ficha as ficha_mod
    import tempfile as _tf
    os.environ["LABSIM_RECURSOS"] = _tf.mkdtemp(prefix="labsim-previos-")
    CASOS["36"]["examenes_previos"] = [{"dias": -30, "prueba": "EOA", "OD": "Pasa", "OI": "Refiere"}]
    ficha_mod.entrega_por_chat = True
    ficha_mod.olvidar_entregas("36")
    w, frame, ag = atendiendo("36")
    ag.btn_ver_ficha.click()
    procesar()
    guardar(w.subw["FICHA"], "ficha-informe-no-adjunto")
    w.abrir_chat_paciente()
    procesar(20)
    chat = w.subw["CHAT"].obj
    chat._aplicar_sala(_sala("36"))
    chat._burbuja_usuario("¿Se ha hecho algún examen del oído antes de venir?")
    chat._burbuja_persona("p1", "Hernán", "Sí, me hice unas emisiones hace como un mes. Tengo el informe aquí.")
    chat._burbuja_usuario("¿Me lo puede mostrar, por favor?")
    chat._trae = ["EOA"]
    ficha_mod.registrar_entrega("36", ["EOA"])
    chat._papeles(["EOA"])
    procesar()
    guardar(subventana(w.subw["CHAT"]), "chat-informe-entregado")
    chat._ver_papel("EOA")
    procesar(20)
    esperar(0.5)
    if "PREVIO" in w.subw:
        guardar(w.subw["PREVIO"], "examen-previo")
    else:
        print("  sin PREVIO", file=_OUT)
    w.close()


@captura
def chat_dormir():
    from core import ficha as ficha_mod
    ficha_mod.entrega_por_chat = True
    w, frame, ag = atendiendo("36")
    w.abrir_chat_paciente()
    procesar(20)
    chat = w.subw["CHAT"].obj
    chat._aplicar_sala(_sala("36"))
    chat._burbuja_usuario("Para este registro necesito que esté lo más quieto posible. ¿Puede dormirse un rato?")
    chat._burbuja_persona("p1", "Hernán", "Bueno, voy a tratar de relajarme y dormirme.")
    procesar()
    guardar(subventana(w.subw["CHAT"]), "chat-dormir")
    w.close()


@captura
def evolucion_citar():
    w, frame, ag = atendiendo("38")
    key = next(k for k, e in _ESTADO["agenda_1"].items() if e.case_id == "38")
    _ESTADO["agenda_1"][key].duracion_min = 25
    ag.btn_atender.click()
    procesar()
    evo = w.subw["EVOLUCION"]
    evo.obj.chk_continuar.setVisible(True)
    evo.obj.chk_continuar.setChecked(True)
    from PySide6.QtWidgets import QTextEdit
    evo.obj.findChild(QTextEdit).setPlainText("Se realizó otoscopía y audiometría tonal. Falta logoaudiometría e impedanciometría.")
    evo.resize(540, 470)
    guardar(evo, "evolucion-citar")
    w.close()


@captura
def karime_citar():
    w, frame, ag = atendiendo("38")
    sec = w.secretaria
    sec.avisar("Pasaste de los 25 min. ¿Te pasas o lo citamos para terminar?",
                           [("Me paso", None), ("Citar para terminar", lambda: None)])
    esperar(0.8)
    aviso = sec._avisos[-1]
    x, y, ancho, alto = rect_de(w, aviso, 16)
    recortar(w, "karime-citar", (x - 160, y - 20, ancho + 200, alto + 50))
    w.close()


@captura
def z_sonda_abierta():
    w, frame, ag = atendiendo("34")
    frame.hide()
    ir_a_box(w, "Box Audiología")
    fz = abrir(w, "Z")
    z = fz.obj.z if hasattr(fz.obj, "z") else fz.obj
    z.new = [False, False]
    z.refresh()
    z.show_screen(z.Z_reflex) if False else None
    try:
        z.stimulus_click()
    except Exception as exc:
        print("  estímulo:", exc, file=_OUT)
    esperar(0.4)
    guardar(fz, "z-sonda-abierta")
    w.close()


@captura
def audiometro_bebe():
    # El mismo caso, con la edad de un bebé: la audiometría no se puede realizar.
    CASOS["34"]["edad"] = 1
    CASOS["34"]["edad_horas"] = None
    try:
        w, frame, ag = atendiendo("34")
        frame.hide()
        ir_a_box(w, "Box Audiología")
        fa = abrir(w, "A")
        recortar(fa, "audiometro-bebe", (240, 170, 800, 170))   # solo el aviso: el resto es blanco
        w.close()
    finally:
        CASOS["34"]["edad"] = 34


@captura
def invitado():
    from core import invitado as inv
    w = ventana_principal()
    inv.activar()
    try:
        w.toggle_login()
        procesar()
        w._data_login(inv.datos_login())
        procesar()
        frame = abrir(w, "AGENDA")
        ag = frame.obj
        ag.refresh_async = ag.refresh
        ag.btn_practica.setChecked(True)
        procesar()
        guardar(frame, "agenda-invitado")
    finally:
        inv.desactivar()
    w.close()


def _vigilante():
    """Un aviso modal inesperado colgaría el script: se anota y se cierra."""
    m = QApplication.activeModalWidget()
    if m is not None and not getattr(m, "_esperado", False):
        texto = getattr(m, "text", lambda: "")()
        print(f"  [modal cerrado] {m.windowTitle()}: {texto}", file=_OUT)
        m.done(0)


_TIMER_VIGILANTE = QTimer()
_TIMER_VIGILANTE.timeout.connect(_vigilante)
_TIMER_VIGILANTE.start(1500)


if __name__ == "__main__":
    pedidas = sys.argv[1:] or list(CAPTURAS)
    try:
        for nombre in pedidas:
            print(nombre, file=_OUT)
            CAPTURAS[nombre]()
    finally:
        registro.marcar_salida()
