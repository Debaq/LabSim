"""Configuración común de pytest para los tests de LabSim.

Al terminar, si se cargó Qt, pytest sale con os._exit, igual que la app
(main.py): sin desarmar el intérprete. Las ventanas que los tests dejan
vivas (pyqtgraph, módulos ABR, rinoscopía...) se destruirían ahí en
cualquier orden, con Qt mandando eventos a objetos de Python ya liberados:
pytest pasaba todos los tests y terminaba con violación de segmento.

Cerrar o borrar las ventanas entre tests no sirve: cambia lo que prueban
(test_abr_montaje falla) y el borrado final igual se cae con pyqtgraph.
Los tests que se corren como script (`python tests/test_x.py`) no pasan
por acá: para no tocar los datos del equipo, correrlos con
`LABSIM_DATA_DIR=$(mktemp -d)` o con pytest.
"""
import os
import sys
import tempfile

import pytest

# Los datos del equipo (la cola del registro, los respaldos de informes, las
# acciones pendientes) de los tests van a una carpeta temporal: sin esto la
# cola del registro era la del repo, la de la app de desarrollo, y lo que
# dejaban los tests lo subía a prod la siguiente sesión (2026-11-27). Va
# antes de que cualquier test importe la app.
os.environ.setdefault("LABSIM_DATA_DIR", tempfile.mkdtemp(prefix="labsim-tests-"))

_estado = 0


def pytest_sessionfinish(session, exitstatus):
    global _estado
    _estado = int(exitstatus)


@pytest.hookimpl(trylast=True)
def pytest_unconfigure(config):
    """Después del resumen de pytest y del resto de los plugins."""
    if "PySide6.QtCore" not in sys.modules:
        return
    sys.stdout.flush()
    sys.stderr.flush()
    os._exit(_estado)
