# Roadmap: seguimiento del estudiante

Que el docente sepa, por alumno y por curso, qué hace bien y qué no en cada
examen, con números que se sostienen contra lo que el alumno hizo de verdad,
y que el alumno vea lo mismo en sus palabras. La base ya está: la técnica de
la atención (`AtencionTecnica`) junta todos los exámenes en un puntaje y se ve
en el dashboard, la ficha del alumno, Avance, Mis pacientes y el PDF del
curso (`~/Escritorio/indicadores_etmp176/actualizar.sh`). Este archivo dice
qué examen está en qué estado y lo que falta, en orden.

Reglas que valen para todo:
- **Un indicador se revisa contra el registro real** (chat y action_logs de
  prod, por la consola remota) antes de darlo por bueno: lo que falla en casi
  todo el curso es primero sospecha del patrón o de la regla, no del alumno
  (Weber primero, Oliva, reflejo sobre el tope).
- **Se exige lo que se enseña**: el protocolo del laboratorio y lo que dice
  la autora del capítulo; la norma distinta va como referencia, no como
  regla (§ Diapasones: el Rinne va primero).
- **Un error, un descuento, con su peso**; lo que no se hizo de un examen que
  no se pidió no descuenta.
- Cambiar una regla de un equipo = subir `EquiposTecnica::CACHE_VERSION`; de
  la audiometría, `AudiometriaTecnica::CACHE_VERSION`.

## Estado por examen (2026-11-27, ETMP176)

| Examen | Registro en la app | Indicador | Revisado con datos reales | Logro del curso |
|---|---|---|---|---|
| Ficha del paciente | `ficha_*`, `atencion_inicio` (desde 27-11) | sí (`FichaTecnica`) | no: casi sin datos todavía | — |
| Entrevista | chat (`llm_chat_logs`) | sí (13 temas) | sí, 27-11 | 65 % |
| Otoscopía | `ot_*` (desde 06-11) | sí (T06) | a medias: ver fase 1 | 87 % |
| Diapasones | `ac_*` (desde 06-11) | sí (T07) | sí, 27-11 (orden) | 85 % |
| Audiometría | `audio_*` | sí (T00-T05) | sí (sesiones anteriores) | 52 % |
| Impedanciometría | `z_*` | sí (T08) | sí, 27-11 | 91 % |
| PEATC (ABR) | informe ABR + verdad del generador (`report_verdad`: la app la manda; la de antes, recalculada) | sí (T10, reglas del OSCE, con marcaje y umbral) | sí, 27-11 (ETMP196) | 67 % |
| ECochG, MLR, CAEP, P300, MMN, VEMP | informe + verdad (`report_verdad`) | sí (T10, reglas del OSCE) | sí, 27-11 (ETMP196; VEMP sin informes todavía) | ECochG 89 %, CAEP 59 %, MMN 76 %, P300 74 % |
| ASSR, AABR, EOA | informe | no | — | — |
| EOA, AABR | informe final | no | — | — |
| Polisomnografía (ETMP172) | `psg_*` | no (hay `revisar_psg.py` aparte) | — | — |
| Equipos nasales | `rm_`, `ra_`, `rs_`... (demo interna) | no | — | — |
| Conclusión / informe escrito | texto libre | no (solo en el OSCE, con IA) | — | — |

## Fase 1: terminar de revisar lo que ya se mide

- [ ] **Otoscopía, "se le explica antes de examinar"** (falla 17 de 40): en 9
  el alumno lo dijo por el chat ("ahora le voy a revisar sus oídos") y no con
  el botón de la app. Decidir si lo escrito en el chat cuenta (hace falta la
  hora del mensaje para saber si fue antes; `bajar.py` no la trae) y revisar
  lo mismo en la tracción (18 de 40).
- [ ] **Diapasones, las preguntas** ("dónde lo escucha más fuerte" en el
  Rinne, 16 de 34; en la línea media, 13 de 35): revisar con el registro si
  preguntan con el botón después de retirar el diapasón (hoy la pregunta
  cuenta solo con el diapasón puesto).
- [ ] **Audiometría**: repasar los pasos que más fallan (verificar 2 de 3,
  óseos, enmascaramiento) con el mismo método de hoy, ahora que hay más
  atenciones.
