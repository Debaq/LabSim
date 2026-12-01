"""Módulo ABR (Potencial Evocado Auditivo de Tronco Cerebral).

Migrado desde simPEATC (Debaq/simPEATC, rama cleanup/fbs-remove) para
montarse como subventana MDI en LabSim (botón "ABR"). El modo OSCE, el
chequeo de licencia standalone, el timer/ciclo de examen propio (heredado
de cuando simPEATC corría solo con 2 casos random por sesión) y el banco
de 30 patologías hardcodeadas (antes en abr/conbinaciones.py) se sacaron
-- este módulo ahora sigue el mismo patrón que Audiometer/Z: sin
cronómetro propio, reacciona a la atención abierta en LabSim vía
la_super(data_current, appointment_id). Cada paciente trae su propia
definición ABR en cases.data['ABR']['OD'/'OI'] (ver CaseBuilder.php).
"""
import json
import os
import random

import numpy as np

from abr.ABR_generator import (DISCONNECTED, ABR_Curve, ABRGenerator, agitation_factor,
                               level_label, sl_reference,
                               case_quality, latency_intensity_band,
                               normative_limits, raw_eeg)
from abr import vigilia
from abr.estilo import QSS_ABR, TARJETAS
from core import tema
from core.cabeza_electrodos import MontajeElectrodos, zona_de
from abr.AssrPanel import AssrPanel
from abr.AssrResumen import AssrResumen
from abr.AbrAdvanceSettings import (ROTULO_MONTAJE, TRANSDUCERS, AbrAdvanceSettings,
                                    default_settings)
from abr.AbrControl import AbrControl
from abr.ECochG_generator import ECochG_Curve, burst_ps_ms
from abr.Cortical_generator import Cortical_Curve
from abr.AbrDetail import AbrDetail
from abr.AbrDetailAllCurves import AbrDetailAllCurves
from abr.AbrGraph import AbrGraph
from abr.AbrLatIntGraph import GraphLatInt
from abr.AbrReport import AbrReport
from abr.AbrSessions import (REPORT_TIPOS, curve_group, curve_order,
                             pack_trace, report_tipo, session_label,
                             test_of_report, unpack_trace)
from abr.AbrTable import AbrTable
from abr.MarcasAbr import MarcasAbr
from abr.CorticalTable import CorticalTable
from abr.EcochgTable import EcochgTable
from abr.protocols import get_protocol, standard_setup
from abr import assr, cortical, ecochg
from abr.EEG import EEG
from abr.FSP import FSP
from abr.UI.AbrMain_ui import Ui_MainWindow
from backend.client import BackendClient
from core.base import context
from core.estado_informe import EstadoInforme
from core.helpers import Preferences, es_docente
from core import hilos, respaldo_informes
from core.report_autosave import recuperar, subir_ahora
from core.rng import stable_seed
from PySide6.QtCore import QCoreApplication, Qt, QTimer
from PySide6.QtGui import QGuiApplication
from PySide6.QtWidgets import (QComboBox, QFrame, QHBoxLayout, QLabel, QMainWindow,
                               QMessageBox, QPushButton, QScrollArea, QSizePolicy, QSpacerItem,
                               QTabWidget, QVBoxLayout, QWidget)

tr = QCoreApplication.translate

# Cada cuanto se redibuja la curva mientras promedia. Estaba en 300 ms, o
# sea tres cuadros por segundo: la promediacion se veia a los saltos. Un
# tick cuesta ~30 ms de calculo, asi que hay lugar de sobra para tres veces
# mas cuadros; la DURACION de la captura no cambia, porque la cuenta de
# ticks se multiplico por lo mismo (ver fake_averages).
TIEMPO_ENTR_PROM = 100
CUADROS_POR_TICK_VIEJO = 3
# Refresco del monitor de EEG crudo. Es el trazo que corre SIEMPRE que hay
# un paciente cargado, promediando o no: ahi se ve el 50 Hz y la tension
# antes de gastar 2000 barridos en descubrirlos.
TIEMPO_EEG = 300
# Alto del dock de detalle con el monitor abierto. Eran 150 px cuando los
# dos graficos estaban vacios; con el EEG crudo y el FSP dibujando de
# verdad, a esa altura no se lee ninguno de los dos.
ALTO_DOCK_DETALLE = 220
# Solo la barra de título del dock: con el monitor plegado.
ALTO_DOCK_PLEGADO = 26
# En pantallas más bajas que esto el monitor (EEG, FSP y datos de la curva)
# arranca plegado: sus 220 px son lo que más falta le hace a las curvas.
ALTO_PANTALLA_MONITOR_PLEGADO = 820



# Tipos de informe que sube esta ventana (uno por prueba).
INFORME_TIPOS = ['ABR'] + list(REPORT_TIPOS.values())


# El montaje de electrodos de cada atención, en el equipo: si la app se
# cierra con el paciente en atención, al volver los electrodos siguen puestos
# y la piel preparada (ver _guardar_montaje / la_super). Se olvida a los 30
# días; también viaja en el informe (session_payload['montaje_estado']).
MONTAJE_OLVIDAR_DIAS = 30


def _archivo_montaje(usuario, cita):
    from core import rutas
    seguro = "".join(c for c in str(usuario) if c.isalnum() or c in "._-") or "anonimo"
    return rutas.carpeta("montajes") / f"{seguro}_{cita}.json"


def leer_montaje(usuario, cita):
    try:
        with open(_archivo_montaje(usuario, cita), encoding="utf-8") as f:
            return json.load(f)
    except (OSError, ValueError):
        return None


def guardar_montaje(usuario, cita, estado):
    import time
    ruta = _archivo_montaje(usuario, cita)
    try:
        tmp = ruta.with_suffix(".tmp")
        tmp.write_text(json.dumps(estado), encoding="utf-8")
        tmp.replace(ruta)
        limite = time.time() - MONTAJE_OLVIDAR_DIAS * 86400
        for viejo in ruta.parent.glob("*.json"):
            if viejo.stat().st_mtime < limite:
                viejo.unlink()
    except OSError as exc:
        print(f"ABR: no se pudo guardar el montaje: {exc}")


def _retomar(appointment_id):
    """Sesiones anteriores + lo guardado de esta atencion, fuera del hilo
    de la ventana (hilos.en_fondo, ver AbrMainWindow.fetch_sessions).
    None si no hay sesion con el servidor."""
    reports = None
    try:
        client = BackendClient(Preferences().get("BACKEND_URL"),
                               context.get_resource('json/session.json'))
    except Exception as exc:  # noqa: BLE001
        print(f"ABR: sin cliente del servidor: {exc}")
        return None
    if not client.is_logged_in():
        return None
    try:
        reports = client.get_patient_reports(appointment_id)
    except Exception as exc:  # noqa: BLE001
        # Sin conexion se atiende igual: solo no se ven las anteriores.
        print(f"ABR: no se pudieron traer las sesiones anteriores: {exc}")
    guardados = recuperar(appointment_id, INFORME_TIPOS, client)
    return appointment_id, reports, guardados, respaldo_informes.usuario_de(client)

