#!/usr/bin/env python3
"""Recalcula la verdad del generador de los informes de potenciales (PEATC,
ECochG, latencia media, corticales, P300, MMN) que ya están en el servidor, para corregir el marcaje y el umbral de las atenciones de antes de
que la app la mandara (ver labsim_backend/src/ReportVerdad.php).

Por cada informe: baja el informe y el caso por la consola remota, corre el
generador de la app (abr/ABR_generator.ABR_Curve) con lo mismo que usó la app
al registrar cada curva (AbrMainWindow.test_test y graph_cortical:
configuración de la curva, equipo y fonos; ECochG_Curve y Cortical_Curve) y guarda la verdad de cada curva junto con `r`, la
correlación entre el trazo regenerado y el guardado en el informe. El
backend solo usa las curvas con r >= ReportVerdad::R_MIN (0,9): si el trazo
no se reproduce, esa verdad no es la que tenía el alumno y no se corrige.

Uso (desde la raíz de LabSim, con el token de la consola vigente):

    python3 scripts/verdad_informes.py salida.sql          # todos los informes
    python3 scripts/verdad_informes.py salida.sql 959 960  # solo esos informes
    python3 scripts/consola.py script salida.sql             # lo sube

El SQL crea la tabla si falta (lo mismo que schema.sql) y no pisa nunca una
verdad que mandó la app (origen 'app').
"""

import json
import os
import subprocess
import sys

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(RAIZ, 'src'))
os.chdir(RAIZ)   # el generador lee resources/ con rutas relativas

import numpy as np  # noqa: E402

from abr.ABR_generator import ABR_Curve  # noqa: E402
from abr.Cortical_generator import Cortical_Curve  # noqa: E402
from abr.ECochG_generator import ECochG_Curve  # noqa: E402

# Tipos de informe del equipo de ABR que llevan curvas con verdad.
TIPOS = ('ABR', 'ELECTROCOCLEO', 'PEALM', 'CAEP', 'P300', 'MMN')
# Lo mismo que AbrMainWindow.OSCE_VISIBLE_FRAC: en un canal, un componente
# que casi no se ve no cuenta.
VISIBLE_FRAC = 0.15
CORTICALES = ('MLR', 'CAEP', 'P300', 'MMN')

CLAVES = ('test', 'stim', 'freq', 'pol', 'int', 'mkg', 'rate', 'filter_down', 'filter_passhigh',
          'average', 'side', 'atten', 'clamp', 'transducer')

TABLA = """CREATE TABLE IF NOT EXISTS report_verdad (
    report_id INTEGER PRIMARY KEY REFERENCES reports(id),
    verdad TEXT NOT NULL,
    origen TEXT NOT NULL CHECK (origen IN ('app', 'recalculada')),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);"""


def consola(sql):
    r = subprocess.run([sys.executable, 'scripts/consola.py', '--json', 'sql', sql],
                       capture_output=True, text=True, cwd=RAIZ)
    if r.returncode != 0:
        raise RuntimeError(r.stderr or r.stdout)
    d = json.loads(r.stdout)
    return [dict(zip(d['columnas'], f)) for f in d['filas']]


def por_los_fonos(side, setting, technical):
    """Lo mismo que AbrMainWindow._por_los_fonos: a qué oído llega el
    estímulo y con cuánto, según dónde quedó cada fono."""
    fonos = technical.get('fonos')
    if not fonos:
        return side, setting, technical
    setting, technical = dict(setting), dict(technical)
    real = side
    if (technical.get('transducer') or 'insert_earphone') == 'insert_earphone':
        oido = fonos.get(side, {}).get('oido')
        if oido is None:
            setting['clamp'] = True
        else:
            real = oido
            setting['int'] = float(setting['int']) - float(fonos[side].get('perdida_db') or 0.0)
    if (technical.get('masking_transducer') or 'insert_earphone') == 'insert_earphone':
        otro = 'OI' if side == 'OD' else 'OD'
        o2 = fonos.get(otro, {}).get('oido')
        if o2 is None or o2 == real:
            setting['mkg'] = 0
    return real, setting, technical


def correlacion(t, y, traza):
    """r entre el trazo regenerado y el guardado en el informe."""
    if not (traza or {}).get('t') or not traza.get('ipsi'):
        return None
    tg = np.asarray(traza['t'], float)
    yg = np.asarray(traza['ipsi'], float)
    yi = np.interp(tg, np.asarray(t, float), np.asarray(y, float))
    if np.std(yi) == 0 or np.std(yg) == 0:
        return None
    return round(float(np.corrcoef(yi, yg)[0, 1]), 3)


def preparar(nombre, c, abr, equipo):
    """(setting, technical, oído, oído contrario) como en AbrMainWindow."""
    setting = {k: c[k] for k in CLAVES if k in c}
    side = setting.get('side', 'OD' if nombre.startswith('R') else 'OI')
    real, setting, technical = por_los_fonos(side, setting, equipo)
    ear = abr.get(real)
    contra = abr.get('OI' if real == 'OD' else 'OD')
    if ear is None:
        ear = abr.get(side) or {}
        setting = dict(setting, clamp=True)
    return setting, technical, ear, contra


