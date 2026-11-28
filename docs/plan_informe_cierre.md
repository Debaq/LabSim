# Plan: el informe de cierre del curso, desde el backend

> **Estado (2026-11-27): F1-F4 hechas** (commits 560d3361, 87968400,
> 83066883 y el de F4). Lo que cambió respecto del plan está en
> `docs/decisiones.md` § El informe de cierre sale del panel.

**Hoy.** El informe de cierre de ETMP176 (2026-11-27) se arma fuera del
sistema: `~/Escritorio/indicadores_etmp176/` baja los datos de prod con la
consola remota (`bajar.py`), los evalúa con las clases del repo
(`datos.php`) y arma dos PDF con Python y chromium (`informe.py`): una
versión **interna** (con nombres y a quién mirar) y otra **para presentar**
(estudiantes E01-E14, solo cifras del curso). Depende de un token, de este
computador y de quien sepa correrlo.

**Meta.** Que cualquier docente lo saque desde el panel: Curso → Avance →
"Informe de cierre", elige la versión, lo ve en pantalla y lo guarda como
PDF. Mismo contenido y mismas cifras que el PDF de ETMP176. La IA del
backend redacta el resumen a partir de cifras ya calculadas.

## Decisiones

1. **Página HTML imprimible, no MiniPdf.** Como `admin/student_informe.php`:
   el navegador guarda el PDF (`@page A4`, encabezados de tabla que se
   repiten, gráficos en SVG). MiniPdf no tiene tablas largas ni gráficos, y
   en el hosting no hay chromium.
2. **Las cifras las calcula PHP, nunca la IA.** Una clase pura
   `InformeCierre` (recibe técnicas, casos y atenciones; devuelve los datos
   del informe; sin base, con tests) y `InformeCierreDatos` (las consultas).
   Reusa lo que ya existe:
   - `AtencionTecnica::deAtenciones` (guardada en caché),
   - `CursoEstadisticas` (cifras de la audiometría y recomendaciones),
   - `TecnicaComparada` (frente al curso),
   - `CaseProfile::derivedType` (el cuadro de cada paciente).

   Lo que hay que portar de `informe.py`:
   - por paciente: pasos por examen, qué exigía, qué se pidió por primera
     vez, grado y tipo de la pérdida, pasos comunes, ±5 dB, 2 de 3 y
     duración del tono;
   - por estudiante: las dos comparaciones frente al curso y su cambio;
   - los pasos con menor logro, con la vía ósea contada sobre las atenciones
     que la pedían;
   - a quién mirar.
3. **Una sola cifra por concepto.** `CursoEstadisticas::paraMirar` compara
   hoy contra la media de los alumnos (53 %) y el resto usa la de las
   atenciones (52 %). Pasa a usar la de las atenciones, así el panel y el
   informe dicen lo mismo.
4. **La IA solo redacta** (el mismo patrón que `EstudioRedactor`):
   - **Qué redacta.** El párrafo del resumen, los hallazgos y la respuesta a
     "¿mejoraron?". Lo hace desde un JSON de hechos ya calculados (cifras
     del curso, pacientes simulados, comparación inicio/final). No calcula,
     no elige qué es un hallazgo y no agrega datos.
   - **Sin datos de estudiantes.** El proveedor es externo (DeepSeek o
     compatible), así que al modelo no le llega ningún nombre de estudiante
     ni ninguna cifra individual: solo cifras del curso y nombres de los
     pacientes simulados.
   - **Control de cifras.** Cada número del texto devuelto tiene que estar
     en los hechos. Si aparece uno que no está, el texto se descarta y queda
     el texto fijo.
   - **Texto fijo siempre disponible.** Los textos de hoy, armados con las
     cifras, quedan como plantilla. Se usan sin api_key, sin red o si el
     modelo falla: el informe sale igual.
   - **Se guarda y se puede editar.** Se guarda por curso y periodo, con el
     hash de los hechos (tabla `informe_cierre`): si cambian los datos se
     vuelve a redactar solo. El docente puede corregir el texto antes de
     imprimir y tiene "Volver a redactar". El gasto queda en `llm_usage`
     con la tarea `informe_cierre`.
   - **Lo que la IA no escribe.** Nada que no salga de los registros:
     tiempo docente, percepción de los estudiantes, peticiones. Tampoco van
     huecos "por completar".
5. **Dos versiones, un parámetro** (`?version=interna|presentar`):
   - **presentar** usa códigos E01... por orden alfabético (el código no
     dice nada del desempeño), no tiene "a quién mirar" ni nombres en las
     recomendaciones;
   - **interna** es para el equipo docente.

   La ven el admin y los docentes del curso (el mismo permiso que
   `student_informe.php`).
6. **Periodo.** Parámetros `desde` y `hasta`. Por defecto van de la primera
   a la última atención cerrada del curso, porque el curso todavía no tiene
   fechas propias (TODO 21). Las prácticas libres no cuentan.

## Fases

**F1. Cálculo** (`InformeCierre`, `InformeCierreDatos`, tests).
- Fixture armado con los datos de ETMP176 que ya están en
  `indicadores_etmp176/datos/`, sin nombres reales.
- Los tests comprueban las cifras del PDF del 27-11:
  - 143 atenciones, 14 estudiantes, 11 pacientes;
  - de 39 a 61 pasos;
  - audiometría 52 %, 2 de 3 en 32 %, ±5 dB en 89 %, 93 de 142 con vía
    ósea;
  - pasos comunes de 67 a 61 %;
  - 12 de 14 estables frente al curso.
- Arreglo de `paraMirar` (decisión 3).

**F2. Página** `admin/course_informe.php` con texto fijo, sin IA.
- Lleva el mismo orden de secciones del PDF: Resumen, 1 Qué se hizo, 2 Qué
  mostró, 3 Qué se cambia, 4 Limitaciones y Anexos A-D.
- Gráficos SVG portados de `informe.py`: barras de pasos por examen y
  líneas de conductas.
- Enlaces desde Avance y desde la cabecera del curso.
- Revisión: render local (podman + chromium) contra el PDF de ETMP176, y a
  1366×768.

**F3. Redacción IA** (`InformeRedactor`).
- Prompt (español de Chile, registro de informe académico, sin adjetivos que
  no salgan de las cifras), los hechos en JSON, `parse`, el control de
  cifras, la caché en `informe_cierre` y los botones Editar / Volver a
  redactar.
- Tests:
  - un texto con una cifra inventada se rechaza;
  - sin api_key sale el texto fijo;
  - el JSON de hechos no trae nombres de estudiantes.

**F4. Retiro del armado local.** `indicadores_etmp176/` queda como
referencia histórica. La memoria y `decisiones.md` apuntan al panel.

## Riesgos

- **Tiempo de cálculo en el hosting.** La técnica de cada atención sale de
  la caché. La primera vez de un curso entero puede tardar: se calcula una
  vez y se guarda.
- **Tokens.** El resumen es corto (~600 palabras de hechos). Usa el modelo y
  el presupuesto de `AnamnesisDraft`, con su reintento.
- **Que la IA diga más de lo que muestran los datos.** El control de cifras
  frena los números. Los adjetivos ("mejoró mucho") los acota el prompt, y
  la palabra final es del docente, que puede editar el texto.
