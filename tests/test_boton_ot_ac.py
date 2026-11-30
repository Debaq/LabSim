"""Un solo botón para otoscopía y diapasones (2026-11-06).

El layout del servidor sigue mandando OT y AC por separado (para las
versiones anteriores); la app muestra un botón "OT/AC" que abre la ventana
de los dos (audiometria/ventana_ot_ac.py). Solo una sesión sin cuenta con su
propia lista (la estación OSCE) lo deja fuera.
"""
import os
import sys

os.environ.setdefault("QT_QPA_PLATFORM", "offscreen")
sys.path.insert(0, os.path.join(os.path.dirname(__file__), "..", "src"))

from PySide6.QtWidgets import QHBoxLayout, QPushButton, QWidget  # noqa: E402

from core.base import context  # noqa: E402,F401  (crea la QApplication)
from core.ui_helpers import ToolBar  # noqa: E402

APPS = {c: [False, c, i, [False, True], "max", "pre"] for i, c in enumerate(("OT", "AC", "A", "Z"), 1)}


class _Barra:
    chargeBtnsArea = ToolBar.chargeBtnsArea
    _module_visible = ToolBar._module_visible

    def __init__(self, modulos):
        self.boxs = {"Box_1": [True, ["OT", "AC", "A", "Z"], "Box Audiología"]}
        self.apps = APPS
        self._caja = QWidget()
        self.layouts = [None, QHBoxLayout(self._caja)]
        self.data_login = {"user": "x", "permission": 444, "modules": modulos}

    def activate_soft(self):
        pass

    def pintar_botones_modulos(self):
        pass

    def botones(self):
        lay = self.layouts[1]
        return [lay.itemAt(i).widget() for i in range(lay.count())
                if isinstance(lay.itemAt(i).widget(), QPushButton)]


def _nombres(modulos):
    barra = _Barra(modulos)
    barra.chargeBtnsArea("Box_1")
    return [(b.objectName(), b.text()) for b in barra.botones()]


def test_con_cuenta_hay_un_solo_boton():
    # Con cuenta no hay lista de módulos (2026-11-30): se ve todo
    assert _nombres(None) == [("btn_AC", "OT/AC"), ("btn_A", "A"), ("btn_Z", "Z")]


def test_el_invitado_tambien_lo_tiene():
    from core import invitado
    assert _nombres(invitado.MODULOS) == [("btn_AC", "OT/AC"), ("btn_A", "A"), ("btn_Z", "Z")]


def test_la_estacion_osce_no_lo_tiene():
    assert _nombres(["ABR"]) == []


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
    sys.exit(1 if fallas else 0)
