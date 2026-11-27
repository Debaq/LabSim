"""La revisión de la ficha, de punta a punta: la app real registra y el
backend la evalúa (FichaTecnica), sin esperar a que haya prácticos.

La MainWindow, la agenda y la ficha son las de verdad; lo único falso es el
servidor (un estado con una cita y el caso 165, que trae dos exámenes). Un
alumno elige al paciente, abre la ficha, la mira un rato, abre uno de los
dos exámenes que trae, atiende y cierra la ficha. Lo que la app dejó en su
cola de registro (lo que subiría al servidor) pasa tal cual por
labsim_backend/src/FichaTecnica.php.

Así se encontró (2026-11-27) que el "se mostró" de la ficha nunca llegaba:
la agenda la mostraba antes de anotar de qué paciente era.
"""
import json
import os
import shutil
import subprocess
import sys
import tempfile
from copy import deepcopy

os.environ.setdefault("QT_QPA_PLATFORM", "offscreen")
os.environ.setdefault("LABSIM_DATA_DIR", tempfile.mkdtemp(prefix="labsim-e2e-"))
RAIZ = os.path.join(os.path.dirname(__file__), "..")
sys.path.insert(0, os.path.join(RAIZ, "src"))

from PySide6.QtCore import QDate  # noqa: E402
from PySide6.QtTest import QTest  # noqa: E402

from core.base import context  # noqa: E402,F401  (crea la QApplication)
from core import helpers  # noqa: E402
import main  # noqa: E402
# Con LABSIM_DATA_DIR la cola de registro va a esa carpeta y no a la del
# repo (la de la app de desarrollo, que sube a prod): ver get_log_queue.
assert str(main.LOCAL_LOG_QUEUE._db_path).startswith(os.environ["LABSIM_DATA_DIR"]), main.LOCAL_LOG_QUEUE._db_path

APP = context.app
CASO = json.load(open(os.path.join(os.path.dirname(__file__), "fixtures", "caso_con_previos.json"), encoding="utf-8"))
CITA = 501
ESTADO = {
    "students": [{"id": 7, "username": "alumno7"}],
    "appointments": [{"id": CITA, "fecha": QDate.currentDate().toString("dd-MM-yy"), "hora": "09:00",
                      "rut": CASO["paciente_snapshot"]["rut"], "nombre": "Ximena", "apellido": "Prueba",
                      "fecha_nac": "", "procedimiento": "Audiometría", "case_id": "165"}],
    "cases": [{"id": "165", "data": CASO}],
    "attendances": [],
    "config": {},
}


class _ServidorFalso:
    """El BackendClient: devuelve el estado de arriba y no hace nada más."""
    user = {"id": 7, "username": "alumno7"}

    def get_full_state(self):
        return deepcopy(ESTADO)

    def is_logged_in(self):
        return True

    def __getattr__(self, _nombre):
        return lambda *a, **k: {}