- [ ] **Ficha del paciente**: revisar en cuanto haya atenciones con la app
  que la registra.

## Fase 2: lo que falta del audiómetro

- [ ] TODO 80: deterioro tonal (Carhart y Rosemberg por separado).
- [ ] TODO 81: Reger.
- [ ] TODO 64: técnica de la logoaudiometría y de cada supraliminar.
- [ ] TODO 62: enmascaramiento, nivel inicial y meseta paso a paso.

## Fase 3: electrofisiología con las reglas del OSCE

El OSCE no adivina: al entregar, la app manda el panel, las curvas en el
orden en que se tomaron con las marcas del alumno y la **verdad de cada
curva** (si había respuesta, la latencia de cada onda, el umbral:
`AbrMainWindow.osce_entrega`, `VempMainWindow.osce_verdad`), y `OsceApp`
corrige configuración, marcaje y estrategia. En una atención común el
informe (`reports.data` del ABR) ya trae la configuración de cada curva
(estímulo, polaridad, intensidad, tasa, filtros, promediaciones, oído,
enmascaramiento), su calidad (FSP, ruido residual, replicabilidad), el
montaje (electrodos, impedancias, errores de la piel, fonos), las marcas
(LatAmp, marcas del gráfico), hallazgos y conclusión. Le faltan dos cosas:
- **La verdad**: a propósito no va en el informe, porque el alumno lo vuelve
  a abrir. Va a action_logs, como el resto de los equipos ("la verdad en el
  payload"): un `abr_curva` / `vemp_curva` por curva terminada, con su
  configuración y su verdad.
- **El orden** en que se tomaron las curvas (para la estrategia): sale de
  la hora de esos mismos registros.

Pasos:
- [ ] App: `abr_curva` y `vemp_curva` al terminar cada curva (ABR, ECochG,
  corticales, VEMP; el ASSR con lo suyo).
- [x] PEATC desde el informe (`AbrTecnica`, T10), 27-11: configuración,
  estrategia y montaje con las reglas del OSCE.
- [x] ECochG, corticales y VEMP (`PotencialesTecnica`), 27-11.
- [x] Marcaje y umbral del PEATC con la verdad (`report_verdad`), 27-11.
- [ ] Backend: lo mismo para los demás exámenes con las reglas de
  `OsceApp` (parámetros esperados por examen, marcaje contra la verdad,
  estrategia y umbral) más lo del informe (montaje, impedancias, FSP y
  ruido residual), como sección de `AtencionTecnica`.
- [ ] Las atenciones anteriores (sin `abr_curva`): se pueden evaluar desde
  el informe la configuración, el montaje, la calidad y la estrategia según
  lo que el alumno marcó (el OSCE la juzga así); el marcaje contra la
  verdad, solo desde que la app la registre.
- [ ] Después: EOA y AABR (registrar), la PSG (pasar `revisar_psg.py` a una
  técnica) y los nasales (TODO 74).

## Fase 4: seguimiento del alumno

Con los indicadores sanos, que se lean en el tiempo y no solo atención por
atención:
- [ ] **Ficha del alumno, por examen**: la curva de cada examen (no solo la
  total) y, en "Lo que más le cuesta", si ese paso viene mejorando o no
  (últimas atenciones contra las primeras).
- [ ] **Avisos al docente**: un paso fallado en las 3 últimas atenciones
  seguidas, o un examen que baja 15 puntos, en "Necesitan atención" de
  Avance y en el dashboard.
- [ ] **Al alumno**: en Mis pacientes, "En qué fijarte" por examen, con lo
  que mejoró desde la vez anterior.
- [ ] **Informe por alumno**: el PDF del curso, pero de un alumno (para
  conversarlo con él o para la evaluación), desde su ficha.
- [ ] **El curso contra sí mismo**: el mismo PDF por semestre, para ver si
  un cambio en el práctico movió el paso que se quería mover.

## Fase 5: lo que escribe el alumno

- [ ] La conclusión y los informes escritos contra el caso (como la estación
  de conclusión del OSCE, corregida con IA), empezando por la audiometría.
- [ ] TODO 83: la descripción libre de la otoscopía contra la del docente.
