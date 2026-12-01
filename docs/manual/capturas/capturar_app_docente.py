"""Capturas de la app de escritorio con sesión de DOCENTE (permiso 555) para el manual del docente.

    /home/nick/micromamba/envs/labsim/bin/python docs/manual/capturas/capturar_app_docente.py [nombre ...]

Reusa todo el armado de capturar_app.py (ventanas reales sin pantalla, sin red,
pacientes de casos_demo.json) y solo cambia la sesión: Andrea Soto Vidal, docente.
Salida: docs/manual/img/docente/app-*.png (o LABSIM_CAPTURAS_SALIDA).
"""
import os
import pathlib
import sys

RAIZ = pathlib.Path(__file__).resolve().parents[3]
os.environ.setdefault("LABSIM_CAPTURAS_SALIDA", str(RAIZ / "docs" / "manual" / "img" / "docente"))
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import capturar_app as A  # noqa: E402  (arma la app sin red; no saca nada por sí solo)

A.ALUMNO.update({"user": "andrea.soto", "name": "Andrea Soto Vidal", "permission": 555})

from PySide6.QtWidgets import QWidget  # noqa: E402
from core.h_win import FrameSubMdi  # noqa: E402


def login_docente():
    """La ventana de ingreso con usuario y contraseña (la misma que ve el alumno)."""
    w = A.ventana_principal()
    w.toggle_login()
    A.procesar()
    login = next(f for f in w.findChildren(FrameSubMdi) if f.isVisible())
    obj = login.obj if hasattr(login, "obj") else login
    obj.mostrar_pagina(obj.PAGINA_USUARIO)
    A.procesar()
    x, y, ancho, alto = A.rect_de(w, login, 24)
    A.recortar(w, "app-login-docente", (x, y - 24, ancho, alto + 24))
    w.close()


def agenda_docente():
    w = A.ventana_principal()
    A.entrar(w)
    frame, ag = A.agenda_lista(w)
    ag.tableWidget.selectRow(A.fila_de(ag, "Contreras Lagos"))
    A.procesar()
    A.guardar(frame, "app-agenda-docente")
    ag.btn_practica.setChecked(True)
    A.procesar()
    sub = A.subventana(frame)
    sub.setMinimumWidth(1180)
    sub.resize(1180, sub.height())
    ag.tableWidget.selectRow(A.fila_de(ag, "Muñoz Sepúlveda"))
    A.procesar()
    A.guardar(frame, "app-practica-docente")
    w.close()


CAPTURAS = {"app-login-docente": login_docente, "app-agenda-docente": agenda_docente}

if __name__ == "__main__":
    pedidas = sys.argv[1:] or list(CAPTURAS)
    done = set()
    try:
        for nombre in pedidas:
            fn = CAPTURAS.get(nombre) or CAPTURAS.get("app-agenda-docente")
            if fn in done:
                continue
            done.add(fn)
            print(nombre, file=A._OUT)
            fn()
    finally:
        A.registro.marcar_salida()
