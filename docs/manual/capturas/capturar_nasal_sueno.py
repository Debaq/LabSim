"""Capturas de los equipos nasales, el laboratorio de sueño, el ASSR y los potenciales corticales
para el manual del estudiante. Un grupo por proceso:

    micromamba run -n labsim python docs/manual/capturas/capturar_nasal_sueno.py <grupo>

Arma cada ventana con los casos inventados de los tests (tests/test_nasal_*.py): no hay datos reales.
Las imágenes quedan en docs/manual/img/estudiante/.
"""
import os, sys, pathlib, tempfile, time, traceback

RAIZ = pathlib.Path(__file__).resolve().parents[3]
SALIDA = pathlib.Path(os.environ.get("LABSIM_CAPTURAS_SALIDA") or RAIZ / "docs" / "manual" / "img" / "estudiante")
os.environ["QT_QPA_PLATFORM"] = "offscreen"
os.environ["LABSIM_DATA_DIR"] = tempfile.mkdtemp(prefix="labsim-extra-")
os.chdir(RAIZ)
sys.path.insert(0, str(RAIZ / "src"))
sys.path.insert(0, str(RAIZ / "tests"))

import requests
def _sin_red(*a, **k):
    raise requests.ConnectionError("sin red")
requests.Session.request = _sin_red
requests.request = _sin_red
requests.get = requests.post = _sin_red

from PySide6.QtWidgets import QApplication
from PySide6.QtCore import QCoreApplication, QEvent
from core.base import context
import main
from nasal import sesion
APP = QApplication.instance()

class Cola:
    def push(self, *a, **k): pass
    def set_usuario(self, *a, **k): pass
sesion._cola = Cola()

ADMIN = {'permission': 777}
ALUMNO = {'permission': 1, 'name': 'Alumno'}


def procesar(n=8):
    for _ in range(n):
        APP.processEvents()
        QCoreApplication.sendPostedEvents(None, QEvent.DeferredDelete)


def guardar(w, nombre, size=(1400, 860), estilo=False):
    if estilo:   # como en la app: el QSS del tema cuelga de la ventana principal
        from PySide6.QtWidgets import QWidget, QVBoxLayout
        cont = QWidget()
        lay = QVBoxLayout(cont); lay.setContentsMargins(0, 0, 0, 0); lay.addWidget(w)
        main.Preferences.get_style(cont)
        guardar._cont = cont
        w_orig, w = w, cont
    w.resize(*size)
    w.show()
    procesar()
    time.sleep(0.2)
    procesar()
    SALIDA.mkdir(parents=True, exist_ok=True)
    ruta = SALIDA / f"{nombre}.png"
    w.grab().save(str(ruta))
    print("  ", ruta, flush=True)


CAPS = {}
def cap(fn):
    CAPS[fn.__name__] = fn
    return fn


# ---------- rinomanometría / rinometría ----------
import test_nasal_equipos as TE
from nasal.equipos import RinomanometriaWindow, RinometriaWindow

@cap
def rinomanometria():
    w = RinomanometriaWindow(data_login=ALUMNO)
    w.la_super(TE.caso('mixta'), 'rm-cap')
    TE.medir(w, 'D'); TE.medir(w, 'I')
    guardar(w, "rm")

@cap
def rinometria():
    w = RinometriaWindow(data_login=ALUMNO)
    w.la_super(TE.caso('mixta'), 'ra-cap')
    w._calibrar()
    TE.medir(w, 'D')
    f = w.res['reposo']['D']; v = f['auto']
    w.g_curva.marcador.arrastrar('mca1', v['dist1']); w.g_curva.marcador.arrastrar('mca2', v['dist2'])
    TE.medir(w, 'I')
    f = w.res['reposo']['I']; v = f['auto']
    w.g_curva.marcador.arrastrar('mca1', v['dist1']); w.g_curva.marcador.arrastrar('mca2', v['dist2'])
    procesar()
    w.lbl_mensaje.setText('')   # avisos de la lectura intermedia: ya movidos los cursores
    guardar(w, "ra", (1600, 1000))


# ---------- rinoscopía ----------
@cap
def rinoscopia():
    import test_nasal_rinoscopia as TR
    from nasal import RinoscopiaWindow as RW
    RW.TAM = 260
    sesion._actual = None
    w = RW.RinoscopiaWindow(data_login=ALUMNO)
    w.la_super(TR.caso('desviacion_derecha'), '42')
    TR.esperar(w)
    for _ in range(15):
        w._reclinar(+2)
    w.resize(1400, 860); w.show(); procesar()
    TR.esperar(w)
    from PySide6.QtTest import QTest
    from PySide6.QtCore import QPoint
    narinas, k = w.cara._narinas()
    pt = narinas['D'].toPoint()
    QTest.mouseMove(w.cara, pt)
    procesar(); QTest.qWait(100)
    QTest.mouseMove(w.cara, pt + QPoint(2, 2))
    procesar()
    guardar(w, "rs", (1400, 860))


# ---------- espirometría ----------
@cap
def espirometria():
    import test_nasal_espirometria as TS
    _d = TS.ventana.__defaults__; TS.ventana.__defaults__ = (_d[0], ALUMNO) + _d[2:]   # el alumno no ve lo del docente
    w, reloj = TS.ventana()
    TS.preparar(w)
    for _ in range(3):
        TS.maniobra_en_ventana(w, reloj)
    w._dar_bd(); w._saltar_espera()
    for _ in range(2):
        TS.maniobra_en_ventana(w, reloj)
    guardar(w, "esp")


