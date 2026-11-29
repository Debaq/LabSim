"""Recalcula la noche de verdad de los informes de polisomnografía que no la
tienen en report_verdad (los de antes de que la app la mandara, 2026-11-29)
y arma el SQL para guardarla. Con ella el backend corrige la puntuación
evento por evento (PsgTecnica, T16).

La noche es determinista: el mismo caso, el mismo estudio y los mismos
acomodos dan la misma noche (nasal/sueno.py), así que la recalculada es la
que vio el alumno. Se marca origen 'recalculada' con r = 1: reproduce exacta
(ReportVerdad::utilizable pide r >= 0,9 a lo recalculado). Si el caso se
editó después del práctico, la noche puede no ser la misma.

Uso (con el token de la consola remota, docs/consola_remota.md):

    python3 scripts/nasal/verdad_psg.py                 # arma verdad_psg.sql, no escribe nada
    python3 scripts/consola.py backup
    python3 scripts/consola.py script verdad_psg.sql   # la guarda en prod
"""

import argparse
import json
import sys
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(RAIZ / 'src'))
sys.path.insert(0, str(RAIZ / 'scripts'))

from nasal import sueno as Z  # noqa: E402
sys.path.insert(0, str(RAIZ / 'scripts' / 'nasal'))
from revisar_psg import consultar  # noqa: E402


def noche_de(caso, data):
    """La verdad de la noche de un informe, como la manda la app hoy."""
    s = Z.desde_caso(caso)
    acomodos = [(int(t), p) for t, p in data.get('acomodos') or []]
    S = Z.noche(s['sueno'], data.get('estudio') or 'psg', acomodos)
    v = Z.verdad_informe(S)
    v['r'] = 1.0
    return v


def sql_texto(s):
    return "'" + s.replace("'", "''") + "'"


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--salida', default='verdad_psg.sql', help='archivo SQL a escribir')
    a = ap.parse_args()
    filas = consultar(
        "SELECT r.id, r.data, ap.case_id FROM reports r JOIN attendances at ON at.id = r.attendance_id "
        "JOIN appointments ap ON ap.id = at.appointment_id "
        "WHERE r.tipo = 'POLISOMNOGRAFIA' AND r.id NOT IN (SELECT report_id FROM report_verdad) ORDER BY r.id", [])
    if not filas:
        print('Todos los informes de polisomnografía ya tienen su noche de verdad.')
        return
    ids = sorted({str(x['case_id']) for x in filas})
    casos = {str(c['id']): c for c in consultar(
        f"SELECT id, data FROM cases WHERE id IN ({','.join('?' * len(ids))})", ids)}
    lineas = []
    for x in filas:
        data = json.loads(x['data'] or '{}')
        if not data.get('estudio'):
            continue
        caso = json.loads(casos[str(x['case_id'])]['data'] or '{}')
        caso.setdefault('id', x['case_id'])
        v = noche_de(caso, data)
        verdad = json.dumps({'noche': v}, ensure_ascii=False)
        lineas.append(
            "INSERT INTO report_verdad (report_id, verdad, origen, updated_at) VALUES "
            f"({int(x['id'])}, {sql_texto(verdad)}, 'recalculada', CURRENT_TIMESTAMP) "
            "ON CONFLICT(report_id) DO NOTHING;")
        print(f"informe {x['id']} (ficha {x['case_id']}): {data.get('estudio')}, "
              f"{len(v['eventos'])} eventos, IAH {v['iah']['3']} → {v['gravedad']}")
    Path(a.salida).write_text('\n'.join(lineas) + '\n', encoding='utf-8')
    print(f'\n{len(lineas)} noches en {a.salida}. Para guardarlas: python3 scripts/consola.py script {a.salida}')


if __name__ == '__main__':
    main()