def verdad(informe, caso):
    """{curva: {visible, waves, threshold, r}} de las curvas del informe."""
    abr = caso.get('ABR') or {}
    equipo = dict(informe.get('equipo') or {})
    out = {}
    corticales = {}
    for nombre, c in (informe.get('curvas') or {}).items():
        test = c.get('test') or 'ABR'
        if test in CORTICALES:
            corticales.setdefault(nombre.split('.')[0], []).append((nombre, c))
            continue
        setting, technical, ear, contra = preparar(nombre, c, abr, equipo)
        prom = [1.0, setting.get('average', 2000)]
        if test == 'ECochG':
            t, y, meta = ECochG_Curve(setting['int'], setting, ear, prom, True,
                                      patient=caso, capture_id=nombre, technical=technical)
            waves = {m: {'lat': round(float(meta[k]), 4), 'amp': 1.0}
                     for m, k in (('PA', 'ecochg_ap_lat'), ('PS', 'ecochg_sp_lat')) if meta.get(k) is not None}
        elif test == 'ABR':
            t, y, _, _, _, meta = ABR_Curve(setting['int'], setting, ear, 0, prom, True,
                                            patient=caso, contra=contra, capture_id=nombre, technical=technical)
            waves = {w: {'lat': round(float(d.get('lat', 0.0)), 4), 'amp': round(float(d.get('amp', 0.0)), 4)}
                     for w, d in (meta.get('waves') or {}).items()}
        else:
            continue
        out[nombre] = {
            'visible': bool(meta.get('waves_visible')),
            'waves': waves,
            'threshold': float(meta['threshold']) if meta.get('threshold') is not None else None,
            'r': correlacion(t, y, c.get('traza')),
        }
    # Multicanal: una captura (R1) son varias curvas (R1.Fz, R1.Cz...).
    for grupo, canales in corticales.items():
        nombre0, c0 = canales[0]
        setting, technical, ear, _ = preparar(grupo, c0, abr, equipo)
        t, trazos, meta = Cortical_Curve(c0.get('test'), setting['int'], setting, ear, caso.get('Central'),
                                         [1.0, setting.get('average', 200)], True, patient=caso,
                                         capture_id=grupo, technical=technical)
        for nombre, c in canales:
            canal = c.get('canal') or nombre.split('.', 1)[-1]
            comps = (meta.get('componentes') or {}).get(canal) or {}
            mayor = max((abs(x.get('amp', 0.0)) for x in comps.values()), default=0.0)
            out[nombre] = {
                'visible': bool(meta.get('waves_visible')),
                'waves': {n: {'lat': round(float(x.get('lat', 0.0)), 3), 'amp': round(float(x.get('amp', 0.0)), 4)}
                          for n, x in comps.items() if mayor > 0 and abs(x.get('amp', 0.0)) >= VISIBLE_FRAC * mayor},
                'threshold': None,
                'r': correlacion(t, trazos.get(canal, []), c.get('traza')) if canal in trazos else None,
            }
    return out


def sql_texto(s):
    return "'" + s.replace("'", "''") + "'"


def main():
    if len(sys.argv) < 2:
        print(__doc__)
        sys.exit(1)
    salida = sys.argv[1]
    ids = [int(x) for x in sys.argv[2:]]
    filtro = f" AND r.id IN ({','.join(map(str, ids))})" if ids else ''
    informes = consola("SELECT r.id, a.case_id FROM reports r JOIN attendances att ON att.id = r.attendance_id "
                       f"JOIN appointments a ON a.id = att.appointment_id WHERE r.tipo IN ({','.join(sql_texto(x) for x in TIPOS)}){filtro} ORDER BY r.id")
    casos = {}
    lineas = [TABLA]
    resumen = []
    for f in informes:
        rid, case_id = int(f['id']), f['case_id']
        if case_id not in casos:
            fila = consola(f"SELECT data FROM cases WHERE id = {sql_texto(str(case_id))}")
            casos[case_id] = json.loads(fila[0]['data']) if fila else None
        if casos[case_id] is None:
            resumen.append((rid, 'sin caso'))
            continue
        informe = json.loads(consola(f'SELECT data FROM reports WHERE id = {rid}')[0]['data'])
        v = verdad(informe, casos[case_id])
        if not v:
            resumen.append((rid, 'sin curvas con verdad'))
            continue
        buenas = sum(1 for x in v.values() if (x['r'] or 0) >= 0.9)
        resumen.append((rid, f'{buenas} de {len(v)} curvas reproducen el trazo'))
        lineas.append(
            "INSERT INTO report_verdad (report_id, verdad, origen, updated_at) VALUES "
            f"({rid}, {sql_texto(json.dumps(v, ensure_ascii=False))}, 'recalculada', CURRENT_TIMESTAMP) "
            "ON CONFLICT(report_id) DO UPDATE SET verdad = excluded.verdad, updated_at = CURRENT_TIMESTAMP "
            "WHERE report_verdad.origen = 'recalculada';")
        print(f'informe {rid}: {resumen[-1][1]}', file=sys.stderr)
    with open(salida, 'w', encoding='utf-8') as fh:
        fh.write('\n'.join(lineas) + '\n')
    print(f'{len(lineas) - 1} informe(s) en {salida}', file=sys.stderr)


if __name__ == '__main__':
    main()