# ---------- olfatometría ----------
@cap
def olfatometria():
    import test_nasal_olfatometria as TO
    _d = TO.ventana.__defaults__; TO.ventana.__defaults__ = (_d[0], ALUMNO) + _d[2:]   # el alumno no ve lo del docente
    from nasal import olfatometria as O
    w, reloj = TO.ventana()
    w._preguntar(); w._venda()
    while not O.terminada(w._escalera_de('ambas')):
        TO.presentar(w, reloj, O.escalera(w._escalera_de('ambas'))['siguiente'])
    w.cmb_prueba.setCurrentIndex(1)
    for _ in range(16):
        TO.presentar(w, reloj)
    w._venda()
    w.cmb_prueba.setCurrentIndex(2)
    for _ in range(16):
        TO.presentar(w, reloj)
    w.spin_t['ambas'].setValue(O.umbral_regla(w._escalera_de('ambas')))
    p = w._puntajes()['ambas']
    w.cmb_categoria.setCurrentIndex(w.cmb_categoria.findData(O.categoria(p['TDI'])))
    guardar(w, "olf")


# ---------- prick ----------
@cap
def prick():
    import test_nasal_prick as TP
    _d = TP.ventana.__defaults__; TP.ventana.__defaults__ = (_d[0], ALUMNO) + _d[2:]   # el alumno no ve lo del docente
    from nasal import prick as P
    w, reloj = TP.ventana()
    w._preguntar()
    orden = ['neg', 'dpte', 'dfar', 'gato', 'perro', 'pastos', 'alternaria', 'his']
    lugar = [(-14 if k < 4 else 14, 60 + (k % 4) * 25) for k in range(len(orden))]
    for k, c in enumerate(orden):
        TP.elegir(w, c); w._clic_brazo(*lugar[k])
    w.btn_modo['puncionar'].setChecked(True)
    for k in range(len(orden)):
        w._lanceta_nueva(); reloj.t += 5; w._clic_brazo(*lugar[k])
    w._secar(); reloj.t += 16 * 60
    for i, s in enumerate(w.sitios):
        w._seleccionar(i)
        v = w.papula(i)
        if v['mayor'] == 0:
            w._anotar('sin')
        else:
            w.lupa.ultima = round(v['mayor'] * 2) / 2; w._anotar('mayor')
            w.lupa.ultima = round(v['menor'] * 2) / 2; w._anotar('perpendicular')
    cor = w._correctos()
    for i in range(len(orden)):
        c = w.tabla.cellWidget(i, 5)
        c.setCurrentIndex(c.findData(cor[i]))
    w._seleccionar(1)
    guardar(w, "prick")


# ---------- cpap ----------
@cap
def cpap():
    import test_nasal_cpap as TC
    _d = TC.ventana.__defaults__; TC.ventana.__defaults__ = (_d[0], ALUMNO) + _d[2:]   # el alumno no ve lo del docente
    w = TC.ventana()
    w._empezar(); w.timer.stop()
    n = 0
    while not w.T.terminada and n < 14:
        w.T.avanzar(600)
        if w.T.cumple_criterio(w.ultimo_cambio):
            w._cambiar(1)
        n += 1
    w._tic()
    guardar(w, "cpap")


# ---------- polisomnografía ----------
@cap
def psg():
    import test_nasal_sueno as TZ
    _d = TZ.ventana.__defaults__; TZ.ventana.__defaults__ = (_d[0], ALUMNO) + _d[2:]   # el alumno no ve lo del docente
    w = TZ.ventana(TZ.caso({'perfil': 'grave'}))
    TZ.montar(w)
    e = w.eventos[len(w.eventos) // 3]
    w._ir_a(e['t'])
    guardar(w, "psg")

@cap
def psg_pieza():
    import test_nasal_sueno as TZ
    _d = TZ.ventana.__defaults__; TZ.ventana.__defaults__ = (_d[0], ALUMNO) + _d[2:]   # el alumno no ve lo del docente
    from nasal import sueno as Z
    w = TZ.ventana(TZ.caso({'perfil': 'moderado'}, edad=52, gender=0), )
    w.cmb_estudio.setCurrentIndex(w.cmb_estudio.findData('psg'))
    for k in Z.sensores_del_estudio('psg'):
        w.chk_sensor[k].click()
    w._registrar()
    TZ.esperar(lambda: w.S is not None)
    w.timer.stop()
    ao = next(x for x in w.S['ev'] if x['tipo'] == 'ao')
    w.t_actual = ao['t'] + ao['dur'] - 2
    w.dibujar()
    guardar(w, "psg-pieza")


# ---------- ABR: ASSR / cortical ----------
@cap
def assr():
    import test_assr as TA
    w = TA._ventana()
    w.control.start_capture()
    for _ in range(60):
        w.capture()
    guardar(w, "abr-assr", estilo=True)

@cap
def cortical():
    import test_cortical_panel as TCP
    w = TCP._ventana('MLR')
    TCP._capturar(w, 'OD'); TCP._capturar(w, 'OI')
    guardar(w, "abr-mlr", estilo=True)

@cap
def cortical_p300():
    import test_cortical_panel as TCP
    w = TCP._ventana('P300')
    TCP._capturar(w, 'OD')
    guardar(w, "abr-p300-tarea", estilo=True)


if __name__ == "__main__":
    pedidas = sys.argv[1:] or list(CAPS)
    for n in pedidas:
        print(n, flush=True)
        try:
            CAPS[n]()
        except Exception:
            traceback.print_exc()
    os._exit(0)