class AbrMainWindow(QMainWindow, Ui_MainWindow):
    def __init__(self, data_login=None) -> None:
        QMainWindow.__init__(self)
        self.setupUi(self)
        # data_login: dict de la sesión de LabSim (user/name/permission), lo
        # entrega la ventana principal al montar esta subventana MDI.
        self.data_login = data_login
        # El docente encuentra el equipo en la configuracion estandar de la
        # prueba (ver protocols.STANDARD_SETUP); el alumno no.
        self.docente = es_docente((data_login or {}).get('permission'))
        self.setWindowTitle("ABR")
        self.data_current = None
        self.appointment_id = None
        # None = sin datos reales para ese oído (sin atención abierta, o
        # paciente sin ABR configurado en ese lado) -- no hay fallback
        # sintético, ver graph() para el guard antes de capturar.
        self.abr_od = None
        self.abr_oi = None
        # Bloque `Central` del paciente (latencia media y tardía). No es
        # por oído: el efecto electrodo es de un hemisferio.
        self.central = None

        self.control = AbrControl()
        # Sin atención abierta al crear la ventana (recién montada, antes
        # de cualquier la_super real) -- sin esto se podía capturar sin
        # ningún paciente cargado.
        self.control.setEnabled(False)
        self.detail = AbrDetail()
        self.report = AbrReport()
        # Una grilla para los dos oídos; cada AbrTable guarda los datos de uno.
        self.marcas_abr = MarcasAbr()
        self.table_l = AbrTable(1, self.marcas_abr)
        self.table_r = AbrTable(0, self.marcas_abr)
        self.eeg = EEG()
        self.fmp = FSP()
        self.detail_all = AbrDetailAllCurves()
        self.graph_r = AbrGraph(0)
        self.graph_l = AbrGraph(1)
        self.graph_lat_int = GraphLatInt()

        # "exam" haría que open_save_as_dialog use self.report.case, que ya
        # no existe (el caso viene de data_current, no de un índice propio).
        self.report.type_use = "custom"
        self.report.set_le_eva(self.data_login.get("name", "") if self.data_login else "")

        self.layout_abr.addWidget(self.graph_r)
        self.layout_abr.addWidget(self.graph_l)
        # El ASSR no se lee en el tiempo: tiene su propio panel (rastro, FFT,
        # vectores y audiograma eHL) en el lugar de los dos graficos.
        self.assr_panel = AssrPanel()
        self.assr_panel.setVisible(False)
        self.layout_abr.addWidget(self.assr_panel)
        self.assr_panel.finished.connect(self.assr_terminado)
        # Ficha Latencia/Intensidad: el gráfico y, debajo, el resumen de curvas.
        ficha_lat_int = QWidget()
        columna_lat_int = QVBoxLayout(ficha_lat_int)
        columna_lat_int.setContentsMargins(0, 0, 0, 0)
        columna_lat_int.addWidget(self.graph_lat_int, 1)
        self.layout_resumen_lat_int = QVBoxLayout()
        columna_lat_int.addLayout(self.layout_resumen_lat_int)
        self.layout_lat_int.addWidget(ficha_lat_int)
        self.ficha_lat_int = ficha_lat_int
        # En el ASSR no hay latencias: en esa pestaña van los umbrales (la
        # grilla de detección y el audiograma estimado, ver AssrResumen).
        self.assr_resumen = AssrResumen()
        self.assr_resumen.setVisible(False)
        self.layout_lat_int.addWidget(self.assr_resumen)
        self.layout_report.addWidget(self.report)
        # Se guarda solo (core/report_autosave.py); bajo la conclusion se ve
        # si quedo guardado, con una linea por prueba (ABR, ECochG).
        self.estado_informe = EstadoInforme()
        self.report.layout_estado.addWidget(self.estado_informe)
        self.detail.layout_tab1_secction1.addWidget(self.eeg)
        self.detail.layout_tab1_secction2.addWidget(self.fmp)
        # EEG y FSP mitad y mitad, fijo. Los espaciadores del .ui repartían
        # según lo que pidiera cada gráfico, y el EEG volvía de la pestaña
        # Electrodos (más ancho) comiéndose al FSP.
        monitor = self.detail.horizontalLayout_2
        for espaciador in (self.detail.horizontalSpacer, self.detail.horizontalSpacer_2):
            espaciador.changeSize(6, 0, QSizePolicy.Policy.Fixed, QSizePolicy.Policy.Minimum)
        monitor.setStretch(monitor.indexOf(self.detail.layout_tab1_secction1), 1)
        monitor.setStretch(monitor.indexOf(self.detail.layout_tab1_secction2), 1)
        for grafico in (self.eeg, self.fmp):
            grafico.setMinimumWidth(0)
            politica = grafico.sizePolicy()
            politica.setHorizontalPolicy(QSizePolicy.Policy.Ignored)
            grafico.setSizePolicy(politica)
        self.detail.layout_tab2.addWidget(self.detail_all)
        # Panel izquierdo con dos fichas: lo que se configura y lo que se
        # mide. Se usan en momentos distintos (registrando / marcando), y así
        # las tablas dejan de comerse una columna entera de la ventana.
        self.panel_tabs = QTabWidget()
        self.panel_tabs.setObjectName("panelTabs")
        self.panel_tabs.setDocumentMode(True)
        # Parámetros avanzados (antes en el menú Archivo, que ya no existe)
        # queda como botón al pie de la configuración.
        pagina_config = QWidget()
        columna_config = QVBoxLayout(pagina_config)
        columna_config.setContentsMargins(0, 0, 0, 4)
        columna_config.setSpacing(6)
        columna_config.addWidget(self.control, 1)
        self.btn_avanzados = QPushButton(tr("AbrMainWindow", "Parámetros avanzados…"))
        self.btn_avanzados.setObjectName("btnAvanzados")
        self.btn_avanzados.setToolTip(tr(
            "AbrMainWindow", "Configuración del equipo: transductor, ventana, unidad del nivel…"))
        columna_config.addWidget(self.btn_avanzados)
        self.panel_tabs.addTab(pagina_config, tr("AbrMainWindow", "Configuración"))
        self.layout_panel_izquierdo.addWidget(self.panel_tabs)
        self.layout_panel_monitor.addWidget(self.detail)
        marcas = QWidget()
        marcas.setObjectName("marcasPagina")
        self.layout_marcas = QVBoxLayout(marcas)
        self.layout_marcas.setContentsMargins(6, 6, 6, 6)
        self.layout_marcas.setSpacing(8)
        self.layout_marcas.addWidget(self.marcas_abr)
        # Las tablas del ECochG viven al lado de las del ABR y se muestran
        # segun la prueba activa (ver apply_test_widgets): son dos examenes
        # que no comparten NI UNA medida --ondas I-V contra razon PS/PA--
        # asi que no hay una tabla que sirva para los dos.
        self.table_ec_r = EcochgTable(0)
        self.table_ec_l = EcochgTable(1)
        self.layout_marcas.addWidget(self.table_ec_r)
        self.layout_marcas.addWidget(self.table_ec_l)
        # Y las de latencia media y tardia: canales en columnas y las
        # comparaciones entre hemisferios y oidos (ver CorticalTable).
        self.table_cx_r = CorticalTable(0)
        self.table_cx_l = CorticalTable(1)
        self.layout_marcas.addWidget(self.table_cx_r)
        self.layout_marcas.addWidget(self.table_cx_l)
        self.layout_marcas.addStretch(1)
        marcas_scroll = QScrollArea()
        marcas_scroll.setWidgetResizable(True)
        marcas_scroll.setFrameShape(QFrame.Shape.NoFrame)
        marcas_scroll.setHorizontalScrollBarPolicy(Qt.ScrollBarPolicy.ScrollBarAlwaysOff)
        marcas_scroll.setWidget(marcas)
        self.panel_tabs.addTab(marcas_scroll, tr("AbrMainWindow", "Marcas"))
        self.pagina_marcas = marcas_scroll
        tema.aplicar_estilo(self, QSS_ABR)
        # Los botones de escala no se pegan al borde de la ficha.
        self.layout_abr_frame.setContentsMargins(10, 10, 6, 6)
        self.armar_barra_monitor()
        self.detail.formFrame.setMinimumWidth(330)
        self.detail.gridLayout.setHorizontalSpacing(10)
        self.detail.gridLayout.setVerticalSpacing(4)
        for nombre in TARJETAS:
            w = getattr(self, nombre, None)
            if w is not None:
                w.setAttribute(Qt.WidgetAttribute.WA_StyledBackground, True)

        ########Conexiones de slots
        self.btn_avanzados.clicked.connect(self.active_advance_setting)
        self.table_r.sig_measure_value.connect(self.measure_action)
        self.table_l.sig_measure_value.connect(self.measure_action)
        self.table_ec_r.sig_mark.connect(self.mark_ecochg)
        self.table_ec_l.sig_mark.connect(self.mark_ecochg)
        self.table_ec_r.sig_auto_mark.connect(self.auto_ecochg_mark)
        self.table_ec_l.sig_auto_mark.connect(self.auto_ecochg_mark)
        # Misma mecanica: la marca va a la bandera A de la curva activa.
        self.table_cx_r.sig_mark.connect(self.mark_ecochg)
        self.table_cx_l.sig_mark.connect(self.mark_ecochg)
        self.graph_r.sig_data_info.connect(self.measure_data)
        self.graph_l.sig_data_info.connect(self.measure_data)
        self.graph_r.sig_change_value_mark.connect(self.table_r.change_value_lat)
        self.graph_l.sig_change_value_mark.connect(self.table_l.change_value_lat)
        # CRÍTICO: También conectar las marcas del gráfico para actualizar la memoria
        self.graph_r.sig_change_value_mark.connect(self.update_memory_from_graph_mark)
        self.graph_l.sig_change_value_mark.connect(self.update_memory_from_graph_mark)
        self.graph_r.sig_curve_selected.connect(self.curve_selected)
        self.graph_l.sig_curve_selected.connect(self.curve_selected)
        self.graph_r.sig_del_curve.connect(self.update_delete_curve)
        self.graph_l.sig_del_curve.connect(self.update_delete_curve)

        self.tabWidget.currentChanged.connect(self.tab_change)
        self.detail_all.sig_selected_curve.connect(self.selected_)
        self.btn_scale_minus.clicked.connect(self.scale_graph)
        self.btn_scale_plus.clicked.connect(self.scale_graph)
        self.btn_scale_plus.setToolTip("Agrandar las curvas (menos µV en la ventana)")
        self.btn_scale_minus.setToolTip("Achicar las curvas (más µV en la ventana)")
        self.btn_toggle_sub.toggled.connect(self.toggle_sub)
        self.btn_toggle_contra.toggled.connect(self.toggle_contra)
        # "Mostrar" del menú del botón derecho: los mismos dos botones.
        for grafico in (self.graph_r, self.graph_l):
            grafico.view_toggles = {'A-B': self.btn_toggle_sub, 'contra': self.btn_toggle_contra}
        # Subpromedios A-B y contralateral arrancan apagados (en el .ui los
        # botones vienen tildados).
        self.btn_toggle_sub.setChecked(False)
        self.btn_toggle_contra.setChecked(False)
        # Invertir el eje Y: va en la misma barra, debajo de los otros.
        self.btn_invert_y = QPushButton(self.verticalFrame)
        self.btn_invert_y.setObjectName("btn_invert_y")
        self.btn_invert_y.setCheckable(True)
        self.verticalLayout.insertWidget(
            self.verticalLayout.indexOf(self.btn_toggle_contra) + 1,
            self.btn_invert_y)
        self.btn_invert_y.toggled.connect(self.invert_y)
        self.show_negative_side(False)
        # Rangos normales de latencia sobre la curva activa (latencia media
        # y tardia): donde deberia estar cada componente, como las cajas de
        # Interacoustics. Prendidos de entrada; el boton los apaga.
        self.btn_norm_guides = QPushButton("N", self.verticalFrame)
        self.btn_norm_guides.setObjectName("btn_norm_guides")
        self.btn_norm_guides.setCheckable(True)
        self.btn_norm_guides.setChecked(True)
        self.btn_norm_guides.setToolTip(tr(
            "AbrMainWindow",
            "Rangos normales de latencia de cada componente sobre la curva "
            "seleccionada"))
        self.verticalLayout.insertWidget(
            self.verticalLayout.indexOf(self.btn_invert_y) + 1,
            self.btn_norm_guides)
        self.btn_norm_guides.toggled.connect(self.toggle_norm_guides)
        self.btn_norm_guides.setVisible(False)
        # Las etiquetas de las curvas dicen el nivel en la unidad del equipo.
        for grafico, lado in ((self.graph_r, 'OD'), (self.graph_l, 'OI')):
            grafico.level_text = (
                lambda intensidad, cfg, lado=lado: self.level_text(
                    intensidad, cfg.get('stim'), cfg.get('transducer'), lado))

        ######Variables de Estado
        self.control.capture.connect(self.capture_state)
        self.state_capture = "stopped"
        self.capture_timer = QTimer(self)
        self.capture_timer.timeout.connect(self.capture)

        ######Variables de almacenamiento
        self.setting_current = {}
        self.curves_R = []
        self.curves_L = []
        self.current_capture_curve = ""
        self.current_curve_r = ""
        self.current_curve_l = ""
        self.current_setting = {}
        self.total_averages = 20
        self.current_measuring = [None, None]
        self.memory = {}
        self.verdad_curvas = {}
        # Conteo de raros del paciente en la P300, por oido (ver
        # Cortical_generator.patient_count).
        self.cortical_conteo = {}
        # FSP por curva: el grafico del dock muestra el de la curva
        # seleccionada, no solo el de la ultima promediacion.
        self.fsp_tracks = {}
        self.fsp_shown = None
        self.donde = False
        self.count_averages = 0
        self.setup_sessions_bar()
        # Equipo (transductor, ventana, montaje, electrodos, rechazo de
        # artefacto...). Arranca en el montaje de rutina del protocolo y lo
        # edita el alumno en Parametros Avanzados. Antes el dialogo se abria
        # y se descartaba: el generador quedaba fijo en fono de insercion,
        # impedancia 3 kOhm y ventana de 12 ms.
        self.test_actual = self.control.cb_test.currentText()
        # Electrodos: se preparan y ponen en su pestaña, sobre la cabeza
        # (core/cabeza_electrodos.py). Lo que quedó --dónde, cuántos
        # canales, la impedancia real de cada uno-- entra al equipo y de
        # ahí a las curvas y al monitor de EEG (ver _con_montaje). Va
        # primera: es lo primero que se hace con el paciente.
        self.montaje = MontajeElectrodos()
        self.montaje_cita = None
        self.tabWidget.insertTab(0, self.montaje, tr("AbrMainWindow", "Electrodos"))
        self.tabWidget.setCurrentWidget(self.abr)
        self.technical = default_settings(self.test_actual)
        self._con_montaje()
        self.montaje.montaje_cambio.connect(lambda _m: self._con_montaje())
        self.montaje.accion.connect(self._registrar)
        # Cada cambio del montaje se guarda en el equipo (un poco después:
        # frotar emite muchos cambios seguidos).
        self._timer_montaje = QTimer(self)
        self._timer_montaje.setSingleShot(True)
        self._timer_montaje.setInterval(800)
        self._timer_montaje.timeout.connect(self._guardar_montaje)
        self.montaje.montaje_cambio.connect(lambda _m: self._timer_montaje.start())
        # Las pruebas de esta atencion que no estan en pantalla, por nombre
        # de prueba: {'data': payload, 'images': {sufijo: ruta},
        # 'pendiente': hay que subirla} (ver test_changed).
        self.otras_pruebas = {}
        self.control.cb_test.currentTextChanged.connect(self.test_changed)
        # Los rangos normativos de la tabla dependen de la intensidad y del
        # estimulo con que se registro, asi que siguen al panel de control.
        self.control.sb_intencity.valueChanged.connect(self.apply_norms)
        self.control.cb_stim.currentTextChanged.connect(self.apply_norms)
        self.control.cb_stim.currentTextChanged.connect(self.stim_changed)
        self.control.apply_protocol(self.control.cb_test.currentText())

        # Monitor de EEG crudo: corre siempre que haya paciente, no solo
        # promediando. self.eeg_tick avanza el trazo (no se repite) y
        # self.quality es cuanto ruido trae ESTE paciente.
        self.eeg_tick = 0
        self.quality = 1.0
        self.eeg_timer = QTimer(self)
        self.eeg_timer.timeout.connect(self.refresh_eeg)
        # Timers parados por hideEvent, para reanudarlos en showEvent
        self._eeg_pausado = False
        self._captura_pausada = False
        # Ultima metadata que devolvio el generador: barridos aceptados,
        # rechazo, FSP, ruido residual, replicabilidad. Antes se calculaba
        # todo esto y se tiraba (ABR_Curve devolvia solo las curvas).
        self.last_metadata = {}
        self.blink = False
        self.show_scale()
        self.apply_test_widgets(self.control.cb_test.currentText())
        self.apply_window()
        self.eeg.set_reject(self.technical.get('artifact_reject_uv'))
        self.aplicar_monitor()

    def reinicio_docente(self, pedido):
        """El docente pidió desde el panel reiniciar el montaje de esta
        atención (attendances.montaje_reinicio, ver main._reinicio_montaje).
        `pedido` cuenta las veces: se aplica solo si es más que lo ya
        aplicado, que viaja con el montaje (no se repite al reabrir)."""
        if self.data_current is None or self._montaje_solo():
            return False
        if int(pedido or 0) <= self.montaje.reinicio_docente:
            return False
        self.montaje.reinicio_docente = int(pedido)
        self.montaje.volver_a_empezar("docente")
        self._con_montaje()
        self._guardar_montaje()
        self.tabWidget.setCurrentWidget(self.montaje)
        aviso = QMessageBox(QMessageBox.Icon.Information, "Montaje reiniciado",
                            "El docente reinició el montaje: la piel está nueva y sin "
                            "electrodos ni fonos.", QMessageBox.StandardButton.Ok, self)
        aviso.setWindowModality(Qt.WindowModality.NonModal)
        aviso.show()
        self._aviso_reinicio = aviso
        return True

    def _registrar(self, accion, payload):
        """Lo que hace el alumno en el montaje, a action_logs (prefijo abr_),
        con la atencion y el caso, como los demas equipos."""
        if self.data_current is None:
            return
        payload = dict(payload, case_id=self.data_current.get('id'),
                       appointment_id=self.appointment_id,
                       edad=self.data_current.get('edad'))
        try:
            from backend.log_queue import get_log_queue
            get_log_queue().push(accion, payload)
        except Exception as exc:  # noqa: BLE001 -- sin log el examen sigue
            print(f"ABR: no se pudo registrar {accion}: {exc}")

    def _usuario(self):
        return (self.data_login or {}).get('user') or ''

    def _guardar_montaje(self):
        if self.appointment_id is None or self.data_current is None:
            return
        guardar_montaje(self._usuario(), self.appointment_id, self.montaje.estado())

    def _con_montaje(self):
        """Pone en el equipo lo que quedó en la pestaña Electrodos."""
        # El activo con que se le deja hecho el montaje a quien lo intentó
        # tres veces: en el conducto para el ECochG.
        self.montaje.activo_de_rutina = 'cae_der' if self.test_actual == 'ECochG' else 'Cz'
        equipo = self.montaje.equipo()
        if self.test_actual == 'ECochG':
            # El activo del ECochG va en el conducto (o la membrana, según el
            # electrodo elegido en Parámetros avanzados). Puesto en el
            # cuero cabelludo, lo que llega es un registro de superficie.
            activo = self.montaje.colocados.get('activo')
            if activo is None or zona_de(activo) != 'cae':
                equipo['electrode_gain'] /= ecochg.ELECTRODE_GAIN.get(
                    self.technical.get('montage'), 1.0)
            else:
                equipo['electrode_gain'] = 1.0
        self.technical.update(equipo)

    def la_super(self, data, appointment_id=None):
        """Recibe el caso del paciente en atención (o None al cerrarla/
        deshidratar), mismo patrón que Audiometer.la_super/Z.la_super.

        Sin datos reales no hay curva -- ni con atención abierta pero sin
        ABR configurado en ese caso, ni sin atención. self.abr_od/oi quedan
        en None en ambos casos (sin fallback sintético); graph() corta antes
        de generar nada si el lado activo no tiene datos."""
        self.appointment_id = appointment_id
        # Una captura en curso es del paciente anterior: se corta antes de
        # limpiar, si no el timer seguia promediando sobre el caso nuevo
        if self.state_capture in ('record', 'pause'):
            self.control.stop_capture()
        self.capture_timer.stop()
        self.data_current = data
        self.montaje.paciente = data
        if appointment_id != self.montaje_cita:
            # Paciente (o atención) nuevo: piel sin preparar, sin electrodos.
            # stable_seed: la misma piel en cualquier proceso (core.rng).
            self.montaje_cita = appointment_id
            self._timer_montaje.stop()
            # reset() no toca el informe escrito: los hallazgos y la
            # conclusión del paciente anterior quedaban a la vista del
            # siguiente (lo de esta atención vuelve con apply_restored).
            self.report.text_edit_1.clear()
            self.report.text_edit_2.clear()
            self.montaje.reiniciar(random.Random(stable_seed('piel', appointment_id)))
            # La app se cerró con este paciente en atención: los electrodos
            # siguen donde quedaron (ver guardar_montaje).
            self.montaje_retomado = False
            if data is not None and appointment_id is not None:
                guardado = leer_montaje(self._usuario(), appointment_id)
                if guardado:
                    self.montaje_retomado = self.montaje.restaurar(guardado)
            # Y la prueba vuelve al ABR: si el paciente anterior quedó en
            # ASSR (o ECochG...), el nuevo abría en esa prueba y parecía una
            # sesión ajena. Lo guardado de ESTA atención se recupera después
            # (fetch_sessions -> apply_restored) y puede cambiarla.
            if self.test_actual != 'ABR':
                self.control.apply_protocol('ABR')
                self.set_test_silently('ABR')
            self.otras_pruebas = {}
            if data is not None and not self.montaje_retomado:
                # Al docente: equipo en la configuracion estandar del ABR y
                # el montaje hecho (antes solo al cambiar de prueba).
                self.apply_standard_setup('ABR')
            self._con_montaje()
            if data is not None:
                # El docente no prepara la cabeza: va directo al equipo.
                self.tabWidget.setCurrentWidget(
                    self.abr if self._montaje_solo() else self.montaje)
        self.clear_sessions()
        # Las pruebas que quedaron aparte eran del paciente anterior.
        self.otras_pruebas = {}
        self.control.setEnabled(data is not None)
        abr_data = (data or {}).get('ABR') or {}
        self.abr_od = abr_data.get('OD')
        self.abr_oi = abr_data.get('OI')
        self.central = (data or {}).get('Central')
        # Cuanto ruido trae este paciente: lo mismo que usa el generador
        # para la curva promediada, para que el EEG crudo y el promedio
        # cuenten la misma historia.
        self.quality = case_quality(self.abr_od or self.abr_oi or {})
        self.reset()
        self.assr_panel.set_case(data, self.abr_od, self.abr_oi,
                                 self.technical, self.docente)
        # La banda normativa del grafico latencia-intensidad sigue a la
        # poblacion del paciente: con la banda de adulto, un neonato queda
        # fuera de norma siempre.
        self.apply_norms()
        if data is None:
            self.eeg_timer.stop()
            self.eeg.clear_trace()
        else:
            self.eeg.set_reject(self.technical.get('artifact_reject_uv'))
            if self.isVisible():
                self.eeg_timer.start(TIEMPO_EEG)
            else:
                self._eeg_pausado = True  # arranca al mostrarse (showEvent)
            # Despues de pintar: es una consulta al backend y la atencion
            # no tiene por que esperarla.
            QTimer.singleShot(0, self, self.fetch_sessions)

    def recording_conditions(self):
        """Como se esta registrando: equipo + lo que el equipo midio.

        Es la mitad del informe que faltaba. Con solo curvas y conclusion,
        el docente evalua el resultado pero no el procedimiento: no puede
        distinguir un informe bien hecho de uno tomado con los electrodos a
        8 kOhm, sin tierra o con el rechazo apagado.
        """
        tec = self.technical
        # El ASSR no usa barridos ni FSP: la metadata es de otra prueba.
        meta = {} if self.es_assr() else self.last_metadata
        peor, desbalance, ok = ABRGenerator.impedance_report(tec)
        etiqueta = {v: k for k, v in TRANSDUCERS.items()}
        electrodos = tec.get('electrodes') or {}
        if self.es_ecochg():
            montaje = ROTULO_MONTAJE.get(tec.get('montage'), tec.get('montage'))
        else:
            # El montaje es el que quedó puesto en la pestaña Electrodos.
            refs = [electrodos.get(k) for k in ('right', 'left')
                    if electrodos.get(k) not in (None, DISCONNECTED)]
            montaje = f"{electrodos.get('vertex', '—')} - {' / '.join(refs) or '—'}"
        datos = {
            'transductor': etiqueta.get(tec.get('transducer'), tec.get('transducer')),
            'montaje': montaje,
            'ventana_ms': tec.get('window_ms'),
            'electrodos': dict(tec.get('electrodes') or {}),
            'impedancias_kohm': dict(tec.get('impedance') or {}),
            'impedancia_max_kohm': round(float(peor), 1),
            'impedancia_desbalance_kohm': round(float(desbalance), 1),
            'impedancia_en_norma': bool(ok),
            'rechazo_artefacto_uv': tec.get('artifact_reject_uv'),
            'ruido_residual_objetivo_nv': tec.get('residual_noise_nv'),
            'criterio_fsp': tec.get('fsp_criterion'),
            'envolvente_burst': tec.get('burst_envelope'),
        }
        if meta:
            datos.update({
                'barridos_presentados': int(meta.get('current_avg') or 0),
                'barridos_aceptados': int(meta.get('accepted_sweeps') or 0),
                'barridos_rechazados': int(meta.get('rejected_sweeps') or 0),
                'fsp': round(float(meta.get('fsp') or 0), 2),
                'ruido_residual_nv': round(float(meta.get('residual_noise_nv') or 0), 1),
                'replicabilidad': round(float(meta.get('repro_index') or 0), 2),
                'canal_contralateral': bool(meta.get('contra') is not None),
                'interferencia_red': bool(meta.get('mains')),
            })
        return datos

    def apply_norms(self, *_):
        """Banda normativa y rangos de la tabla, para ESTE paciente."""
        if self.data_current is None:
            return
        self.apply_norm_guides()
        stim = self.control.cb_stim.currentText()
        try:
            x, lo, hi = latency_intensity_band(self.data_current, 'V', stim)
        except Exception as exc:      # normativa incompleta para ese estimulo
            print(f"ABR: sin banda normativa ({exc})")
            return
        edad = self.data_current.get('edad')
        etiqueta = f"Onda V ±2 DE ({edad} años)" if edad is not None else "Onda V ±2 DE"
        self.graph_lat_int.set_band(x, lo, hi, etiqueta)
        intensidad = self.control.sb_intencity.value()
        limites = normative_limits(self.data_current, intensidad, stim)
        for tabla in (self.table_r, self.table_l):
            tabla.set_norms(limites)
        # ECochG: el limite de cada razon depende del ELECTRODO (ver
        # ecochg.SP_AP_LIMIT), y la latencia del PA es la de la onda I --
        # es la misma descarga, registrada desde el otro extremo.
        norma_ec = ecochg.normative(self.technical.get('montage'),
                                    (limites.get('lat') or {}).get('I'),
                                    burst=stim.startswith('Burst'))
        for tabla in (self.table_ec_r, self.table_ec_l):
            tabla.set_norms(norma_ec)
        if self.es_cortical():
            norma_cx = cortical.normative(self.test_actual,
                                          cortical.age_years(self.data_current))
            for tabla in (self.table_cx_r, self.table_cx_l):
                tabla.set_norms(norma_cx)

    def refresh_eeg(self):
        """Un trozo nuevo de EEG crudo en el monitor de los dos canales."""
        if self.data_current is None:
            return
        # Lo que está en la cabeza AHORA: hay caminos (sesiones anteriores,
        # informes guardados antes de la pestaña Electrodos) que dejan el
        # equipo con los electrodos de fábrica puestos.
        self._con_montaje()
        self.eeg_tick += 1
        # stable_seed y no hash(): el trazo del mismo paciente arranca
        # igual en cualquier proceso (ver core.rng).
        semilla = stable_seed(self.appointment_id)
        try:
            # La banda de registro y el rate salen del panel de control:
            # el monitor tiene que mostrar la MISMA banda que se promedia,
            # o el alumno mueve los filtros y no ve nada cambiar.
            datos = raw_eeg(self.technical,
                            quality=(self.quality * vigilia.ruido(self.data_current)
                                     * self.agitation_now()),
                            seed=semilla,
                            tick=self.eeg_tick, duration_ms=TIEMPO_EEG,
                            test=self.control.cb_test.currentText(),
                            setting=self.control.get_data())
            self.eeg.push(datos)
        except Exception as exc:
            # El monitor sigue: un trozo que falla no apaga el EEG del resto
            # de la atencion (se avisa una vez por error distinto)
            if str(exc) != getattr(self, '_ultimo_error_eeg', None):
                print(f"ABR: no se pudo generar el EEG crudo: {exc}")
                self._ultimo_error_eeg = str(exc)

    def agitation_now(self):
        """Cuanto se esta moviendo el paciente en este momento.

        Durante la captura el indice es el bloque de promediado que trae la
        metadata, para que el monitor se ensucie en el MISMO tramo en que
        el equipo esta descartando barridos. Fuera de la captura el
        paciente se sigue moviendo igual, asi que el indice es el tick del
        monitor: quien mira antes de apretar promediar ve con que se va a
        encontrar.
        """
        case = self.abr_od or self.abr_oi or {}
        # Despierto se mueve mas que lo que dice el caso (ver abr/vigilia.py)
        inquietud = vigilia.inquietud(self.data_current, case.get('inquietud'))
        if not inquietud:
            return 1.0
        if self.state_capture == 'record' and self.last_metadata:
            bloque = int(self.last_metadata.get('noise_blocks') or 0)
        else:
            bloque = self.eeg_tick
        return agitation_factor(case, bloque, inquietud)

    def update_capture_info(self, metadata):
        """Estado de la captura en curso, como lo muestra un equipo real.

        Barridos presentados vs aceptados (el equipo cuenta los
        presentados, el promedio avanza con los aceptados), FSP, ruido
        residual y replicabilidad A/B. Todo esto lo calculaba el generador
        y no salia de ahi.
        """
        presentados = metadata.get('current_avg') or 0
        aceptados = metadata.get('accepted_sweeps') or 0
        rechazo = 1.0 - (metadata.get('artifact_acceptance') or 1.0)

        partes = [f"{self.current_capture_curve}",
                  f"{self.level_text_for(self.current_setting)} "
                  f"{self.current_setting.get('side')}",
                  f"{int(presentados)}/{int(self.current_setting.get('average') or 0)} barridos",
                  f"aceptados {int(aceptados)}",
                  f"FSP {metadata.get('fsp', 0):.1f}",
                  f"ruido {metadata.get('residual_noise_nv', 0):.0f} nV",
                  f"repro {metadata.get('repro_index', 0):.2f}"]
        if metadata.get('fsp_criterion') and metadata.get('fsp_pass'):
            partes.append("respuesta presente")
        if metadata.get('ecochg_sin_datos'):
            # No es un electrodo suelto: este caso no trae
            # electrococleografia. Decir "electrodo desconectado" mandaba
            # al alumno a revisar el montaje por algo que no es del equipo.
            partes.append("SIN REGISTRO (el caso no trae ECochG)")
        elif metadata.get('cortical_sin_datos'):
            # Igual que el ECochG: el caso no trae el bloque de via central
            # (casos guardados antes de que existiera).
            partes.append("SIN REGISTRO (el caso no trae vía central)")
        elif not metadata.get('recording', True):
            partes.append("SIN REGISTRO (electrodo desconectado)")
        if metadata.get('rare_sweeps') is not None:
            # Oddball: lo que limita es cuantos raros entraron, no el total.
            partes.append(f"raros {int(metadata['rare_sweeps'])}")
        if metadata.get('blinks_in_average'):
            partes.append("parpadeos en el promedio")
        if metadata.get('mains'):
            partes.append("50 Hz")
        # El equipo real parpadea mientras descarta barridos: sin eso, el
        # alumno ve el promedio avanzar lento y no sabe por que.
        if rechazo > 0.01:
            self.blink = not self.blink
            marca = "⛔ RECHAZO" if self.blink else "   RECHAZO"
            partes.append(f"{marca} {rechazo * 100:.0f}%")
        self.lbl_info.setText("  ·  ".join(str(p) for p in partes))

    def update_detail_info(self, setting):
        """Panel de detalle: como se registro la curva que se esta mirando.

        Los lbl_info_* estaban en el .ui desde siempre y nadie les escribia
        nunca.
        """
        if not setting:
            for nombre in ('estim', 'pol', 'int', 'mkg', 'rate', 'filter',
                           'aver', 'side'):
                getattr(self.detail, f'lbl_info_{nombre}').setText('')
            return
        # El estimulo solo no dice como se registro: el mismo chirp por via
        # osea es otra curva (otro normativo, otro umbral). Se rotula al
        # lado del estimulo porque en el .ui no hay campo para la via.
        estim = str(setting.get('stim', ''))
        if setting.get('transducer') == 'bone_vibrator':
            estim = f"{estim} (óseo)"
        self.detail.lbl_info_estim.setText(estim)
        self.detail.lbl_info_pol.setText(str(setting.get('pol', '')))
        self.detail.lbl_info_int.setText(self.level_text_for(setting))
        self.detail.lbl_info_mkg.setText(f"{setting.get('mkg', '')} dB")
        self.detail.lbl_info_rate.setText(f"{setting.get('rate', '')}/s")
        self.detail.lbl_info_filter.setText(
            f"{setting.get('filter_passhigh', '')}-{setting.get('filter_down', '')} Hz")
        self.detail.lbl_info_aver.setText(str(setting.get('average', '')))
        self.detail.lbl_info_side.setText(str(setting.get('side', '')))

    def submit_report(self):
        """Sube el informe (curvas marcadas + hallazgos/conclusión + JPEG de
        los gráficos) al backend -- ver BackendClient.upload_report() /
        report_upload.php. Se llama al cerrar la atención (main.py::
        _cerrar_atencion_real), ANTES de que _hydrate_modules() nos saque
        appointment_id/data_login vía la_super(None).

        Best-effort a propósito: sin conexión, o si la fila 'atendiendo' de
        attendances todavía no sincronizó desde el cliente (offline-first),
        esto falla en silencio -- no debe romper el cierre de la atención,
        que ya se guardó local igual. El alumno no pierde el informe: sigue
        en pantalla, puede reintentar (ej. reabriendo la atención) o el
        docente puede pedir que se revise a mano.
        """
        if self.session_idx is not None:
            # Se esta mirando una sesion anterior: lo que se sube es la de
            # esta atencion, asi que primero se vuelve a ella (y se ofrece
            # guardar lo que se haya cambiado en la otra).
            self.select_session(None)
        jobs = self.report_jobs()
        if not jobs:
            return True
        client = BackendClient(Preferences().get("BACKEND_URL"), context.get_resource('json/session.json'))
        todo_ok = True
        for job in jobs:
            ok, error = subir_ahora(job, client)
            if not ok:
                todo_ok = False
                print(f"ABR: no se pudo subir el informe {job['tipo']}: {error}")
        return todo_ok

    def report_job(self):
        """El informe tal como se sube (ver core/report_autosave.py), o None
        si no hay nada que subir.

        Mirando una sesion anterior no se sube nada: lo que esta en
        pantalla es otra atencion, y la actual se sube al volver a ella.
        """
        if self.session_idx is not None:
            return None
        if not self.data_login or not self.hay_registro():
            return None
        try:
            appointment_id = int(self.appointment_id)
        except (TypeError, ValueError):
            return None
        # El tipo es el de la prueba con la que se registro: la tabla
        # `reports` ya distingue ELECTROCOCLEO de ABR, y el informe de un
        # ECochG no dice nada de ondas I-V. Cada prueba es un registro
        # aparte (ver test_changed), asi que no hay sesiones mezcladas que
        # puedan quedar mal rotuladas.
        return {"appointment_id": appointment_id, "tipo": self.report_tipo(),
                "data": self.session_payload(), "images": self.export_images,
                # La verdad de cada curva va aparte del informe (el alumno lo
                # vuelve a abrir): el servidor la guarda en report_verdad
                # para corregir el marcaje y el umbral, como en el OSCE.
                "verdad": {nombre: v for nombre, v in self.verdad_curvas.items() if nombre in self.memory}}

    def report_jobs(self):
        """Todos los informes de la atencion: el de la prueba en pantalla
        y los de las que quedaron aparte al cambiar de prueba, cada uno con
        su tipo (ver core/report_autosave.py).

        Las que se recuperaron del servidor y no se volvieron a abrir no
        se suben: ya estan alla, con sus imagenes, y aca no hay graficos de
        donde sacar otras.
        """
        jobs = [job for job in [self.report_job()] if job is not None]
        if not self.data_login:
            return jobs
        try:
            appointment_id = int(self.appointment_id)
        except (TypeError, ValueError):
            return jobs
        for test, guardada in self.otras_pruebas.items():
            if not guardada['pendiente'] or not (guardada['data'].get('curvas')
                                                 or guardada['data'].get('assr')):
                continue
            jobs.append({"appointment_id": appointment_id,
                         "tipo": self.report_tipo(test), "data": guardada['data'],
                         "images": lambda g=guardada: dict(g['images'])})
        return jobs

    def hay_registro(self):
        """Hay algo registrado en la prueba en pantalla (curvas o ASSR)."""
        if self.es_assr():
            return self.assr_panel.hay_registro()
        return bool(self.memory)

    def report_tipo(self, test=None):
        return report_tipo(test or self.test_actual)

    def export_images(self, prefijo='upload'):
        """JPEG de los graficos para el informe, tal como estan en pantalla."""
        temp_dir = context.get_resource("local_cache/abr/temp")
        # En la app instalada la carpeta no existe (local_cache no va en el
        # build): sin esto el JPEG no se escribia, sin error, y la subida
        # reventaba al abrir un archivo inexistente. El informe del ABR no
        # llegaba nunca al backend.
        os.makedirs(temp_dir, exist_ok=True)
        if self.es_assr():
            return self.assr_panel.exportar(prefijo, temp_dir)
        exporters = {'0': self.graph_r, '1': self.graph_l, 'lat_int': self.graph_lat_int}
        if self.es_ecochg() or self.es_cortical():
            # El ECochG no se registra en serie descendente: se hace a
            # nivel alto, que es donde el potencial de sumacion es
            # medible. El grafico latencia-intensidad queda vacio y en el
            # informe seria un cuadro en blanco con un titulo. Lo mismo los
            # corticales: se leen a un nivel, por canal.
            exporters.pop('lat_int')
        else:
            # El grafico solo se dibuja al abrir su pestaña: si el alumno no
            # pasó por ella, el informe llevaba la banda normativa sin puntos.
            self.graph_lat_int.clear_graph()
            self.graph_lat_int.plot_data(self.memory)
        images = {}
        for suffix, exporter in exporters.items():
            path = os.path.join(temp_dir, f'{prefijo}_{suffix}.jpg')
            try:
                exporter.export_jpg(path)
            except Exception as exc:
                print(f"ABR: no se pudo exportar {suffix} para el informe: {exc}")
                continue
            if not os.path.isfile(path):
                # QImage.save falla en silencio: sin la imagen se sube igual
                # el resto del informe.
                print(f"ABR: no se pudo exportar {suffix} para el informe")
                continue
            images[suffix] = path
        return images

    def session_payload(self):
        """La sesion en pantalla, tal como se manda al backend.

        Cada curva lleva su trazo y sus marcas en el grafico (ver
        AbrSessions): con eso se vuelve a abrir tal cual, para mirarla o
        terminar de marcarla en otra atencion.
        """
        curvas = {}
        for nombre, entrada in self.memory.items():
            curva = dict(entrada)
            grafico = self.graph_r if nombre.startswith('R') else self.graph_l
            valores = grafico.data.get(nombre)
            if valores is not None:
                curva['traza'] = pack_trace(valores)
                curva['marcas_graf'] = {
                    etiqueta: [float(v) for v in xy]
                    for etiqueta, xy in grafico.marks.get(nombre, {}).items()}
            curvas[nombre] = curva
        data = {
            'prueba': self.test_actual,
            # El equipo tal cual (ventana, montaje...): con esto la sesion
            # se vuelve a dibujar con la misma ventana y escala.
            'equipo': dict(self.technical),
            'curvas': curvas,
            # Condiciones de registro: sin esto el informe dice QUE se
            # obtuvo pero no COMO, y el procedimiento no se puede evaluar.
            # Cada curva ademas lleva las suyas (memory[curva]['tecnica']),
            # porque el alumno puede cambiar el equipo a mitad del examen.
            'tecnica': self.recording_conditions(),
            # Dónde quedó cada electrodo (sitio de la norma más cercano y a
            # cuántos mm, impedancia) y lo mal hecho al preparar la piel:
            # el procedimiento, para el docente.
            'electrodos': self.montaje.montaje(),
            # Donde quedo cada fono (canal -> oido), si entro hasta el fondo y la oliva.
            'fonos': self.montaje.fonos.estado(),
            'preparacion_errores': [list(e) for e in self.montaje.errores],
            # Todo el montaje, para retomar la atención en otro equipo.
            'montaje_estado': self.montaje.estado(),
            'hallazgos': self.report.text_edit_1.toPlainText(),
            'conclusion': self.report.text_edit_2.toPlainText(),
        }
        if self.es_assr():
            # Sin curvas: el ASSR se guarda como lo que el panel muestra
            # (espectro, vectores, estadistica por portadora y umbrales).
            data['assr'] = self.assr_panel.snapshot()
        if self.es_ecochg():
            # El corrimiento por tasa es una comparacion entre dos curvas,
            # asi que no vive en ninguna: va aparte, ya resuelto, igual que
            # la razon de asimetria del VEMP.
            for lado, clave in ((0, 'OD'), (1, 'OI')):
                shift = self.ecochg_rate_shift(lado)
                if shift:
                    data.setdefault('tasa', dict(shift, oido=clave))
            # La separacion rarefaccion-condensacion, lo mismo: sale de un
            # par de curvas. Esta va por oido, porque se compara de a uno.
            polaridad = [dict(shift, oido=clave)
                         for lado, clave in ((0, 'OD'), (1, 'OI'))
                         for shift in [self.ecochg_polarity_shift(lado)]
                         if shift]
            if polaridad:
                data['polaridad'] = polaridad
        if self.es_cortical():
            # Las comparaciones del MLR (entre electrodos y entre oidos) y
            # el conteo de la P300 no son de una curva: van ya resueltos.
            if self.test_actual == 'MLR':
                (d_e, hemi), (d_o, oido) = self.cortical_effects()
                data['efectos'] = {'electrodo': d_e, 'hemisferio': hemi,
                                   'oido': d_o, 'oido_menor': oido}
            if self.test_actual == 'P300':
                data['conteo'] = {lado: self.cortical_conteo.get(lado)
                                  for lado in ('OD', 'OI')
                                  if self.cortical_conteo.get(lado)}
        return data

    def draw_session(self, data, en_vivo=False):
        """Dibuja una sesion que vino del backend (o la actual, al volver a ella)."""
        self.reset()
        curvas = data.get('curvas') or {}
        prueba = data.get('prueba')
        if not prueba:
            primera = next(iter(curvas.values()), {})
            prueba = primera.get('test') or 'ABR'
        self.set_test_silently(prueba, data.get('equipo'))
        if prueba == 'ASSR' and data.get('assr'):
            if not (en_vivo and self.assr_panel.volver_vivo()):
                self.assr_panel.cargar_snapshot(data['assr'])
        for nombre in sorted(curvas, key=curve_order):
            entrada = curvas[nombre]
            self.memory[nombre] = {k: v for k, v in entrada.items()
                                   if k not in ('traza', 'marcas_graf')}
            self.fsp_tracks[nombre] = entrada.get('fsp_track') or {}
            traza = entrada.get('traza')
            if not traza:
                # Informe de antes de guardar trazos: quedan los numeros.
                continue
            letra = nombre[:1]
            grafico = self.graph_r if letra == 'R' else self.graph_l
            grafico.load_curve(nombre, unpack_trace(traza, entrada.get('int')),
                               entrada.get('int'), entrada,
                               traza.get('gap', 0.0), entrada.get('marcas_graf'))
            # En los multicanal la lista lleva capturas ('R1'), no canales.
            lista = getattr(self, f'curves_{letra}')
            if curve_group(nombre) not in lista:
                lista.append(curve_group(nombre))
        if self.es_ecochg():
            for nombre in self.memory:
                self.refresh_ecochg(nombre)
        if self.es_cortical():
            self.cortical_conteo = dict(data.get('conteo') or {})
            for nombre in self.memory:
                self.refresh_cortical(nombre)
        self.detail_all.process_and_fill_data(self.memory)
        self.report.text_edit_1.setPlainText(data.get('hallazgos', ''))
        self.report.text_edit_2.setPlainText(data.get('conclusion', ''))
        for letra, lista in (('R', self.curves_R), ('L', self.curves_L)):
            if not lista:
                continue
            if self.es_cortical():
                # Se selecciona el canal donde se lee la prueba.
                self.selected_(f"{lista[-1]}.{cortical.READ_CHANNEL[self.test_actual]}")
            else:
                self.selected_(lista[-1])

    def set_test_silently(self, test, equipo=None):
        """Pone la prueba de una sesion sin pasar por test_changed.

        test_changed borra las curvas y pregunta: aca se esta abriendo una
        sesion, no cambiando de prueba.
        """
        self.control.cb_test.blockSignals(True)
        self.control.cb_test.setCurrentText(test)
        self.control.cb_test.blockSignals(False)
        self.test_actual = test
        self.technical = dict(equipo) if equipo else default_settings(test)
        self.apply_test_widgets(test)
        self.apply_window()
        self.apply_norms()

    # ------------------------------------------------------------------
    # Sesiones anteriores del mismo paciente
    # ------------------------------------------------------------------

    def setup_sessions_bar(self):
        """Combo de sesiones en la barra de arriba, junto al estado.

        Al mismo paciente se le puede hacer mas de un ABR (uno por
        atencion). Desde aca se abre uno anterior para mirarlo: una atencion
        cerrada no se actualiza mas, ni marcas ni conclusiones.
        """
        # Sin sesiones anteriores no hay nada que elegir: la barra aparece
        # recien cuando fetch_sessions encuentra alguna.
        self.sessions = []
        self.session_idx = None
        self.live_snapshot = None
        self.view_only = False
        self.lbl_session = QLabel(tr("AbrMainWindow", "Sesión:"))
        self.cb_session = QComboBox()
        self.cb_session.setMinimumWidth(180)
        self.cb_session.currentIndexChanged.connect(self.on_session_combo)
        for widget in (self.lbl_session, self.cb_session):
            self.horizontalLayout.addWidget(widget)
        self.fill_sessions([])

    def fill_sessions(self, reports):
        self.sessions = [r for r in reports if isinstance(r.get('data'), dict)]
        self.cb_session.blockSignals(True)
        self.cb_session.clear()
        self.cb_session.addItem(tr("AbrMainWindow", "Actual"))
        for report in self.sessions:
            self.cb_session.addItem(session_label(report))
        self.cb_session.setCurrentIndex(0)
        self.cb_session.blockSignals(False)
        hay = bool(self.sessions)
        self.lbl_session.setVisible(hay)
        self.cb_session.setVisible(hay)

    def fetch_sessions(self):
        """Pide al backend los ABR anteriores de este alumno con este
        paciente y lo ya guardado de esta atencion. En otro hilo: con la red
        mala eran dos consultas de 10 s con la ventana congelada."""
        if self.data_current is None:
            return
        try:
            appointment_id = int(self.appointment_id)
        except (TypeError, ValueError):
            return
        self._retomar = hilos.en_fondo(
            _retomar, appointment_id, dueno=self, nombre="abr-retomar",
            listo=lambda r: r is not None and self._on_retomar(*r))

    def _on_retomar(self, appointment_id, reports, guardados, usuario):
        if str(self.appointment_id) != str(appointment_id) or self.data_current is None:
            return   # ya se cambio de paciente
        if reports is not None and self.session_idx is None:
            self.fill_sessions(reports)
        if guardados is not None:
            self.apply_restored(guardados, usuario, appointment_id)

    def restore_current(self, client, appointment_id):
        """Retomar la atencion, sincronico (ver fetch_sessions y
        apply_restored)."""
        guardados = recuperar(appointment_id, INFORME_TIPOS, client)
        self.apply_restored(guardados, respaldo_informes.usuario_de(client), appointment_id)

    def apply_restored(self, guardados, usuario, appointment_id):
        """Retomar la atencion: vuelve lo que ya se habia guardado de ella.

        El informe se guarda solo mientras se atiende (ver
        core/report_autosave.py). Si la app se cerro con la atencion
        abierta, las curvas estan en el servidor y no en memoria: se
        redibujan como estaban. Lo que quedo en el equipo sin subir es mas
        nuevo que lo del servidor, y sin red vuelve lo ultimo del equipo
        (ver core/respaldo_informes.py). Solo si el alumno todavia no
        registro nada en esta vuelta -- lo que esta en pantalla no se pisa.
        """
        if self.memory or self.session_idx is not None:
            return  # empezo a registrar mientras se pedia
        # Puede haber un ABR y un ECochG de la misma atencion: el ultimo
        # que se guardo vuelve a pantalla y el otro queda aparte, para
        # elegirlo en el combo de prueba (ver test_changed).
        pruebas = {}
        for informe in guardados:   # el mas nuevo primero
            data = informe.get('data')
            if not isinstance(data, dict) or not (data.get('curvas')
                                                  or data.get('assr')):
                continue
            test = data.get('prueba') or test_of_report(informe.get('tipo'))
            pruebas.setdefault(test, (data, informe))
        if not pruebas:
            return
        actual = next(iter(pruebas))
        for test, (data, informe) in pruebas.items():
            if test == actual:
                continue
            if informe.get('origen') == 'equipo':
                # No llego al servidor: se sube con las imagenes respaldadas.
                self.otras_pruebas[test] = {
                    'data': data, 'pendiente': True,
                    'images': respaldo_informes.imagenes(usuario, appointment_id, informe['tipo'])}
            else:
                self.otras_pruebas[test] = {'data': data, 'images': {}, 'pendiente': False}
        pruebas = {test: data for test, (data, _) in pruebas.items()}
        if not getattr(self, 'montaje_retomado', False):
            # En este equipo no estaba: el que viajó en el informe.
            estado = next((d.get('montaje_estado') for d in pruebas.values()
                           if isinstance(d.get('montaje_estado'), dict)), None)
            if estado:
                self.montaje_retomado = self.montaje.restaurar(estado)
        self.control.apply_protocol(actual)
        self.draw_session(pruebas[actual])
        self.eeg.set_reject(self.technical.get('artifact_reject_uv'))

    def clear_sessions(self):
        """Cambio de paciente: la lista era del anterior."""
        if self.session_idx is not None and self.live_snapshot is not None:
            # La prueba en pantalla era la de la sesion anterior.
            self.set_test_silently(self.live_snapshot.get('prueba') or 'ABR',
                                   self.live_snapshot.get('equipo'))
        self.session_idx = None
        self.live_snapshot = None
        self.set_view_mode(False)
        self.fill_sessions([])

    def on_session_combo(self, index):
        self.select_session(index - 1 if index > 0 else None)

    def select_session(self, idx):
        """Abre una sesion anterior (idx) o vuelve a la actual (None).

        La actual no se pierde al ir a mirar otra: se guarda entera (curvas,
        marcas, informe escrito, prueba y equipo) y se restituye al volver.
        """
        if idx == self.session_idx:
            return
        if self.state_capture != 'stopped':
            self.control.stop_capture()
        if self.session_idx is None:
            self.live_snapshot = self.session_payload()

        if idx is None:
            self.draw_session(self.live_snapshot, en_vivo=True)
            self.live_snapshot = None
        else:
            self.draw_session(self.sessions[idx]['data'])
        self.session_idx = idx
        self.cb_session.blockSignals(True)
        self.cb_session.setCurrentIndex(0 if idx is None else idx + 1)
        self.cb_session.blockSignals(False)
        self.set_view_mode(idx is not None, tr(
            "AbrMainWindow", "Sesión anterior: solo lectura"))

    def set_view_mode(self, on, aviso=None):
        """Solo mirar: una atencion cerrada no se actualiza mas.

        Ni se registra, ni se marca, ni se borra, ni se escribe en el
        informe. Hasta 2026-09-24 se podian terminar marcas y conclusiones
        de una sesion cerrada; se saco a pedido del docente.
        """
        self.view_only = on
        self.assr_panel.set_read_only(on)
        self.control.setEnabled(not on and self.data_current is not None)
        for grafico in (self.graph_r, self.graph_l):
            grafico.curves_locked = on
            grafico.read_only = on
        for texto in (self.report.text_edit_1, self.report.text_edit_2):
            texto.setReadOnly(on)
        if on and aviso:
            self.lbl_info.setText(aviso)

    def open_past(self, data, aviso):
        """Abre, para mirar, el ABR de una atencion ya cerrada (desde "Mis
        pacientes"). Solo sin una atencion en curso: lo que esta en pantalla
        seria de otro paciente y se perderia de vista."""
        if self.data_current is not None:
            return False
        self.clear_sessions()
        self.draw_session(data)
        self.set_view_mode(True, aviso)
        return True

    def reset(self):
        """Limpia completamente los gráficos y la memoria de curvas"""
        # Limpiar completamente ambos gráficos usando el nuevo método
        self.graph_r.limpiar_todo()
        self.graph_l.limpiar_todo()

        # Limpiar listas de curvas
        self.curves_R = []
        self.curves_L = []

        # Limpiar memoria
        self.memory = {}
        self.verdad_curvas = {}
        self.fsp_tracks = {}
        self.fsp_shown = None
        # Una captura a medias no sobrevive al cambio de paciente.
        self.count_averages = 0

        # Limpiar tablas
        self.table_r.clear_all()
        self.table_l.clear_all()
        self.table_ec_r.clear_all()
        self.table_ec_l.clear_all()
        self.table_cx_r.clear_all()
        self.table_cx_l.clear_all()
        self.cortical_conteo = {}
        self.detail_all.clear_all()

        # Limpiar panel de detalle y estado de captura
        self.fmp.clear_curve()
        self.update_detail_info(None)
        self.last_metadata = {}
        self.lbl_info.setText("")

    def update_delete_curve(self, curve):
        if curve in self.memory:
            table_letter = 'r' if curve[0] == 'R' else 'l'
            table = f'table_{table_letter}'
            getattr(self, table).clear_all()
            getattr(self, f'table_ec_{table_letter}').clear_all()
            getattr(self, f'table_cx_{table_letter}').clear_all()
            self.detail_all.delete_row_by_header(curve)
            del self.memory[curve]
            self.fsp_tracks.pop(curve, None)
            if self.fsp_shown == curve:
                self.fsp_shown = None
                self.fmp.set_track(None)

    def curve_selected(self, curve):
        table_letter = 'r' if curve[0] == 'R' else 'l'
        # El FSP es de la curva: al seleccionarla se dibuja el suyo (con
        # cuantos barridos cruzo el criterio ESA). Si es la que se esta
        # registrando ahora, sigue creciendo en vivo -- ver push_fsp. Va
        # ANTES del lookup en memory: la curva recien creada todavia no
        # esta ahi (memory_curves corre despues de graph()) y el FSP en
        # vivo se quedaba dibujando en la curva anterior.
        # El FSP es de la captura: en los multicanal, de 'R1' y no de
        # 'R1.C3'.
        self.fsp_shown = curve_group(curve)
        self.fmp.set_track(self.fsp_tracks.get(self.fsp_shown))
        try:
            table = f'table_{table_letter}'
            data = self.memory[curve]
        except KeyError:
            return
        if self.es_ecochg():
            # La tabla del ECochG muestra las medidas de la curva que se
            # esta mirando: son de la curva, no del oido.
            self.refresh_ecochg(curve)
            self.update_detail_info(data)
            return
        if self.es_cortical():
            self.refresh_cortical(curve)
            self.update_detail_info(data)
            return
        # Los rangos normativos dependen de la intensidad de ESA curva: una
        # onda V de 6.4 ms a 40 dB es normal y a 80 dB no.
        if self.data_current is not None:
            getattr(self, table).set_norms(normative_limits(
                self.data_current, data.get('int', 80), data.get('stim', 'Click')))
        getattr(self, table).update_latamp_table(data)
        self.update_detail_info(data)

    def scale_graph(self):
        _,_,direction = self.sender().objectName().split('_')
        self.graph_r.scale(direction)
        self.graph_l.scale(direction)
        self.show_scale()

    def show_scale(self):
        # Sin redondear a entero: la escala baja a 0.75 uV y el rotulo
        # decia "1µV".
        self.lbl_scale.setText(f"{round(self.graph_r.get_scale(), 2):g}µV")

    def apply_norm_guides(self):
        """Cajas de latencia normal en el grafico: solo en los corticales.

        En el ABR la latencia depende de la intensidad de cada curva y los
        rangos de la tabla son los del nivel del panel; una caja sobre una
        curva de otro nivel diria un lugar equivocado."""
        guias, signos = {}, {}
        if self.es_cortical() and self.data_current is not None:
            marcas = cortical.MARKS[self.test_actual]
            lat = cortical.normative(
                self.test_actual,
                cortical.age_years(self.data_current))['lat']
            guias = {m: lat[m] for m in marcas if m in lat}
            signos = {m: cortical.mark_polarity(m) for m in marcas}
        for grafico in (self.graph_r, self.graph_l):
            grafico.set_norm_guides(guias, signos)
        self.btn_norm_guides.setVisible(self.es_cortical())

    def toggle_norm_guides(self, visible):
        self.graph_r.set_norms_visible(visible)
        self.graph_l.set_norms_visible(visible)

    def toggle_sub(self, visible):
        """Subpromedios A/B a la vista en los dos oidos a la vez."""
        self.graph_r.set_sub_visible(visible)
        self.graph_l.set_sub_visible(visible)

    def invert_y(self, inverted):
        """Eje Y invertido en los dos oidos a la vez."""
        self.graph_r.set_y_inverted(inverted)
        self.graph_l.set_y_inverted(inverted)
        self.show_negative_side(inverted)

    def level_text(self, intensidad, stim, transducer, side):
        """Nivel en la unidad que eligio el equipo (Parametros avanzados)."""
        unidad = (self.technical or {}).get('level_unit') or 'nHL'
        ref = None
        if unidad == 'SL':
            ref = sl_reference((self.data_current or {}).get('Aerea'), side, stim)
        return level_label(intensidad, unidad, stim, transducer, ref)

    def level_text_for(self, setting):
        setting = setting or {}
        return self.level_text(setting.get('int', ''), setting.get('stim'),
                               setting.get('transducer'),
                               setting.get('side', 'OD'))

    def show_negative_side(self, inverted):
        """El boton dice hacia donde quedo el lado NEGATIVO del eje.

        Un "↕" no decia nada: el alumno lo apretaba y no sabia si la curva
        estaba en la convencion que buscaba. Sin invertir, el negativo va
        abajo (en el ECochG es donde va el PA).
        """
        flecha = "↑" if inverted else "↓"
        self.btn_invert_y.setText(f"−{flecha}")
        self.btn_invert_y.setToolTip(tr(
            "AbrMainWindow",
            "Negativo hacia {0}. Clic para invertir el eje Y").format(
                tr("AbrMainWindow", "arriba") if inverted
                else tr("AbrMainWindow", "abajo")))

    def toggle_contra(self, visible):
        self.graph_r.set_contra_visible(visible)
        self.graph_l.set_contra_visible(visible)

    def selected_(self, curve):
        letter = 'r' if curve[0] == 'R' else 'l'
        graph = f'graph_{letter}'
        getattr(self, graph).active_curve(curve)

    ALTO_EEG_MONTAJE = 150

    def eeg_en_montaje(self, si):
        """Mueve el monitor de EEG bajo la cabeza (si) o de vuelta a su lugar."""
        if si and self.montaje.ranura_eeg.indexOf(self.eeg) < 0:
            self.montaje.ranura_eeg.addWidget(self.eeg)
            self.eeg.setFixedHeight(self.ALTO_EEG_MONTAJE)
            self.eeg.show()
        elif not si and self.montaje.ranura_eeg.indexOf(self.eeg) >= 0:
            self.montaje.ranura_eeg.removeWidget(self.eeg)
            self.eeg.setMinimumHeight(0)
            self.eeg.setMaximumHeight(16777215)
            self.detail.layout_tab1_secction1.addWidget(self.eeg)
            self.eeg.show()

    def tab_change(self, sender):
        pagina = self.tabWidget.widget(sender)
        # El EEG va bajo la cabeza mientras se ponen los electrodos, y vuelve
        # al monitor al salir.
        self.eeg_en_montaje(pagina is self.montaje)
        if pagina is self.montaje:
            # La cabeza necesita el ancho: sin panel ni monitor.
            self.panel_izquierdo.setVisible(False)
            self.panel_monitor.setVisible(False)
            self.graph_lat_int.clear_graph()
            return
        if pagina is self.lat and self.es_assr():
            self.panel_izquierdo.setVisible(False)
            self.panel_monitor.setVisible(False)
            self.assr_resumen.set_registro(self.assr_panel.rec, self.assr_panel.correccion)
            return
        if pagina is self.lat:
            self.panel_izquierdo.setVisible(False)
            self.panel_monitor.setVisible(False)
            self.ubicar_resumen(self.layout_resumen_lat_int, compacto=False, alto=190)
            self.graph_lat_int.clear_graph()
            self.graph_lat_int.plot_data(self.memory)
        elif pagina is self.conc:
            self.panel_izquierdo.setVisible(False)
            self.panel_monitor.setVisible(False)
            self.ubicar_resumen(self.report.layout_resumen, compacto=True)

        else:
            self.ver_marcas(not self.es_assr())
            self.panel_izquierdo.setVisible(True)
            self.detail.tabWidget.setCurrentIndex(0)
            self.ubicar_resumen(self.detail.layout_tab2, compacto=False)
            self.aplicar_monitor()
            self.panel_monitor.setVisible(not self.es_assr())
            self.graph_lat_int.clear_graph()


    def capture_state(self, state:str) -> None:
        if state == 'record' and self.session_idx is not None:
            # Sesion anterior abierta: se mira y se marca, no se registra.
            self.control.stop_capture()
            return
        if state == 'record' and self.es_assr() and not self._assr_puede_seguir():
            # El registro que hay no avanza: el guardado (se ve, no se sigue:
            # no trae las épocas), o uno que llegó al tope. Antes Iniciar
            # dejaba el equipo "registrando" para siempre sin entrar nada.
            if self.assr_panel.rec is not None and self.preguntar_assr_nuevo():
                self.assr_panel.reiniciar()
            if not self._assr_puede_seguir():
                self.control.stop_capture()
                return
        if state == 'record':
            self.state_capture = state
            self.current_setting = self.control.get_data()
            self.assr_panel.actualizar_equipo(self.technical)
            # La via la define el transductor (Parametros Avanzados), no el
            # combo de estimulos: viaja pegada al setting de la captura
            # para que el detalle diga con que se registro esa curva.
            self.current_setting['transducer'] = self.technical.get('transducer')
            self.total_averages = self.fake_averages(self.current_setting["average"])
            # El FSP arranca de cero en cada captura y contra las
            # promediaciones que se pidieron, con el criterio de deteccion
            # que quedo en Parametros Avanzados.
            if self.count_averages == 0:
                self.fmp.clear_curve()
            self.fmp.set_mean(self.current_setting["average"])
            self.fmp.set_criterion(self.technical.get('fsp_criterion'))
            if getattr(self, 'osce_instantaneo', False) and not self.es_assr():
                # Estación OSCE: la curva sale entera de una vez (con el
                # promedio completo que se pidió), sin la animación del
                # promediado: el tiempo del alumno es para decidir, no para
                # esperar.
                self._capturar_de_una_vez()
                return
            self.capture_timer.start(TIEMPO_ENTR_PROM)
        elif state == 'stopped':
            self.state_capture = state
            self.capture_timer.stop()
            if self.es_assr():
                self.assr_panel.detener()
            if self.count_averages:
                self.close_cut_capture()
        else:
            self.state_capture = state

    def close_cut_capture(self) -> None:
        """Detener a mitad de camino cierra la curva con lo que lleva.

        Sin esto el contador quedaba donde se corto y el proximo Iniciar
        seguia promediando sobre la MISMA curva (con el setting nuevo),
        en vez de abrir otra. La curva cortada queda como terminada: su
        trazo es el de los barridos que alcanzo a promediar y la tecnica
        en memoria ya dice cuantos fueron (ver recording_conditions).
        """
        self.count_averages = 0
        curve = self.current_capture_curve
        graph = self.graph_r if curve.startswith('R') else self.graph_l
        if curve in graph.data:
            graph.data[curve]['done'] = True

    def capture(self) -> None:
        if self.state_capture == 'record':
            # Idem refresh_eeg: se registra con lo que está en la cabeza.
            self._con_montaje()
            # El tubo se pinza EN PLENA promediacion (ese es el punto de la
            # maniobra: ver si lo que esta en pantalla se cae o no), asi
            # que este flag se relee en cada tick aunque el resto del
            # setting quede congelado al iniciar la captura.
            self.current_setting['clamp'] = self.control.ch_clamp.isChecked()
            if self.es_assr():
                if not self._assr_puede_seguir():
                    self.control.stop_capture()
                    return
                self.assr_panel.actualizar_equipo(self.technical)
                texto = self.assr_panel.tick()
                if self.tabWidget.currentWidget() is self.lat:
                    self.assr_resumen.set_registro(self.assr_panel.rec, self.assr_panel.correccion)
                self.lbl_info.setText(texto)
                return
            side = self.current_setting["side"]
            self.graph(side)
            self.memory_curves()
        elif self.state_capture == 'pause':
            pass

    def get_curve(self, presets):
        pass

    def new_curve(self, side:str) -> str:
        side_letter = 'R' if side == 'OD' else 'L'
        side = f'curves_{side_letter}'
        db_curves = getattr(self, side)
        if not db_curves:
            curve = f'{side_letter}1'
        else:
            number_last_curve = int(db_curves[-1].strip(side_letter))
            curve =  f'{side_letter}{number_last_curve+1}'
        getattr(self, side).append(curve)
        table=f"table_{side_letter.lower()}"
        getattr(self, table).clear_all()
        self.selected_(curve)
        self.current_capture_curve = curve
        return curve

    def graph(self, side):
        case = self.abr_od if side == "OD" else self.abr_oi
        if case is None:
            # Paciente sin ABR configurado en este oído (o sin atención --
            # aunque eso ya lo bloquea self.control.setEnabled en la_super).
            # Sin datos reales no se genera nada, ni un ejemplo sintético.
            self.control.stop_capture()
            return
        self.done = False
        if self.count_averages == 0:
            self.new_curve(side)
            self.count_averages = 1
        elif self.count_averages < self.total_averages:
            self.count_averages +=1
        else:
            self.done = True
            self.count_averages = 0
            self.control.stop_capture()
        intencity = self.current_setting['int']
        if self.es_cortical():
            self.graph_cortical(side, intencity)
            return
        i_xy, c_xy, repro, metadata = self.test_test(side)
        self.last_metadata = metadata
        # Lo que el equipo no muestra (latencia verdadera de cada onda y si
        # hay respuesta): viaja en la entrega del OSCE (osce_entrega) y, al
        # subir el informe, en un campo aparte (report_job): nunca dentro
        # del informe que el alumno puede volver a abrir.
        ondas = {w: {'lat': float(d.get('lat', 0.0)), 'amp': float(d.get('amp', 0.0))}
                 for w, d in (metadata.get('waves') or {}).items()}
        if self.es_ecochg():
            # El ECochG se marca con PS y PA (ecochg.MARKS), no con I-V.
            ondas = {m: {'lat': float(metadata[k]), 'amp': 1.0}
                     for m, k in (('PA', 'ecochg_ap_lat'), ('PS', 'ecochg_sp_lat'))
                     if metadata.get(k) is not None}
        self.verdad_curvas[self.current_capture_curve] = {
            'visible': bool(metadata.get('waves_visible')),
            'waves': ondas,
            'threshold': (float(metadata['threshold'])
                          if metadata.get('threshold') is not None else None),
        }

        data_line = {self.current_capture_curve: {
            "ipsi_xy": i_xy,
            # Canal contralateral: None si ese electrodo esta desconectado.
            "contra_xy": c_xy,
            # Subpromedios A/B (pares e impares): la replicabilidad EN VIVO.
            "sub_a": (i_xy[0], metadata['sub_a']),
            "sub_b": (i_xy[0], metadata['sub_b']),
            "repro": repro, "intencity": intencity, "done": self.done}}
        side_letter = 'r' if side == 'OD' else 'l'
        graph = f'graph_{side_letter}'
        # El setting viaja con la curva: la etiqueta decide sola si hay
        # algun parametro que la distinga del resto de la pila.
        getattr(self, graph).create_line(data_line, intencity,
                                         self.current_setting)
        self.push_fsp(self.current_capture_curve, metadata)
        self.update_capture_info(metadata)
        self.update_detail_info(self.current_setting)
        motivo = self.auto_stop_reason(metadata)
        if motivo and self.state_capture == 'record' and not self.done:
            # Parada automatica del equipo (Parametros avanzados): la curva
            # se cierra con lo que lleva, igual que al apretar Detener.
            self.control.stop_capture()
            self.lbl_info.setText(self.lbl_info.text() + "  ·  " + motivo)

    def graph_cortical(self, side, intencity):
        """Un tick de un potencial multicanal: una curva por canal.

        Los canales son curvas del grafico ('R1.C3', 'R1.Cz', 'R1.C4'), asi
        que cada uno se marca y se mide como cualquier curva; la captura
        ('R1') es la que lleva el FSP y el estado.
        """
        prom = [min(self.count_averages / max(self.total_averages, 1), 1.0),
                self.current_setting['average']]
        real, setting, technical = self._por_los_fonos(side, self.current_setting)
        case = (self.abr_od if real == "OD" else self.abr_oi) or \
            (self.abr_od if side == "OD" else self.abr_oi)
        t, trazos, metadata = Cortical_Curve(
            self.test_actual, setting['int'], setting, case,
            self.central, prom, done=self.done, patient=self.data_current,
            capture_id=self.current_capture_curve, technical=technical)
        self.last_metadata = metadata
        grupo = self.current_capture_curve
        # Verdad por canal (ver osce_entrega): dónde puso el generador cada
        # componente. Los que en ese electrodo casi no se ven no cuentan, y
        # "casi no se ve" es relativo al canal: el Na del MLR mide décimas de
        # µV y la P1 de un niño varios µV.
        for canal, comps in (metadata.get('componentes') or {}).items():
            mayor = max((abs(c.get('amp', 0.0)) for c in comps.values()), default=0.0)
            self.verdad_curvas[f"{grupo}.{canal}"] = {
                'visible': bool(metadata.get('waves_visible')),
                'waves': {n: c for n, c in comps.items()
                          if mayor > 0 and abs(c.get('amp', 0.0)) >= self.OSCE_VISIBLE_FRAC * mayor},
                'threshold': None,
            }
        data_line = {}
        for canal in metadata['channels']:
            subs = metadata['channel_subs'][canal]
            data_line[f"{grupo}.{canal}"] = {
                "ipsi_xy": (t, trazos[canal]), "contra_xy": None,
                "sub_a": (t, subs['sub_a']), "sub_b": (t, subs['sub_b']),
                "overlays": {k: (t, v[canal])
                             for k, v in metadata['overlays'].items()},
                "canal": canal, "repro": 0, "intencity": intencity,
                "done": self.done}
        grafico = self.graph_r if side == 'OD' else self.graph_l
        lectura = f"{grupo}.{cortical.READ_CHANNEL[self.test_actual]}"
        nueva = lectura not in grafico.data
        grafico.create_line(data_line, intencity, self.current_setting)
        if nueva:
            # La captura nueva queda seleccionada en el canal donde se lee
            # la prueba (Fz la MMN, Cz el CAEP), no en el ultimo creado:
            # ahi van las cajas de latencia normal y la proxima marca.
            grafico.active_curve(lectura)
        tabla = self.table_cx_r if side == 'OD' else self.table_cx_l
        if 'conteo' in metadata:
            self.cortical_conteo[side] = metadata['conteo']
            tabla.set_conteo(metadata['conteo'])
        if self.test_actual in cortical.ODDBALL_TESTS:
            tabla.set_tarea(metadata.get('tarea'))
        self.push_fsp(grupo, metadata)
        self.update_capture_info(metadata)
        self.update_detail_info(self.current_setting)
        motivo = self.auto_stop_reason(metadata)
        if motivo and self.state_capture == 'record' and not self.done:
            self.control.stop_capture()
            self.lbl_info.setText(self.lbl_info.text() + "  ·  " + motivo)

    # Fracción del componente más grande del canal desde la que un componente
    # cortical cuenta como visible en la verdad del OSCE (graph_cortical).
    OSCE_VISIBLE_FRAC = 0.15

    # Barridos minimos antes de que la parada automatica pueda actuar: con
    # pocos el FSP sale alto por azar y el ruido residual no es confiable.
    AUTO_STOP_MIN_SWEEPS = 250

    def auto_stop_reason(self, metadata):
        """Por que el equipo para solo, o None si no corresponde."""
        modo = (self.technical or {}).get('auto_stop') or 'no'
        if modo == 'no':
            return None
        if float(metadata.get('accepted_sweeps') or 0) < self.AUTO_STOP_MIN_SWEEPS:
            return None
        fsp_ok = bool(metadata.get('fsp_pass'))
        objetivo = float((self.technical or {}).get('residual_noise_nv') or 0)
        ruido = float(metadata.get('residual_noise_nv') or 0)
        ruido_ok = bool(objetivo) and 0 < ruido <= objetivo
        if modo in ('fsp', 'ambos') and fsp_ok:
            return tr("AbrMainWindow", "Detenido: FSP sobre el criterio")
        if modo in ('ruido', 'ambos') and ruido_ok:
            return tr("AbrMainWindow", "Detenido: ruido residual alcanzado")
        return None

    def push_fsp(self, curve, metadata):
        """Un punto de FSP para ESA curva, y al grafico si es la que se mira.

        La serie la lleva la ventana y no el widget: mientras se promedia
        R2 el alumno puede volver a mirar el FSP de R1 sin cortar nada, y
        si la curva que mira es la que se esta registrando la ve crecer en
        vivo, punto a punto.
        """
        track = self.fsp_tracks.get(curve)
        if track is None:
            track = {'sweeps': [], 'fsp': [], 'noise': [],
                     'mean': int(self.current_setting.get('average') or 0) or None,
                     'criterion': self.technical.get('fsp_criterion'),
                     'crossed_at': None}
            self.fsp_tracks[curve] = track
        track['sweeps'].append(float(metadata.get('current_avg') or 0))
        track['fsp'].append(float(metadata.get('fsp') or 0))
        track['noise'].append(float(metadata.get('residual_noise_nv') or 0))
        criterio = track.get('criterion')
        if (criterio and track['crossed_at'] is None
                and track['fsp'][-1] >= float(criterio)):
            track['crossed_at'] = track['sweeps'][-1]
        if self.fsp_shown in (None, curve):
            self.fsp_shown = curve
            self.fmp.set_track(track)

    def fake_averages(self, averages, fake = True, express = False):
        if isinstance(averages , str):
            averages = int(averages)
        if not express:
            if fake:
                # b > 1: superlineal a propósito -- pedir más promediaciones
                # (caso difícil / mucho ruido) debe sentirse notoriamente
                # más largo, no solo un poco más. Ancla en 2000 = ~84 ticks
                # de 100 ms (~8.4 s), la misma duración de siempre repartida
                # en el triple de cuadros.
                a = 0.0014339 * CUADROS_POR_TICK_VIEJO
                b = 1.3
                return a * (averages**b)
            self.total_averages = averages
        else:
            return 1

    def measure_action(self, data):
        if self.view_only:
            return
        side =  list(data.keys())[0]
        side_letter = 'r' if side == '0' else 'l'
        request = list(data[side].keys())[0]
        mark,command = request.split('_')
        side = int(side)
        # Clic en la tabla sin curva activa (o sin medir todavia): no hay
        # valor que anotar ni curva en memoria donde guardarlo
        medicion = self.current_measuring[side]
        if not medicion or getattr(self, f'graph_{side_letter}').act_curve not in self.memory:
            return
        if command == 'L':
            value = medicion.get('lat_A')
        elif command == 'A':
            value = medicion.get('amp_AB')
        else:
            return
        self.memory_curves((mark,command,value), side_letter)
        data[str(side)][request] = value
        table = f'table_{side_letter}'
        graph = f'graph_{side_letter}'
        getattr(self, table).set_data(data)
        getattr(self, graph).create_marks(mark)

    def measure_data(self, data):
        side = data["curve"][0]
        side = 0 if side == 'R' else 1
        # Lo medido entre A y A' ya lo muestran las banderas del gráfico.
        self.current_measuring[side] = data['data']

    def update_memory_from_graph_mark(self, data):
        if self.es_ecochg() or self.es_cortical():
            # Las marcas del ECochG no son ondas: no entran en LatAmp ni en
            # la tabla de todas las curvas, que esta armada sobre I-V. Las
            # de los corticales tampoco (Na, Pa, P1, P3...).
            self.ecochg_mark_changed(data)
            return
        """
        Actualiza la memoria cuando se marca una onda directamente en el gráfico

        Args:
            data: dict con formato {curva: {onda: [x, y]}} o {curva: {onda: None}}
        """
        for curve_name, marks_dict in data.items():
            # Verificar que la curva existe en memoria
            if curve_name not in self.memory:
                return

            # Asegurar que existe la estructura LatAmp
            if 'LatAmp' not in self.memory[curve_name]:
                self.memory[curve_name]['LatAmp'] = {
                    'I': [None, None],
                    'II': [None, None],
                    'III': [None, None],
                    'IV': [None, None],
                    'V': [None, None]
                }

            # Actualizar cada marca
            for wave, coords in marks_dict.items():
                if coords is None:
                    # Marca eliminada
                    self.memory[curve_name]['LatAmp'][wave] = [None, None]
                else:
                    # Marca creada/actualizada
                    self.memory[curve_name]['LatAmp'][wave] = list(coords)

            # Actualizar la tabla de detalle de todas las curvas
            self.detail_all.process_and_fill_data(self.memory)

    def active_advance_setting(self):
        """Parametros Avanzados: configuracion del EQUIPO, no del paciente.

        Lo que se acepte aca entra en la proxima captura (ver test_test);
        las curvas ya tomadas no se recalculan, igual que en un equipo real.
        """
        # En una estación OSCE no hay "Restore Defaults": dejaría el equipo
        # en la rutina del protocolo, que es justo lo que se evalúa.
        dialog = AbrAdvanceSettings(self.technical,
                                    self.control.cb_test.currentText(), self,
                                    restaurar=not getattr(self, 'osce_tipo', None))
        if dialog.exec():
            self.technical = dialog.get_data()
            self._con_montaje()
            self.apply_window()
            # La unidad del nivel puede haber cambiado: las etiquetas de las
            # curvas ya tomadas se reescriben (es solo como se muestra).
            for grafico in (self.graph_r, self.graph_l):
                grafico.refresh_labels()
            # El monitor de EEG tiene que mostrar de inmediato las barras
            # de rechazo nuevas: es donde el alumno ve el efecto de lo que
            # acaba de tocar, sin esperar a promediar.
            self.eeg.set_reject(self.technical.get('artifact_reject_uv'))

    # ------------------------------------------------------------------
    # ECochG: la medicion es otra (ver abr/ecochg.py y EcochgTable)
    # ------------------------------------------------------------------

    def es_ecochg(self):
        # La prueba registrada, no la del combo: al cambiar de prueba el
        # combo ya muestra la nueva mientras se guarda la que se deja (ver
        # test_changed), y esa se tiene que guardar con su propio tipo.
        return self.test_actual == 'ECochG'

    def fit_docks_for_assr(self, on):
        """El ASSR no usa el dock de valores (sin tablas) ni el monitor de EEG
        y FSP de abajo: el espacio es para el panel, que tiene cuatro graficos.
        Solo en la pestaña de graficos; las otras manejan sus propios docks."""
        if self.tabWidget.currentWidget() is not self.abr:
            return
        self.ver_marcas(not on)
        self.panel_monitor.setVisible(not on)

    def ubicar_resumen(self, destino, compacto, alto=None):
        """El resumen de curvas es un solo widget: va al sitio de la ficha que
        se está viendo (monitor de abajo, Latencia/Intensidad o Conclusiones)."""
        destino.addWidget(self.detail_all)
        self.detail_all.modo_compacto(compacto)
        self.detail_all.setMinimumHeight(alto or 0)
        self.detail_all.setMaximumHeight(alto or 16777215)
        self.detail_all.show()

    def armar_barra_monitor(self):
        """Título del dock de abajo con el botón que pliega el monitor."""
        pantalla = QGuiApplication.primaryScreen()
        self.monitor_plegado = bool(
            pantalla and pantalla.availableGeometry().height() < ALTO_PANTALLA_MONITOR_PLEGADO)
        barra = QWidget()
        fila = QHBoxLayout(barra)
        fila.setContentsMargins(8, 4, 8, 2)
        titulo = QLabel(tr("AbrMainWindow", "PRUEBA"))
        titulo.setProperty("role", "seccion")
        fila.addWidget(titulo)
        fila.addStretch(1)
        self.btn_monitor = QPushButton()
        self.btn_monitor.setObjectName("btnMonitor")
        self.btn_monitor.setFlat(True)
        self.btn_monitor.setCursor(Qt.CursorShape.PointingHandCursor)
        self.btn_monitor.clicked.connect(self.alternar_monitor)
        fila.addWidget(self.btn_monitor)
        self.layout_panel_monitor.insertWidget(0, barra)
        self.aplicar_monitor()

    def alternar_monitor(self):
        self.monitor_plegado = not self.monitor_plegado
        self.aplicar_monitor()

    def aplicar_monitor(self, forzar_visible=None):
        """Deja el dock de abajo plegado o abierto. `forzar_visible` (alto):
        las fichas Latencia/Intensidad y Conclusiones lo usan abierto y más
        alto, sin tocar lo que el alumno eligió para la ficha de gráficos."""
        if forzar_visible is not None:
            self.detail.setVisible(True)
            self.btn_monitor.setVisible(False)
            self.panel_monitor.setFixedHeight(forzar_visible)
            return
        self.btn_monitor.setVisible(True)
        self.detail.setVisible(not self.monitor_plegado)
        self.btn_monitor.setText(tr("AbrMainWindow", "Mostrar monitor ▴")
                                 if self.monitor_plegado
                                 else tr("AbrMainWindow", "Ocultar monitor ▾"))
        self.panel_monitor.setFixedHeight(
            ALTO_DOCK_PLEGADO if self.monitor_plegado else ALTO_DOCK_DETALLE)

    def ver_marcas(self, visible):
        """Muestra u oculta la ficha Marcas (el ASSR no tiene tablas)."""
        if getattr(self, 'osce_tipo', None) == 'config_equipo':
            visible = False   # en la estación de configuración no se marca
        if not visible:
            self.panel_tabs.setCurrentIndex(0)
        self.panel_tabs.setTabVisible(1, visible)

    def es_assr(self):
        """ASSR: se lee en frecuencia, con panel propio (ver AssrPanel)."""
        return self.test_actual == 'ASSR'

    def _assr_puede_seguir(self):
        """Si el registro del ASSR puede tomar más épocas."""
        p = self.assr_panel
        rec = p.rec
        if rec is None or getattr(rec, 'guardado', False):
            return False
        if rec.n >= assr.MAX_EPOCHS:
            return False
        return not (p.chk_auto.isChecked() and rec.all_done())

    def preguntar_assr_nuevo(self):
        """Iniciar con un registro que no avanza: ¿uno nuevo? (reemplaza al
        guardado al guardar el informe)."""
        rec = self.assr_panel.rec
        motivo = ("El registro guardado se puede mirar, pero no continuar."
                  if getattr(rec, 'guardado', False) else "Este registro ya terminó.")
        r = QMessageBox.question(
            self, "ASSR", motivo + "\n\n¿Empezar un registro nuevo? Reemplaza al anterior "
            "en el informe.")
        return r == QMessageBox.StandardButton.Yes

    def assr_terminado(self, motivo):
        if self.state_capture == 'record':
            self.control.stop_capture()
        self.lbl_info.setText(self.lbl_info.text() + "  ·  " + motivo)

    def es_cortical(self):
        """MLR, CAEP, P300 o MMN: multicanal, con su propio generador."""
        return self.test_actual in cortical.TESTS

    def apply_test_widgets(self, test):
        """Muestra la tabla de la prueba activa y ajusta el marcado.

        En el ABR se marcan cinco ondas con los cursores y las celdas de la
        tabla; en el ECochG se marcan cuatro puntos haciendo clic sobre la
        curva. No es una preferencia de interfaz: son dos examenes que no
        comparten ninguna medida.
        """
        ecochg_on = test == 'ECochG'
        cortical_on = test in cortical.TESTS
        assr_on = test == 'ASSR'
        for grafico in (self.graph_r, self.graph_l):
            grafico.setVisible(not assr_on)
        self.ficha_lat_int.setVisible(not assr_on)
        self.assr_resumen.setVisible(assr_on)
        self.report.set_descripcion_visible(not assr_on)
        self.tabWidget.setTabText(self.tabWidget.indexOf(self.lat),
                                  tr("AbrMainWindow", "Umbrales") if assr_on
                                  else tr("AbrMainWindow", "Latencia/Intensidad"))
        self.assr_panel.setVisible(assr_on)
        self.fit_docks_for_assr(assr_on)
        self.control.set_assr_mode(assr_on)
        self.control.set_task_visible(test)
        for tabla in (self.table_r, self.table_l):
            tabla.setVisible(not ecochg_on and not cortical_on and not assr_on)
        for tabla in (self.table_ec_r, self.table_ec_l):
            tabla.setVisible(ecochg_on)
        for tabla in (self.table_cx_r, self.table_cx_l):
            tabla.setVisible(cortical_on)
            if cortical_on:
                tabla.set_test(test)
        for grafico in (self.graph_r, self.graph_l):
            if cortical_on:
                # Todas se pegan: son picos y valles, y la bandera de un
                # componente de 30 ms de ancho cae siempre algo corrida.
                marcas = cortical.MARKS[test]
                grafico.set_marks_mode(
                    marcas, snap=marcas, notify=True,
                    signs={m: cortical.mark_polarity(m) for m in marcas},
                    snap_ms=cortical.snap_ms(test))
            elif ecochg_on:
                # El PA se pega al pico; la base y el hombro del PS caen
                # donde el alumno decida, que es la parte que se evalua.
                grafico.set_marks_mode(ecochg.MARKS, snap=('PA',), notify=True)
            else:
                grafico.set_marks_mode(('I', 'II', 'III', 'IV', 'V'))

    def mark_ecochg(self, side, mark):
        """Pone la marca en la bandera A del grafico de ese oido.

        Es como se marca en el ABR: la bandera en el punto y el boton. Antes
        el boton solo "armaba" la marca y habia que hacer ademas un clic
        sobre la curva; en clase se movia la bandera, se apretaba el boton
        y no pasaba nada. Si no se puede, la barra de estado dice por que.
        """
        if self.view_only:
            self.lbl_info.setText(tr("AbrMainWindow",
                                     "Sesión de solo lectura: no se puede marcar"))
            return
        grafico = self.graph_r if side == 0 else self.graph_l
        motivo = grafico.mark_at_cursor(mark)
        if motivo:
            self.lbl_info.setText(tr("AbrMainWindow", motivo))

    def auto_ecochg_mark(self, side):
        """Marcado automatico del equipo sobre la curva seleccionada.

        Lo hace el mismo detector que usaria un equipo real: mira el TRAZO
        y nada mas, no el caso ni lo que el modelo dibujo (ver
        ecochg.auto_marks). Con la banda mal puesta, el nivel bajo o el
        promedio a medias marca mal, y corregirlo a mano es parte del
        examen: las marcas quedan como cualquier otra.
        """
        if self.view_only:
            # Igual que las marcas a mano: una sesion cerrada solo se mira.
            return
        grafico = self.graph_r if side == 0 else self.graph_l
        curva = grafico.get_active()
        if not curva or curva not in grafico.data:
            return
        x, y = grafico.data[curva]['ipsi_xy']
        # Con burst el equipo lee el PS en la mitad de SU estimulo.
        stim = (self.memory.get(curva) or {}).get('stim', '')
        marcas = ecochg.auto_marks(np.asarray(x), np.asarray(y),
                                   ps_at=burst_ps_ms(stim, self.technical))
        if not marcas:
            # No hay complejo donde deberia haberlo: no se inventa uno.
            return
        for marca in ecochg.AUTO_MARKS:
            if marca not in marcas:
                continue
            grafico.current_lat = marcas[marca]
            grafico.create_marks(marca)

    def ecochg_mark_changed(self, data):
        """Una marca del ECochG se puso, se movio o se borro."""
        for curve, marcas in data.items():
            if curve not in self.memory:
                continue
            guardadas = self.memory[curve].setdefault('marcas', {})
            for marca, coords in marcas.items():
                if coords is None:
                    guardadas.pop(marca, None)
                else:
                    guardadas[marca] = list(coords)
            if self.es_cortical():
                self.refresh_cortical(curve)
            else:
                self.refresh_ecochg(curve)

    def refresh_ecochg(self, curve):
        """Recalcula las medidas de esa curva y las muestra."""
        if not curve or curve not in self.memory:
            return
        side = 0 if curve[0] == 'R' else 1
        grafico = self.graph_r if side == 0 else self.graph_l
        tabla = self.table_ec_r if side == 0 else self.table_ec_l
        datos = grafico.data.get(curve)
        if datos is None:
            return
        x, y = datos['ipsi_xy']
        medidas = ecochg.measure_complex(
            np.asarray(x), np.asarray(y),
            (self.memory[curve].get('marcas') or {}))
        self.memory[curve]['ECochG'] = medidas
        marcas = self.memory[curve].get('marcas') or {}
        grafico.set_area_shading(curve, ecochg.area_shading(
            np.asarray(x), np.asarray(y), marcas))
        tabla.set_medidas(medidas)
        tabla.set_rate_shift(self.ecochg_rate_shift(side))
        tabla.set_polarity_shift(self.ecochg_polarity_shift(side))

    def ecochg_rate_shift(self, side):
        """Corrimiento del PA entre la curva mas lenta y la mas rapida.

        Se arma con TODAS las curvas medidas de ese oido, no con la
        seleccionada: es una comparacion entre dos registros y el alumno
        tiene que haberlos capturado.
        """
        letra = 'R' if side == 0 else 'L'
        curvas = []
        for nombre, datos in self.memory.items():
            if not nombre.startswith(letra):
                continue
            medidas = datos.get('ECochG') or {}
            curvas.append({'rate': datos.get('rate'),
                           'ap_lat': medidas.get('ap_lat'),
                           'ap_amp': medidas.get('ap_amp')})
        return ecochg.rate_shift(curvas)

    def ecochg_polarity_shift(self, side):
        """Separacion del PA entre rarefaccion y condensacion en ese oido.

        Igual que el corrimiento por tasa: sale de dos curvas medidas (una
        de cada polaridad, mismo estimulo y nivel), no de la seleccionada.
        """
        letra = 'R' if side == 0 else 'L'
        curvas = []
        for nombre in sorted(self.memory, key=curve_order):
            if not nombre.startswith(letra):
                continue
            datos = self.memory[nombre]
            curvas.append({'pol': datos.get('pol'), 'stim': datos.get('stim'),
                           'int': datos.get('int'),
                           'ap_lat': (datos.get('ECochG') or {}).get('ap_lat')})
        return ecochg.polarity_shift(curvas)

    def refresh_cortical(self, curve):
        """Medidas de la captura de esa curva (todos sus canales) en la
        tabla de su oido, y las comparaciones entre hemisferios y oidos."""
        if not curve or curve not in self.memory:
            return
        side = 0 if curve[0] == 'R' else 1
        grafico = self.graph_r if side == 0 else self.graph_l
        tabla = self.table_cx_r if side == 0 else self.table_cx_l
        grupo = curve_group(curve)
        medidas = {}
        for nombre, entrada in self.memory.items():
            if curve_group(nombre) != grupo:
                continue
            datos = grafico.data.get(nombre)
            if datos is None:
                continue
            x, y = datos['ipsi_xy']
            entrada['Cortical'] = cortical.measure(
                self.test_actual, np.asarray(x), np.asarray(y),
                entrada.get('marcas') or {})
            medidas[entrada.get('canal')] = entrada['Cortical']
        tabla.set_medidas(grupo, medidas)
        tabla.set_conteo(self.cortical_conteo.get('OD' if side == 0 else 'OI'))
        tabla.set_tarea(next((e.get('tarea') for n, e in self.memory.items()
                              if curve_group(n) == grupo), None))
        if self.test_actual == 'MLR':
            electrodo, oido = self.cortical_effects()
            for t in (self.table_cx_r, self.table_cx_l):
                t.set_efectos({'electrodo': electrodo, 'oido': oido})

    def cortical_effects(self):
        """(efecto electrodo, efecto oido) del MLR con lo medido.

        Por oido se usa la ULTIMA captura que tenga Na-Pa medido: es una
        comparacion entre registros y el alumno tiene que haberlos marcado.
        """
        napa = {}
        for oido, letra in (('OD', 'R'), ('OI', 'L')):
            grupos = sorted({curve_group(n) for n in self.memory
                             if n.startswith(letra)},
                            key=curve_order, reverse=True)
            for grupo in grupos:
                valores = {}
                for nombre, entrada in self.memory.items():
                    if curve_group(nombre) != grupo:
                        continue
                    amp = ((entrada.get('Cortical') or {}).get('amp')
                           or {}).get('Na-Pa')
                    if amp is not None:
                        valores[(oido, entrada.get('canal'))] = amp
                if valores:
                    napa.update(valores)
                    break
        return cortical.electrode_effect(napa), cortical.ear_effect(napa)

    def test_changed(self, test):
        """Cambio de prueba en el combo: cada potencial trae su protocolo.

        Solo se reajusta el equipo (ventana de registro, montaje) y los
        estimulos con sentido clinico. Tasa y promediaciones NO se tocan a
        proposito: son los controles que el alumno tiene que aprender a
        configurar (ver AbrControl.randomize_initial_values).
        """
        # Cada prueba es un registro aparte: el ABR y el ECochG no se
        # pueden apilar en el mismo grafico (ventanas distintas, y el
        # ECochG tiene el PA hacia abajo porque el electrodo activo es el
        # del oido), y cada informe se sube con su tipo. Pero cambiar de
        # prueba no borra nada: la que se deja queda guardada entera
        # (curvas, marcas, informe escrito y equipo) y vuelve tal cual al
        # elegirla otra vez. A un paciente se le toma mas de una prueba, y
        # el alumno tiene que poder volver a corregir sus conclusiones en
        # la misma atencion. Hasta 2026-10-08 se preguntaba y se borraba.
        if test == self.test_actual:
            return
        self.guardar_prueba_actual()
        self.test_actual = test
        self.control.apply_protocol(test)
        guardada = self.otras_pruebas.pop(test, None)
        if (guardada is not None and test == 'ASSR'
                and self.assr_panel.en_vivo()):
            # El registro sigue en el panel (no se perdio al irse): se vuelve
            # a el vivo, no a la foto guardada.
            datos = guardada['data']
            self.technical = dict(datos.get('equipo') or default_settings(test))
            self.apply_test_widgets(test)
            self.apply_window()
            self.apply_norms()
            self.report.text_edit_1.setPlainText(datos.get('hallazgos', ''))
            self.report.text_edit_2.setPlainText(datos.get('conclusion', ''))
        elif guardada is not None:
            self.draw_session(guardada['data'])
        else:
            self.technical = default_settings(test)
            self.apply_test_widgets(test)
            self.apply_standard_setup(test)
            self.apply_window()
            self.apply_norms()
            self.reset()
            # reset() no toca el informe escrito: sin esto la conclusion
            # del ECochG quedaba como la del ABR nuevo.
            self.report.text_edit_1.clear()
            self.report.text_edit_2.clear()
        self._con_montaje()
        self.eeg.set_reject(self.technical.get('artifact_reject_uv'))

    def guardar_prueba_actual(self):
        """Deja aparte la prueba en pantalla antes de cambiar a otra.

        Las imagenes se exportan ahora, mientras los graficos todavia la
        muestran: despues ya no esta en pantalla y el informe se sigue
        subiendo (ver report_jobs).
        """
        texto = (self.report.text_edit_1.toPlainText().strip()
                 or self.report.text_edit_2.toPlainText().strip())
        if not self.hay_registro() and not texto:
            self.otras_pruebas.pop(self.test_actual, None)
            return
        imagenes = (self.export_images(f'guardada_{self.report_tipo()}')
                    if self.hay_registro() else {})
        self.otras_pruebas[self.test_actual] = {
            'data': self.session_payload(), 'images': imagenes, 'pendiente': True}

    def _montaje_solo(self):
        """El docente/admin no tiene que limpiar la piel ni poner electrodos
        y fonos para probar una prueba: eso es lo que se evalua al alumno."""
        return self.docente and not getattr(self, 'view_only', False)

    def montaje_docente(self, test):
        """Al docente le deja el montaje de rutina de la prueba bien hecho
        (piel preparada, electrodos y fonos): el activo en el conducto para
        el ECochG, en Cz para lo demas."""
        if not self._montaje_solo():
            return
        if test == 'ECochG':
            self.montaje.de_libro(1, activo='cae_der')
        else:
            self.montaje.de_libro(2)

    def apply_standard_setup(self, test):
        """Deja el equipo en la configuracion estandar, SOLO al docente.

        Es para tomar la prueba de punta a punta sin configurarla a mano. El
        alumno arranca con tasa y promediaciones al azar y el resto en el
        protocolo: configurar el equipo es parte de lo que se evalua.
        """
        if not self.docente or getattr(self, 'view_only', False):
            return
        self.montaje_docente(test)
        setup = standard_setup(test)
        if setup is None:
            return
        control, technical = setup
        self.technical.update(technical)
        self._con_montaje()
        # Lo que el preset puso, para saber despues si el docente lo cambio
        # a mano (ver stim_changed).
        self.preset_tec = dict(technical)
        # set_data mueve cb_stim, que dispara stim_changed: el ajuste del
        # estimulo (envolvente y ventana del burst) sale de ahi.
        self.control.set_data(control)

    def stim_changed(self, stim):
        """Con el docente en ECochG, el estimulo trae su envolvente y ventana.

        El burst necesita 1-10-1 ms y una ventana que contenga la meseta; al
        volver al click, la ventana del click. Los filtros, la tasa y el
        resto no se tocan: pueden haberse movido a proposito.

        Y tampoco la ventana ni la envolvente si el docente ya las cambio
        en Parametros avanzados: el preset solo pisa lo que el mismo puso.
        Antes, cambiar de estimulo devolvia la ventana a la del preset.
        """
        if not self.docente or getattr(self, 'view_only', False):
            return
        test = self.control.cb_test.currentText()
        setup = standard_setup(test, stim)
        if setup is None:
            return
        _, technical = setup
        puesto = getattr(self, 'preset_tec', {})
        defecto = default_settings(test)
        for clave in ('burst_envelope', 'window_ms'):
            if clave not in technical:
                continue
            esperado = puesto.get(clave, defecto.get(clave))
            if self.technical.get(clave) != esperado:
                continue                      # lo cambio a mano: se respeta
            self.technical[clave] = technical[clave]
            puesto[clave] = technical[clave]
        self.preset_tec = puesto
        self.apply_window()

    ESCALA_ABR_UV = 6.0

    def apply_window(self):
        """Los graficos siguen la ventana y la escala del equipo.

        La escala no es una preferencia de dibujo: un ECochG timpanico
        tiene el PA en 3.5 uV y en la escala del ABR (6 uV de alto, para
        ondas de medio uV) se sale por abajo y se pisa con la curva de al
        lado. Sigue al ELECTRODO, que es lo que decide cuanta respuesta
        llega.
        """
        ventana = self.technical.get('window_ms', 12)
        if self.es_ecochg():
            escala = ecochg.display_scale_uv(self.technical.get('montage'))
        elif self.es_cortical():
            escala = cortical.DISPLAY_SCALE_UV[self.test_actual]
        else:
            escala = self.ESCALA_ABR_UV
        for grafico in (self.graph_r, self.graph_l):
            grafico.set_windows(ventana)
            grafico.set_scale(escala)
        self.show_scale()