def _esperar(cond, ms=5000):
    for _ in range(ms // 50):
        APP.processEvents()
        if cond():
            return True
        QTest.qWait(50)
    return cond()


def _registro():
    """Lo que la app dejó en su cola local (lo que subiría al servidor)."""
    with main.LOCAL_LOG_QUEUE._connect() as conn:
        filas = conn.execute("SELECT ts, action, payload FROM pending_logs ORDER BY id").fetchall()
    return [{"client_ts": ts, "action": a, "payload": json.loads(p) if p else {}} for ts, a, p in filas]


def _ficha_tecnica(logs, caso):
    """FichaTecnica::evaluar del backend (PHP), con la zona de la app."""
    script = (
        "date_default_timezone_set('America/Santiago');"
        "require '" + os.path.abspath(os.path.join(RAIZ, "labsim_backend", "src", "FichaTecnica.php")) + "';"
        "$in = json_decode(stream_get_contents(STDIN), true);"
        "echo json_encode(FichaTecnica::evaluar($in['logs'], $in['caso']), JSON_UNESCAPED_UNICODE);"
    )
    r = subprocess.run(["php", "-r", script], input=json.dumps({"logs": logs, "caso": caso}),
                       capture_output=True, text=True, check=True)
    return json.loads(r.stdout)


def test_la_ficha_de_punta_a_punta():
    if shutil.which("php") is None:
        print("skip: sin php")
        return
    helpers._backend_client = _ServidorFalso()
    w = main.MainWindow()
    # El sync de fondo habla con el servidor de verdad (sin sesión acá): su
    # aviso de "sesión vencida" es modal y dejaría la prueba esperando.
    w._sesion_perdida = lambda *a, **k: None
    w.data_login = {"user": "alumno7", "name": "Alumno Siete", "permission": 444,
                    "modules": ["A", "AGENDA", "FICHA", "PREVIO", "CHAT", "EVOLUCION"], "prefs": {}}
    w.load_sub_windows()
    w.show()
    # Lo que iría al servidor, apagado: la cola de la atención y la subida
    w._encolar_atencion = lambda *a, **k: True
    w._subir_logs_ahora = lambda *a, **k: None
    w._recuperar_informes = lambda *a, **k: None
    w.report_autosave.iniciar = lambda *a, **k: None
    try:
        ag = w.subw["AGENDA"].obj
        ag.actualizar = lambda *a, **k: None
        assert _esperar(lambda: ag.tableWidget.rowCount() > 0), "la agenda no cargó la cita"
        ag.tableWidget.selectRow(0)
        ag.btn_ver_ficha.click()
        assert _esperar(w.ficha_abierta), "la ficha no se abrió"
        QTest.qWait(1500)
        fila = helpers.Shedule(ESTADO).data["agenda_1"][str(CITA)]
        hojas = main.ficha_clinica.examenes_que_trae(fila, CASO, todos=True)
        trae = [e for e, _ in hojas]
        assert len(trae) == 2, trae
        w.abrir_previo(dict(hojas)[trae[0]], trae[0])   # abre solo el primero
        w.atender_paciente(str(CITA))
        QTest.qWait(300)
        w.cerrar_ficha()
        APP.processEvents()

        logs = [l for l in _registro() if str(l["payload"].get("appointment_id")) == str(CITA)]
        acciones = [l["action"] for l in logs]
        for a in ("ficha_ver", "ficha_visible", "ficha_previo", "atencion_inicio"):
            assert a in acciones, f"falta {a} en el registro: {acciones}"
        visibles = [l["payload"]["visible"] for l in logs if l["action"] == "ficha_visible"]
        assert True in visibles and False in visibles, f"el se mostró / se cerró de la ficha: {visibles}"

        r = _ficha_tecnica(logs, CASO)
        reglas = {x["texto"]: x for x in r["reglas"]}
        revisa = reglas["Se revisa la ficha del paciente antes de empezar."]
        assert revisa["cumple"] is True, revisa
        assert "sin registro" not in revisa["detalle_docente"], revisa["detalle_docente"]
        abre = reglas["Se abren los exámenes que trae el paciente."]
        assert abre["cumple"] is False and abre["logro"] == 0.5, abre
        assert trae[1] in abre["detalle"], abre["detalle"]
        print("FichaTecnica:", json.dumps([[x["texto"], x["cumple"], x["detalle"], x.get("detalle_docente")] for x in r["reglas"]],
                                          ensure_ascii=False))
    finally:
        w.close()


if __name__ == "__main__":
    fallas = 0
    for nombre, fn in sorted(globals().items()):
        if nombre.startswith("test_") and callable(fn):
            try:
                fn()
                print(f"ok   {nombre}")
            except AssertionError as exc:
                fallas += 1
                print(f"FAIL {nombre}: {exc!r}")
            except Exception as exc:  # noqa: BLE001
                fallas += 1
                import traceback
                traceback.print_exc()
                print(f"ERROR {nombre}: {type(exc).__name__}: {exc}")
    sys.exit(1 if fallas else 0)
