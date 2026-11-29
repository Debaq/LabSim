# Plan: puntuar los equipos nasales

Escrito el 2026-11-29, al cerrar el semestre. La línea nasal (ETMP172 y
afines) **vuelve en un año** (segundo semestre de 2027). Este plan es para
retomarlo sin tener que reconstruir nada de memoria.

## Por qué

El docente pidió "puntuar todo": cada detalle del estudiante se evalúa,
porque las pruebas son cuantitativas y paramétricas (2026-11-27). Ya se
puntúa todo el audiómetro (T00-T05, T10-T12, T17-T18), los equipos del oído
(T06-T08), los potenciales y EOA/AABR/ASSR (T13-T15) y la polisomnografía
(T16). Quedan los siete equipos nasales, que hoy son **demo interna**: en
prod solo tienen registros del admin (TODO 73).

## Qué hay hoy

| Equipo | Capítulo | Informe (`reports.tipo`) | Registro (`action_logs`) | Verdad del caso |
|---|---|---|---|---|
| Rinoscopía anterior | H25 | `RINOSCOPIA` | `rs_` (casi solo `rs_mirada`) | hallazgos de la ficha nasal |
| Rinomanometría | H26 | `RINOMANOMETRIA` | `rm_` | `nasal/rinomanometria.py` |
| Rinometría acústica | H27 | `RINOMETRIA` | `ra_` (no guarda el adaptador) | `nasal/rinometria.py` |
| Olfatometría (Sniffin' Sticks) | H28 | `OLFATOMETRIA` | `olf_` (preparación, venda, presentar, puntaje) | `nasal/olfatometria.py` |
| Prick test | H29 | `PRICK` | `prick_` (marcar, puncionar, lanceta, secar, medir, resultado) | `nasal/prick.py` |
| Espirometría | H30 | `ESPIROMETRIA` | `esp_` (pinza, boquilla, talla, verificar, cero, broncodilatador, maniobra) | `nasal/espirometria.py` |
| CPAP | H32 | `CPAP` | `cpap_` | `nasal/sueno.py` (la noche) |

Cada ventana ya pone `verdad` en el payload de varios eventos (por ejemplo
`psg_registrar`); conviene mandarla también aparte del informe, como la PSG.
Las ventanas están en `src/nasal/` (`equipos.py` tiene rinomanometría y
rinometría).

El paso a paso de cada uno, con lo que ya queda registrado y lo que falta,
está en `docs/fichas_tecnica_pendientes.md`, sección 5 ("Rinología y
sueño"), con las dudas para el docente al final de cada ficha.

## La receta (la misma de T10 a T18)

1. **Leer la técnica en el libro** (`~/Escritorio/Proyectos/libro-orl/texto/capitulos/H25` a `H32`), paso a paso.
   Ante una duda clínica, el docente responde "lo que diga la técnica": manda
   el libro; si el libro no la resuelve, preguntarle (máximo cuatro preguntas
   juntas, con la opción recomendada primero).
2. **Mirar qué deja el registro de verdad.** Bajar atenciones reales con la
   consola (`scripts/consola.py`), imprimirlas en orden y ver qué queda de
   cada paso. Lo que no se registra se anota como pendiente de la app; no se
   inventa.
3. **La verdad del caso.** Si el resultado sale de un modelo en Python, que
   la app la mande aparte del informe (`verdad` → `report_verdad`, lo lee
   `ReportVerdad`), como la PSG (`sueno.verdad_informe`, decisiones.md "La
   polisomnografía se puntúa con la noche de verdad"). Para los informes ya
   hechos, un script que la recalcule (`scripts/nasal/verdad_psg.py` es el
   modelo).
4. **Una clase por equipo** en `labsim_backend/src/` (ejemplo: `PsgTecnica`,
   `InformeEquiposTecnica`): reglas con `texto`, `cumple`, `logro` (0 a 1) y
   `detalle` que nombra lo que pasó sin dar la verdad al alumno; lo del caso
   va en `resultado` → `paciente` (solo lo ve el docente). Pesos en
   `AudiometriaTecnica::PESOS`: triple lo que cambia el resultado, doble lo
   importante, uno el resto. **Un error, un descuento.**
5. **Enchufarla** como examen de la atención: `EquiposTecnica` (EQUIPOS,
   `evaluar`, el informe en `informes()` y `deAtenciones`, subir
   `CACHE_VERSION`), `AtencionTecnica::EXAMENES` y `CORTOS`,
   `AlumnoIndicadores`, `InformeCierre::EXAMENES` y su color en
   `InformeCierreVista`. Ficha en `Bibliografia::TECNICAS` (siguen T19,
   T20...).
6. **Tests** (`labsim_backend/tests/`): una atención al pie de la letra
   cumple todo, y cada error típico aparece en su regla. Si la clase copia
   constantes de la app, un test las compara con el archivo Python.
7. **Probar contra atenciones reales** antes de cerrar y corregir lo que
   descuenta injusto (en la PSG: "No incluye diagnóstico" contaba como
   diagnóstico, y se exigían biocalibraciones a informes de antes de que
   existieran). Fechas: lo que la app no tenía ese día no se exige.
8. **Documentar** en `docs/decisiones.md` y marcar la ficha como evaluada.

## Por equipo: qué se puede puntuar y qué falta

- **Rinoscopía (T19):** orden fijo de las dos fosas y las tres inclinaciones
  (`rs_mirada`), descripción sin diagnóstico (texto del informe). Falta
  registrar aclimatación, material y que se mire antes de la
  rinomanometría.
- **Rinomanometría (T20):** cada fosa con la contraria ocluida, a 150 Pa,
  registros repetibles, vasoconstrictor solo si hace falta. Falta registrar
  la pregunta de fármacos/tabaco y la instrucción de respirar por la nariz.
- **Rinometría (T21):** calibración, tres registros parecidos por fosa,
  antes y después de vasoconstrictor si corresponde. Falta registrar el
  adaptador y la instrucción de apnea.
- **Olfatometría (T22):** umbral, discriminación e identificación con su
  procedimiento (escalera del umbral, tríos, cuatro opciones), TDI = T + D +
  I contra el caso. Falta registrar el orden contra otros exámenes y el
  tapado de los bolígrafos.
- **Prick (T23):** controles, alérgenos, puntura, lectura a los 15-20 min,
  criterio de 3 mm contra el caso. Falta registrar adrenalina,
  consentimiento y el orden de lectura de los controles.
- **Espirometría (T24):** control de equipo, maniobras aceptables y
  repetibles (criterios ATS/ERS del capítulo), broncodilatador cuando
  corresponde, interpretación contra el caso. Falta registrar la pregunta de
  contraindicaciones y la demostración.
- **CPAP (T25):** interfaz y sello, titulación con reglas por eventos,
  lectura de la descarga (uso, IAH residual, fugas). Falta registrar la
  indicación previa, el sello y la lectura de la descarga.

## Antes de empezar, decidir con el docente

- Si los equipos salen de "demo interna" (TODO 73) para un curso real, y en
  qué orden: conviene empezar por el que vaya primero en el práctico.
- Qué falta registrar en la app (la lista de arriba): hacerlo **antes** del
  práctico, o esas partes no se podrán puntuar en ese semestre.
- Con eso, ver si se saca la pestaña "Lo que el equipo no sabe" de la app
  (TODO 74).