################INTERCAMBIO
    def memory_curves(self, value=None, side=None):
        if isinstance(value, tuple):
            c,cmd,val = value
            key = 'LatAmp' if cmd == 'L' or cmd == 'A' else 'InterPeaks'
            column = 0 if cmd == 'L' else 1
        model = {'LatAmp':{'I':[None,None], 'II':[None,None],'III':[None,None],'IV':[None,None],'V':[None,None]}}
        if side:
            graph = f'graph_{side}'
            name_curve = getattr(self,graph).act_curve
            if value is not None:
                self.memory[name_curve][key][c][column] = val
        elif self.es_cortical():
            # Una entrada por canal ('R1.C3'...). Las marcas y medidas que
            # ya tenga se conservan: se puede marcar mientras promedia.
            grupo = self.current_capture_curve
            grafico = self.graph_r if grupo.startswith('R') else self.graph_l
            for nombre, valores in grafico.data.items():
                if curve_group(nombre) != grupo:
                    continue
                previa = self.memory.get(nombre) or {}
                entrada = dict(self.current_setting, **model)
                entrada.update({k: previa[k] for k in ('marcas', 'Cortical')
                                if k in previa})
                entrada['canal'] = valores.get('canal')
                entrada['tecnica'] = self.recording_conditions()
                entrada['fsp_track'] = self.fsp_tracks.get(grupo, {})
                self.memory[nombre] = entrada
        else:
            name_curve = self.current_capture_curve
            sett = self.current_setting
            # Se guarda tambien COMO se registro: equipo, impedancias,
            # rechazo, barridos aceptados. Sin eso el informe cuenta el
            # resultado pero no el procedimiento (ver submit_report).
            self.memory[name_curve] = dict(sett, **model)
            self.memory[name_curve]['tecnica'] = self.recording_conditions()
            # Va tambien al informe: el FSP es la evidencia de por que se
            # corto el promedio en esa curva.
            self.memory[name_curve]['fsp_track'] = self.fsp_tracks.get(name_curve, {})
        self.detail_all.process_and_fill_data(self.memory)

    def _por_los_fonos(self, side, setting):
        """Lo que de verdad le llega al paciente segun los fonos de insercion
        que puso el alumno (pestana Electrodos): el canal OD sale por el fono
        rojo y llega al oido donde quedo metido. Devuelve (oido real, setting
        y technical para el generador); los de la ventana no se tocan, asi
        que la curva se rotula con lo que el alumno pidio.

        - sin fono en ese canal no llega sonido: como el tubo pinzado (queda
          el artefacto, no la respuesta);
        - a medio meter o con oliva chica, se pierden dB en el camino;
        - el enmascaramiento sale por el otro canal: sin su fono no llega.
        Con supraaural o vibrador el estimulo no pasa por los fonos, pero el
        ruido si (ABR_generator: masking_transducer)."""
        fonos = self.technical.get('fonos')
        if not fonos:
            return side, setting, self.technical
        setting, technical = dict(setting), dict(self.technical)
        real = side
        if (technical.get('transducer') or 'insert_earphone') == 'insert_earphone':
            oido = fonos.get(side, {}).get('oido')
            if oido is None:
                setting['clamp'] = True
            else:
                real = oido
                setting['int'] = float(setting['int']) - float(fonos[side].get('perdida_db') or 0.0)
        ruido_por_inserto = (technical.get('masking_transducer') or 'insert_earphone') == 'insert_earphone'
        if ruido_por_inserto:
            otro = 'OI' if side == 'OD' else 'OD'
            o2 = fonos.get(otro, {}).get('oido')
            if o2 is None or o2 == real:
                setting['mkg'] = 0
                technical['masking_offset_db'] = 0.0
            elif setting.get('mkg'):
                setting['mkg'] = max(0.0, float(setting['mkg']) - float(fonos[otro].get('perdida_db') or 0.0))
        # Decide cual referencia es la ipsi: la del oido estimulado de verdad.
        setting['side'] = real
        return real, setting, technical

    def test_test(self, side):

        """
        morfología : presencia de ondas I,III,V
        replicabilidad : +- 0.1 ms
        Latencias Absolutas a 75: +-0.2ms
            - I : 1.6 ms
            -III: 3.7 ms
            -V: 5.6 ms
        Interonda +-0.4 ms
            -I-III : 2.0ms
            -III-V : 1.8ms
            -I-V : 3.8 ms

        desviación de latencias sobre los 50dB: 0.3ms / 10dB
        desviación de latencia onda V en cambio de tasa: desde los 0.6 a 0.8
        Ratio V/I  : mayor a 1
        interaural diferencia : menor que 0.4

        """

        side_idx = 0 if side == "OD" else 1
        # El estimulo llega al oido donde quedo el fono de ese canal: con
        # los fonos cruzados la curva de "OD" es la del oido izquierdo.
        real, setting, technical = self._por_los_fonos(side, self.current_setting)
        case = self.abr_od if real == "OD" else self.abr_oi
        # Oido no evaluado: el generador lo necesita para la curva sombra
        # (estimulo que cruza el craneo por sobre la atenuacion interaural
        # y hace responder a la otra coclea si no esta enmascarada).
        contra = self.abr_oi if real == "OD" else self.abr_od
        if case is None:
            # Ese oido no trae ABR: al menos que no salga respuesta.
            case = self.abr_od if side_idx == 0 else self.abr_oi
            setting = dict(setting, clamp=True)

        if case.get("repro", True) == False:
            side_letter = 'r' if side_idx == 0 else 'l'
            graph = f"graph_{side_letter}"
            repro_prev = getattr(self, graph).get_data(self.current_setting["int"])
            if repro_prev == None:
                repro_prev = 0
        else:
            repro_prev = 0


        # Cuanto se lleva promediado, como FRACCION de la captura. Era
        # `count * total * 2.5`, que crece con la cantidad de ticks: el
        # promedio llegaba al tope en el 40% de la captura y el resto de
        # los ticks dibujaban exactamente el mismo trazo. O sea que la
        # segunda mitad de cada promediacion era una animacion congelada,
        # y al subir los cuadros por segundo eso empeoraba en vez de
        # mejorar.
        prom = [min(self.count_averages / max(self.total_averages, 1), 1.0),
                self.current_setting['average']]
        if self.es_ecochg():
            # Otro examen, otro generador (ver abr/ECochG_generator.py). No
            # devuelve canal contralateral ni jitter de reproducibilidad:
            # el ECochG no los tiene.
            x, y, metadata = ECochG_Curve(
                setting["int"], setting, case, prom,
                done=self.done, patient=self.data_current,
                capture_id=self.current_capture_curve,
                technical=technical)
            return (x, y), None, 0, metadata

        x, y, dx, dy, repro, metadata = ABR_Curve(
            setting["int"], setting, case, repro_prev,
            prom,
            done=self.done,
            # data_current trae 'edad' y 'gender' del paciente (ver
            # CaseBuilder.buildCaseData): con eso el generador elige la
            # poblacion normativa en vez de asumir siempre mujer adulta.
            patient=self.data_current,
            contra=contra,
            capture_id=self.current_capture_curve,
            technical=technical,
        )

        contra = (dx, dy) if dy is not None else None
        return (x, y), contra, repro, metadata

    # ------------------------------------------------------------------
    # Estación OSCE (core/osce.py): el PC rinde una estación con el caso que
    # manda el servidor. Configuración: montaje hecho y equipo al azar.
    # Marcaje: las curvas ya registradas, solo para marcar.
    # ------------------------------------------------------------------

    def _capturar_de_una_vez(self):
        """Corre la captura entera sin el timer (ver capture_state)."""
        self.capture_timer.stop()
        self.total_averages = 1
        vueltas = 0
        while self.state_capture == 'record' and vueltas < 5:
            self.capture()
            vueltas += 1
        if self.state_capture == 'record':
            self.control.stop_capture()

    def osce_preparar(self, tipo, prueba, curvas, rng):
        """Deja el equipo listo para el alumno que acaba de entrar (el caso
        ya llegó por la_super). El montaje viene hecho: los electrodos son
        otra estación del OSCE. Las curvas salen al instante."""
        self.osce_instantaneo = True
        # Cada tarea parte con el informe en blanco: en la estación de
        # conclusión el alumno nuevo veía lo que escribió el anterior
        # (2026-11-26). Lo suyo, si vuelve a un caso, lo pone osce_restaurar.
        self.report.text_edit_1.clear()
        self.report.text_edit_2.clear()
        if prueba != self.test_actual:
            self.control.cb_test.setCurrentText(prueba)   # test_changed
        if prueba == 'ECochG':
            self.montaje.de_libro(1, activo='cae_der')
        else:
            self.montaje.de_libro(2)
        self._con_montaje()
        self.tabWidget.setCurrentWidget(self.abr)
        if tipo in ('marcaje', 'conclusion'):
            # Conclusión: el examen completo, como lo deja un equipo real:
            # cada nivel con su réplica y marcado (solo se lee e informa).
            self.osce_registrar_curvas(prueba, curvas, replicas=2 if tipo == 'conclusion' else 1)
            if tipo == 'conclusion':
                self.osce_premarcar()
            # Se marca (y se informa), no se registra: el equipo queda quieto.
            self.control.setEnabled(False)
        elif tipo == 'protocolo':
            # Protocolo: el equipo ya viene bien configurado (configurar es
            # otra estación); el alumno registra y busca el umbral.
            self.osce_equipo_de_rutina(prueba)
        else:
            # Configuración: el alumno parte con el equipo al azar.
            self.osce_sortear_equipo(prueba, rng)
        self.osce_accesos(tipo)

    def osce_accesos(self, tipo):
        """Regla del docente: en una estación el alumno solo llega a lo que
        le corresponde a esa estación.

        - Nunca: Electrodos (el montaje es otra estación y viene hecho),
          cambiar de prueba, sesiones anteriores.
        - Configuración: gráfico + panel + Parámetros avanzados (sin
          "Restore Defaults"); sin Marcas, Latencia ni Conclusiones.
        - Protocolo: equipo ya configurado (rutina), sin avanzados; Marcas
          y Latencia/Intensidad (registra y busca el umbral).
        - Marcaje: gráfico, Marcas y Latencia; panel quieto, sin avanzados
          y sin borrar curvas (el ECochG con su "Auto" del equipo).
        - Conclusión: gráfico y Conclusiones; panel quieto, sin borrar
          curvas y sin marcar (ahí solo se concluye: el marcaje es otra
          estación; pedido del docente en la demo del 2026-11-26).
        """
        self.osce_tipo = tipo
        configura = tipo in ('config_equipo', 'protocolo')
        visibles = {self.abr: True, self.montaje: False,
                    self.lat: tipo in ('marcaje', 'protocolo'),
                    self.conc: tipo == 'conclusion'}
        for widget, visible in visibles.items():
            i = self.tabWidget.indexOf(widget)
            if i >= 0:
                self.tabWidget.setTabVisible(i, visible)
        self.tabWidget.setCurrentWidget(self.abr)
        i = self.panel_tabs.indexOf(self.pagina_marcas)
        self.panel_tabs.setTabVisible(i, tipo not in ('config_equipo', 'conclusion'))
        self.panel_tabs.setCurrentIndex(0 if configura or tipo == 'conclusion' else i)
        self.control.prueba_fija = True
        self.control.cb_test.setEnabled(False)
        # Parámetros avanzados solo en configuración: en protocolo el
        # equipo viene configurado.
        self.btn_avanzados.setEnabled(tipo == 'config_equipo')
        fijas = not configura
        for grafico in (self.graph_r, self.graph_l):
            grafico.curves_locked = fijas
            grafico.read_only = tipo == 'conclusion'
        for tabla in (self.table_ec_r, self.table_ec_l):
            # El marcado automático del ECochG es del equipo: en marcaje y
            # protocolo también (corregirlo a mano es lo que se evalúa).
            tabla.btn_auto.setEnabled(tipo != 'conclusion')
        for widget in (self.lbl_session, self.cb_session):
            widget.setVisible(False)

    def osce_sortear_equipo(self, prueba, rng):
        """Todos los mandos al azar, nunca en el valor de rutina de la prueba
        (configurar el equipo es lo que se evalúa: ver
        AbrControl.randomize_initial_values)."""
        rutina = standard_setup(prueba) or ({}, {})
        control, tecnica = rutina
        c = self.control

        def combo(cb, evitar=None):
            modelo = cb.model()
            opciones = [i for i in range(1, cb.count())
                        if modelo.item(i) is None or modelo.item(i).isEnabled()]
            if evitar is not None and len(opciones) > 1:
                opciones = [i for i in opciones if cb.itemText(i) != str(evitar)] or opciones
            if opciones:
                cb.setCurrentIndex(rng.choice(opciones))

        combo(c.cb_stim, control.get('stim'))
        combo(c.cb_pol, control.get('pol'))
        combo(c.cb_filter_up, control.get('filter_passhigh'))
        combo(c.cb_filter_down, control.get('filter_down'))
        combo(c.cb_side)
        paso = max(c.sb_intencity.singleStep(), 5)
        niveles = [n for n in range(int(c.sb_intencity.minimum()), int(c.sb_intencity.maximum()) + 1, int(paso))
                   if n != control.get('int')]
        if niveles:
            c.sb_intencity.setValue(rng.choice(niveles))
        c.sb_rate.setValue(round(rng.uniform(11.1, 91.1), 1))
        c.sb_prom.setValue(rng.randrange(200, 4001, 10))
        protocolo = get_protocol(prueba)
        lo, hi = protocolo.window_range
        ventana = round(rng.uniform(lo, hi), 1)
        if abs(ventana - float(tecnica.get('window_ms', protocolo.window_ms))) < 0.5:
            ventana = round(hi, 1)
        from abr.AbrAdvanceSettings import GAINS
        self.technical.update({
            'window_ms': ventana,
            'gain': rng.choice(list(GAINS.values())),
            'transducer': rng.choice([t for t in TRANSDUCERS.values() if t != 'insert_earphone']),
            'artifact_reject_uv': float(rng.choice([10, 15, 20, 30, 40, 60])),
        })
        if prueba in cortical.ODDBALL_TESTS:
            # El oddball también se configura: instrucción, raro y proporción.
            from abr.AbrAdvanceSettings import ODDBALL_PCT, ODDBALL_RARE
            otras = [i for i in range(c.cb_tarea.count()) if c.cb_tarea.itemData(i) != control.get('tarea')]
            if otras:
                c.cb_tarea.setCurrentIndex(rng.choice(otras))
            raros = [r for r in ODDBALL_RARE.values() if r != tecnica.get('oddball_rare')]
            pcts = [x for x in ODDBALL_PCT.values() if x != tecnica.get('oddball_pct')]
            self.technical.update({'oddball_rare': rng.choice(raros), 'oddball_pct': rng.choice(pcts)})
        self._con_montaje()
        self.apply_window()
        self.eeg.set_reject(self.technical.get('artifact_reject_uv'))

    def osce_equipo_de_rutina(self, prueba):
        """El equipo con la configuración de rutina de la prueba (la que se
        evalúa en la estación de configuración)."""
        control, tecnica = standard_setup(prueba) or ({}, {})
        # Desde los valores por defecto de la prueba: la rutina no trae el
        # transductor ni el rechazo, y quedaban los sorteados de antes (el
        # alumno partía en vía ósea sin poder cambiarla, 2026-11-26).
        self.technical = dict(default_settings(prueba), **tecnica)
        self.control.set_data(dict(control))
        self._con_montaje()
        self.apply_window()
        self.eeg.set_reject(self.technical.get('artifact_reject_uv'))

    def osce_premarcar(self):
        """Conclusión: las curvas llegan marcadas (el alumno solo lee e
        informa; marcar es otra estación). ABR con la latencia verdadera de
        cada onda visible; ECochG con el detector del equipo y, si no
        encuentra el complejo, con el PA/PS verdaderos."""
        for lado, grafico in ((0, self.graph_r), (1, self.graph_l)):
            for curva in list(grafico.data):
                verdad = self.verdad_curvas.get(curva) or {}
                if not verdad.get('visible'):
                    continue
                grafico.active_curve(curva)
                if self.es_ecochg():
                    self.auto_ecochg_mark(lado)
                    if (grafico.marks.get(curva) or {}).get('PA'):
                        continue
                for onda, d in (verdad.get('waves') or {}).items():
                    lat = float(d.get('lat') or 0.0)
                    if lat <= 0:
                        continue
                    grafico.current_lat = lat
                    grafico.create_marks(onda)
                    if onda in (grafico.marks.get(curva) or {}):
                        grafico.update_value_mark(onda, curve=curva)

    def osce_registrar_curvas(self, prueba, curvas, replicas=1):
        """Registra de una vez las curvas de la estación (marcaje o
        conclusión) con el equipo de rutina de la prueba, cada una con su
        promedio completo y, si se pide, con su réplica al lado."""
        control, tecnica = standard_setup(prueba) or ({}, {})
        self.technical = dict(default_settings(prueba), **tecnica)
        self._con_montaje()
        self.apply_window()
        self.eeg.set_reject(self.technical.get('artifact_reject_uv'))
        for lado, nivel in curvas:
            for _ in range(max(1, int(replicas))):
                self.control.set_data(dict(control, side=lado, int=nivel))
                self.control.start_capture()          # capture_state('record')
                self._capturar_de_una_vez()

    def osce_curvas(self):
        """Las curvas en el orden en que se registraron, con lo que el
        servidor corrige (labsim_backend/src/OsceApp.php): cómo se tomó cada
        una y qué ondas marcó el alumno. Mismo formato que el VEMP."""
        curvas = []
        for nombre, c in self.memory.items():
            tecnica = c.get('tecnica') or {}
            curvas.append({
                'nombre': nombre, 'side': c.get('side'), 'int': c.get('int'),
                'stim': c.get('stim'), 'pol': c.get('pol'), 'rate': c.get('rate'),
                'filter_passhigh': c.get('filter_passhigh'), 'filter_down': c.get('filter_down'),
                'average': c.get('average'), 'transducer': c.get('transducer'),
                'window_ms': tecnica.get('ventana_ms'), 'test': c.get('test'),
                'mkg': c.get('mkg'), 'clamp': 'sí' if c.get('clamp') else 'no',
                'canal': c.get('canal'),
                # I-V del PEATC (LatAmp) y las del ECochG y los corticales
                # (marcas: PS, PA, Na, Pa, P1, N1, P2, P3, MMN...).
                'marcas': dict(
                    {onda: (v[0] if isinstance(v, (list, tuple)) and v and v[0] is not None else None)
                     for onda, v in (c.get('LatAmp') or {}).items()},
                    **{m: float(xy[0]) for m, xy in (c.get('marcas') or {}).items()
                       if isinstance(xy, (list, tuple)) and xy}),
            })
        return curvas

    def osce_entrega(self):
        """Lo que la estación manda al servidor: la sesión tal cual, el panel,
        las curvas en orden y la verdad de cada una (para corregir el
        marcaje y el umbral)."""
        return {
            'modulo': 'ABR',
            'abr': self.session_payload(),
            'panel': self.control.get_data(),
            'equipo': dict(self.technical),
            'curvas': self.osce_curvas(),
            'verdad': {nombre: v for nombre, v in self.verdad_curvas.items() if nombre in self.memory},
        }

    def osce_restaurar(self, hecho):
        """Vuelve un caso de la estación tal como el alumno lo dejó (lo que
        devolvió osce_entrega al pasar a otro caso): curvas con sus marcas,
        mandos del panel, equipo y la verdad de cada curva. El alumno va y
        viene entre los casos de la estación mientras le dure el tiempo."""
        if not isinstance(hecho, dict) or hecho.get('modulo') not in (None, 'ABR'):
            return
        data = hecho.get('abr') or {}
        if self.state_capture != 'stopped':
            self.control.stop_capture()
        self.draw_session(data)
        if hecho.get('equipo'):
            self.technical = dict(hecho['equipo'])
            self.eeg.set_reject(self.technical.get('artifact_reject_uv'))
        panel = {k: v for k, v in (hecho.get('panel') or {}).items() if k != 'test'}
        if panel:
            self.control.set_data(panel)
        self.verdad_curvas = dict(hecho.get('verdad') or {})
        if getattr(self, 'osce_tipo', None):
            self.osce_accesos(self.osce_tipo)

    #########EVENTS
    def hideEvent(self, event):
        # Ventana escondida: el monitor de EEG y la captura no siguen
        # corriendo de fondo. La captura queda donde iba (contador, curva,
        # setting) y sigue al volver a mostrarse.
        self._eeg_pausado = self._eeg_pausado or self.eeg_timer.isActive()
        self._captura_pausada = self._captura_pausada or self.capture_timer.isActive()
        self.eeg_timer.stop()
        self.capture_timer.stop()
        super().hideEvent(event)

    def showEvent(self, event):
        super().showEvent(event)
        if self._eeg_pausado and self.data_current is not None:
            self.eeg_timer.start(TIEMPO_EEG)
        if self._captura_pausada and self.state_capture in ('record', 'pause'):
            self.capture_timer.start(TIEMPO_ENTR_PROM)
        self._eeg_pausado = False
        self._captura_pausada = False

    def closeEvent(self, event):
        event.accept()
