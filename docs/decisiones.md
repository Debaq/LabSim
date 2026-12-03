# Decisiones y registro de cambios

Historia de LabSim: qué se hizo, por qué y qué se descartó. **Las casillas de
este archivo no se mantienen**: lo pendiente vive en `TODO.md`, que enlaza acá
por el título de cada sección. Una decisión nueva se agrega como sección al
principio de este archivo; si deja algo pendiente, eso va además a `TODO.md`.

## OSCE ETMP196 en dos ruedas (2026-12-03)

El OSCE real de ETMP196 (4-dic, 10:50) tiene **15 alumnos**, no 17 como decía
el plan. Las estaciones son de 10 min con 1 min de cambio.

- **Rotación en rueda** (`labsim-backend` 5aecf6f): la cadena cerrada en
  círculo. En el primer turno todas las estaciones parten llenas, más el
  paciente de la limpieza: 7 alumnos a la vez con 6 estaciones. El grupo g
  está en la estación i en el turno (g + i) mod grupos, así que los turnos
  son tantos como grupos. Con 15 alumnos son 15 turnos (la cadena daba 20).
  El paciente sigue siendo el grupo que limpia en el turno siguiente
  (`Osce::turnoPaciente`, sin cambios), que está libre porque hay más grupos
  que estaciones. Con menos grupos que eso, la rueda corre como cadena.
- **Qué no acorta:** con un puesto por estación, cada estación tiene que
  recibir a todos, así que el piso es alumnos × (estación + cambio).
  Quitar una estación o doblar solo la limpieza no lo baja (doblar solo la
  limpieza arma taco en la estación siguiente).
- **Dos ruedas = dos OSCE** (ids 5 y 6 en prod, 8 + 7 tarjetas), clonados
  del OSCE 3 de la demo con códigos y tokens nuevos. Son 8 turnos, de
  10:50 a ~12:17. Se usan los 9 PC: 4 de la app por rueda y preguntas de
  la rueda A; las preguntas de la rueda B van en cualquier equipo con
  navegador. Además: 2 limpiezas con su equipo de impedancias y 2 docentes.
- Configuración (amplitud, varios casos) y protocolo (un caso completo) no
  se fusionaron: miden cosas distintas.

## Programa de ETMP196 y los ítems acotados a sus exámenes (2026-11-30)

El docente pidió cargar en el sistema las competencias y todo lo necesario
del programa de Métodos de exploración electrofisiológico (ETMP196, curso 2).

- **Ítems acotados a sus exámenes:** el programa de ETMP196 tiene un
  resultado por unidad (U1 PEATC, U3 VEMP) con los mismos ámbitos. Si solo
  se cruzaba por ámbito, los dos salían con la misma cifra. Además, el curso
  hace audiometría, Z y otoscopía en las mismas atenciones, y esos pasos se
  colaban en un resultado de potenciales.
  - Cada ítem puede marcar "Solo en estos exámenes" (`course_programa.examenes`, `ProgramaCurso::examenes`). Si no marca ninguno, cuenta toda la atención, como antes.
  - La ficha y la entrevista son de toda atención y entran siempre.
  - Las secciones del audiómetro (`AudiometriaTecnica::SECCIONES`) son el examen `audiometria`.
  - Las recomendaciones fijas (todas del audiómetro) solo se atan a ítems que incluyan la audiometría.
  - En el informe, el nombre del grupo dice los exámenes, por ejemplo "control de calidad (cVEMP y oVEMP)". Ítems con los mismos ámbitos en exámenes distintos no se juntan.
  - Para la IA, `solo_en_los_examenes` va solo si el ítem se acota. Así el hash de la redacción de ETMP176 no cambia.
  - La columna se crea al aplicar el schema (`Db::migrateProgramaExamenesIfNeeded`) y también desde `guardar()`. En prod se agregó a mano con la consola.
- **ETMP196:** `scripts/programas/etmp196_2026.sql`, cargado en prod. Tiene
  3 competencias específicas, 3 genéricas y 2 de sello, con los mismos
  códigos de ETMP176 porque el texto es el mismo, y 5 resultados de
  aprendizaje. El cruce propuesto:
  - U1, PEATC: técnica y control de calidad, solo PEATC.
  - U2, diagnóstico diferencial e identificar alteraciones: resultados y alteraciones. Se acotan a todos los potenciales y las EOA, porque el texto dice "mediante electrofisiología", no solo los de la unidad.
  - U2, informar supervisado y oportuno: informe escrito y registro en la ficha (dejar el informe).
  - U3, VEMP: técnica y control de calidad, solo cVEMP y oVEMP.
  - Competencias: igual que ETMP176. Inglés, TIC, trabajo en equipo, calidad y autonomía de sello no se miden en LabSim.

  El docente lo corrige en Avance.

## El informe de cierre se cruza con el programa de la asignatura (2026-11-29)

El docente pidió cruzar el informe de cierre con los resultados de
aprendizaje y las competencias del programa, y medir lo necesario para que
el cruce funcione "porque los datos los tenemos, solo que no los usamos".

- **El programa en la app:** tabla `course_programa` (`ProgramaCurso`),
  pestaña Avance → "Programa de la asignatura". El texto es el del
  programa oficial (se pega, uno por línea; "C4: texto" guarda el código).
  En cada ítem el docente marca qué lo respalda; sin marcar, el informe
  dice "no se mide en LabSim" y no afirma nada. LabSim no propone
  resultados de aprendizaje.
- **Ámbitos:** cada paso ya puntuado cae en uno solo de seis ámbitos
  (entrevista y ficha, técnica de los exámenes, control de calidad,
  resultados y alteraciones, informe escrito, registro en la ficha), por
  sección o por un fragmento del texto (`ProgramaCurso::ambito`, como
  `PESOS`). La cobertura de un ítem es el logro ponderado de los pasos de
  sus ámbitos; un paso cuenta una vez aunque el ítem tenga dos ámbitos.
- **Lo que se empezó a medir con datos que ya estaban:**
  - La conclusión escrita de los potenciales (`ConclusionTecnica`, 128
    informes en prod sin leer): habla de los dos oídos (OD y OI), y en el
    PEATC lo que dice de cada oído (normal o hipoacusia y su tipo) contra
    el ABR del caso (`ABR.OD.type` y su umbral con click). Peso 3: es el
    topodiagnóstico que pide el programa. Sin respuesta al máximo basta
    decir que está alterado (no hay ondas con qué localizar), salvo la
    neuropatía, que se ve en la microfónica. Un oído que la conclusión no
    nombra descuenta solo en la regla de los dos oídos (un error, un
    descuento). "Sensorial/neural" se lee como sensorioneural.
  - Dejar el informe de otoscopía pasa de observación a paso (registro).
  - `EquiposTecnica::CACHE_VERSION` 12.
- **En el informe:** sección "Resultados de aprendizaje del programa"
  (logro del curso, rango por estudiante, los dos pasos más bajos) y la
  tabla de ámbitos; la IA recibe el cruce y no puede afirmar nada de lo
  que no se mide. La limitación "los informes escritos no se evalúan"
  quedó en lo cierto: la audiometría y la impedanciometría no dejan
  informe escrito en LabSim.
- **ETMP176:** `scripts/programas/etmp176_2026.sql` carga el programa 2026
  (4 competencias específicas, 4 genéricas, 6 de sello y 8 resultados de
  aprendizaje) con el cruce propuesto; el docente lo corrige en Avance.
- **Recomendaciones y texto atados al programa, para cualquier curso:**
  - Cada recomendación fija declara el paso que la respalda (`InformeCierre::PASO_RECOMENDACION`). De ese paso sale su ámbito, y con el ámbito, los ítems que ese curso marcó en Avance.
  - Nada está escrito para ETMP176: otro curso con otro programa recibe sus propios ítems.
  - Cada grupo de ítems con los mismos ámbitos bajo 70 % (`ProgramaCurso::LOGRO_BAJO`) suma una recomendación propia, como mucho 3. Lleva sus pasos más bajos, sin repetir los que ya tienen recomendación. Si todos la tienen, no suma ninguna.
  - Un curso sin programa cargado recomienda desde sus ámbitos medidos. Así un curso sin audiometría, donde las recomendaciones fijas no aplican, igual recibe las suyas.
  - El texto base (`InformeCierreTexto`) dice en el resumen y en un hallazgo lo más bajo y lo más alto del programa. La IA no puede quitarlo; antes solo "podía" mencionarlo y no lo hacía.
  - El hash de la redacción incluye el texto base: si cambia el base, se redacta de nuevo.

## El panel ya no lee los informes completos para usar la caché (2026-11-29)

El tablero tardaba ~1 s en el servidor con todo guardado, y 3 a 9 s la
primera vez después de un cambio de reglas. Medido con la consola
(`consola.py pagina`): el avance del curso y la ficha del alumno, 85-170
ms en caliente; el tablero, 0,9-1,2 s.

- **La causa:** `EquiposTecnica::deAtenciones` armaba la clave de su caché
  leyendo y decodificando el contenido de cada informe de la atención, y
  los ABR y ASSR pesan ~350 KB de JSON cada uno (25,8 MB en 101 informes;
  decodificarlos son ~280 ms en un computador rápido). Lo hacía en cada
  visita aunque todo estuviera guardado, y el tablero dos veces: por alumno
  y otra vez en `TecnicaComparada::porAlumno`.
- **El arreglo:** la clave sale solo de las fechas de los informes
  (`fechasInformes`); el contenido se lee únicamente para las atenciones que
  se recalculan. El caso se decodifica también solo entonces (en
  `AudiometriaTecnica` y `EquiposTecnica`). `AtencionTecnica::deAtenciones`
  recuerda lo calculado durante la petición (`$memo`), así la segunda
  pasada del tablero no repite nada.
- **Lo que sigue lento a propósito:** la primera visita después de subir
  reglas nuevas (sube `CACHE_VERSION`) recalcula todas las atenciones; desde
  la segunda, se lee lo guardado. Las atenciones que quedan "atendiendo"
  (hoy 5) no se guardan y se recalculan en cada visita.
- **Medido en prod después de subirlo:** el tablero bajó de 0,9-1,2 s a
  100-120 ms; avance del curso 70-135 ms, ficha del alumno 60-95 ms, Fichas
  45-80 ms, informe de cierre 40-120 ms (2-2,5 s la primera vez). La red
  suma ~150 ms por petición (ida y vuelta al servidor), lo mismo que un CSS
  estático; los estáticos ya van con caché de 7 días, brotli y HTTP/2.
- **Las atenciones abiertas también se guardan (2026-11-30):**
  - **El problema:** después de 20 minutos sin uso, el dashboard tardaba 10 s y Avance 4,4 s; con la base caliente, 0,5 s.
  - **La causa:** la atención abierta de un alumno con 17.839 logs se recalculaba en cada visita, leyendo todo su historial. Con la base fría, recorrer action_logs completo tarda 6 s.
  - **El arreglo:** las atenciones abiertas se guardan con una clave extra, `Db::rastroAtencion`: el último id de log del alumno y su último mensaje del chat en esa cita. Las dos consultas usan solo índices. Mientras el alumno no registre nada nuevo, no se relee su historial.
  - Las atenciones cerradas conservan la clave de siempre, así que no se recalculan.
- **Las fechas salen de índices (2026-11-30):**
  - **Dónde se iba el tiempo:** con eso, Avance bajó a 0,55 s en frío, pero el dashboard seguía en 10 s. El registro de tiempos (`Tiempos`, `data/tiempos_lentos.log`) lo partió así: cargar PHP 0,015 s, consultas 5,8 s, técnica 4,2 s.
  - **La causa:** la clave de la caché pide fechas (`updated_at`) de los informes, de su verdad y de los casos. En esas filas la fecha va después del contenido JSON, así que leerla obliga a recorrer el informe entero: 26 MB de disco frío.
  - **Los índices:** `idx_reports_fechas` (attendance_id, tipo, updated_at), `idx_report_verdad_fecha` e `idx_cases_fecha` traen la fecha sin tocar la fila.
  - **`INDEXED BY`:** en los casos y la verdad hay que pedir el índice explícitamente, porque SQLite prefiere la búsqueda exacta por clave única. Si el índice todavía no existe, se usa la consulta de siempre.
  - **El caso completo** (`Db::datosCasos`) se lee solo para las atenciones que se recalculan.
  - **Verificado:** con los datos reales de un alumno, el código viejo y el nuevo dan la misma técnica, con y sin los índices, y el nuevo reutiliza la caché del viejo.
- **Las listas leen un resumen (2026-11-30):**
  - **Lo que quedaba:** con los índices, el dashboard en frío bajó a 4,8 s, y casi todo era "técnica": 4,3 s decodificando la técnica completa de 283 atenciones (unos 4 MB, de 5 a 9 KB cada una) para mostrar dos porcentajes.
  - **El resumen:** `AtencionTecnica::resumenes` guarda en `atencion_resumen_cache` solo `{puntaje, examenes}`, unos 190 bytes por atención (53 KB en total). Su clave sale de las claves de las dos cachés (`AudiometriaTecnica::claves`, `EquiposTecnica::claves`), así que si una cambia, el resumen se rehace.
  - **Quién lo usa:** el dashboard y `TecnicaComparada` (frente al curso). La técnica completa sigue saliendo a pedido, en la ficha, el detalle de la atención, Avance y el informe.
  - **Verificado:** con las cachés de prod copiadas (283 atenciones de ETMP176), el código viejo y el nuevo dan los mismos porcentajes y la misma comparación con el curso.
- **Avance guardado por curso (2026-11-30):**
  - **El problema:** con el resumen, el dashboard en frío bajó a 0,57 s, pero Avance subió a 3,9 s. Antes la técnica completa la dejaba cargada en memoria el dashboard; ahora Avance es el primero en leerla.
  - **El arreglo:** `CourseAvanceCache` guarda en `curso_avance_cache` el cálculo entero de la pestaña: alumnos sin la técnica completa, semanas, pasos, "necesitan atención" y estadísticas. Pesa entre 18 y 41 KB por curso.
  - **La clave** junta el roster, las atenciones, las claves de técnica de cada una, los informes, los mensajes, el chat del curso y el día.
  - **Fuera de la caché:** los objetivos, el programa y la agenda se arman en cada visita.
  - **Verificado:** con las cachés de prod copiadas, lo guardado es idéntico a lo calculado en los tres cursos, y cambiar una atención invalida la clave.
  - **Las fechas de los informes en la clave salen del índice:** Avance del curso 2 seguía en 7,5 s en frío con lo guardado vigente. El registro de tiempos lo puso todo en la clave, y casi todo en una consulta: la que trae las fechas de los informes.
    - **Por qué tardaba:** recorría `reports` y leía `updated_at` de la fila. Ese campo va después de `data`, y los ABR del curso 2 pesan ~350 KB, así que leerlo obligaba a recorrer el informe entero.
    - **Medido en prod:** 7,9 s para 141 informes, y otra vez lento dos minutos después, porque el servidor no guarda en memoria lo leído.
    - **El arreglo:** se pide `INDEXED BY idx_reports_fechas`, y sin el índice, de la fila. Por el índice tarda 0 ms.
    - **La caché no se rehace:** la clave sale idéntica (mismas filas, columnas y orden), así que lo guardado sigue vigente.
- **Prueba de carga con 200 alumnos (2026-11-30):** se simularon 200 alumnos con la cuenta `demo_curso_1`, cargando la base de prod.
  - **Práctico normal, sin problemas:**
    - 200 alumnos abriendo la app en 10 s: 100 % OK, mediana 0,17 s, peor 2,4 s.
    - 3 minutos de práctico (sincronizar, subir logs y bandeja cada ~60 s): 100 % OK, mediana 0,46 s.
    - El panel del docente durante el práctico: mediana 0,28 s.
  - **Lo que se cayó:** "mis atenciones" leía todos los registros del alumno con su contenido en cada visita. El login desde Moodle (`lti/launch.php`) hacía lo mismo.
    - Con los 87 mil registros de prueba en una cuenta, tardaba 34 s.
    - El hosting atiende entre 10 y 25 peticiones a la vez. Con 25 alumnos simultáneos, hasta las sincronizaciones esperaron 26 s en cola, y con 50 vencieron.
    - Un alumno real a fin de semestre tiene 18 a 21 mil registros (~4 MB): unos 7 a 8 s por login.
  - **El arreglo: `SesionesAlumno`.**
    - `alumno_sesiones` guarda por alumno el recorrido de `Metrics::buildSessions`: hasta qué registro llegó, cuántos contó, la sesión abierta y los totales de `summarizeSessions` por cita.
    - Cada visita suma solo los registros nuevos. El índice nuevo `idx_logs_user_id (user_id, id)` los trae sin recorrer los demás, y también deja instantáneo el último registro de `Db::rastroAtencion`.
    - Si se borraron registros ya contados (la cuenta no calza) o cambió `VERSION`, se rehace desde cero.
    - Da lo mismo que Metrics: el resumen por cita, el resumen total, las atenciones distintas y la última atención.
    - Verificado con tests (historiales al azar, de a trozos, con el estado pasando por JSON, borrados) y con los registros reales de 3 alumnos de prod (18 a 21 mil cada uno): resultado idéntico, estado de ~2 KB.
  - **Lo que queda igual:** la ficha del alumno en el panel (`admin/student.php`) y `dashboard_report.php` siguen leyendo todo, porque necesitan cada acción para la línea de tiempo. Son del docente y de a uno.
  - **La primera visita de cada alumno** recorre su historial una vez (lo mismo que antes en cada visita). Los alumnos nuevos de cada semestre parten sin registros.
- **Aviso "Cargando datos…" (`public/js/cargando.js`):**
  - **Dónde:** en el panel y en el portal del alumno.
  - **Cuándo:** al seguir un enlace del sitio o enviar un formulario, si la página siguiente no llegó en 500 ms aparece un aviso encima. Las páginas se arman en el servidor y sin el aviso parecía que el clic no hacía nada.
  - **Excepciones:** no se muestra en enlaces a otra pestaña, descargas (PDF, fotos, respaldos, registros, `?descargar`), anclas, clics con Ctrl/Cmd ni lo marcado con `data-sin-cargando`.
  - Se quita al volver atrás y, si no hubo navegación, a los 45 s.

## Logoaudiometría y Stenger se puntúan (2026-11-29)

Las últimas pruebas del audiómetro sin técnica puntuada, con el libro (H05
§1-5, H06 §Pérdida no orgánica): `AudiometriaLogo` (T17) y
`AudiometriaStenger` (T18), secciones propias de la audiometría
(`CACHE_VERSION` 13).

- **Lo que no se puede saber:** el registro no guarda la palabra dictada ni
  lo que repitió el paciente; del UMD solo quedan los +1/−1 del alumno y
  cada "Limpiar". La cuenta no se verifica palabra por palabra y el SRT que
  anotó no se conoce, así que la concordancia SRT-PTP no se puntúa. Al lado
  va lo del caso (SDT, SRT, % de su curva en cada nivel) para el docente.
- **SDT:** 10 dB bajo el mejor umbral de 250 a 4000 Hz (el del alumno, si
  lo tomó), de 5 en 5 hasta la mano. Lo que anota es el nivel más bajo con
  respuesta: en las atenciones reales hay quien parte arriba y baja.
- **SRT:** desde el SDT (hasta 10 dB sobre él), de 5 en 5. "Dictar palabras
  compuestas" pasa a ser instrucción de logo en el registro.
- **Discriminación:** primera lista a SRT + 20 (el del caso, ±5), limpiar
  antes de cada lista, bajo 92 % +5 dB con otra lista hasta tres (una lista
  15-20 dB sobre el máximo es roll-over), sin pasar el LDL de la voz, en los
  dos oídos (cuenta también la voz con "Dictar palabras" sin marcar).
- **Enmascaramiento:** la regla de 45 dB del protocolo, con ruido de habla
  entre el mínimo y el máximo de H05 §5.
- **Stenger:** instrucción de umbrales, el tono solo al bueno a +10, después
  bueno +10 y malo −10 del informado. Solo con 20 dB de diferencia: dos
  tonos a la vez con oídos parejos (en una atención real, un enmascaramiento
  con tono) los marca T05.
- Probado con 40 atenciones reales: lo más repetido es partir el SDT en el
  umbral, saltos en el SRT, no enmascarar la voz que cruza y no subir 5 dB
  con una lista nueva.

## La polisomnografía se puntúa con la noche de verdad (2026-11-29)

Para corregir la puntuación de eventos hace falta la noche real, que vive
en el modelo de Python (`nasal/sueno.py`). Se eligió que **la app la mande
aparte del informe** (`verdad` → `report_verdad`, como el ABR) en vez de
copiar el modelo a PHP: una sola copia del modelo, y el alumno no la ve.

- `sueno.verdad_informe(S)`: los eventos de la noche (con los acomodos), el
  IAH bien puntuado con 3 % y con 4 % y su gravedad, y lo que pide el
  estudio (sensores, biocalibraciones). Va en cada subida del informe.
- `PsgTecnica` (T16, examen "Polisomnografía" de la atención) porta
  `scripts/nasal/revisar_psg.py` con la técnica de H31: montaje,
  biocalibraciones o 4 h de poligrafía, noche completa, eventos bien
  marcados y ninguno perdido (peso 3), regla del 3 %, gravedad que calza con
  su IAH, informe que dice la regla y no diagnostica.
- Los informes ya hechos (ETMP172) reciben la noche recalculada con
  `scripts/nasal/verdad_psg.py` (origen 'recalculada', r = 1: el modelo es
  determinista). Sin ella se evalúa todo menos los eventos, con un aviso.
- "SAHOS" no lo reconocía el filtro de diagnósticos (solo SAHS/SAOS): se
  arregló también en `revisar_psg.py`.
- Con esto ya no queda ningún informe de equipo sin puntaje en el informe
  de cierre. Los equipos nasales (TODO 73-74) siguen como demo, sin
  alumnos.

## EOA, AABR y ASSR se puntúan desde su informe (2026-11-28)

Eran los equipos que el informe de cierre de ETMP196 dejaba fuera (34
informes). Todavía no tienen registro acción por acción (TODO 82), así que
`InformeEquiposTecnica` mira lo que el informe deja ver, con la técnica del
libro (H09, H10 §AABR, H13). Son exámenes de la atención como los
potenciales (`EquiposTecnica`, `CACHE_VERSION` 10) y entran al informe de
cierre; en "sin puntaje" queda solo la polisomnografía.

- **EOA (T13):** cada prueba hecha en los dos oídos y cada captura
  completa; TEOAE click no lineal a 80 dB SPL (desde el 15-10, cuando la app
  empezó a dejar elegirlos; antes no se juzga); DPOAE 65/55 y DP-grama de 1
  a 8 kHz; SOAE de 30 s o más; conclusión en función coclear, no en
  audición ni umbral. No se exigen las tres pruebas: "si se van a hacer".
- **AABR (T14):** los dos oídos a 35 dB nHL, sonda sellada, registro hasta
  el criterio o el máximo, y la conclusión pasa/refiere con la conducta, sin
  "hipoacusia".
- **ASSR (T15):** montaje (activo Cz, referencias en mastoides, tierra en la
  frente), preparación de la piel en los sitios usados, impedancias, rechazo
  hasta 40 µV, las ocho portadoras concluyentes, y el informe en nHL y eHL.
- **Las reglas sobre el texto** (conclusión) buscan palabras: "coclear",
  "pasa/refiere", "nHL/eHL". Es lo que permite el informe; un texto sin
  conclusión no cumple.
- Probado contra los 37 informes reales: en todas las EOA con modo
  elegido el click quedó lineal o bajo 80 dB, casi ninguna trae
  conclusión, y 8 de 11 ASSR se guardaron con el registro "en curso".

## LDL y reclutamiento se puntúan (2026-11-28)

Después del deterioro tonal, el resto de las supraliminares: LDL (T11) y
reclutamiento (T12: SISI, Fowler, Reger e IWA), en `AudiometriaSupraliminar`.
El docente pidió seguir "lo que diga la técnica" (libro H05 §6 y H06):

- **No se hacen todas.** "Se hacen las que contestan la pregunta del caso":
  ninguna de reclutamiento es obligatoria, y hacer más de una es un aviso
  en T05, no un descuento. El LDL sí va en toda audiometría (salvo pérdida
  profunda bilateral, como la logo): es parte de la batería (H05) y va
  "primero", antes de las supraliminares (H06).
- **LDL:** partir en 80, de 5 en 5, tonos de menos de 1 s, confirmar la
  molestia ("¿Molesto o fuerte?"), de 250 Hz a 4 kHz en los dos oídos
  (salvo donde el umbral no deja campo) y antes de las demás supraliminares.
- **SISI:** portador a 20 dB SL (±5, contra el umbral del alumno), 8 de
  familiarización, 20 de 1 dB volviendo al portador, uno cada 3 a 10 s,
  continuo, en cada oído con pérdida sensorioneural y ruido si cruza. El
  portador es el nivel más repetido de la corrida.
- **Fowler y Reger:** referencia en su umbral +20, +40... (±5), fija hasta
  que el paciente dice "iguales"; el otro de 5 en 5; tantos niveles como
  caben bajo el LDL (criterio del docente: "hasta cerca del LDL", cada nivel
  que falta descuenta en proporción). El Fowler, en Alternado y con la
  pregunta de diploacusia.
- **IWA:** desde el umbral óseo, de 5 en 5 con respuesta en cada nivel,
  hasta que el Weber cambie o el máximo óseo.
- **Arreglo en el registro:** una pregunta del talkback ("¿Molesto o
  fuerte?") ya no cambia la prueba de los tonos que siguen. Antes, los
  tonos del LDL después de preguntar contaban como umbrales aéreos: en 16 de
  40 atenciones reales el puntaje sube 1 a 7 puntos.
- Probado contra 40 atenciones reales (13, 19 y 27 de noviembre):
  aparecen el SISI solo con pasos de 5 dB, el portador a 80 dB sin ruido
  donde cruza, LDL sin confirmar y partiendo en 100 dB, y el Fowler que
  sube la referencia sin igualar. Del Reger no hay atenciones todavía.
- `CACHE_VERSION` 12.

## Deterioro tonal: Carhart, Rosemberg y STAT se puntúan (2026-11-27)

Hasta hoy el deterioro tonal solo entraba en "Pruebas que correspondían"
(si se buscó adaptación en una asimetría), no cómo se hizo. Ahora es una
sección propia de la técnica de la audiometría (T10, `AudiometriaDeterioro`),
con cada detalle medido desde el registro del audiómetro.

- **Corridas.** `AudiometriaRegistro` guarda una foto del equipo por evento
  mientras rige "Mano levantada" o "Ruido blanco contralateral" (las
  preguntas al paciente no la cortan). Una corrida es el tono prendido en
  un oído y frecuencia, con cada nivel, cada vez que el paciente bajó la
  mano y el ruido del otro oído. Qué prueba es lo dice el motor
  (`audio_deterioro_tonal`: Rosemberg desde 10 dB sobre el umbral).
- **Criterios del docente** (preguntados hoy): dos frecuencias contiguas
  por oído en Carhart y Rosemberg (una sola cumple a medias); ruido en el
  otro oído solo donde el tono cruza, entre el mínimo y el máximo como en
  T04; el cronómetro del equipo no se exige, se miden los tiempos; el LDL
  se mide antes del STAT en esa frecuencia y oído.
- **Tiempos.** El minuto vale desde 55 s (la misma holgura de la
  inhibición residual) y el Rosemberg hasta 75 s. Los arranques de menos de
  5 s sin que el paciente baje la mano no son corridas. Prender o apagar el
  ruido en los 3 s de cada punta no cuenta.
- **Un error, un descuento.** Cortar el tono cuando baja la mano y volver a
  prenderlo más arriba (hasta 45 s después) es la misma corrida con una
  subida mal hecha, no una partida y un final mal hechos. Una mano que baja
  y no se sube es un error de subida, no además un final corto.
- **Pesos.** Triple lo que cambia el resultado: subir de a 5 dB solo cuando
  baja la mano, el minuto, el nivel del STAT y enmascarar donde cruza.
  Doble la partida, el tono continuo, el ruido blanco a 90 dB y el LDL.
- **Lo que debería anotar.** Como en la tinnitumetría: lo que salió según
  la mano del paciente (dB subidos, positivo o negativo) y, para el
  docente, el deterioro del caso. Un STAT fuera de nivel, sin ruido blanco
  desde 90 dB o con tono no continuo dice "sin resultado": el motor no lo
  cronometra.
- **Probado contra las 19 atenciones reales con deterioro** (13 y 19 de
  noviembre): aparecen los errores que se ven en el registro (Rosemberg a
  20 dB sobre el umbral, subir sin que baje la mano, cortar para subir,
  STAT sin LDL o con ruido de banda estrecha). En las del 13-11, la foto del
  equipo marca a veces apagado un canal recién invertido; no se pudo
  confirmar si sonaba y se lee como dice la foto.
- `CACHE_VERSION` 11: todas las técnicas guardadas se recalculan.

## El informe de cierre sale del panel (2026-11-27)

El informe de cierre de ETMP176 se armaba fuera del sistema
(`~/Escritorio/indicadores_etmp176/`: consola remota, Python y chromium).
Ahora lo saca cualquier docente del curso desde Curso → Avance → "Informe
de cierre" (`admin/course_informe.php`), en versión interna o para
presentar, con periodo desde/hasta, y el navegador lo guarda como PDF. Plan
en `docs/plan_informe_cierre.md`.

- **Las cifras las calcula PHP.** `InformeCierre` (puro) porta
  `informe.py`; la audiometría sale de `CursoEstadisticas` y la comparación
  frente al curso de `TecnicaComparada`, así el panel y el informe dicen
  lo mismo. El test usa las 143 atenciones de ETMP176 ya evaluadas, con
  seudónimos (`tests/fixtures/informe_etmp176.json.gz`), y comprueba las
  cifras del PDF del 27-11.
- **Una sola cifra por concepto.** `paraMirar` compara contra la media de
  las atenciones (52 %), no la de los alumnos (53 %). El enmascaramiento
  por estudiante es la parte de los umbrales que lo necesitaban y lo
  tuvieron (logro), la misma medida de la cifra del curso; el PDF viejo
  usaba "cumplió del todo" y daba otras cifras por estudiante. La duración
  del tono por paciente es la mediana de las medianas de cada atención
  (lo que guarda la caché), no de todos los tonos juntos: 0,38 s en vez de
  0,34 s en Samuel Arias.
- **Los textos dependen de las cifras.** El resumen y los hallazgos de
  ETMP176 estaban escritos para ese curso; `InformeCierreTexto` los arma
  con condiciones (si el curso confirma el umbral, el primer hallazgo
  cambia) y las fechas "desde cuándo se midió" salen de los datos.
- **Con 6 pacientes o menos no hay evolución.** Los tres primeros y los
  tres últimos se pisan, así que no se dice si el curso subió o bajó ni
  cuántos estudiantes mantuvieron su lugar (lo mostró ETMP172: 2 pacientes
  el mismo día). Tampoco se habla de la audiometría si el curso no la hizo.
- **Entran todos los exámenes que puntúa `AtencionTecnica`**, también los
  potenciales (PEATC, ECochG, MLR, corticales, P300, MMN, VEMP). Los
  informes de equipos que todavía no se puntúan (EOA, ASSR, AABR, PSG:
  `InformeCierreDatos::SIN_PUNTAJE`) se cuentan en las limitaciones, para
  que se vea qué quedó fuera.
- **La IA solo redacta** (`InformeRedactor`): recibe hechos del curso sin
  nombres, códigos ni cifras de estudiantes, y cada número del texto
  devuelto tiene que estar en los hechos o se descarta. Sin api_key, sin
  red o con una cifra ajena queda el texto fijo. Se guarda en
  `informe_cierre` con el hash de los hechos; lo editado por el docente se
  respeta (con aviso si cambiaron los datos). Gasto: tarea
  `informe_cierre` en llm_usage.
- **Fuera:** tiempo docente, percepción de los estudiantes y huecos "por
  completar"; nada de eso está en los registros.

`indicadores_etmp176/` queda como referencia histórica del primer cierre.

## La evolución se mide frente al curso, en el mismo paciente (2026-11-27)

**Pedido.** "El informe no indica los tipos de exámenes, cómo evolucionó la
dificultad; da la sensación de que los estudiantes empeoraron siempre."

**Lo que pasaba.** Los pacientes de ETMP176 no pedían lo mismo: los tres
primeros, 3 exámenes y ~39 pasos evaluados; los tres últimos, 4,7 exámenes y
~61 (Héctor Riquelme, 74). Toda tendencia del panel y del informe era el
puntaje crudo de la primera mitad de las atenciones contra la segunda, así
que mezclaba la dificultad del caso con el desempeño. El alumno veía en
"Mis pacientes" un "▼ bajaste N puntos" que no era cierto.

**Decisión.** La evolución de un alumno es su técnica **menos la media de sus
compañeros con el mismo paciente** (`TecnicaComparada`): un caso difícil baja
a todos por igual y se cancela. Reglas:
- Los "compañeros" son otros alumnos: ninguna atención propia en ese caso
  cuenta (si repitió el paciente no se compara consigo mismo). Hacen falta
  al menos 2.
- Sin compañeros con quien comparar no hay tendencia ni aviso: nunca se
  cae al puntaje crudo.
- Las prácticas libres no se comparan.
- Vale para la técnica de la atención y para cada examen.

**Dónde.** `AlumnoIndicadores::avisos` (examen bajando: recibe las series
frente al curso; sin ellas no avisa), `CursoEstadisticas` ("viene bajando"
en "para mirar"), `CourseAvance` (técnica bajando), dashboard, ficha del
alumno, informe por alumno y "Mis pacientes" (el alumno ve "frente a tus
compañeros con los mismos pacientes"). En Avance se quitó la "tendencia del
curso": no hay contra qué compararla y era la misma ilusión.

**Informe del curso (PDF).** Abre con "Los pacientes del semestre": cuadro
de cada paciente (tipo por oído según el generador, PTP), exámenes, qué
exigía (óseos, enmascarar, tinnitumetría), pasos evaluados, técnica, y
"mismos pasos": la técnica solo en los 35 pasos que se evaluaron en todos los
pacientes. Las tablas por alumno muestran "frente al curso" y su evolución.
Se quitó "Curso por mes", que tenía el mismo problema. Con esto, "mismos
pasos" del curso queda entre 59 y 69 % todo el semestre (más bajo en los
casos con pérdidas mayores o asimétricas, donde que el umbral corresponda es
más difícil).

## Prueba de punta a punta de la ficha, sin esperar a marzo (2026-11-27)

**Pedido.** "No puede quedar para marzo, debemos buscar una forma de
comprobar que funciona."

**Hecho.** `tests/test_e2e_ficha.py`: la MainWindow, la agenda y la ficha
reales, con un servidor falso (un estado con una cita y el caso 165, que
trae dos exámenes, en `tests/fixtures/caso_con_previos.json`). Un alumno
elige al paciente, abre la ficha, la mira, abre uno de los dos exámenes,
atiende y cierra. Lo que la app deja en su cola de registro (lo que subiría
al servidor) pasa tal cual por `FichaTecnica` (PHP).

**Lo que encontró.**
- **El "se mostró" de la ficha nunca llegaba.** La agenda mostraba la ficha
  antes de anotar de qué paciente era (`_ficha_ids`), y `ficha_visible`
  (true) salía sin ids y se perdía: en prod solo había `visible: false`, así
  que el docente veía siempre "sin registro de cuánto rato". Arreglado en
  `Agenda._mostrar_ficha`; la prueba falla sin el arreglo y pasa con él. En
  el backend, para las apps que ya están en los laboratorios, el tiempo se
  cuenta desde `ficha_ver` (con los 4 registros de prod: 43 s y 3 s).
- **Los tests escribían en la cola del registro de la app de desarrollo**
  (`resources/local_cache/logs.db`), sin usuario, y la siguiente sesión los
  habría subido a prod con la cuenta de quien la abriera. Había 8 filas de
  tests anteriores y 19 de esta prueba: se borraron (en prod no había
  llegado ninguna). Ahora `get_log_queue` usa `LABSIM_DATA_DIR` si está
  definida y `tests/conftest.py` la define para pytest. En los laboratorios
  no cambia nada: no la definen, y el actualizador conserva
  `resources/local_cache`.

`EquiposTecnica::CACHE_VERSION` = 9.

## Revisión de lo que se guarda: otoscopía, diapasones, audiometría (2026-11-27)

**Pedido.** "Dale con 1, revisa bien a fondo qué se guarda" (fase 1 del
roadmap de seguimiento).

**Otoscopía.**
- Los `ot_*` con `con_paciente=false` (50 `ot_especulo_grande`, 35
  `ot_otoscopio`) son del otoscopio sin caso abierto (edad 0, sin cita):
  están bien descartados.
- `ot_otoscopio` se registra al pasar el mouse por el conducto. Se probó
  tomar como inicio la primera mirada con tracción: no cambia nada (26 de
  44 en los dos casos).
- **Corregido:** explicar en la conversación ("le voy a revisar los oídos")
  antes de examinar cuenta igual que el botón. Verificado con la hora: el
  chat guarda `created_at` en UTC y el registro la hora del equipo en
  Chile. Falla de 18 a 9 de 44; los 9 nuevos aprobados, revisados uno por
  uno, son explicaciones reales. El patrón pide una frase que explique (no
  "otoscopía" suelta en una lista de exámenes).

**Diapasones.**
- **Corregido:** la app está hecha para "se pone, se saca y se pregunta"
  (el paciente contesta por lo último que sintió) y la regla solo contaba
  la pregunta con el diapasón puesto (`retirado === false`). Rinne: falla
  de 17 a 8 de 36; Weber: de 14 a 7 de 37. Lo que queda es real: preguntó
  en un solo oído o con el diapasón en otra zona.
- Explicar los diapasones y avisar los sonidos fuertes de la Z por el chat
  también cuentan; en ETMP176 nadie lo hizo (11 de 41 y 20 de 38 siguen).
  En la Z, "explicar el examen" por chat: los 3 candidatos eran el apellido
  Oliva y una lista de exámenes; se ajustó el patrón y quedan 0.

**Audiometría.**
- Duración del estímulo: el tono es "mantener apretado" (firmware
  MODO_MANTENER); las 26.403 duraciones forman una curva continua (mediana
  0,35 s), no un valor fijo del equipo: la regla mide bien.
- Verificar 2 de 3: revisadas secuencias de septiembre y noviembre. El
  patrón es bajar 10, subir 5, una respuesta y cambiar de frecuencia
  (40+ 30+ 20− 25− 30+): la regla mide bien.

**Ficha del paciente.** 4 registros (2 alumnos, 27-11): todavía no hay con
qué revisarla.

`EquiposTecnica::CACHE_VERSION` = 8.

## Seguimiento del alumno en el tiempo (fase 4) (2026-11-27)

**Pedido.** "Sigue con la fase 4 del roadmap" (docs/roadmap_seguimiento.md).

**Hecho.**
- `AlumnoIndicadores::conteoPasos` guarda la historia de cada paso (si
  cumplió en cada atención, de la más vieja a la más nueva) y su estado:
  "se repite" (falló en las 3 últimas donde se evaluó) o "mejoró" (falló
  antes y cumplió en las 2 últimas). Se ve como etiqueta en "Lo que más le
  cuesta" de la ficha, en Mis pacientes y en el informe.
- Por examen: una tarjeta chica por examen con su curva, el último
  porcentaje y el cambio desde la atención anterior (ficha, Mis pacientes,
  informe).
- Avisos (`AlumnoIndicadores::avisos`): un examen que baja 15 puntos o más
  de las primeras atenciones a las últimas, y hasta dos pasos que se
  repiten (uno por sección). La ficha muestra los dos en "Para mirar".
- Informe para imprimir: `admin/student_informe.php` (desde la ficha), una
  hoja con cifras, avisos, exámenes, pasos y atenciones; se guarda como PDF
  desde el navegador.

**Decisión.** En las listas que eligen a quién mirar (Necesitan atención de
Avance, tabla de alumnos del dashboard) solo entra el examen que baja. Con
los datos de ETMP176 los 14 alumnos repiten algún paso 3 veces seguidas
(hay unos 60 pasos por atención); probado también excluyendo lo que repite
más del 34, 25 y 15 % del curso: igual salían los 14. Un aviso que sale para
todos no ayuda a elegir; el examen que baja salió en 2 de 14.

**Pendiente.** "El curso contra sí mismo" (el PDF por semestre) depende de
cómo se defina el periodo de un curso (TODO 21, a conversar).

## Tinnitumetría: sin oído de comparación no se hace (2026-11-27)

**Pedido.** "En el caso de hoy, Samuel, a todos les castigó la
tinnitumetría, pero su tinnitus es simétrico, así que no se hace."

**Diagnóstico.** "Con acúfeno el día del examen se hace la tinnitumetría"
(T03, peso 2) se exigía con cualquier acúfeno no pulsátil. Pero la
igualación usa sonidos de comparación en el oído contrario (unilateral) o
en el menos afectado (bilateral con predominio): con un acúfeno bilateral
parejo, o en la cabeza, no hay oído de comparación (`oido_comparacion` =
null en la verdad de la app y en `comparacionDelBloque`) y no se hace.

**Decisión.** `AudiometriaTinnitus::evaluar`: sin oído de comparación no
se exige; si el alumno la hace igual, advertencia (no descuenta), como
cuando el paciente no tiene acúfeno. `AudiometriaTecnica::CACHE_VERSION`
= 10. En ETMP176 cambia solo Samuel Roberto Guzmán Vega (case 175): sus 8
atenciones suben 1 a 2 puntos. El acúfeno en la cabeza queda igual que el
bilateral parejo por la misma razón.

## ECochG, corticales y VEMP con las reglas del OSCE (2026-11-27)

**Pedido.** "Sigue con ECochG, corticales y VEMP."

**Decisión.** `AbrTecnica` pasó a `PotencialesTecnica`: un examen por
informe (ABR → PEATC, ELECTROCOCLEO → ECochG, PEALM → latencia media, CAEP,
P300, MMN, VEMP → cVEMP u oVEMP según su subtipo), cada uno con las tablas
del OSCE de ese examen, sin elegir valores propios:
- Por curva: `ESPERADO_CURVAS` del examen, o `ESPERADO` si no tiene (sin
  tipo de prueba, intensidad ni oído). Ganancia, rechazo de artefacto y
  oddball, una vez en el equipo. Si el informe no trae un dato, esa regla no
  se evalúa.
- Estrategia: las reglas activas de `ESTRATEGIA_BASE` del examen (o
  'otro'), con la onda que define respuesta (`ONDAS[examen][1][0]`).
- Marcaje: `ONDAS` y `TOL_MS` del examen; umbral solo donde el OSCE lo pide
  (PEATC, cVEMP).
- En los multicanal (MLR, CAEP, P300, MMN) solo cuenta el canal de lectura
  (`CANAL_LECTURA`), como en el marcaje del OSCE: una captura deja una curva
  por canal y, contadas todas, "replicar" se cumplía sin replicar.
- `scripts/verdad_informes.py` recalcula también ECochG (`ECochG_Curve`) y
  corticales (`Cortical_Curve`, por canal, con el mismo filtro de
  visibilidad que la app). En prod: ABR y ECochG 846 de 1053 curvas
  reproducen el trazo; corticales 45 de 78. Verificado: el ECochG reproduce
  con r = 1,0; en la MMN del informe 831 el valle más profundo del trazo
  guardado está a 11 ms de la verdad y el alumno marcó otro, chico, en 117.
- La sección 'abr' pasó a 'peatc' (`EquiposTecnica::CACHE_VERSION` = 7).

**En prod.** ECochG 89 % (marcaje incompleto en 9 de 20), CAEP 59 % (nadie
marcó: 6 de 6 sin marcas), MMN 76 %, P300 74 %.

**Para revisar con él** (son del OSCE, no se cambiaron):
- P300: el OSCE espera la tarea "contar"; hay informes con "botón", que
  también es una tarea atenta.
- CAEP: el OSCE espera tasa 1 y ganancia ×50.000; los informes traen 1,1 y
  ×100.000 (la configuración que dejó la app).

## PEATC: ventana, ganancia, marcaje y umbral (2026-11-27)

**Pedido.** "Deberíamos ver ventana y ganancia, no tomes esas decisiones; y
los marcajes y umbral, necesito todito."

**Decisión.**
- Ventana (10 ms), ganancia (×10.000) y transductor (fono de inserción) se
  evalúan como en el OSCE (`ESPERADO_PEATC`, `ESPERADO_CURVAS`). En prod
  fallan en todos los informes: la configuración estándar del ABR de la app
  (`src/abr/protocols.py`, STANDARD_SETUP) pone 12 ms y ×100.000 y nadie la
  cambia. Cambiar ese estándar es decisión de él.
- La verdad del generador (si hay respuesta, latencia de cada onda, umbral)
  va en una tabla aparte, `report_verdad`, nunca en `reports.data`: el
  alumno vuelve a abrir su informe. La app la manda en un campo aparte al
  subir el informe (ABR y VEMP; `report_job()['verdad']`), y el servidor la
  mezcla con la que ya tenía (al retomar, la app solo conoce la de las
  curvas nuevas).
- Para los informes de antes, `scripts/verdad_informes.py` corre el
  generador de la app con lo mismo que usó al registrar (configuración de
  la curva, equipo, fonos) y guarda la correlación `r` entre el trazo
  regenerado y el guardado. Solo se usan las curvas con r ≥ 0,9
  (`ReportVerdad::R_MIN`): si el trazo no se reproduce, esa no es la verdad
  que tuvo el alumno. En los 54 informes de ETMP196: 707 de 883 curvas
  (80 %). Verificado con el informe 959: el generador reproduce el trazo
  guardado (r = 1,0 en el OD) y en el OI el alumno marcó la respuesta
  cruzada del OD (sin enmascarar), que el marcaje cuenta como error.
- Marcaje: las ondas del OSCE (I, III y V en la intensidad máxima de cada
  oído, V en las demás) a ±0,2 ms de la real, sin marca donde ese oído no
  responde; basta una réplica por nivel. Peso 2. Umbral: la regla "umbral"
  del OSCE (±10 dB), peso 2 como en el OSCE.
- En prod: marcaje con logro medio 45 %, umbral 48 %; el PEATC completo baja
  de 85 % a 67 %.

**Para revisar con él.** Cerca del umbral la verdad dice "hay respuesta"
aunque en el trazo apenas se vea; el OSCE lo corrige igual (sus curvas de
marcaje no bajan de 20 dB).

## PEATC en la atención, con las reglas del OSCE (2026-11-27)

**Pedido.** "En los de electrofisiología deberíamos tener las configuraciones,
las marcas... ¿así funciona el OSCE, o no lo tenemos y el OSCE está
adivinando?" Y después: "lo importante es claridad, simplicidad y
honestidad".

**Diagnóstico.** El OSCE no adivina: la app le manda en la entrega el panel,
las curvas en orden con las marcas y la verdad de cada curva. En una
atención común el informe ABR ya trae la configuración de cada curva, su
calidad (FSP, ruido residual), el montaje (impedancias, piel, fonos), las
marcas, hallazgos y conclusión, y la app numera las curvas de cada oído en
el orden en que se tomaron (`new_curve`: R1, R2...). Lo que no trae es la
verdad del generador (a propósito: el alumno lo vuelve a abrir).

**Decisión.** `AbrTecnica` evalúa el PEATC del informe con las MISMAS reglas
de la estación de protocolo del OSCE (`OsceApp::ESPERADO_CURVAS` y
`ESTRATEGIA_BASE['peatc']`, reusando `evaluarItem`), como sección "PEATC
(ABR)" de la técnica de la atención (T10 en Bibliografía):
- Por curva: polaridad alternada (rarefacción y condensación solo en par,
  mismo oído y nivel), tasa 21,1 u 81,1, filtros 100-3000 Hz.
- Estrategia: los dos oídos, partir en 80, bajar de 20 en 20 con respuesta,
  subir de 10 en 10 sin ella, a 90-100 si no hay respuesta al partir,
  replicar la máxima y el umbral. "Respuesta" = onda V marcada.
- Montaje: impedancias en norma.
- Dos ajustes para que cada error cuente una vez (en el OSCE no se tocaron,
  ver abajo): "parte en 80" y las réplicas se miden solo en los oídos
  registrados (el que falta ya lo cuenta "los dos oídos"), y el primer salto
  sin respuesta desde la partida a 90-100 no cuenta como "sube de 10".
- No se evalúan ventana (12 ms) ni ganancia: son las de la app y nadie las
  cambia. Tampoco el marcaje ni el umbral contra los valores reales, hasta
  que la app registre la verdad aparte (roadmap de seguimiento, fase 3).

**En prod** (54 informes de ETMP196): logro medio 85 %. Lo que más falla:
réplica del umbral, bajar de 20 en 20 (bajan 20 → 10) y la polaridad (26 de
54 informes con rarefacción sola; la app parte en alternada).

**Pendiente de él.** (1) ¿La rarefacción sola es lo que se enseña en el
curso? (2) En el OSCE, "sin respuesta, sube de 10 en 10" castiga el 80 →
100 que pide "sube a 90-100": ¿se corrige también allá?
`EquiposTecnica::CACHE_VERSION` = 5.

## Impedanciometría: el tope de los reflejos y la partida en 80 dB (2026-11-27)

**Pedido.** "Revisa los pasos de impedanciometría que más fallan."

**Revisión** contra las 2.000 series de reflejos de ETMP176 (cada vía y
frecuencia de cada oído) y la técnica del libro (H7: se parte en 80 dB y se
sube de 5 en 5; tope 105 dB HL):
- **Reales:** "se sube de 5 en 5" (111 de 120 atenciones): de 4.233 subidas
  sin respuesta, 1.066 fueron de 10 dB. Los avisos antes de medir ("se le
  explica el examen", "oirá sonidos fuertes") tampoco se dan por el chat:
  faltan de verdad. La prueba de trompa: la de membrana perforada en un oído
  con timpanograma A.
- **Del cálculo**, corregido en `ImpedanciometriaTecnica::busqueda`:
  - Un reflejo que el caso tiene sobre el tope (más de 100 dB) exigía llegar
    a él; el alumno que sube hasta el tope y para sin respuesta hace lo que se
    enseña (lo informa ausente). Ahora cuenta como buscado, igual que un
    reflejo ausente: 83 series.
  - Subir hasta 80 dB desde más abajo (70 → 80) no es un salto: la búsqueda
    parte ahí (`INICIO_REFLEJO_DB`). 15 series.
- `EquiposTecnica::CACHE_VERSION` = 4. "Se encuentra el umbral" pasa de 54 a
  46 atenciones incompletas (logro 87 % → 91 %).

## Entrevista: lo que fallaba era el patrón, salvo vértigo y plenitud (2026-11-27)

**Pedido.** "Revisa los pasos de la entrevista que más fallan" (PDF del curso:
vértigo 22 %, plenitud 31 %, ruido, dolor, antecedentes, fármacos, familia).

**Revisión** contra los 139 chats cerrados de ETMP176 (las atenciones con
el tema sin cubrir, mensaje por mensaje):
- **Reales** (el alumno no lo pregunta ni el paciente lo cuenta): vértigo
  (108 de 139), plenitud (96), dolor (73), ruido (73), fármacos (64),
  familia (63), antecedentes otológicos (64). Las coincidencias sueltas eran
  instrucciones de examen ("cualquier molestia me avisa") o golpes en la
  cabeza.
- **Del patrón**, corregido en `EntrevistaTecnica`:
  - El filtro de instrucciones descartaba la pregunta entera si decía
    "oliva": un alumno se apellida Oliva y se presenta con su nombre (su
    "¿cuál es el motivo de su consulta?" no contaba). También descartaba
    "¿usa audífonos?" y "¿ha estado expuesto a sonidos fuertes?". Ahora esas
    palabras solo cuentan dentro de la instrucción ("una oliva", "los
    audífonos", "escuchará sonidos fuertes").
  - Motivo: el que cuenta el paciente al llegar ("vengo porque...", "me
    mandaron...") cuenta, como en los demás temas (28 → 0 sin cubrir).
  - Lado: una pregunta por un oído en particular ("¿del oído izquierdo
    escucha bien?", "¿es solo en el oído derecho?") (52 → 16).
  - Antecedentes otológicos: "enfermedad auditiva/previa del oído" (no la
    de la familia, que es otro tema), "cirujía", "golpe en el oído".
  - Ruido: "se expone a ruido". Secreción: sangrado y "líquido" mal escrito.
- `EquiposTecnica::CACHE_VERSION` = 3. Entrevista del curso: 62 % → 65 %.

**Para los docentes** (no es del indicador): vértigo y oído tapado casi no
se preguntan; son los dos temas que más separan una anamnesis otológica de
una general.

## Diapasones: el Rinne va primero (2026-11-27)

**Pedido.** "Revisa la regla del Weber primero": en el PDF del curso, "El
Weber va primero" fallaba en 34 de 35 atenciones (logro 3 %).

**Diagnóstico.** La regla medía bien (en prod 36 de 38 atenciones parten por
el Rinne con el diapasón vibrando), pero exigía el orden de la BSA 2022 que
tomó el libro, no el que se enseña: el protocolo ORL 2019 y, según él, la
autora del capítulo, hacen el Rinne primero y después el Weber
(`libro-orl/trabajo/notas/incongruencias_protocolo.md` #8, sin decidir).

**Decisión.** `AcumetriaTecnica` exige "El Rinne va primero y después el
Weber" (peso 1) y deja de pedir que el Rinne parta por el oído al que fue el
Weber, que solo tiene sentido con el Weber primero. `EquiposTecnica::
CACHE_VERSION` = 2 recalcula lo guardado. Bibliografía (T07) dice el orden
nuevo. Al libro se le dejó el aviso en `pendientes_urgentes.md`; el capítulo
no se tocó. En el curso: 34 de 35 cumplen; diapasones pasa de 76 % a 85 %.

**Descartado.** Aceptar los dos órdenes como advertencia: la autora del
capítulo fija uno y es el que se enseña.

## Panel reordenado: una sola técnica por atención (2026-11-27)

**Pedido.** "Quiero actualizar el backend con esos cambios para facilidad de
uso, es muy enredado actualmente" (después de agregar entrevista, ficha,
otoscopía, diapasones e impedanciometría como indicadores); eligió
"reordenar todo el panel".

**Diagnóstico** (visto en prod con la consola remota):
- Los indicadores nuevos solo existían dentro de cada atención, en una
  tarjeta aparte de la audiometría. Dashboard, ficha del alumno, Avance y
  Mis pacientes seguían diciendo "Técnica de audiometría": un alumno con
  otoscopía al 62 % y entrevista al 57 % no aparecía en ningún resumen.
- La atención apilaba siete tarjetas (evolución, procedimiento, faltas,
  técnica de audiometría, técnica de equipos, informes, chat); para saber
  cuánto logró había que bajar tres.
- El menú tenía cinco desplegables y hasta el Dashboard estaba dentro de
  "Docencia".
- Avance ponía los objetivos (vacíos en los tres cursos) arriba de todo y la
  tabla de alumnos al final, después de las estadísticas largas.

**Decisión.**
- `AtencionTecnica`: la técnica de una atención es UN puntaje con todos los
  exámenes que el alumno hizo (ficha, entrevista, otoscopía, diapasones,
  audiometría, impedanciometría), el mismo `AudiometriaTecnica::sumar` sobre
  todos los pasos: cada paso pesa lo suyo y cuenta una vez, y un examen no
  hecho no descuenta. Ese número es "Técnica" en el dashboard, la ficha del
  alumno, Avance y Mis pacientes, con el puntaje de cada examen al lado
  (chips, columnas, `title`). "Lo que más le cuesta" cuenta los pasos de
  todos los exámenes.
- `EquiposTecnica::deAtenciones` guarda las atenciones cerradas en
  `equipos_tecnica_cache`, como la audiometría (clave: versión, ficha,
  atención, informe de otoscopía y anamnesis del curso). Si cambian las
  reglas de un equipo, subir `EquiposTecnica::CACHE_VERSION`. Sin la tabla
  se calcula igual, sin guardar.
- "Audiometría del curso" (`CursoEstadisticas`) sigue siendo solo de
  audiometría: sus cortes y recomendaciones son de esa técnica.
- Atención (docente): cabecera, una franja con el total, un chip por examen
  (salta a su plegable y lo abre), los informes en PDF y saltos a Registro,
  Técnica y Conversación; evolución y procedimiento lado a lado en una
  tarjeta; una sola tarjeta "Técnica de la atención" con un plegable por
  examen (la audiometría con sus secciones adentro); la conversación con
  título. El alumno ve la misma técnica en su atención.
- Menú: Dashboard, Cursos, Agendas, Fichas clínicas, Bandeja y OSCE a un
  clic; lo de admin completo en un solo "Más" con cuatro columnas
  (Contenido, Sistema, Datos e IA, Integraciones).
- Avance: cifras → necesitan atención / lo que más cuesta → alumnos (con una
  columna por examen) → semana a semana → audiometría del curso → agenda →
  objetivos.
- Ficha del alumno: la nota de cada atención en tres líneas (entera en el
  `title` y en "Ver atención").
- Indicadores para objetivos: `tecnica_promedio` y `tecnica_ultima` pasan a
  ser la técnica de la atención (ningún objetivo de prod los usaba) y se
  agrega uno por examen (`tecnica_entrevista`, `tecnica_otoscopia`...).

**Descartado.** Promediar los exámenes con el mismo peso: un examen de 6
pasos valdría lo mismo que una audiometría de 38, y contradice "un error, un
descuento, con su peso".

## Revisión de la ficha del paciente (2026-11-27)

**Pedido.** "A los lactantes se les hace a la mamá, a la ficha; no sé cómo
cazar lo de la revisión y análisis de la ficha."

**Diagnóstico.** La entrevista a la mamá ya entraba: el chat guarda las
respuestas del acompañante ("Madre de Borja (Madre)") y las preguntas del
alumno cuentan igual. La ficha, en cambio, no dejaba ningún rastro: la app
no registraba abrirla, cerrarla ni mirar los exámenes que trae el paciente.

**Decisión.**
- App: `atencion_inicio` al abrir la atención (con lo que trae el paciente,
  si la ficha ya estaba abierta y `registra: ['ficha']`), `ficha_ver` cada
  vez que la agenda muestra la ficha de un paciente (`abrir` si el alumno
  apretó "Ver ficha"), `ficha_visible` al abrir o cerrar la subventana y
  `ficha_previo` al abrir un examen que trae.
- Backend: `FichaTecnica`, sección "Ficha del paciente": "Se revisa la ficha
  antes de empezar" (vista hasta 2 min después de abrir la atención, ×2) y
  "Se abren los exámenes que trae" (proporción, ×2); el docente ve cuánto
  rato estuvo a la vista. Sin `atencion_inicio` con `registra` la app era
  anterior y no se evalúa: no hay datos hacia atrás.
- Entrevista: lo que la ficha ya dice cuenta como cubierto si la ficha se
  revisó ("Lo leyó en la ficha"): los datos del nacimiento en el lactante
  y los temas que aparezcan en la historia clínica escrita por el docente.

**Pendiente.** El análisis de lo leído (si lo usó en la conclusión o la
evolución) no se mide: haría falta leer la evolución del alumno contra la
ficha, probablemente con un LLM.

**Tests.** `test_equipos_tecnica.php` (ficha).

## Entrevista: ¿preguntó por el acúfeno? (2026-11-27)

**Pedido.** "¿Cómo capturamos cuando le preguntas si tiene tinnitus? Si les
dice que no, solo el chat tiene ese indicador."

**Decisión.** `EntrevistaTecnica` lee el chat de la atención
(llm_chat_logs) y evalúa "Se pregunta por el acúfeno" (peso 2), en la
sección "Entrevista" de la ficha de la atención (docente y alumno). Se
reconoce por palabras (acúfeno, tinnitus, pito, pitido, zumbido, silbido,
ruido en el oído o la cabeza) en un mensaje del alumno que no sea la
instrucción de un examen ("van a sonar unos pitidos", "levante la mano",
"le voy a poner una gomita"). Contra el chat de ETMP176: 154 preguntas
reconocidas, las 11 instrucciones fuera; 124 de 142 atenciones preguntaron.
El docente ve si el paciente tiene acúfeno, la pregunta y lo que respondió.

**Ampliado el mismo día a la anamnesis completa** ("lo que se pregunta en la
anamnesis también son indicadores"). Lista del libro (H1; T09 en la
Bibliografía): motivo, evolución, lado, acúfeno (×2), vértigo, dolor,
secreción, plenitud, antecedentes otológicos y mórbidos, fármacos, ruido y
familia; en el menor de 6 años, embarazo/parto/tamizaje, lenguaje, otitis y
familia. Un tema cuenta si el alumno lo preguntó o si el paciente lo contó
sin pregunta (el dato se obtuvo). Las palabras de cada tema se ajustaron
leyendo el chat real (p. ej. "no duele" al explicar un examen no es
preguntar por dolor; "¿usted es la mamá?" no es antecedente familiar).
En ETMP176 lo menos preguntado: vértigo (7 %), plenitud (7 %), fármacos
(15 %), antecedentes otológicos (24 %). En ETMP196 casi no hay anamnesis
(lactantes, exámenes puntuales): parámetro de curso "Entrevista con el
paciente" (`entrevista.anamnesis`, completa 1/0) para dejar solo el acúfeno.

**Descartado.** Clasificar con un LLM: las palabras, probadas contra 2.312
mensajes reales, alcanzan, no cuestan y se pueden revisar; un LLM queda
para si aparecen temas que las palabras no separan.

**Tests.** `test_equipos_tecnica.php` (entrevista y anamnesis).

## Lo que muestra la foto de otoscopía, en la ficha del caso (2026-11-27)

**Pedido.** Los informes de otoscopía de los alumnos tienen descripciones
manuales y no había cómo saber si coincidían: "agrega en las fichas de los
casos dónde ingresar esa información de las otoscopías, un selector rápido
de normal".

**Diagnóstico.** La ficha solo guardaba la foto de cada oído y un texto
por fase (lo que pasó entremedio). De 64 oídos de casos con atenciones, 48
tenían foto propia sin ninguna descripción, 14 sin foto y 2 con foto de la
base (tipo y notas). Se comprobó con un hash perceptual que las fotos
propias no son de la base (distancia mínima 36/256): no hay verdad que
recuperar. No se le pidió a una IA que la describa: un diagnóstico que
nadie validó no sirve para evaluar.

**Decisión.**
- Pestaña Otoscopia, fase 1 (la que ven los alumnos), por oído: bloque "Lo
  que muestra la foto" con un botón **Normal** (conducto normal y membrana
  sin hallazgos de una vez), el conducto, una tabla hallazgo × cuadrante
  (mismo vocabulario que el informe de la app, más "Sin precisar") y una
  descripción libre opcional. Se guarda en `Otoscopia.hallazgos.{od,oi}`
  (`CaseBuilder::otoscopiaHallazgos` normaliza el POST y lo guardado).
- Con la foto elegida de la base y nada cargado, se sugiere lo típico de su
  tipo (`OtoscopiaTecnica::TIPICO_TIPO`), que el docente revisa y guarda.
- `OtoscopiaTecnica` compara el informe del alumno contra eso: hallazgos de
  membrana (en cualquier cuadrante) y del conducto, logro = coincidencias
  sobre la unión (descuenta lo que no vio y lo que marcó de más), peso 2. El
  alumno ve "encontró N de M"; el docente, cuadrantes y los dos textos. Sin
  descripción cargada vale el tipo de la base, y si tampoco hay, no se
  evalúa.
- En Pacientes, etiqueta "otoscopía sin describir" (buscable). No entra en
  CaseCompleteness: eso bloquea agendar y dejaría sin citar los 23 casos
  que hoy están así.

**Pendiente.** Comparar con un LLM la descripción libre del alumno contra
la del docente (hoy solo se muestran lado a lado). Describir las fases 2 en
adelante (hoy los alumnos ven solo la 1).

**Tests.** `test_equipos_tecnica.php` (ficha de otoscopía).

## Técnica de otoscopía, diapasones e impedanciometría en la atención (2026-11-27)

**Pedido.** "Impedanciometría, otoscopía y diapasones deben ser evaluados.
Ojo que no todas las evaluaciones se les hace todo."

**Decisión.** `EquiposTecnica` evalúa los tres equipos sobre los registros
de la atención (z_, ot_, ac_), con la técnica del libro (H1, H2, H7;
Bibliografia::TECNICAS T06-T08). Se muestran en la ficha de la atención del
docente y del alumno, con la misma vista y el mismo puntaje ponderado que la
audiometría.

- **No todo se pide siempre.** Un equipo se evalúa solo si se usó con el
  paciente. En la impedanciometría, cada prueba (timpanograma, reflejos
  ipsi, reflejos contra, deterioro, trompa) se evalúa si se hizo en algún
  oído, y entonces se pide completa en los oídos realizables; si no se hizo,
  es advertencia. Sin informe de otoscopía, advertencia.
- **Orden entre equipos.** Otoscopía antes de la sonda y del diapasón: si se
  hizo después, descuenta; si no se hizo en la atención, advertencia (puede
  venir hecha).
- **Un error, un descuento.** La sonda en un oído NR ya es falta grave y no
  se cuenta acá. En los reflejos, el paso (de 5 en 5 mientras no responde,
  ×1) y llegar al umbral (a 5 dB, o hasta 100 dB si no hay reflejo, ×2)
  son reglas separadas. Una medición que el equipo bloqueó por falta de
  sello no cuenta como hecha.
- **Lo que la app no tenía no se exige.** Instrucciones de la Z desde el
  31-10-2026 (`EquiposTecnica::Z_INSTRUCCIONES_DESDE`); otoscopio y
  diapasones desde el 06-11-2026 (`OTOSCOPIO_DESDE`).
- **Verdad.** Reflejos, ETF y NR del caso; Rinne y Weber del caso en 512 Hz
  (lo que contesta el paciente); tracción correcta y edad vienen en el
  payload de la app. Lo informado de la otoscopía solo se compara cuando la
  foto viene de la biblioteca (`otoscopia_biblioteca.tipo`): hoy, pocos
  casos.

**Con los datos del curso ETMP176** (120 atenciones con Z, 36 con
otoscopio, 34 con diapasones): lo que más falla es el Weber primero (casi
todos parten por el Rinne), subir de 5 en 5 en los reflejos (saltan de 10),
explicar antes de empezar y la tracción del pabellón.

**Descartado.** El tope de 105 dB HL del reflejo: el dial de la app está en
dB SPL hasta 120 y la conversión depende de la frecuencia. La distancia de
las ramas al conducto en el Rinne: `distancia_mm` es al sitio del pabellón,
no a la entrada del conducto.

**Tests.** `test_equipos_tecnica.php`.

## Estadísticas de la audiometría del curso y recomendaciones (2026-11-27)

**Pedido.** Indicadores de cómo van los alumnos del curso (se hizo primero un
PDF con los datos de prod), "faltan recomendaciones para los docentes" y
"continuemos con las estadísticas en el sistema".

**Decisión.**
- `AudiometriaTecnica::evaluar` agrega `'resumen'`: conductas de la
  atención en números (frecuencias verificadas, umbrales a ±5 dB, duración
  de los tonos, óseos pedidos/hechos, logo, adaptación, Stenger, parte de
  lo que pedía ruido que lo tuvo, supraliminares hechas). Va guardado en
  `audiometria_tecnica_cache` (`CACHE_VERSION` 9), así las estadísticas no
  releen `action_logs`.
- `CursoEstadisticas` (sin base) calcula, desde lo que arma
  `CourseAvance::porAlumno` (cada técnica con `_cita`: fecha de la agenda,
  paciente, caso, si es práctica): cifras del curso, por mes, por
  paciente, por alumno, a quién mirar y recomendaciones. La pestaña Avance
  lo muestra en la tarjeta "Audiometría del curso" (solo prácticos, sin
  práctica libre) y los motivos de "a quién mirar" se suman a "Necesitan
  atención". El PDF del curso (`~/Escritorio/indicadores_etmp176`, fuera
  del repo) usa la misma clase.
- Recomendaciones: aparecen solas cuando el curso queda bajo un corte
  (`CursoEstadisticas::CORTES`), cada una con la cifra que la respalda, qué
  hacer y a quiénes mirar. Son pocas y fijas (verificación, óseos,
  enmascaramiento, adaptación, duración del estímulo, orden,
  tinnitumetría, seguimiento individual): el docente decide qué hacer con
  ellas.
- "Logro más bajo" solo marca a los dos últimos si quedan 10 puntos o más
  bajo el promedio del curso: si todos van bien, el último no está mal.
- Tinnitumetría: si el registro no trae la verdad del acúfeno, la app de esa
  atención era anterior a la prueba (se usó por primera vez el 13-11-2026)
  y no se exige.

**Descartado.** Calcular las estadísticas leyendo los registros del curso
en cada visita (eran 11 s con 70 mil filas; ver memoria de Avance). Textos
de recomendación editables por curso: todavía no hay pedido.

**Tests.** `test_curso_estadisticas.php`, `test_audiometria_tinnitus.php`
(app sin tinnitumetría).

## Puntaje ponderado: cada error una vez, según su peso (2026-11-27)

**Pedido.** "Hacerlo porcentual, que unas cosas importen más que otras: así
el castigo es una sola vez pero grave, por ejemplo cuando estadísticamente no
verificaron el umbral."

**Decisión.** Cada regla trae `peso` y `logro` (0 a 1). El porcentaje de una
sección o de la atención es Σ peso × logro / Σ peso de las reglas
evaluables (`AudiometriaTecnica::sumar`). `cumple`/`total` siguen contando
pasos completos (la vista dice "X de Y pasos completos"; los pasos difíciles
y el avance del curso no cambian).

- **Logro proporcional** donde la regla mide una proporción: verificar 2 de
  3 (frecuencias verificadas / tomadas), puntería (umbrales a ±5 dB),
  duración (estímulos de 1-2 s), pasos de 10/5 dB (frecuencias sin desvío),
  partir 10 dB sobre el anterior, enmascarar donde cruza, ruido en la
  meseta, frecuencias válidas del Fowler y del Stenger. El ✓ sigue usando
  el corte de antes (90 % puntería, 80 % duración, todo en lo demás).
- **Pesos** (`AudiometriaTecnica::PESOS`, por fragmento del texto): ×3 lo
  que deja un umbral sin valor (verificar 2 de 3, umbrales que
  corresponden, enmascarar donde cruza, tomar los umbrales); ×2 pasos de
  10/5 dB, ruido en la meseta, pruebas indicadas (logo, adaptación,
  Stenger, tinnitumetría, derivar el pulsátil) y requisitos de
  Fowler/Reger/Stenger; ×1 el resto (orden, nivel de partida, duración,
  repetir 1 kHz, oído por donde parte...).
- La vista muestra "×N" junto a los pasos que pesan más y el % logrado en
  los que quedaron a medias.

**Descartado.** Pesos por curso en CourseParams: todavía no hay un segundo
criterio contra qué ajustarlos; si el docente los quiere mover se agregan.
Dejar todo o nada con pesos: un alumno que verificó 17 de 18 frecuencias
quedaría igual que uno que no verificó ninguna.

`CACHE_VERSION` 8: lo guardado se recalcula solo. Tests en
`test_audiometria_tecnica.php` ("Logro: peso × proporción…") y
`test_audiometria_pertinencia.php` ("Puntería…").

## Pruebas que correspondían y enmascaramiento en el indicador (2026-11-27)

**Pedido.** Revisar qué indicadores se evalúan en las atenciones, expandirlos
y ordenarlos: el indicador ya sabía que la tinnitumetría no correspondía en
un paciente sin acúfeno, y como esa deben existir otras situaciones.

**Inventario antes del cambio.** En la atención solo se evaluaba el
audiómetro: T00 orden de las pruebas, T01 umbrales aéreos, T02 umbrales
óseos (exigidos solo en los oídos con la vía aérea alterada; en un oído
sano es advertencia) y T03 tinnitumetría (sin acúfeno es advertencia;
pulsátil se deriva; con acúfeno y sin tinnitumetría descuenta). Los demás
equipos registran todo en `action_logs` pero solo entran en el uso de
equipos (`AlumnoIndicadores::usoEquipos`).

**Decisión.** Dos secciones nuevas en `AudiometriaTecnica::evaluar`, en este
orden (`AudiometriaTecnica::SECCIONES`): orden, **pruebas que
correspondían** (T05, `AudiometriaPertinencia`), aéreos, óseos,
**enmascaramiento** (T04) y tinnitumetría. Las dos suman al puntaje y a
"pasos difíciles" / avance del curso como las demás. `CACHE_VERSION` = 6.

Tres pesos, según qué tan grave es:
- **Indicada y no hecha → regla.** Logoaudiometría en toda audiometría
  (salvo promedio ≥ 90 dB en los dos oídos, donde no da resultado);
  prueba de adaptación (Carhart, Rosemberg o STAT) con una sensorioneural
  asimétrica; Stenger en el caso marcado con pérdida no orgánica en un
  solo oído.
- **Hecha sin el requisito que la hace válida → regla**, porque el
  resultado no se puede interpretar: Fowler sin un oído normal y el otro
  ≥ 20 dB peor en esa frecuencia (en una simétrica no hay oído de
  referencia); Reger sin una frecuencia normal y otra 20-40 dB peor en el
  mismo oído (los requisitos de TODO 81); Stenger con menos de 20 dB entre
  oídos (el motor ya lo dice: "el Stenger necesita asimetría").
- **Hecha sin necesidad → advertencia**, como los óseos en un oído sano:
  SISI, deterioro tonal, Rosemberg bilateral y STAT en un oído/frecuencia
  sin componente sensorioneural; logo en una profunda bilateral;
  enmascarar donde el tono no cruzaba.

Cortes: normal = el `oido_sano` del curso (20 dB HL); componente
sensorioneural = aéreo sobre el corte y (óseo sobre el corte o gap < 15
dB); asimetría = el mismo oído ≥ 15 dB peor en dos frecuencias seguidas de
500 a 4000 Hz con componente sensorioneural ahí. En el caso Stenger no se
pide adaptación: la asimetría es fingida.

Enmascaramiento (parte de TODO 62): sobre el último umbral de cada oído y
frecuencia. Pedía ruido donde sin él el oído responde por cruce (sombra
más de 5 dB bajo el real: la misma cuenta del motor, que coincide con la
regla clásica). Regla 1: hubo ruido en el otro oído. Regla 2 (solo si
hubo ruido donde se pedía): con el umbral que corresponde el ruido estuvo
bien; si no, se dice si quedó bajo el mínimo o sobre el máximo
(`rangoEnmascaramiento`, con el CE del ruido usado).

El audiograma que manda es el que da el paciente (`Aerea_mkg`), el que ve
el alumno. Los detalles que lee el alumno nombran oído y frecuencia, nunca
umbrales; los números van en `detalle_docente`, que solo pinta la vista
del docente.

**Descartado.** Exigir supraliminares en toda sensorioneural (en una
simétrica el SISI sirve, pero no hay un dato clínico que lo vuelva
obligatorio; quedó como libre). Asimetría por diferencia de promedios: una
caída de 15 dB en un solo tramo agudo (la típica del neurinoma) se pierde
en el promedio. Usar la verdad del caso Stenger (umbral verdadero) para
los requisitos: el alumno solo ve lo que el paciente da.

**Tests.** `labsim_backend/tests/test_audiometria_pertinencia.php`; el
examen modelo de `test_audiometria_tecnica.php` ahora también falla logo,
adaptación y la ósea sin enmascarar.

**Un error, un descuento (mismo día).** Con los datos del curso ETMP176 la
regla "los umbrales obtenidos corresponden a la audición del paciente" fallaba
en 133 de 133 atenciones aunque el 91 % de los umbrales aéreos estaba a ±5 dB:
exigía que TODOS estuvieran verificados con 2 de 3 (eso ya lo cuenta "Se
verifica el umbral…") y contaba la curva sombra (que ahora cuenta
Enmascaramiento). Desde `CACHE_VERSION` 7 mide solo puntería: un umbral sin
verificar se juzga por el nivel más bajo con respuesta, la sombra no entra
(el detalle dice cuántas hubo) y cumple con el 90 % a ±5 dB
(`EXACTITUD_PCT`). En el curso pasa de 0 a 93 de 133 atenciones. Quedan como
todo o nada "ningún desvío de paso" y "80 % de estímulos de 1-2 s": no
castigan dos veces, pero tampoco separan a un alumno de otro.

## Ir a buscar al paciente recién despedido (2026-11-27)

**Pedido.** "Unos 5 minutos después de que le pediste que se fuera, ir a
buscarlo: a veces pasa que algo faltó y sales corriendo a buscar al
paciente."

**Decisión.** Cerrar la atención (guardar la evolución) es despedir al
paciente. Durante `MainWindow.VENTANA_BUSCAR_MIN` = 5 min la fila del
alumno muestra «Ir a buscarlo» en vez del botón apagado, y la ficha dice
hasta qué hora. Al apretarlo (`main.ir_a_buscar`) la atención se reabre:
'atendiendo' va por la misma cola (detrás del 'atendido', así funciona sin
red), los informes vuelven desde el servidor como al retomar, y la nota
escrita vuelve como borrador de la evolución para completarla. El chat
parte de cero, como en todo retomar (reset pedagógico). Al reabrir, el
servidor borra la continuación que hubiera pedido ese cierre si nadie la
atendió (`Continuaciones::anularSinAtender`): al volver a cerrar se decide
de nuevo. La evaluación OIRS no se duplica (ya salta si existe). Se
registra `agenda_ir_a_buscar` (segundos desde el cierre).

Vale para cualquier cita del alumno, con o sin duración. No para el
docente ni para la práctica libre (ahí se repite el intento). La ventana
se cuenta en la app: si la cierra y la vuelve a abrir, el paciente ya se
fue. El servidor no pone tope (ya aceptaba reabrir): ponérselo rompería el
caso sin red, donde el 'atendiendo' llega tarde.

**Probado.** `tests/test_agenda_relativa.py::test_ir_a_buscar_al_paciente_recien_despedido`
(ventana de 5 min, botón y llamada) y `anularSinAtender` con SQLite real en
php:7.4-cli (borra la continuación sin atender, respeta la atendida).

## Agenda relativa al ingreso del alumno (2026-11-27)

**Problema.** Los prácticos del curso 1 se agendaron de cinco formas en seis
semanas (por grupo, por alumno, mixto) porque las rotaciones cambian cada
semana y un alumno está en un solo grupo por curso. El 27-11 los grupos 2 y
3 entraron a las 09:28 con citas de las 11:00 y las 14:30: la hora fija no
representaba nada. El autor quiere realismo de box: el docente arma el día
con el orden y la duración de cada atención, y el horario corre desde que
entra el alumno.

**Decisión (parte 1 de 4).**
- `appointments.duracion_min` (Db::migrateAgendaRelativaIfNeeded, "Aplicar
  schema"). NULL = hora fija, como siempre (OSCE, lo ya agendado). Con
  duración la hora solo ordena el día. En `agenda.php` es el campo
  "Duración de la atención (min)" (5-240); el calendario lo muestra como
  `09:00 · 30'`. Mientras el schema no se aplique, nada lee ni escribe la
  columna (`Db::tieneColumna`).
- Choque de horario: una cita con duración no ocupa su hora ni choca
  (Appointments::buscarChoque); su hora es un orden, no un horario.
- `sync.php` manda `ingresos`: el `created_at` (UTC) de cada sesión vigente
  del usuario. La app (`core/agenda_relativa.py`) toma la primera que cae en
  el día local: el horario no cambia al reiniciar la app ni al cambiar de
  PC. Sin sesión de hoy (una de anoche todavía vigente) vale la primera vez
  que la app arma la agenda ese día.
- Primer turno: el múltiplo de 5 min estrictamente siguiente al ingreso
  (11:12 → 11:15), pero nunca antes de la hora que el docente puso al
  primero: un paciente de las 14:30 no llega a las 8 porque el alumno entró
  temprano. Los demás, uno tras otro sumando duraciones en el orden de las
  horas (empate: id de la cita).
- Llegada: al azar dentro de los 15 min previos al turno, con semilla
  `crc32(alumno|cita|día)` (sin `hash()`, ver seeds): estable para ese
  alumno, distinta entre alumnos.
- Agenda del alumno: la columna Hora muestra su turno; estados "Aún no
  llega" («Atender» apagado: no se adelanta), "En sala de espera" y
  "Esperando, atrasado" (pasó el inicio del turno). Suman en "Por atender".
  Sin «No se presentó»: en este modo el paciente siempre llega. Un timer de
  20 s rehace la tabla si algún estado cambió con el reloj. La ficha
  ("Cita agendada", puntualidad) y Karime usan el turno; Karime solo nombra
  a quien ya llegó.
- El docente ve sus horas y duraciones: a él no se le calcula nada.
- Los turnos calculados viven solo en la app (AgendaEntry.turno_inicio/
  turno_fin/llegada, fuera de `_appointment_fields`): nunca se empujan.

**Descartado.** Recalcular desde cada login (cambiaría con un reinicio).
Guardar el horario por alumno en el backend (otra tabla para algo que se
deriva del ingreso). Bloquear por hora fija (el OSCE del 26-11 mostró que
los candados por turno estorban; acá el único bloqueo es el del paciente que
todavía no llega, que es lo real).

**Parte 2 (Karime).** En las citas con duración Karime sigue el horario,
no los minutos desde "Atender" (`Secretaria.iniciar(relativa=True)` no
programa esos avisos). `Recepcion` (core/secretaria.py) mira la agenda cada
20 s y dice a lo más UNA cosa nueva por vez, sin repetir lo dicho en la
sesión (`eventos_agenda`, pura). Prioridad: llegadas (una por paciente),
box, atención pasada, turnos atrasados. Umbrales: turno atrasado a los 5 y
15 min y luego cada 15; atención pasada al cumplir la duración y cada 10;
box al fin del último turno (si sigue atendiendo o le quedan pacientes) y
cada 10. Solo el umbral más alto cruzado: quien abre la app tarde no recibe
la cola de avisos viejos. Las frases están en
`resources/json/secretaria_agenda.json` y se editan por curso
(CourseParams `secretaria.agenda`, espejo verificado por
`tests/test_course_params.php`). El docente no recibe estos avisos.
Los minutos también son por curso (pedido del autor, mismo día):
CourseParams `secretaria.agenda_minutos` = `resources/json/secretaria_agenda_minutos.json`,
por aviso "primero", "segundo" (igual o menor que el primero = sin
segundo) y "cada" (0 = no se repite); `secretaria.config_minutos`. La
pregunta «Me paso / Citar para terminar» va en el PRIMER aviso de atención
pasada, sea cual sea su minuto.

**Parte 3 (continuación en horario libre).** El autor: "si se terminó el
tiempo y no terminaste sueles poder pasarte o reagendarlo para terminar;
eso lo decide el profesional en el box"; el paciente que espera rara vez se
va, se atiende; el atraso no puede arrastrarse al práctico siguiente.
- La evolución trae la casilla "Queda incompleta: citar para terminar"
  (solo en atenciones reales del alumno). Marcada, el cierre ('atendido'
  con `continuar`, por la misma cola de acciones: funciona sin red) crea en
  el servidor una cita nueva SOLO para ese alumno (Continuaciones.php,
  `appointments.continua_de`): mismo caso y paciente, hora fija, fecha y
  hora del cierre. Idempotente (la cola puede reenviar).
- Karime pregunta la primera vez que la atención pasa su duración, con
  botones «Me paso» (o nada: el aviso se va a los 45 s) y «Citar para
  terminar», que abre la evolución con la casilla marcada.
- Lo pendiente en horario libre se ve en la agenda del alumno CUALQUIER día
  hasta que lo atiende, con Hora "libre": la continuación desde que nace y
  el paciente con duración que no atendió en su día desde el día siguiente
  (no se crea nada: la cita "todo el curso" sigue ahí y la atención es por
  alumno). Estados "Pendiente, horario libre" y "Pendiente, fuera de plazo";
  se puede atender igual fuera de plazo. Sin «No se presentó».
- Plazo: el próximo día de práctico del alumno, la primera fecha posterior
  con citas con duración en SU agenda; no se guarda, se deriva
  (`agenda_relativa.plazo`), así se ubica solo cuando el docente agenda el
  día siguiente. Vence ese día.
- Los intentos de práctica libre no se continúan (se repiten).
Limitación conocida: la continuación es una atención nueva; los módulos no
traen precargado lo que el alumno midió en la primera. Lo que quedó hecho
está en su nota de evolución y en la historia del paciente, y el ABR muestra
las sesiones anteriores (solo lectura).

**Parte 4 (Avance).** La app registra una vez al día los turnos que
calculó (`action_logs` 'agenda_turnos': fecha, ingreso y por cita inicio,
fin, llegada y duración; core/agenda_relativa.aplicar). Avance del curso
(AgendaAvance.php, tarjeta "Agenda con duración" en views/course/_avance.php)
muestra por alumno: días, atraso al iniciar (inicio real menos inicio del
turno, mediana), box pasado (cierre de la última atención del día menos fin
del bloque, mediana por día, 0 si a tiempo) y el horario libre (a tiempo,
fuera de plazo, vencido, abierto); por paciente (caso + duración):
planificado, real (mediana) y cuántas se pasaron. Sin el registro de turnos
de un día no hay atraso ni box de ese día (no se reconstruye: el ingreso
real ya no se puede saber). La lectura de action_logs va por el índice
(user_id, client_ts) desde el primer día con citas con duración del curso.

**Probado.** `tests/test_agenda_relativa.py` (turnos, múltiplo de 5, piso de
la hora del docente, llegada estable, ingreso local, docente sin cálculo,
nada viaja al backend, estados y botones en la tabla); tests de agenda,
ficha, secretaria, sync y `php tests/run.php`. Parte 3: plazos y pendientes,
`continuar` por la cola, pregunta de Karime con botones, casilla de la
evolución, pendientes en la tabla; `Continuaciones::crear` probado con
SQLite real en php:7.4-cli (idempotente, una por alumno, hora de Chile).
Parte 4: `tests/test_agenda_avance.php` (plazo, estado del pendiente, hora
local) y `porCurso` con un curso armado en SQLite (php:7.4-cli): atraso,
box, pendientes y duraciones dan lo esperado. La tarjeta no se miró
renderizada.

## Impedanciometría: opción "perforación seca" junto a NR (2026-11-27)

**Problema.** El caso 175 (otitis crónica bilateral) quedó con Z = NR en los
dos oídos y un alumno se llevó la falta grave `z_no_realizable` (27-11, cita
178) por meter la sonda. Era una perforación seca: esa sí se mide (curva B
con volumen muy alto, porque la sonda suma el conducto y la caja) y es
justamente el oído al que se le hace la ETF de membrana perforada. El
simulador ya lo soportaba (Z = B + volumen del conducto 'alto' + ETF
Permeable/No permeable), pero repartido en tres campos: en el selector de Z
la única opción "de perforación" que se veía era NR, rotulada "no va la
sonda".

**Decisión.**
- El selector de Z del editor tiene una segunda opción con valor `B`:
  "B · perforación seca (volumen alto: conducto + oído medio)"
  (`CaseBuilder::Z_PERFORACION_SECA_LABEL`). No es un valor nuevo: la ficha
  sigue guardando `Z_OD = 'B'` y la membrana la declaran el volumen y la
  ETF. Ningún consumidor (app, PDF, gráficos, motor del libro, avisos)
  cambia.
- `public/js/case/perforacion-seca.js` mantiene los tres campos de acuerdo:
  elegir la perforación seca pone volumen alto y, si la ETF era de membrana
  íntegra, Permeable; dejarla por otra curva (salvo NR) vuelve el volumen a
  normal y la ETF a Disfunción tubaria (B común) o Normal; con Z = B la
  opción visible sigue al volumen (lo que escribe el generador o el docente
  a mano).
- NR se rotula por causa: "no realizable (otorrea, otitis externa, cuerpo
  extraño, atresia)", y el help de la ficha dice que meter la sonda ahí es
  falta grave y que la perforación seca se mide.

**Descartado.** Un valor guardado nuevo ('Bp'): obliga a tocar Z.py,
z_generator, CaseCharts, CaseSheetPdf, reflex-pattern, tympanogram,
AnamnesisDraft y el motor del libro para decir lo mismo que B + volumen
alto ya dice. Solo rerotular NR: no resuelve que el docente no encuentre la
combinación de tres campos.

**Probado.** `php tests/run.php` (7964 asserts) y la vista renderizada con
el JS en chromium headless: carga B+alto como perforación seca, elegirla
fija volumen/ETF, salir a A los devuelve, NR no los toca, el generador y el
volumen a mano resincronizan.

## OSCE: páginas aparte para las tablets kiosko viejas (2026-11-25)

Las tablets del laboratorio (Lenovo IdeaTab A1000L-F con la app kiosko) traen
el WebView de Android 4.1: WebKit 534, solo ES5, flexbox de 2009 y **solo
TLS 1.0**. `tmeduca.org` redirige todo a https y exige TLS 1.2, así que las
tablets no llegaban ni a cargar la página; y aunque cargaran, las páginas
del OSCE usan `fetch`, `=>`, `??`, grid y variables CSS, que ese motor no
entiende.

Él: "no las reescribas, haz alternativas; quizás en el futuro cambio esas
tablets". Por eso las páginas modernas (`admin/osce_evaluar.php`,
`student/osce_estacion.php`) no se tocaron, y las de las tablets viven aparte
en `public/kiosko/`. Si se cambian las tablets, esa carpeta se borra.

- Solo las estaciones 1 (pauta del docente) y 2 (preguntas) van en tablet. En
  el resto los docentes entran con su celular a las páginas normales.
- `kiosko/` se sirve por **http** sin redirigir: su `.htaccess` abre un
  `RewriteEngine` propio, que deja sin efecto la regla de "forzar https" de
  las carpetas de arriba, y quita HSTS y CSP. Si el hosting fuerza https a
  nivel de servidor y no por `.htaccess`, hay que dejar la excepción en el
  panel.
- Por http no viaja ninguna clave: la pauta entra con el **token de la
  estación** (el mismo `tablet_token` de la tablet de preguntas), sin sesión
  de docente. La cookie de sesión es `Secure` y por http ni siquiera se
  mandaría. A la página solo llegan el número del alumno y el nombre que se
  muestra en "¿Eres X?". La evaluación queda sin evaluador (`null`).
- Misma lógica que las páginas normales: la API de preguntas, la del reloj y
  la de imágenes son las de `api/`, incluidas desde `kiosko/api_*.php`; la
  pauta repite la lógica de `osce_evaluar.php`.
- Todo el JS es ES5 escrito a mano: XHR con tiempo límite propio, sin
  `closest()`, `NodeList.forEach` ni `performance.now`. `kiosko/error.php`
  recibe los `window.onerror` en el log de PHP, porque en esas tablets no hay
  depuración remota. Nada tocable en la esquina superior izquierda (90×90 px),
  que es el gesto del panel del kiosko.
- Los enlaces (con QR para la pauta) están en la página de cada estación en
  el admin.
- Probado en el emulador `ideatab` (Android 4.1.2), en su navegador y en la
  app `org.kiosko`, en vertical y en horizontal. Se probó:
  - preguntas: rechazo "Todavía no te toca", "¿Eres Ana Pérez?", el tiempo
    parte al confirmar, marcar, guardar y entregar (`enviada`, 1/1);
  - pauta: sigue el reloj (turno 1 N.º 1 → turno 2 N.º 3 con "Limpia a
    N.º 5"), "Sí, soy yo" parte el tiempo, marcar Sí/No guarda y el servidor
    puntúa;
  - ningún error de JS reportado.

## OSCE: el alumno solo llega a lo de su estación y todo lo que toca cambia la curva (2026-11-25)

Él: "las que hay que conectar son aquellas que se vean afectadas por las
cosas que en esa estación puede tocar; aquellas que no puede tocar, no. En
LabSim, al entrar en una estación el estudiante no puede entrar a lugares
que no le corresponden".

**Lo que toca, conectado** (medido en el equipo, no solo leído):
- Ganancia: en los corticales ya pesaba (rango de entrada 5·10⁶/ganancia:
  a ×150.000 la P300 pierde ~20 % más de barridos, curva más sucia). En
  ABR y ECochG no cambia nada en ×10.000-×150.000 y así es en la clínica:
  el EEG filtrado a 100-3000 Hz es de pocos µV y no satura. Se deja.
- Transductor en los corticales (nuevo): el vibrador estimula por vía ósea
  y no pasa de 55 dB (el equipo no avisa: la respuesta deja de crecer);
  copa e inserción solo cambian el artefacto (la diferencia de latencia
  <1 ms no se ve en respuestas de decenas o cientos de ms).
- Polaridad en los corticales (nuevo): el artefacto del estímulo
  (`add_transducer_artifact`) queda al inicio en rarefacción o condensación
  y se cancela en alternada; se nota en el MLR y casi nada tras los 30 Hz
  de los tardíos, como en un equipo real.
- Rechazo: en el ABR, de 20 µV hacia arriba da lo mismo con el paciente
  quieto de la estación (realista); en los corticales decide si entran los
  parpadeos. Ventana: recorta. Ya estaban.
- Lo que no toca en la estación (electrodos, impedancias, qué se le dice al
  paciente) queda ideal.

**Solo lo de su estación** (`AbrMainWindow.osce_accesos`,
`VempMainWindow.osce_accesos`, `MainWindow._osce_cerrar_salidas`):
- Ventana principal: sin botones de secciones ni módulos (el alias
  AABR→ABR abría otro equipo), sin "Cerrar sesión" (salía del modo estación
  sin pedir nada), sin configuración, sin minimizar, sin el ✕ que esconde
  el equipo. La X y Alt+F4 piden usuario y contraseña de docente.
- ABR: nunca Electrodos (deshacía el montaje) ni cambiar de prueba (ni
  después de una captura: `AbrControl.prueba_fija`) ni sesiones anteriores.
  Parámetros avanzados sin "Restore Defaults" (daba la rutina del
  protocolo). Configuración: gráfico + panel + avanzados, sin Marcas.
  Protocolo: además Marcas y Latencia. Marcaje: Marcas y Latencia, sin
  avanzados, sin marcado automático del ECochG y sin borrar curvas.
  Conclusión: Marcas y Conclusiones, sin borrar curvas.
- VEMP: subtipo fijo; Análisis solo en protocolo, Informe solo en
  conclusión; en marcaje y conclusión no se borran curvas.

## OSCE: turnos con tiempo por alumno, nombre confirmado y casos de ida y vuelta (2026-11-25)

Él: "todas las estaciones al llegar te piden tu número y debes verificar tu
rut; al salir de la ventana de verificar parte el tiempo (habrá un desajuste
entre estaciones pero está bien: todos tienen siempre 8 minutos); cuando
todas las estaciones estén cerradas parten los 2 minutos de cambio". Y en
la configuración: indicaciones que se aceptan, una ventanita con "siguiente
caso", lanzar curvas para verificar, ir y venir, y al acabarse el tiempo se
cierra.

- **Reloj por turnos** (`Osce::avanzar`, `estadoTurno`, `faseTurno`): el
  reloj del OSCE sigue corriendo desde "Iniciar" (con pausas), pero ya no
  hay un horario fijo. En cada turno cada alumno tiene SU tiempo desde que
  confirma su nombre (`osce_entrega.reloj_inicio_s`, `iniciarReloj`). Una
  estación del turno está cerrada si entregó, se le acabó el tiempo (más 20 s
  de gracia para la entrega automática), el alumno está ausente o es
  descanso. Con todas cerradas parte el cambio (`osce.cambio_desde_s`,
  `pausa_s`; en vueltas, al cerrar la vuelta, la pausa entre vueltas); al
  terminar el cambio, el turno siguiente; tras el último se cierra el OSCE.
  Lo mueven las pantallas al pedir el reloj (cada 5 s), con UPDATE
  condicionados para que dos pantallas no salten dos turnos. Un turno sin
  nadie no gasta cambio. Durante el cambio la estación no recibe ("te
  recibe en m:ss"). `estadoReloj()` queda como horario estimado (armado y
  horas "≈" de la página del QR).
- **Sin RUT: nombre completo.** Los usuarios no tienen RUT (llegan de Moodle
  sin él). El alumno escribe su número, la estación muestra "¿Eres Nombre
  Apellido?" y con "Sí, soy yo: empezar" parte su tiempo (API `entrar` →
  `confirmar`; en la tablet de preguntas igual; en la pauta docente, botón
  "Sí, soy yo: empezar" en la tablet del docente, y marcar un ítem en su
  turno también lo parte). Tarjeta sin dueño: no entra ("escanea el QR de tu
  gafete o avisa al docente"). Volver a entrar no reinicia su tiempo.
- **Panel del coordinador:** cada estación del turno con el número, su
  estado y lo que le queda; la cuenta grande es la del último que entró. Al
  partir el cambio dice "Cambio" en voz alta (síntesis del navegador en
  español, tras activar "Voz y timbre en este equipo"); "Fin del OSCE" al
  cerrar. "Forzar cambio" si una estación no cierra; ausentes con un toque
  (sus estaciones no los esperan); "+1 min a todos" / "−1 min a todos".
- **Activar la estación en el PC:** solo un docente. En "Estación OSCE" del
  ingreso escribe su usuario y contraseña (api `estaciones`, con el mismo
  límite de intentos del login; no abre sesión ni se guarda), elige el OSCE
  y la estación de la lista y el PC queda con el código de esa estación. Se
  reemplazó el código que había que copiar del panel: la clave del docente
  hace de token.
- **Casos en la app** (`core/osce_barra.py`): la barra queda con número,
  nombre, cuenta y Entregar; los casos van en una ventanita flotante
  (`VentanaCasos`). Al abrir un caso por primera vez muestra sus
  indicaciones (campo nuevo de la tarea en el editor de la estación) y el
  equipo queda bloqueado hasta "Acepto: empezar". Con "← Caso anterior" /
  "Siguiente caso →" va y viene: lo hecho en cada caso se guarda al salir y
  vuelve al regresar (`osce_restaurar` en ABR y VEMP: curvas, marcas, panel,
  equipo, verdad). **También en marcaje** ("así usan el tiempo que les
  sobra"). Al llegar a cero entrega sola, bloquea el equipo y lo cierra.
- En la configuración el montaje viene hecho y con impedancias ideales: la
  curva depende solo de la configuración. Revisión de qué mandos cambian la
  curva (agente, 2026-11-25): huecos en ganancia (no hace nada), polaridad y
  transductor en los corticales y el rechazo sobre 30 µV (igual al bien
  puesto); quedan en el roadmap de `docs/osce_plan.md`.

## OSCE: estaciones configurables al crearlo (2026-11-25)

**Qué:** LabSim tendrá OSCE (plan en `docs/osce_plan.md`). Primer uso: prueba
práctica de ETMP196 el 4-dic-2026, 17 alumnos, estaciones de 8 min, toda la
electrofisiología. Seis tipos de estación: pauta docente (limpieza y
preparación de electrodos con impedancias), preguntas, configuración del
equipo, marcaje de curvas, ejecución del protocolo y conclusión.

**Por qué así:** él: "estas preguntas deberían ser configuraciones en el
sistema al crear el OSCE". Cantidad de alumnos, duración, pausa, examen de
cada estación, casos, límites y pesos se llenan en el asistente; el sistema
calcula vueltas, circuitos, códigos/QR e interelectrodo.

- Pautas precargadas desde el Protocolo Técnico ORL 2019 (editables).
- Impedancias: el docente anota cada cable; el interelectrodo (mayor − menor
  y par a par) lo calcula el sistema con los límites del examen.
- Preguntas: corrección automática (IA en desarrollo); feedback y réplica a
  mano con el docente.
- Resultados al alumno por QR solo cuando el docente publica.

**Paso 1 hecho (2026-11-25):** `src/Osce.php` (tablas, vueltas, reloj, nota),
`src/QrSvg.php` (QR propio en SVG, sin dependencias; leído con zbarimg en las
versiones 1 a 10), `admin/osce.php` (lista, asistente, estaciones, alumnos,
tarjetas para imprimir), `admin/osce_vivo.php` (reloj para el proyector con
timbre y quién está en cada estación), `student/osce.php` (página del QR) y
`api/osce_reloj.php`. Menú Docencia → OSCE; la tabla también la crea
"Aplicar schema".

- **Rotación por circuitos, no copias por estación:** un circuito es un juego
  completo de estaciones; con más PC o docentes se agrega otro circuito. Copias
  sueltas de una estación rompen la rotación sincronizada.
- **Vueltas parejas:** 13 en 6 puestos son 5 + 4 + 4, no 6 + 6 + 1. Quién va
  en qué vuelta se sortea al traer los alumnos (o con "Sortear de nuevo").
- **Pausa final de una vuelta + pausa entre vueltas = un solo descanso.**
- **Reloj en la base:** iniciar, pausar, ±1 min y cerrar se guardan en `osce`
  y todas las pantallas lo leen de `api/osce_reloj.php` (cada 5–10 s, entre
  medio cuentan solas). La API no pide sesión: entra con token largo del OSCE o
  del alumno y no devuelve nombres.
- **La estructura se congela al iniciar.** "Volver a borrador" existe para un
  inicio por error y se niega si ya hay entregas.
- **Nota:** escala 1–7 con exigencia y nota de aprobación del OSCE; la final
  pondera el % de logro de cada estación por su peso.

**Paso 2 hecho (2026-11-25): pauta docente con impedancias.** `src/OscePauta.php`,
`admin/osce_estacion.php` (editor de la pauta) y `admin/osce_evaluar.php`
(tablet del docente).

- **Pautas desde el Protocolo Técnico ORL 2019**, una por examen: PEATC
  clínico, PEAAT (GSI), cVEMP, oVEMP y estado estable, con material, zonas que
  se limpian, posición, montaje cable por cable y transductor. ECochG y
  latencias media y tardía no están en el protocolo: llevan el montaje del
  simulador y la página lo dice. Lavado de manos y montaje parten críticos.
  Copiados tal cual del protocolo aunque choquen con la práctica habitual
  (cVEMP: activo en la unión esternoclavicular; oVEMP: "referencia izquierda
  bajo la pupila del ojo derecho"): el docente los corrige en el editor.
- **Límites por examen:** PEATC y cVEMP < 5 kΩ e interelectrodo < 2; oVEMP
  < 3 y < 1; PEAAT < 12 y estado estable < 3, sin número para el
  interelectrodo (el protocolo solo pide "similares": se muestra la
  diferencia y no se puntúa).
- **Interelectrodo = mayor − menor**, más la diferencia par a par a la vista.
  Un valor igual al límite no cumple ("bajo 5 kΩ").
- **Puntaje:** cumple completo, parcial la mitad, no cumple 0; impedancias
  completo si cumplen los dos límites, la mitad si uno. Crítico en "no
  cumple" (o impedancias en 0) = estación reprobada aunque sume.
- **La tablet sigue el reloj**: muestra solo el código del alumno de la
  estación, en el cambio se queda con el que salió (para terminar de anotar)
  y al partir el tiempo nuevo pasa al siguiente. "Otro alumno" deja corregir
  a cualquiera a mano.
- **Cada toque se guarda solo**, y queda copia en la tablet: sin red avisa
  y reintenta cada 5 s (probado apagando el servidor). El puntaje que vale
  lo calcula el servidor.
- **La pauta se congela con la primera evaluación** de esa estación.
- **Sesión:** el proyector y la tablet cuentan como actividad mientras el
  OSCE está en curso (`window.LabSimSesion.actividad` en session_guard.js);
  si no, la sesión de 72 min se cortaba en medio del OSCE.

**Paso 3 hecho (2026-11-25): preguntas con corrección automática, feedback y
réplica.** `src/OscePreguntas.php`, tablet del alumno
`student/osce_estacion.php` + `api/osce_tablet.php`, revisión
`admin/osce_revision.php`, publicar en `admin/osce.php` y detalle con réplica
en `student/osce.php`.

- **Tablet sin login:** el docente la abre con el enlace/QR de la estación
  (token propio en `osce_estacion.config`). El alumno escribe su código y
  entra solo en su ventana del reloj: desde el cambio previo hasta el fin de
  su tiempo más una gracia (`Osce::enVentana`). Antes de partir, a destiempo
  o ya entregado, no entra. Nunca se envían clave ni pauta.
- **Se guarda solo** (con copia en la tablet si cae la red) y **entrega sola
  al terminar el tiempo**. Si aun así queda abierta, la revisión la cierra
  con lo guardado (`cerrarVencidas`).
- **Alternativas:** con una correcta, todo o nada; con varias, (aciertos −
  marcas incorrectas) / correctas, nunca bajo 0 (marcar todo no regala).
  Opciones barajadas por alumno (crc32 de alumno+pregunta: fijo, sin
  `hash()`).
- **Desarrollo:** la IA corrige contra la pauta del docente (puntaje en pasos
  de 0,5 + justificación al alumno). La tablet la dispara al entregar sin
  esperar (`ignore_user_abort`); la revisión tiene "Corregir con IA las
  pendientes" de respaldo. Mismo modelo y presupuesto que el redactor de la
  ficha; el consumo va a `llm_usage` como tarea `osce`. Desarrollo sin pauta
  no se acepta (la IA no tendría con qué corregir).
- **El docente manda:** un puntaje que cambia queda como suyo (`fuente =
  docente`) y la IA ya no lo pisa; la nota de la IA se sigue viendo al lado.
- **Réplica:** solo con resultados publicados, una por respuesta, solo en
  preguntas y no en las que ya tienen puntaje completo. El docente la acepta
  (y ajusta el puntaje) o la rechaza con respuesta; el alumno la ve en su QR.
- **Publicar** (OSCE cerrado → publicado) abre a cada alumno su nota, el
  detalle por estación (pauta marcada con comentarios; preguntas con lo que
  marcó, la correcta y el feedback) y las réplicas. Se puede retirar.
- **GIFT:** alternativas (= / ~, ~%50% como correcta), V/F y ensayo; el
  emparejamiento y lo demás se informa y no se importa. Los ensayos entran
  con la pauta por escribir.

**Paso 4 hecho (2026-11-25): estaciones en la app LabSim (configuración y
marcaje).** Backend `src/OsceApp.php`, `api/osce_app.php`,
`admin/osce_app_revision.php` y el contenido en `admin/osce_estacion.php`;
app `core/osce.py`, `core/osce_barra.py`, página "Estación OSCE" en el
ingreso (auth/login.py), `main._iniciar_osce` y `AbrMainWindow.osce_*`.

- **El PC se vuelve estación** desde el ingreso de usuario y contraseña →
  "Estación OSCE" con el código corto que muestra el panel (no el del
  alumno). Entra como el invitado (sin la API normal) y solo habla con
  `api/osce_app.php` y `api/osce_reloj.php`, que no piden sesión. Solo el ABR
  y una barra arriba: código del alumno, cuenta regresiva de SU tiempo,
  Entregar (dos toques, sin diálogos que bloqueen el equipo).
- **Entrar exige la ventana del reloj; entregar no.** Si al sonar el timbre
  no hay red, la entrega queda en el equipo (`<datos>/osce/`) y se reintenta
  sola cada 15 s; el alumno sigue a la próxima estación igual. Probado
  apagando el servidor.
- **Configuración:** montaje hecho (`montaje.de_libro`) y TODOS los mandos al
  azar, nunca en el valor de rutina de la prueba (estímulo, polaridad,
  intensidad, filtros, oído, tasa, promediaciones, ventana, ganancia,
  transductor, rechazo). Se compara el panel y Parámetros avanzados al
  entregar con lo esperado, precargado de la tabla del Protocolo 2019 (ventana
  10 ms, ganancia ×10.000; el protocolo acepta cualquier estímulo). El tipo
  de prueba no se precarga: la estación ya abre en la de su examen.
- **Marcaje:** la app registra sola las curvas que pide el docente (equipo de
  rutina, promedio completo, `osce_registrar_curvas`) y bloquea el panel. Se
  corrige cada marca contra la latencia verdadera del generador (±0,2 ms por
  defecto): I, III y V en la intensidad mayor de cada oído, V en las demás;
  donde no hay onda, lo correcto es no marcarla.
- **La verdad viaja solo en la entrega del OSCE** (`verdad_curvas`, de la
  metadata `waves`/`waves_visible`), nunca en `session_payload`: el alumno no
  la puede leer en un informe.
- **Criterios = `osce_item` tipo `auto`** con su regla en config; se rehacen
  al guardar el contenido. La entrega completa queda como fila `registro` y
  "Volver a corregir" recalcula todas sin pisar lo que el docente ajustó.
- **Pendiente:** probar en un PC del laboratorio (kiosko) con el build.

**Paso 5 hecho (2026-11-25): estación de protocolo, VEMP y bonificaciones.**
`OsceApp.php` reescrito sobre un formato común de entrega (panel, curvas en
orden con sus marcas, verdad), que mandan el ABR y el VEMP
(`osce_entrega`/`osce_curvas`); `VempMainWindow.osce_*`; `main` abre el
equipo que dice la estación (`modulo`).

- **El protocolo no es solo la escalera:** se evalúan los parámetros de CADA
  curva registrada (proporción que cumple: filtros, polaridad, tasa,
  ventana, transductor; en el VEMP además frecuencia y EMG en banda) y la
  estrategia: nivel de inicio, paso al bajar con respuesta, paso al subir
  sin ella, subir a 90–100 si no hay respuesta al partir, réplica en el
  máximo y en el umbral, ambos oídos, umbral ±10 dB del real, alguna curva a
  81,1 (neuropatía, apagado por defecto).
- **"Hay respuesta" = el alumno marcó la onda de respuesta** (V en PEATC,
  p13 en cVEMP, n10 en oVEMP) en esa curva: se juzga si la estrategia es
  coherente con lo que vio. La verdad del generador solo decide si el umbral
  encontrado es el real, y del estímulo con que lo encontró. Él: "no está
  bien castigar dos veces".
- **Criterios que no aplican dan el puntaje completo** (subir sin haber
  dejado de ver respuesta, etc.). Ver respuesta y no bajar nunca da 0 en
  "baja".
- **Bonificación** (`bonus` en el criterio): suma, no entra en el máximo y
  la estación no pasa del 100 %. Precargada en el PEATC: acercarse al umbral
  con CE-Chirp (LS o NB) y encontrarlo a ±10 dB. Pedido: premiar al que usa
  LS-Chirp para acercarse al umbral.
- **Precargas por examen** del Protocolo 2019: PEATC (80, baja 20, sube 10,
  90–100), cVEMP (3–1500 Hz, 5,1/s, rarefacción, burst 500, baja 10, sube 5,
  réplica a máxima), oVEMP (1–1000 Hz, réplica, ambos oídos). ECochG y
  latencias: genéricos (ambos oídos, réplica) para que el docente complete.
- **VEMP en dB SPL:** el equipo de LabSim mide en dB SPL (50–125 aéreo) y el
  protocolo dice "100 dB nHL": intensidad esperada y nivel de inicio del VEMP
  los escribe el docente. Ganancia y ventana no son mandos del VEMP simulado.

**Curvas al instante en la estación (2026-11-25).** Él: "cuando los
estudiantes hacen la evaluación las curvas deben aparecer de inmediato sin
animación para que no pierdan el tiempo". En modo estación (`osce_instantaneo`,
lo pone `osce_preparar`) Iniciar registra la curva entera de una vez, con el
promedio completo pedido; en el VEMP con la contracción de ese momento. Fuera
del OSCE no cambia nada.

**Paso 6 hecho (2026-11-25): estación de conclusión con IA.** Tipo
`conclusion` en `OsceApp`: la app registra las curvas del caso (como el
marcaje), el alumno marca y escribe hallazgos y conclusión en el informe del
equipo (ABR o VEMP).

- **Criterios = ítems `ia`** ("texto | puntos" en el editor), precargados del
  formato de informe del Protocolo 2019: PEATC (ondas a 80 por oído,
  latencias e interpeaks, umbral de V, tipo de audición, grado 2–4 kHz,
  formato), cVEMP (P1-N1, latencias, amplitud y asimetría ≥35 %, umbral,
  función sacular), oVEMP (N1-P1, asimetría ≥33 %, función utricular).
- **La IA recibe** los criterios, la conclusión esperada que escribe el
  docente (obligatoria), los datos reales del caso (cuadro de cada oído en ese
  equipo, si había respuesta en cada curva, latencias de las ondas que de
  verdad se ven, umbral real), lo que el alumno marcó y su informe. Devuelve
  puntaje por criterio (pasos de 0,5) con un comentario al alumno y un
  comentario general, que queda como feedback si el docente no escribió uno.
  No castiga diferencias pequeñas con la verdad si el alumno informa lo que
  marcó (±0,3 ms, ±10 dB): de nuevo, no castigar dos veces.
- **Cuándo corre:** la app la pide al entregar sin esperar
  (`accion=corregir`, `ignore_user_abort`); la revisión tiene "Corregir con
  IA las pendientes" de respaldo. Mientras no corrige, el criterio queda
  pendiente (cuenta 0 y no reprueba por crítico).
- **El docente manda:** lo que ajusta queda suyo y ni "Volver a corregir" ni
  otra pasada de la IA lo pisan (probado).

**Gafete único con QR y código chicos (2026-11-25).** Reemplaza el "gafete
+ talón privado" de más abajo. Él: "en gafete tendrá el QR y el código
chiquito, así no imprimo dos cosas aparte". Una sola pieza de 92×64 mm, seis
por hoja: número grande, y abajo el QR (17 mm, se lee a 300 dpi), el código y
la hora de la limpieza. Como el QR queda a la vista, el alumno lo escanea
apenas saca la tarjeta: el primer escaneo la deja a su nombre.

**La sugerencia del oído contrario no pisa uno ya elegido (2026-11-25).**
Al armar pacientes de práctica, elegir OD y después un cuadro unilateral en OI
dejaba el OD en normal sin aviso (la sugerencia "un cuadro unilateral propone
el contrario normal"). Él preguntó si era "una restricción sin sentido". Era
un fallo: la sugerencia solo debe completar lo que la docente no eligió
(perfil sugiere, no bloquea). Ahora el editor recuerda qué oídos eligió ella
y no los toca. De paso: la clave `sensorioneural` es "Coclear con componente
retrococlear" (microvascular, unilateral), no una hipoacusia sensorioneural
genérica; y GJB2 parte en moderada a propósito (el 35delG es severo-profundo).

**Estaciones por competencias: tareas con peso y pacientes variantes (2026-11-25).**
Él: "lo importante de esta prueba no es hacer todos los exámenes completos, es
que los estudiantes en esos 8 minutos demuestren sus competencias completas
en la asignatura"; "pautas por estación con porcentajes diferentes […]
mismo porcentaje para cada estación o rendirán menos en una cosa que en
otra"; "lo de los pacientes está súper".

- **Cada estación de la app es una lista de tareas cortas** (examen, peso %,
  pacientes, pauta). Configuración: PEATC para umbral, ECochG, P300 y cVEMP;
  marcaje: un registro por prueba (PEATC, ECochG, MLR, CAEP, P300/MMN, cVEMP).
  El ASSR no va en configuración ("muy simple, no vale 8 minutos"): queda en
  preguntas técnicas. Pediatría va en protocolo.
- **El peso se aplica escalando los puntos de la tarea** a su porcentaje: la
  estación suma 100 y la nota no cambia de fórmula; los puntos que el
  docente pone dentro de la tarea son relativos.
- **Pacientes variantes de igual dificultad**, repartidos por número
  (`(N−1) mod n`, el mismo en todas las tareas de la estación, para que un
  caso integrado en dos tareas sea un solo paciente): la rotación en cadena hace que
  los primeros conversen con los que esperan, y así no sirve pasarse la
  respuesta. Cada alumno se corrige con la verdad de su paciente; en
  conclusión, cada paciente trae su conclusión esperada para la IA.
- **En el PC, las tareas van en orden y sin volver** ("Siguiente tarea", dos
  toques): restaurar el estado de un equipo a medias es frágil y en 8
  minutos no aporta. Lo hecho queda en memoria (no como entrega pendiente,
  que el reintento mandaría antes de tiempo) y la entrega lleva todas.
- **Esperados de ECochG, MLR, CAEP, P300 y MMN = la rutina de LabSim**
  (`protocols.STANDARD_SETUP`, la de la clase): el Protocolo ORL 2019 no
  trae esas pruebas. El oddball también parte al azar (instrucción, raro y
  proporción).
- **Las preguntas son técnicas**, no de conocimiento teórico: la prueba es
  práctica y tienen pruebas teóricas aparte.

**Sin timbre ni proyector; gafete y talón; panel de control (2026-11-25).**
Él: "la tarjeta se la pegarán en el pecho visible para todos los evaluadores
[…] ¿de dónde sacaste eso del timbre? […] todas las apps avisan los tiempos,
solo la estación 1 avisará la docente, pero estará un docente siempre
controlando todo con otro portal […] las pantallas deberían avisar los
tiempos que quedan e ir guardando y cerrar cuando todo se acaba".

- **Tarjeta en dos partes:** gafete con el número grande (pecho, a la vista)
  y talón privado con QR y código (con él se ve la nota y se amarra la
  tarjeta). El QR no puede ir en el pecho.
- **Cada pantalla avisa:** cuenta regresiva del alumno, aviso del último
  minuto ("al llegar a cero se entrega solo"), guardado continuo, entrega
  automática. En la limpieza avisa la docente (su tablet se pone roja en el
  último minuto).
- **El OSCE se cierra solo** al terminar el último turno, con margen para las
  entregas automáticas (`Osce::cerrarSiTermino`, al pedir el reloj).
- **osce_vivo.php pasa a "Panel de control"** del docente que coordina: el
  turno, quién debería estar en cada estación y, en vivo, quién entró
  (`Osce::marcarEntrada` al entrar en tablet o PC) y quién entregó. El sonido
  queda solo como opción de ese equipo.

**Rotación en cadena y tarjetas sorteadas con número (2026-11-25).** Él: los
estudiantes se juntan, sortean un número (la tarjeta trae QR, código y
número), en las estaciones escriben solo el número, entran de a 4 a la
limpieza (2 limpian a 2) y van rotando; "el último limpia al primero, los
primeros siempre se quedan".

- **Rotación `cadena`** (por defecto; `vueltas` sigue existiendo): todos
  parten en la 1 y avanzan en orden. "Alumnos por estación a la vez" (k,
  editable hasta Iniciar): el grupo g = (número − 1) / k entra a la estación i
  en el turno g + i. Turnos = grupos + estaciones − 1 (17 de a 2: 14 turnos,
  2 h 18 min). Hacen falta k puestos por estación.
- **Paciente:** cada grupo es paciente en la limpieza el turno anterior al
  suyo; el primero lo es del último y se queda hasta el final
  (`Osce::turnoPaciente`). Lo ven el proyector ("Pacientes en la limpieza",
  "Prepárense"), la página del QR (fila de paciente con quién lo limpia) y la
  tablet del docente ("Limpia a N.º …").
- **Tarjetas sin nombre:** se crea una por alumno del curso, con número 1..N,
  código y QR. El alumno escanea y elige su nombre (`reclamarTarjeta`, una
  por alumno); el docente corrige en el panel. `osce_participante.user_id`
  pasó a admitir NULL (se rehace la tabla al migrar).
- **Se entra con el número** en tablets y PCs (o con el código); solo entra
  quien tiene turno en esa estación, así que el número no deja rendir por
  otro. La nota se ve solo con el código o el QR.
- En la tablet del docente se toca el **número del alumno** a evaluar entre
  los que están en la estación (él: nada de "camilla 1 o 2").

**Bonificación por la estrategia que pide el caso (2026-11-25).** Él: "no
solo chirp, usar otras estrategias según el caso también es bonificación".
En la estación de protocolo, "Estrategias extra según el caso": se cumple si
el alumno registró alguna curva con ese parámetro en ese valor. Precargadas
(apagadas, el docente activa las del caso): tone burst / NB chirp para umbral
por frecuencia, vía ósea, enmascaramiento, tasa 81,1, tubo pinzado; en el
VEMP, vía ósea y otra frecuencia (sintonía). Más "polaridades opuestas"
(rarefacción y condensación en el mismo oído e intensidad) como regla propia.
El docente agrega las suyas (parámetro + valor). Por defecto son bonificación.

- **Lo que el caso pide no descuenta:** con vía ósea o polaridades opuestas
  activas, "Transductor/Polaridad en cada curva" aceptan también esos valores
  (`tambien` en el criterio). Sin esto, el alumno ganaba la bonificación y
  perdía los mismos puntos en parámetros.
- El ABR ahora manda por curva el enmascaramiento (`mkg`) y el tubo pinzado.

## Inhibición residual: paso inicial "solo escuche el mío", +15 dB y octava abajo (2026-11-13)

**Qué:** la inhibición residual de la tinnitumetría (T03) empieza con una
instrucción nueva del talkback, *Solo escuche el mío* (`acufeno_solo_el_mio`:
"Escuche mi pitido. Avíseme cuando solo escuche el mío y no el suyo"). Se
sube el estímulo, en el oído del acúfeno y una octava abajo, hasta que el
paciente dice *"Ahora solo escucho el suyo"* (`ahorasoloescuchoelsuyo`, las
4 voces). Desde ese nivel se suben 15 dB y se deja un minuto. Antes la
técnica era una octava arriba o abajo, a NME + 10.

**Por qué:** así lo hacen en la práctica, según lo que le informaron al
docente; el protocolo ORL 2019 (libro H06) decía NME + 10.

- **El NME sigue aparte.** *Hasta que no escuche su ruido* mide el NME con
  ruido centrado en el acúfeno y es un resultado que se informa; el nivel de
  *Solo escuche el mío* es con el estímulo de la octava de abajo y solo sirve
  de base para el +15. No se unificaron (lo decidió el docente).
- **Paciente** (`acufeno.py`): dice la frase una vez por corrida, cuando el
  estímulo llega al NME (en SL) en el oído del acúfeno a una octava o menos;
  el pulsado no la repite, bajar y volver a subir sí. El minuto se cuenta
  desde ahí con cualquiera de las dos instrucciones: el acúfeno del paciente
  no sabe qué dijo el alumno. Va al registro como `audio_acufeno_respuesta`
  con `pregunta = acufeno_solo_el_mio`, con la foto del equipo.
- **Indicador** (`AudiometriaTinnitus`, `CACHE_VERSION` 5): reglas nuevas
  "se parte con *avíseme cuando solo escuche el mío*" y "se sube 15 dB desde
  ese nivel" (2 dB de holgura, contando lo que sonó después de la frase), y
  "una octava abajo" en vez de "una octava arriba o abajo" (si el audiómetro
  no tiene la de abajo, la de arriba). Sin el paso inicial, el +15 queda sin
  evaluar. Si la inhibición no se hizo, no se exige cuando 15 dB sobre el
  nivel en que el estímulo lo taparía llega a la molestia: con la frase, ese
  nivel; sin ella, el NME pasado a la octava de abajo con el mismo SL.
- **Descartado:** el paciente no exige la octava de abajo ni el +15 para
  inhibir (un paciente real no conoce la técnica); lo marca el indicador.
- Pruebas: `tests/test_acufeno.py`, `tests/test_comandos_voz.py`,
  `labsim_backend/tests/test_audiometria_tinnitus.php`. Sin probar en la app
  real.

## Base de otoscopias: se marca dónde queda adelante y se espeja sola (2026-11-13)

**Qué:** página nueva `admin/otoscopias.php` (Docencia → Base de otoscopias,
solo administrador). Se suben muchas fotos de una vez y después, una por una,
se giran (libre, ±1°, ±90°), se encuadran, se marca hacia qué lado de la
imagen queda adelante (izquierda / derecha / no se distingue) y se les pone
tipo (normal, perforación, tapón, OMA, OME, retracción, timpanoesclerosis,
colesteatoma, tubo, otitis externa, cuerpo extraño, otra) más notas. En la
ficha del caso cada oído tiene "Elegir de la base", que trae la foto ya
orientada para ese oído. Código: `src/OtoscopiaBiblioteca.php`,
`public/admin/otoscopia_biblioteca.php`, `public/js/otoscopias.js`; tablas
`otoscopia_biblioteca` y `otoscopia_biblioteca_uso`.

**Por qué alcanza con "dónde queda adelante":** el tímpano derecho y el
izquierdo son imagen especular. Por el otoscopio, en el OD lo anterior cae a
la derecha de la imagen y en el OI a la izquierda. Una foto con anterior a la
derecha va tal cual en OD y espejada en OI. Espejar no cambia la anatomía de
lugar (posterosuperior sigue siendo posterosuperior). "No se distingue" (un
tapón que lo tapa todo) nunca se espeja.

**Decisiones:**
- **Se guarda el original + cómo encuadrarlo**, no la imagen ya recortada:
  así el giro y el encuadre se pueden corregir después. El original se
  achica a 1600 px de lado mayor (GD tiene que girarlo en la memoria del
  hosting). El editor dibuja con el mismo modelo que el servidor (centro,
  lado y giro en px del original), así lo que se ve es lo que queda.
- **Al asignar se COPIA la foto al archivo de siempre del caso**
  (`data/otoscopia_photos/`). La app, el PDF, la consola y el modo sin
  cuenta no cambian. Descartado: guardar solo la referencia y armar la foto
  al pedirla (había que tocar la app, el PDF y el paquete offline).
- **El vínculo queda anotado** (`otoscopia_biblioteca_uso`): corregir una
  foto en la base reescribe la de todos los casos que la usan. Subir otra,
  borrar o espejar a mano en la ficha corta el vínculo, para que una
  corrección en la base no pise lo que el docente puso a propósito.
- **La misma foto no puede ir en los dos oídos del mismo caso:** el alumno
  vería la misma imagen dada vuelta.
- **Sacar una foto de la base no toca los casos:** conservan su copia.
- **Solo el administrador cura la base** (lo que corrige se propaga a casos
  de todos los docentes); los docentes eligen desde la ficha.
- Botón **Espejar** en cada foto de la ficha (mismo día), para corregir a
  mano fotos sueltas como la del OI del caso 166.

Tests: `tests/test_otoscopia_biblioteca.php` (regla de espejado por oído,
geometría del giro, límites del encuadre). Render, asignación, bloqueo de los
dos oídos, reescritura y reclamo del id temporal se probaron con GD real en
un contenedor.

## Reflejo: la forma de la curva y el decay, separados (2026-10-09)

El perfil auditivo le ponía forma de curva **OFF** a todo oído
retrococlear, porque el código suponía que OFF era el decay del reflejo.
Son cosas distintas: el reflejo OFF (y el ON-OFF) es una forma de la curva
propia de la otosclerosis incipiente o la disyunción de cadena (Debruyne
1992, Camicas 1992); el decay es que la contracción no se sostiene con un
tono de 10 s, signo retrococlear (Hirsch 1983). La pantalla Reflejos ya
dibujaba OFF como efecto off, así que el alumno veía en los casos retro una
curva que nadie eligió, y además la tabla no le anotaba el umbral.

- La forma de la curva **no se deriva**: la elige el docente (el perfil ya
  no la pisa con el automático encendido).
- `Reflex.decay = {od, oi}` nuevo, derivado del componente retro
  (`CaseProfile::reflexDecay`, la misma regla de antes) y editable en la
  ficha Timpanometría. Lo usa la pantalla Tone Decay por oído estimulado.
- Casos viejos sin la clave: `off` cuenta como decay
  (`CaseBuilder::reflexDecayDe`, espejo en `z_generator.reflex_decay_del_caso`).
- **Prod migrado**: los 7 casos con `off` (27, 28, 30, 31, 32, 39, 40) tenían
  el reflejo en automático, o sea que el `off` lo puso el perfil: curva ON y
  decay donde estaba el `off`. Todos los casos llevan ya `Reflex.decay`.
  Respaldo previo: `labsim_2026-10-09_202707.sqlite`.
- Literatura en Bibliografía › Impedanciometría (11 fuentes). No se encontró
  fuente para el OFF solo, sin ON.

## Impedanciómetro: Tone Decay y ETF (2026-10-09)

Las dos pantallas estaban vacías. Decidido con el docente:

- **Tone Decay**: protocolo clásico. 500 o 1000 Hz, ipsi o contra, la
  intensidad del dial, 10 s de tono (traza de 12 s dibujada en 6). Muestra
  cuánto queda de la amplitud inicial a los 5 y a los 10 s; el alumno
  concluye. Decae (media vida ~4 s, ~18% a los 10 s) si el oído
  **estimulado** tiene el tipo de curva `off` del caso, que es lo que el
  perfil asigna al retrococlear (CaseProfile::reflexCurveType). En CONTRA el
  estimulado es el oído opuesto a la sonda.
- **ETF**: el alumno elige la prueba (tecla 1), y el oído se comporta según
  la ficha (`cases.data.ETF`): *Normal* / *Disfunción tubaria* son membrana
  íntegra, *Permeable* / *No permeable* son membrana perforada.
  - Membrana íntegra: presión-deglución de Williams (1975), la del módulo
    ETF de los equipos: timpanograma de base, +400 daPa y tragar, -400 y
    tragar. Con trompa normal el pico se corre al lado contrario de la
    presión, con una diferencia máxima de 8-18 daPa (sanos: mediana 11, RIC
    6-17); con disfunción, 0-2 (Lu y Wang 2026). Con membrana perforada no
    hay pico. La primera versión usaba Valsalva/Toynbee con +40/-30 daPa:
    sin respaldo numérico, se cambió el mismo día.
  - Membrana perforada: se presuriza el conducto con el dial y el paciente
    traga tres veces en 10 s; con trompa permeable cada deglución deja el
    35% de la presión; si no, se mantiene (y con la membrana íntegra
    también: el conducto queda sellado).

La forma de la curva y el decay se separaron el mismo día (sección de
arriba).

## Acumetría con literatura y umbrales calibrables; importador con la proyección completa (2026-10-09)

Salió armando los 10 pacientes de práctica deliberada (casos 33-42, cargados
en prod en la práctica de los dos cursos).

- **Weber automático** (`CaseBuilder::weberAuto`, espejo en
  `js/case/acumetria.js`): antes miraba solo la vía ósea, así que una
  otoesclerosis unilateral lateralizaba al oído SANO. Ahora suma dos
  efectos: la diferencia de gap lo lleva al oído con más gap y la de vía ósea
  al de mejor ósea (BSA 2022, §4.1.3). En una mixta se compensan y puede
  salir centrado, que es lo que pasa en la clínica.
- **Rinne falso negativo automático**: con la aérea en severa (70 dB o más)
  y la ósea del otro oído mejor por el umbral del Rinne, sale
  `falso_negativo` (lo oye la otra cóclea). Antes la cófosis daba Rinne
  positivo. Se corrigió a mano el caso 42 en prod.
- **Umbrales calibrables** en Configuración › Normativas (`app_config`
  global, clave `acumetria.umbrales`; solo se guarda lo que difiere de
  fábrica). El gap del Rinne **sigue en 15 dB** por decisión del docente,
  aunque la BSA da 17,5-30 dB: la literatura se muestra junto al campo para
  que él lo calibre. Un cambio vale para los casos que se guarden después,
  no reescribe los guardados.
- **Bibliografía › Acumetría**: BSA 2022 (leída completa), Kelly 2018,
  Ungar 2021 y Stankiewicz 1979 (por su resumen), y la tabla de resultados
  esperados según el tipo de pérdida, con los cuadros del generador.
- **`case_import.php`** no aplicaba la proyección de reflejos, SISI, decay,
  LDL ni logoaudiometría: un caso importado quedaba con los reflejos
  ausentes aunque el audiograma fuera normal. Ahora
  `CaseForm::completarConProyeccion()` hace lo de `profile-preview.js`
  (solo donde el JSON no trae nada) antes de `fromPost`, incluido el tipo
  de ABR y EOA, que antes había que declarar.

## Dashboard: rápido y en datos que se entienden (2026-10-09)

El dashboard es donde aterriza el docente al entrar desde Moodle, y cargaba
`action_logs` entero (113 mil filas en producción) en cada visita para
mostrar "bloques", "delta promedio", "pausas largas" y barras de colores por
acción. Ahora:

- **Vista general** sale de las atenciones (decenas de filas), la técnica
  guardada y dos consultas chicas (preguntas, informes): cifras de la
  semana, **atendiendo ahora** (atenciones abiertas, para destrabar en el
  laboratorio), últimas atenciones cerradas, alumnos y pacientes (los 15 más
  recientes; el resto con un botón). El curso se muestra por su código.
- **Una cita**: una tarjeta por alumno con tiempo con el paciente,
  preguntas, técnica, informes, evolución y **cuánto usó cada equipo**
  (`AlumnoIndicadores::usoEquipos`: audiómetro e impedanciómetro, que son
  lo único que registra acción por acción). Lee solo las acciones de esa
  cita (`DashboardDatos::logsDeCita`, con LIKE sobre el JSON). Las acciones
  crudas quedan plegadas al final.
- Cerrar / reactivar / eliminar resultado / referencia siguen igual.
  Eliminar ya no lee todo el historial del alumno, y ahora solo actúa sobre
  alumnos que ese docente puede ver (antes las tarjetas de una cita podían
  mostrar alumnos de otro curso).

Medido en la copia de prueba (68 mil filas): vista general 1,75 s → 0,08 s;
una cita 0,83 s → 0,13 s.

## Mis pacientes del alumno: cómo va, en palabras de alumno (2026-10-09)

`student/mis_pacientes.php` mostraba por atención "Bloques", "Delta prom." y
"Pausas largas" (métricas del registro de acciones que ni el docente sabía
leer) y para eso leía el registro entero del alumno en cada visita. Ahora:

- **Cómo vas**: pacientes atendidos, tu técnica de audiometría y cuánto
  subiste, tiempo por paciente, preguntas al paciente, informes entregados
  y comentarios de tu docente.
- **Objetivos de tu curso**, si el docente escribió alguno: cada uno con ✓
  si ya lo logró y "llevas X" si no. Decidido mostrarlos: los objetivos son
  para guiar al alumno; un objetivo que el docente no quiera mostrar se deja
  sin indicador o no se escribe ahí.
- **Tu técnica atención por atención** y **En qué fijarte** (los pasos que
  más se le pasan): mismas vistas que la ficha del docente
  (`views/indicadores/tecnica.php`, estilos en `css/indicadores.css`).
- Cada paciente es una tarjeta (en el celular la tabla no se leía) con
  tiempo, preguntas, técnica, informes, "Tu docente comentó" y
  felicitación / sugerencia de mejora.
- `atencion.php` perdió la tarjeta "Comportamiento" (bloques, delta, pausas)
  y la lectura del registro; "Datos de la atención" dice el tiempo con el
  paciente y cuántas preguntas le hizo. Se sacaron "Inicio real" y "Cerrada"
  como horas de reloj: venían en UTC (3 h corridas).

Ninguna de las dos páginas lee ya `action_logs` completo.

## Avance del curso y objetivos de aprendizaje (2026-10-09)

Pestaña **Avance** en la página del curso (`courses.php?tab=avance`, entre
Resumen y Personas). Resumen sigue siendo la logística (checklist, próximas
citas); Avance es cómo van los alumnos.

- **Objetivos de aprendizaje**: el texto lo escribe el docente (el sistema
  no propone objetivos: el contenido docente es suyo). Cada uno se puede
  atar a un indicador que la app ya mide con una meta (mínimo o máximo
  según el indicador): atenciones cerradas, técnica de audiometría
  (promedio o la última), informes (total o por examen), práctica libre,
  preguntas al paciente, duración típica, felicitaciones, sugerencias de
  mejora. Sin indicador, el objetivo solo se lista. Se ordenan con ▲▼.
  Tabla `course_objectives` (nace con "Aplicar schema.sql"; sin ella la
  pestaña avisa y el resto funciona).
- **Un alumno sin datos no falla**: sin audiometrías, la meta de técnica
  queda "sin datos", ni a favor ni en contra. Con 0 atenciones sí falla
  "atenciones ≥ 3": cero es un dato.
- **Cifras del curso**: alumnos con atenciones, atenciones cerradas,
  técnica del curso con su tendencia (todas las audiometrías en orden de
  fecha), informes, % de objetivos cumplidos.
- **Necesitan atención**: sin atenciones cerradas, sin cerrar una hace 14
  días, técnica bajo 60 % o bajando 10 puntos o más.
- **Lo que más le cuesta al curso**: cuenta ALUMNOS, no atenciones, y un
  alumno cuenta si falló el paso en la mayoría de sus audiometrías (un
  error de la primera semana no lo deja marcado para siempre).
- **Semana a semana** (atenciones cerradas y técnica promedio) y la tabla
  alumnos × objetivos (✓ / ✗ / —).
- Todo acotado al curso por `appointments.course_id`; la práctica libre
  entra en la técnica y se cuenta aparte en atenciones.

Cálculo en `src/CourseAvance.php` (tests en `tests/test_course_avance.php`).

**Sin la lectura gigante (mismo día).** Medido con el volumen real del curso
de Audiología (~68 mil filas del audiómetro, 10 MB), Avance tardaba 11,5 s y
70 MB: leía todos los registros y los decodificaba una vez por atención.
Ahora la técnica de una atención **cerrada** se calcula una vez y se guarda
(`audiometria_tecnica_cache`, `AudiometriaTecnica::deAtenciones`); la clave
incluye `CACHE_VERSION`, los parámetros de técnica del curso, la ficha y la
atención, así que reabrir/cerrar, editar el caso o cambiar los parámetros la
recalcula sola. **Si cambian las reglas de la técnica, subir
`CACHE_VERSION`.** Lo que falta se calcula leyendo cada alumno una vez, de a
fila y decodificando solo sus citas. Resultado: 0,03 s y 8 MB con la caché
llena; ~2 s la primera vez. Lo aprovechan también la ficha del alumno, Ver
atención, el portal del alumno y launch.php. La ficha del alumno arma el
registro técnico (que sí necesita todas las filas) solo al pedirlo
(`?registro=1`).

**Duración promedio de una atención del curso**, con su tendencia y por
semana. No cuenta atenciones de más de 3 h (`CourseAvance::DURACION_MAX_S`):
quedaron abiertas y no dicen cuánto demoró el alumno.

## Ficha del alumno: indicadores en vez del registro de acciones (2026-10-09)

`admin/student.php` abría con una tabla de contadores técnicos y terminaba
con las últimas 30 acciones en crudo (`audio_stim_button` y su JSON): al
docente no le decía cómo va el alumno. Ahora:

- **Indicadores arriba**: atenciones cerradas, técnica de audiometría
  (promedio y cuántos puntos subió o bajó de la primera mitad de sus
  audiometrías a la segunda), informes entregados por examen, duración
  típica (mediana: una atención olvidada abierta no la arrastra), preguntas
  al paciente por atención (turnos del alumno en el chat), práctica libre y
  trato al paciente (felicitaciones / sugerencias de mejora).
- **Técnica en el tiempo**: un punto por audiometría sobre las bandas
  85/60 %, cada punto lleva a la atención; los de práctica libre van huecos.
- **Lo que más le cuesta**: los pasos de la técnica que no cumplió, sumados
  entre atenciones ("Se parte por el oído mejor: 2 de 6"). Una regla que se
  evalúa por oído cuenta una vez por atención (falló si falló en uno).
  Cálculo en `src/AlumnoIndicadores.php`, con tests.
- Tabla de atenciones más corta (sin bloques, delta, pausas, hora real):
  fecha, paciente, estado, duración, preguntas, técnica, exámenes, nota.
- Bandeja como notas con el color del tipo.
- **El registro técnico no se borró**: ritmo de trabajo, evolución por
  semana, acciones por tipo, las últimas 30 y las descargas CSV quedan en
  una sección plegada al final.

## Cursos: lista en tarjetas, módulos en mosaicos, tablero ordenado (2026-10-09)

Primera vez que la página de cursos se vio en un navegador (el rediseño del
2026-09-12 solo pasó `php -l`): con PHP 7.4 en podman, la estructura real de
los dos cursos (grupos, módulos, cantidades) y alumnos inventados. Lo que se
vio y se cambió:

- **Lista**: una tarjeta por curso en vez de la tabla, con los boxes que usa
  (Audiología, Electrofisiología), los docentes y cuántos alumnos, grupos y
  módulos tiene. Crear curso es la última tarjeta, no una card arriba.
- **Módulos**: cada módulo es un mosaico que se marca entero. Antes el
  checkbox quedaba a media celda, lejos de su nombre (el `input` global es
  `width:100%`).
- **Personas**: el formulario de renombrar grupo se veía siempre debajo del
  título (el `hidden` perdía contra `.inline`). Encabezado de columna con el
  número en una burbuja, la tarjeta del alumno en dos líneas (usuario y
  cifras) y la barra de arriba en una sola fila.
- **Pruebas** va abierta: plegada era una tarjeta vacía.
- **Arreglos globales**: `[hidden] { display:none !important }` en `base.css`
  (cualquier regla con `display` le ganaba al atributo: ya había mordido dos
  veces en el mismo día) y `.input--narrow` con `!important` (`.input` va
  más abajo y lo dejaba al 100%; también afectaba al UMD del editor de
  casos).

## Fichas clínicas como carpetas (2026-10-09)

La biblioteca de fichas (`admin/patients.php`) pasó de una fila de pastillas
sobre una tabla a un explorador de carpetas:

- **Inicio**: las carpetas como tarjetas (cuántas fichas, los primeros
  nombres, cuántas en agenda o incompletas), agrupadas por tema. El buscador
  del inicio busca en todas las fichas y cambia las tarjetas por la tabla.
- **Dentro de una carpeta**: ruta arriba (Fichas clínicas › ABR › título),
  explorador al costado y la tabla de siempre. "Todas las fichas" y
  "Archivadas" muestran la tabla con un encabezado por carpeta.
- **El tema sale del nombre** («ABR 2 · Recién nacido con hipoacusia»: tema
  ABR, orden 2), no de otra tabla: las carpetas siguen planas y renombrar
  basta para reordenar. Sin « · », la carpeta va en "Otras carpetas".
- Se arregló de paso la barra de acciones en tanda, que se veía siempre con
  "0 seleccionada(s)" (su `display:flex` le ganaba a `hidden`).

Las carpetas iniciales las armó Claude desde la consola remota mirando cada
caso (audiograma, ABR/EOA, perfil neural, anamnesis): ABR 1-4 (RN que pasa,
RN con hipoacusia, neuropatía, adulto coclear/retrococlear), Audiología 1-2
(conductiva, sensorioneural) y Revisar (caso de prueba, RN duplicados; la
copia vieja de los 8 RN quedó archivada).

## Consola remota: Claude con acceso a la base viva, por token temporal (2026-10-09)

Para diagnosticar y arreglar en producción sin pasarle la contraseña a nadie.
Cómo se usa: [consola_remota.md](consola_remota.md).
El admin genera un token en **Datos e IA → Consola remota**
(`admin/consola.php`) y lo guarda en su terminal con
`scripts/labsim_token.sh lsc_...` (queda en `~/.config/labsim/consola.env`,
permisos 600). Claude lo usa con `scripts/consola.py`, que lee ese archivo y
habla con `api/consola.php`. Así el token no pasa por el chat. Al terminar,
Claude lo corta con `consola.py revocar` (revoca y borra el archivo); el
botón Revocar del panel hace lo mismo.

Decidido con el docente:

- **SQL libre, escritura incluida, sin enmascarar datos.** No hay lista
  blanca ni modo de solo lectura: el acceso es para ordenar y arreglar, no
  solo para mirar. El explorador de `database.php` sigue siendo el de solo
  lectura.
- **Token por sesión de trabajo, no permanente.** Dura 1 a 72 h (4 por
  defecto), se revoca desde la misma página y en la base queda solo el
  sha256: el token en claro se muestra una vez. Solo un admin completo lo
  genera.
- **Todo queda registrado** en `consola_consultas` (SQL, filas, cambios,
  error, IP), visible en la misma página. Crear y revocar tokens va además
  a la Auditoría.
- **`script` va en una transacción**: varias sentencias entran todas o
  ninguna. `backup` hace la misma copia que el botón de Base de datos, para
  usar antes de un cambio grande. `archivos`/`leer` ven solo `data/`
  (informes, tickets, backups; los `.gz` vienen descomprimidos); nada fuera
  de ahí, ni `config/`.
- **Las tablas se crean con "Aplicar schema.sql"**, no desde el endpoint:
  una migración corrida desde un endpoint ya tumbó los informes en
  producción. Sin las tablas, la API responde 503 y el panel avisa.

Probado de punta a punta en `php:7.4-cli` (lectura, escritura con
parámetros, script que falla y vuelve atrás entero, backup, `.gz`, `../`
rechazado, token falso y revocado rechazados, página del panel).

## Práctica deliberada: pacientes para practicar cuando el alumno quiera (2026-10-08)

Hasta ahora el alumno solo veía los pacientes que el docente le citaba para
los prácticos. Ahora cada curso tiene una **lista de práctica** (pestaña
"Práctica" del curso en el panel) y el alumno la abre en la app con el botón
"Práctica libre" de la agenda, en el laboratorio o en su casa.

Decidido con el docente:

- **Intentos ilimitados y separados.** Cada vez que el alumno abre un
  paciente de la lista es un intento nuevo, con su evolución, informes,
  chat y % de técnica propios. Si dejó uno a medias (la app se cerró), el
  botón dice "Retomar" y vuelve a ese mismo, no abre otro.
- **Ficha de estudio al cerrar, por paciente.** Una casilla por paciente de
  la lista: si está marcada, el alumno puede bajar la ficha de estudio del
  caso (la misma de `case_sheet_pdf.php?modo=estudio`) desde su último
  intento cerrado (agenda en modo práctica, Mis pacientes, portal web). Vale
  lo que diga la casilla ahora, también para intentos viejos.
- **Estadística aparte.** Los intentos no entran a la agenda, a los choques
  de horario, a las rondas del caso en Fichas Clínicas, al tablero del curso
  (salvo un contador "N prácticas"), al dashboard ni al resumen de
  `launch.php`. En la ficha del alumno (`student.php`) van en su propia
  tabla.

Cómo está hecho: cada intento es **una cita propia** en `appointments`, con
`practice_id` (la fila de `practice_cases`), asignada al alumno, con la fecha
y hora en que la abrió. Así atención, informes, chat, técnica y OIRS
funcionan sin un camino aparte. El costo es que toda vista de prácticos
filtra `Practica::sinPractica()`; una consulta nueva sobre `appointments`
tiene que decidir de qué lado está. La historia clínica tampoco se mezcla:
en un práctico no aparecen las evoluciones de los intentos del mismo
paciente, ni al revés (ficha de la app, `student/atencion.php`, sesiones
anteriores del ABR).

Descartado: reusar las citas "todo el curso" sin fecha. `attendances` es
UNIQUE por (cita, alumno), así que una sola cita no admite intentos
repetidos, y una cita sin fecha el alumno no la ve.

La migración corre sola (`Practica::listo()`, nunca lanza; si falla, todo
sigue como antes de la práctica) y también está en "Aplicar schema". Quitar
un paciente de la lista lo desactiva, no lo borra: sus intentos siguen
apuntando a esa fila.

## SISI: el paciente responde a las subidas de intensidad (2026-09-24)

Reporte de prueba en clase: el paciente decía "sí" una sola vez y después
nada. El motor (`response_sisi`) solo miraba el encendido del tono: sorteaba el % SISI
al prender el tono y las subidas de intensidad no llegaban a la prueba.

Ahora, con la instrucción `cambie_de_volumen` y el tono portador sonando,
cada subida de intensidad del canal del tono es un incremento:
- 5 dB o más (familiarización): lo nota siempre, SISI positivo o negativo.
- 1 dB (la prueba): lo nota con el % SISI del caso.
- 3 dB (el otro paso del equipo): interpolado entre el % y 100.
- Bajar (volver al portador): no se responde.
- Portador bajo el umbral aéreo de ese oído: no oye ningún incremento.
- Prender el tono no cuenta como incremento.

El paciente no sabe si está en familiarización o en prueba (así se le
instruye en la clínica), por eso no hay modo: decide el tamaño del salto.
Tests en `tests/test_sisi.py`. Sin probar en la app real.

## Build más liviano y arranque más rápido (explorado 2026-09-24; hecho 2026-09-25)

**Hecho (2026-09-25): 431 -> 394 MB en Linux**, con `prune_qt()` en
`LabSim.spec`. Salen el tema GTK con toda su cadena (GTK3, cairo, pango,
harfbuzz, libxml2, atk, epoxy...), Qt6Pdf, el teclado virtual, eglfs/linuxfb/
vnc/minimal/offscreen/vkkhrdisplay, los imageformats sobrantes y las 124
traducciones (la app no instala ningún QTranslator). La exploración de abajo
se equivocó en dos cosas:
- QtQuick/Qml **no** se puede sacar: lo importa `libffmpegmediaplugin`, el
  audio del audiómetro.
- La segunda ICU (v78, ~38 MB) se creyó que la usaba `_sqlite3` y se dejó.
  No era así (ver abajo, "Tercera pasada").
- `qwebp` **no** es sobrante: `OtoscopiaPhoto.php` guarda las fotos en WebP
  cuando el servidor tiene `imagewebp`. Sin el plugin, a los alumnos les
  llegaban los bytes pero `QPixmap` quedaba nulo y el otoscopio en negro
  (2026-10-08). Volvió al build.

Se mantiene el plugin wayland (la distro del kiosko puede no tener
XWayland) y, en Windows, `opengl32sw.dll` (OpenGL por software para equipos
sin driver de video).

`prune_qt` solo poda lo que colgaba de un plugin sacado y que ya nadie
importa, así que no toca libs que Qt abre con dlopen (FFmpeg, OpenSSL). Al
final verifica que nada de lo que queda importe algo sacado y, si pasa,
corta el build. Los symlinks que COLLECT deja
colgando en `_internal/` se borran después. Verificado: `ldd` sin
dependencias rotas y arranque en xcb y en wayland. En Windows los patrones
son los mismos (`qpdf.dll`, `Qt6Pdf.dll`...) pero no se midió.

Medido sobre el build Linux (`dist/LabSim`, 431 MB) y con `-X importtime`.

**Tamaño (~90 MB recortables, solo en `LabSim.spec`, sin tocar código):**
PyInstaller mete todos los plugins de Qt y cada uno arrastra sus libs.
- Tema GTK (`plugins/platformthemes/libqgtk3.so`) -> GTK3, cairo, pango,
  harfbuzz, libxml2, glycin y una segunda ICU (v78, además de la 73 de
  PySide6): ~60 MB. No se usa: la app fuerza Fusion claro.
- QtQuick/Qml/QmlModels/VirtualKeyboard (~17 MB): los arrastra
  `platforminputcontexts/libqtvirtualkeyboardplugin.so`. Todo es Widgets.
- Qt6Pdf (~4,5 MB): lo arrastra `imageformats/libqpdf.so`.
- Plataformas wayland/eglfs/vnc/linuxfb + egldeviceintegrations (~3 MB):
  en Linux basta xcb.
- `translations/` (124 .qm, ~7 MB): a lo sumo las de español.
- imageformats tiff/webp/icns/tga/wbmp (~1,5 MB): bastan jpeg/svg/ico.

NO sacar: QtMultimedia + FFmpeg (audio del audiómetro), QtNetwork (lo pide
audio_player), QtOpenGL/QtSvg/QtTest (pyqtgraph los importa al cargar).
Probar después que la app instalada arranque y que suene el audio.

Windows: mismo criterio pero sin GTK; revisar Qt6Quick/Qml/Pdf,
traducciones y `opengl32sw.dll` (~20 MB). No medido: el build sale del
runner (bajar el artefacto para ver).

**Hecho (2026-09-25): scipy fuera de la app (build Linux 394 -> 319 MB,
`import main` 2,07 -> 1,20 s).** (El commit dijo "3,7 -> 0,95 s": el 0,95
estaba mal medido, corriendo desde `src/` el import se cortaba en
`DebugMkg`, que busca `resources/` relativo al cwd. Medir desde la raíz con
`PYTHONPATH=src`. El 3,7 s de la exploración era con caché fría.) Solo se usaban `butter`, `sosfiltfilt`, `filtfilt`
(ABR/VEMP), `gaussian_filter1d` (abr/smooth.py) y `scipy.stats.ncf` (sorteo
FSP), pero el paquete entero pesaba 41 MB + 30 MB de `scipy.libs` y
`import scipy.signal` tardaba 2,1 s al arrancar (cargaba stats/interpolate/
optimize/ndimage). Se descartó importarlo dentro de las funciones: ahorraba
el arranque pero no el tamaño.

Reemplazo en `src/core/dsp.py`, numpy puro:
- Butterworth con el mismo diseño que scipy (prototipo + bilineal con
  prewarp), en secciones como SOS; `filtfilt` con el mismo relleno impar y
  las mismas condiciones iniciales de régimen. Cada sección no se recorre
  muestra a muestra: su respuesta al impulso sale cerrada de los polos y se
  convoluciona por FFT (recortar la respuesta al largo de la señal es exacto
  para esas muestras). Todo escrito en factores `(p - c)`, `(1 - p)` sin
  restas de números parecidos, porque con cortes chicos los polos quedan a
  1e-4 de z=1. Resultado: igual que `sosfiltfilt` hasta ~1e-12 en los
  rangos que usa la app, y ~2x más rápido (núcleo cacheado por filtro y
  largo). VEMP usaba la forma (b, a) de scipy, que era la imprecisa (1e-5
  relativo); ahora sale como SOS.
- `gaussian_filter1d`: mismo núcleo y borde 'reflect' (= 'symmetric').
- FSP: `ncf.rvs` de scipy es literalmente `rng.noncentral_f`; se llama
  directo con el mismo generador, así que da el mismo número.
Comparado con HEAD: curvas ABR, FSP y VEMP iguales hasta 2e-12.
`tests/test_dsp.py` compara contra scipy cuando está instalado.

`LabSim.spec` excluye scipy: si quedó instalado en el entorno, pyqtgraph lo
arrastraría (solo lo usa en `affineSlice` con orden > 1, que no se llama).

**Tercera pasada (2026-09-25): 319 -> 240 MB, `import main` 1,20 -> 0,89 s.**
Todo en `LabSim.spec` salvo lo último:
- **ICU 78 fuera (~38 MB).** Nadie la carga. La pide la `libsqlite3` del
  env conda, pero PyInstaller empaqueta la de `/usr/lib`, que no usa ICU
  (`_sqlite3` tiene RPATH `$ORIGIN/../..` y resuelve a esa). El chequeo de
  `prune_qt` la daba por necesaria porque `get_imports()` en Linux es
  `ldd`: transitivo y resuelto contra el env de build, no contra el dist.
  Ahora el chequeo lee solo el NEEDED directo de cada lib empaquetada
  (`objdump -p`), que es lo que de verdad se carga. Si algún día entra la
  libsqlite3 de conda, el chequeo corta el build.
- **`strip --strip-debug` (~40 MB)** en `libpython3*.so` (venía con info de
  debug: 29 de sus 34 MB) y `lib-dynload/*.so`. Solo esos: el `strip=True`
  de PyInstaller pasa por todo y puede romper las libs de `numpy.libs`
  (retocadas con patchelf).
- **setuptools fuera (~160 ms de arranque).** urllib3 prueba
  `from backports import zstd` (opcional; en 3.14 usa `compression.zstd`) y
  el hook de PyInstaller para `backports` lo resuelve en el `_vendor` de
  setuptools. Entraba setuptools entero más un runtime hook que lo importa
  en cada arranque. En `excludes` no sirve (el alias del hook choca con
  "already imported as ExcludedModule"): se filtra de `a.pure`, `a.datas`
  y `a.scripts` después del análisis.
- **Módulos de examen en diferido** (`src/main.py`). ABR, AABR, OAE, VEMP,
  Z, audiómetro y logoaudiometría traen numpy y pyqtgraph (~0,4 s) y solo
  se usan en `load_sub_windows`, después del login. Se importan ahí, y
  `_precargar_modulos()` los carga con un `QTimer.singleShot(0)` apenas se
  muestra la ventana, mientras el alumno escribe usuario y clave: el login
  no aparece más tarde ni el post-login se hace más lento.
Verificado: sin libs faltantes (`ldd` con el LD_LIBRARY_PATH del bundle),
el binario arranca y se queda en el login (con el plugin offscreen puesto a
mano solo para la prueba), y los 7 módulos siguen en el PYZ.

Quedan (no se tocan): OpenBLAS de numpy (27 MB, numpy viene enlazado a
eso), FFmpeg y QtQuick/Qml (audio), QtOpenGL (pyqtgraph lo importa al
cargar), requests (~0,1 s, lo usa el login).

**Red antes de mostrar la ventana (sin decidir).** Lo que más tarda ahora
en el arranque no son imports: `main` hace a nivel de módulo el pedido del
layout al backend (`fetch_layout`, ~0,5 s, timeout 5 s; con caché ya hay
un reintento en background) y, en el build congelado, `__main__` consulta
GitHub Releases por actualizaciones antes de crear la ventana (~0,5-0,8 s,
timeout 5 s). Con red lenta son varios segundos de nada en pantalla.

## Actualización obligatoria en el kiosko (2026-09-25)

En el laboratorio una versión vieja es una versión rota: la actualización
es lo que funciona. Antes el kiosko actualizaba sin preguntar, pero si la
consulta a GitHub o la instalación fallaban abría la versión vieja sin
avisar, y solo miraba al arrancar. Ahora (`core/actualizacion_kiosko.py`,
solo con `LABSIM_KIOSKO=1` y build congelado):
- **Al abrir no se muestra LabSim hasta confirmar que está al día.** Si
  hay versión nueva se instala; si no se puede consultar o la instalación
  falla, queda la pantalla "Actualizando LabSim" reintentando (10, 20, 40,
  60 y después cada 120 s). Decisión del usuario: sin internet la app
  tampoco sirve (el login necesita el backend), así que bloquear no quita
  nada.
- **Con la app abierta se mira cada 30 min.** Sin sesión iniciada se
  actualiza en el momento; con un alumno atendiendo, al cerrar sesión
  (nunca a mitad de una atención; la sesión igual vence por inactividad).
  Si la red se corta con la app abierta se sigue trabajando.
- `LABSIM_AUTO_UPDATE=1` fuera del kiosko queda como antes: sin preguntar,
  y si falla abre la versión actual.

**Límite de GitHub.** La API sin autenticar deja 60 consultas por hora por
IP y todo el laboratorio sale por la misma. Con consultas al abrir y cada
media hora, unas 30 máquinas lo agotan, y con el bloqueo estricto el
laboratorio quedaría parado. Un ETag no sirve: el 304 no descuenta solo en
consultas autenticadas (medido: 51 -> 50).

La lista la guarda el **backend** (`AppReleases.php`, `api/app_releases.php`,
anónimo como `layout.php`): consulta a GitHub una vez cada 12 h por todos
los clientes (con el cache vencido un `flock` hace que consulte uno solo),
filtra las `pyinstaller-v*` y deja los campos que usa el updater. Cada
10 min era de más: las versiones salen pocas veces y las publica el mismo
admin, así que además se consulta al momento con "Consultar ahora" en
`admin/versiones.php` y al aplicar el schema (lo que se hace tras cada
despliegue). Una versión nueva no llega a los equipos hasta la próxima
consulta. Si GitHub no responde sirve la guardada mientras tenga menos
de 24 h; más vieja contesta 503, porque el cliente la tomaría por buena.
`admin/versiones.php` muestra la lista guardada y qué archivos tiene cada
versión: sin instalador de Windows = falló el build de Windows.

Abajo muestra los **equipos**: la app manda un bloque `equipo` con el login
(`core/equipo.py`: id, nombre, SO, versión, si es build o código) y el
backend guarda el último ingreso de cada uno (`Equipos.php`, tabla
`app_equipos`, se crea sola). Va en el login y no en `app_releases.php`
porque ese es anónimo: cualquiera podría llenar la tabla. La clave es un
hash del machine-id / MachineGuid y no el hostname, porque las máquinas del
laboratorio salen de la misma imagen. El estado se calcula contra la lista
guardada: al día, N versiones atrás, o "no publicada" si la versión no está
en la lista (build de prueba o lista sin actualizar). Se
guarda solo la información, no los paquetes: las descargas de GitHub no
tienen ese límite, y 100+ MB por versión no caben en el hosting. Encaja con
la regla de arriba: el backend es lo único que la app necesita sí o sí.

Si el backend no responde (o todavía no tiene el endpoint desplegado), el
cliente cae a GitHub directo: "¿estoy al día?" se pregunta al feed Atom (`releases.atom`, página web, sin ese límite; trae
las 10 más nuevas, sin assets): si la última es la local y la instalación
ya está verificada (`.install_verified`), no se toca la API. La API se
consulta solo cuando hay versión nueva (una vez por máquina y release) o
si el feed falla. `check_for_update(estricto=True)` levanta
`UpdateCheckError` en vez de confundir "no pude consultar" (incluido el
límite agotado, que GitHub contesta con 403) con "no hay nada nuevo".
Además la API se pide con `per_page=100`: por defecto trae 30 y las
releases viejas se guardan a propósito (cadena de updates).

Probado con el build en kiosko y offscreen: al día pasa a la ventana sin
gastar consultas de la API; con la red cortada queda en la pantalla de
actualización. No probado: una actualización real de punta a punta con
esta versión (la primera release que la lleve se instala con el código
viejo).

## Modo laboratorio (kiosko) y preferencias del alumno (2026-09-24)

- `LABSIM_KIOSKO=1` (variable de entorno del equipo, se lee solo en
  `src/core/kiosko.py`). Solo Linux: el laboratorio corre una distro
  propia; en Windows/macOS la variable no hace nada.
  Hace tres cosas: actualiza obligatoriamente (ver "Actualización
  obligatoria en el kiosko"), aplica el "mouse para zurdos"
  del alumno dentro de LabSim, y deja la ventana a pantalla completa sin
  botones de ventana ni forma de cerrarla (Alt+F4 tampoco); solo un
  docente logueado ve el botón de cerrar. `LABSIM_AUTO_UPDATE=1` sigue funcionando
  solo para la actualización.
- Preferencias en la cuenta (`users.prefs`, `UserPrefs.php`,
  `api/my_prefs.php`), llegan con el login: atajos de teclado propios y
  mouse para zurdos. Botón "Configuración" en la barra de acciones.
- Atajos (`src/core/atajos.py`): con el controlador LabSim conectado
  mandan las teclas del firmware (no se pueden cambiar); sin él, las del
  alumno sobre las por defecto (W sube / S baja). Mantener los ids iguales
  a `UserPrefs::ACCIONES`.
- Decisión: los atajos personales se aplican en cualquier equipo; el mouse
  para zurdos solo en kiosko, porque en un equipo propio el alumno lo tiene
  en el sistema y LabSim lo volvería a invertir.
- Apagado del equipo (Linux: `apagar.sh`, systemd): SIGTERM ya no mata la
  app al instante. `kiosko.atender_apagado` la cierra como con la X (sube
  informes y logs, para hilos) aunque no haya docente; una guardia sale a
  los 12 s pase lo que pase (apagar.sh espera 15). Solo en kiosko.
  Probado con `kill -TERM` sin sesión: sale en ~0,5 s. Falta probarlo con
  un alumno atendiendo.
- [ ] Probar en Windows real la detección del controlador (registro +
  cfgmgr32).
- [ ] Probar en el kiosko (Linux) el mouse para zurdos sobre ABR/VEMP (menú
  contextual de pyqtgraph).

## Informes de examen: guardado automático (2026-09-24, sin probar en la app real)

- **Causa de los ABR que no llegaban**: en la app instalada no existe
  `resources/local_cache/abr/temp` (`local_cache` está en `.gitignore`, el
  build del CI no la trae). El JPEG no se escribía, sin error, y la subida
  reventaba al abrir el archivo: el informe entero se perdía. Ahora se crea
  la carpeta y una imagen que falte no tira abajo el informe.
- `src/core/report_autosave.py`: cada 30 s sube lo que cambió de ABR, AABR,
  EOA, VEMP y Otoscopia; también al esconder el módulo y al cerrar la app o
  la sesión con la atención abierta. Contrato: `report_job()` en cada módulo.
- Atender a otro paciente con una atención real abierta ahora avisa y no
  deja: antes vaciaba los módulos sin subir nada.
- Retomar la atención recupera el ABR/ECochG guardado (`api/my_report.php`).
- [x] Recuperar al retomar también EOA, VEMP, AABR y Otoscopia
  (`restore_report` en cada módulo, lo reparte `ReportAutosave.recuperar`).
  VEMP ahora guarda el trazo de cada curva (`traza`, `ajustes`,
  `emg_suma`); un informe VEMP de antes de esto no trae trazo y sus curvas
  no se pueden redibujar. EOA recupera los resultados por prueba y oído,
  no los gráficos (las capturas ya están en el servidor).
- [ ] Subir al servidor: `api/my_report.php` (nuevo), `api/my_patient_reports.php`
  (hoy da 404 en producción) y `api/report_upload.php` (sin revisión).
- **Atención cerrada = congelada** (pedido 2026-09-24): ningún informe se
  vuelve a subir después de 'atendido' (report_upload.php 409 para todos;
  se borró ReportRevision). Las sesiones anteriores del ABR y "Mis
  pacientes → Exámenes → Ver en el ABR" son solo lectura. El PDF se ve
  solo en la web (portal del alumno / perfil del alumno para el docente).

## VEMP v2: probar en la app real (pendiente)

`src/vemp/` se rehizo entero (2026-09-12). Lo anterior se borró: no quedó
nada de `VEMP_generator_v1.py` ni de los `Vemp*.py` viejos. Lo que hay
ahora, y por qué:

- **Se promedian barridos de verdad** (`engine.MotorVemp.lote`). Antes había
  una curva objetivo y un factor de crecimiento que la iba revelando: la
  promediación era una animación. Ahora cada tick genera barridos, el equipo
  acepta o rechaza cada uno y la curva es el promedio acumulado de los
  aceptados; el ruido baja con la raíz de N porque se promedia, no porque se
  lo multiplique por un número.
- **La amplitud que compara es la CORREGIDA** (pico-pico / EMG rectificado,
  `session.Registro.p2p_corregida`). La cruda depende de cuánto contrajo el
  paciente, así que la asimetría de Jongkees se calcula con la corregida.
- **Con el músculo fuera de banda no entra ningún barrido**: el registro no
  avanza y se corta solo a los 8 ticks (`TICKS_SIN_AVANCE`). Antes avanzaba
  igual, sucio.
- **Vía ósea**: el módulo lee el gap 500/1000 Hz del audiograma del MISMO
  caso (`patient._gap_audiograma`, sobre `Aerea_mkg`/`Osea_mkg`), así que una
  conductiva apaga el VEMP aéreo y el vibrador lo recupera. La ventaja del
  vibrador (`protocol.OSEO_VENTAJA_DB = 15`) es un valor declarado, no
  normativo.
- **Sintonía frecuencial**: 500/750/1000 Hz, y un umbral muy bajo
  (`patient.UMBRAL_SINTONIA_INVERTIDA = 55`) invierte la sintonía y sube la
  amplitud por encima de la normativa.
- **Fatiga y recuperación del músculo**: sostener la contracción baja el EMG
  (`MANIOBRAS[...][2]`) y descansar entre curvas lo recupera al doble de esa
  velocidad (`RECUPERACION`).
- **Se marca haciendo clic en la curva** con el pico elegido en la barra, y
  la marca se pega al extremo de la polaridad correcta
  (`Registro.pico_cercano`). Los cursores A/A' y las celdas clicables de la
  tabla no existen más.
- El contrato con el backend NO se tocó: mismo `cases.data['VEMP']`, mismo
  `upload_report(appointment_id, 'VEMP', ...)`. `ReportPdfBuilder` ahora
  además imprime la p-p corregida por curva y el bloque de umbral.

Decisiones tomadas acá (no hay de dónde sacarlas):
- Escala del óseo en dB FL, 20-75, propia y separada de la aérea (dB SPL,
  50-125): el caso guarda un solo umbral, que es el aéreo.
- Tolerancia de la banda de picos del gráfico: `traces.ANCHO_BANDA_MS = 2`,
  declarada, porque el JSON normativo no trae desviación estándar por pico.
- El mVEMP queda con la normativa que ya tenía (experimental, la misma tabla
  del JSON): no se inventaron valores nuevos.

Pendiente:
- [ ] **Correr el módulo en la app de verdad, con un caso del editor.** Lo
      ejecutado hasta acá es offscreen (venv con PySide6/pyqtgraph/scipy):
      los 16 tests de `tests/test_vemp.py`, el ciclo de vida completo
      (atender, registrar, pausar, borrar, cerrar) y las tres pestañas
      renderizadas a PNG. Falta verlo dentro del MDI de LabSim.
- [ ] Confirmar el PDF con un informe real subido desde la app.
- [ ] Umbral y sintonía en la ficha del docente: hoy el caso guarda UN
      umbral por subtipo y la frecuencia lo corre con una regla declarada
      (`patient._CORRIMIENTO_FREQ`). Si se quiere que el docente arme un
      hidrops con la sintonía corrida a mano, hay que agregarle campos a
      `_vemp.php` y a `CaseForm::parseVemp`.
- [ ] Impedancia de electrodos: no hay control (el motor no la usa). Si se
      agrega, entra como un campo más de `Ajustes`.

## Otoscopia: derivación + aprobación docente + fase por alumno

Ficha Otoscopia (case_create.php, antes de Audiometría) construida como N
fases (sin selector de modo aparte: 1 sola fase ya ES "única"), cada una
con imagen OD + imagen OI + texto libre describiendo qué pasó desde la
fase anterior — vacío en fase 1. Dato guardado en `cases.data.Otoscopia`.

Dinámica pedagógica real (no implementada aún): el paciente NO es un estado
compartido igual para todos los alumnos — cada estudiante avanza su propia
fase de otoscopia según sus propias derivaciones aprobadas por el docente.
Ej: alumno atiende, hace otoscopia (fase 1), encuentra tapón de cerumen,
deriva a lavado; si el docente aprueba esa derivación, la próxima vez que
ESE alumno atienda a ese paciente ve la fase 2 (con el texto "se realizó un
lavado"); si no derivó o no fue aprobada, sigue viendo la fase 1. Si un
alumno solo llega hasta fase 2 aprobada y no hay fase 3, siempre ve la 2.

Hoy: todo alumno ve fase 1 fija (hardcodeado), no hay derivación ni revisión.

Pendiente:
- [ ] Derivación del estudiante: campo/acción al cerrar atención
      (`attendance_action.php`, action `atendido`) para redactar la
      derivación, separado de la nota general de atención.
- [ ] Bandeja docente de revisión: UI nueva donde el profesor ve
      derivaciones pendientes por alumno-paciente y aprueba/rechaza.
- [ ] Tabla de progreso por alumno-paciente: qué fase de otoscopia tiene
      aprobada CADA estudiante para CADA paciente (no existe hoy — nueva
      tabla, ej. `patient_student_progress` o similar).
- [ ] Motor de selección de fase en el lado alumno: qué fase se muestra al
      abrir la ficha del paciente según el progreso aprobado de ESE
      alumno, clamp a la última fase disponible si no hay más.
- [x] Vista de otoscopia en la app de escritorio: botón "Otoscopia" en
      Box Audiología (a la izquierda de Acumetría, ver Layout::APPS en
      labsim_backend/src/Layout.php)
      y src/audiometria/Otoscopia.py) -- muestra la imagen OD/OI lado a
      lado ("Otoscopio sin batería" si no hay imagen subida). Hoy siempre
      trae la fase 1 (índice 0, `FASE_FIJA` en Otoscopia.py) para todos los
      alumnos, ni el texto libre de cada fase se muestra todavía.
- [ ] Aplicar el motor de selección de fase (punto anterior) también acá:
      hoy `FASE_FIJA = 0` está hardcodeado en src/audiometria/Otoscopia.py.
      Mostrar además el texto libre de la fase actual (hoy no se pide ni
      se muestra en la app, solo las imágenes).
- [ ] Notificación al alumno al aprobar/rechazar su derivación (posible
      tipo nuevo en `inbox_messages`, mismo patrón que OirsEvaluator).
- [ ] Historial/auditoría de derivaciones: quién derivó, cuándo, quién
      aprobó/rechazó.
- [ ] Reglas de reintento: qué pasa si el docente rechaza (¿queda en la
      misma fase?, ¿puede el alumno volver a derivar la misma cita?).

## Voces de respuesta logoaudiometria (ListWords.py)

Bug: paciente "no responde" en logoaudiometria. Causa real: `create_word_response`
(lib/h_audio.py) arma el nombre de archivo como
`audio/LP_palacios_r_{sex}{number}_{name}.mp3`, usando `gender`/`id` reales
de la ficha del paciente. Solo existen grabadas las voces `feme1` y `feme2`
(`resources/audio/LP_palacios_r_feme{1,2}_*.mp3`) — no hay ninguna voz `male`
grabada, y ningun otro numero de id tiene voz asociada. Si el archivo no
existe, Qt/ffmpeg falla en silencio ("No existe el fichero o el directorio")
y no suena nada, dando la impresion de que el paciente no responde.

Fix temporal aplicado en `ListWords.la_super` (src/ListWords.py): se fuerza
siempre `gender="feme"` e `id=1`, ignorando el genero/id real del paciente,
para que siempre use una voz que sí existe.

Pendiente:
- [ ] Grabar voces `male1`/`male2` (set completo de palabras + `none1/2/3`).
- [ ] Decidir que representa realmente el numero de voz (¿variante de
      locutor, no el id de la ficha?) y mapear correctamente en vez de
      hardcodear a 1.
- [ ] Quitar el forzado temporal en `ListWords.la_super` una vez resuelto.

## Dilema de enmascaramiento: el motor lo ordena y lo acepta igual

`ResponseAudiometry._masking_calc` (src/audiometria/response.py) devuelve el
rango de ruido útil como `sorted([mkg_min, mkg_max])`. Cuando el mínimo
efectivo supera al máximo tolerable, ese `sorted` **invierte el rango en vez
de declararlo imposible**, y `_resolve_masked_threshold` lo trata como una
meseta válida: el paciente simulado entrega su umbral real y el alumno cree
haber enmascarado bien.

Clínicamente eso es el **dilema de enmascaramiento**: no existe un nivel de
ruido que enmascare al oído contrario sin cruzar de vuelta y tapar al oído
que se está midiendo. Es lo que pasa con gaps grandes bilaterales
(otoesclerosis bilateral, otitis media crónica bilateral): el caso NO se
puede resolver con auriculares supraaurales, y la salida real es el
inserto (que sube la atenuación interaural a ~70-85 dB) o informar el
umbral como no enmascarable.

Ejemplo reproducible: aéreo 60 / óseo 15 en ambos oídos, 1000 Hz.
```
mín = UAE - AI - UONE + UANE = 60 - 40 - 15 + 60 = 65 dB
máx = UOE + AI               = 15 + 40           = 55 dB
```
El rango sale `[65, 55]`, `sorted` lo entrega como `55 .. 65` y con
cualquier ruido en esa franja el motor responde el umbral real.

Hoy: el panel de depuración (DebugMkg) lo marca explícitamente
(`<<< DILEMA: la fórmula no deja rango válido (el motor lo invierte y lo
acepta igual)`), pero el motor sigue comportándose como antes. Se dejó así
a propósito: cambiarlo altera la respuesta de **todos** los casos con gap
grande bilateral que ya estén armados.

Pendiente (decisión pedagógica antes que técnica):
- [ ] Decidir qué debe pasar cuando no hay rango válido. Opciones:
      (a) dejarlo como está y que el panel sea el único que lo delate;
      (b) que el paciente deje de responder de forma consistente en toda la
          franja, para que el alumno vea que el umbral no se puede cerrar;
      (c) modelar el sobre-enmascaramiento como corrimiento gradual del
          umbral (como quedó la logoaudiometría en `CalculateLogo.get`), y
          que el dilema emerja solo sin necesidad de un caso especial.
- [ ] Si se elige (b) o (c): sacar el `sorted` de `_masking_calc` y revisar
      `_resolve_masked_threshold`, `response_aerea_w_msk`,
      `response_osea_w_msk` y el tone decay (`_decay_*`), que consultan el
      mismo rango.
- [ ] Revisar los casos ya armados con gap bilateral >= 40 dB antes de
      cambiar nada: hoy responden y pasarían a no responder.
- [ ] Considerar el transductor de inserto como salida del dilema (hoy la
      atenuación interaural es fija por frecuencia en `self.attenuations`,
      sin distinguir supraaural de inserto).

## Efecto oclusivo: decidido contra el gap del oído ocluido (hecho)

`ResponseAudiometry.oclusive_efect` tenía dos errores acumulados y se
corrigieron los dos (2026-09-10):

1. **Se evaluaba en el oído equivocado.** `_masking_calc` vía ósea llamaba
   `oclusive_efect(frecuency, o_e)`, el oído *estudiado*. En el montaje real
   el vibrador va en la mastoides del oído estudiado y el auricular con el
   ruido va en el **oído no estudiado**: ese es el que queda ocluido. Ahora
   se llama con `o_n`.
2. **La condición estaba invertida.** Devolvía el efecto cuando había gap
   (`diff > 5`) y 0 cuando el oído era normal. Es al revés: el efecto
   oclusivo existe sólo con oído medio sano — la oclusión atrapa la energía
   que normalmente escapa por el conducto. Un oído con patología de
   transmisión ya se comporta como ocluido y no gana nada más, que es
   exactamente por qué el Bing es negativo cuando hay gap.

En pérdidas **unilaterales** los dos errores se cancelaban entre sí (por eso
no saltaba a la vista): estudiando el oído con gap, el código daba efecto
porque *ese* oído tenía gap, y da la casualidad de que el contralateral sano
sí lo tenía que aportar. En bilaterales no se cancelan:

| caso                        | antes | ahora | correcto |
|-----------------------------|-------|-------|----------|
| ambos oídos normales        | 0     | EO    | EO       |
| gap bilateral               | EO    | 0     | 0        |
| gap sólo en el estudiado    | EO    | EO    | EO       |
| gap sólo en el no estudiado | 0     | 0     | 0        |

**Por qué se descartaron las otras dos opciones** (la decisión se tomó sin
consultar porque el montaje la define):

- *Evaluarlo en el oído estudiado*: sólo tendría sentido si el paciente
  llevara auricular también sobre el oído del vibrador. No es el montaje de
  la ósea enmascarada, donde ese oído queda destapado justamente para no
  ocluirlo.
- *Aplicarlo en los dos lados* (mínimo por el ocluido + mejora del umbral
  óseo del estudiado por su propia oclusión): modela un fenómeno que existe,
  pero **movería el umbral óseo real del caso**, no sólo el rango de ruido.
  El óseo lo define el docente en la ficha; que el motor lo baje 10-15 dB en
  graves por cuenta propia rompe los casos ya armados y hace que el
  audiograma no dé lo que el docente cargó. Si alguna vez se quiere, tiene
  que ser explícito en la ficha, no implícito en el motor.

### Valores por frecuencia: se dejan los de la docente (pendiente preguntar)

La tabla es `list_values = [15, 15, 15, 10, 0, 0, 0, 0, 0]` en
`ResponseAudiometry.oclusive_efect`, o sea 125/250/500 Hz: 15 dB;
1000 Hz: 10 dB; 2000 Hz y arriba: 0.

**Se mantiene tal cual porque es lo que enseña la docente.** No se toca sin
hablarlo con ella. Se probó cambiarla y se revirtió (2026-09-10).

Lo que llamó la atención y hay que preguntarle: los tres graves están
**planos** en 15 dB. Las tablas publicadas para auricular supraaural suelen
crecer hacia los graves, porque lo que la oclusión atrapa es la energía de
baja frecuencia que con el conducto abierto se disipa hacia afuera:

| Hz   | la docente | Studebaker | Yacullo |
|------|------------|------------|---------|
| 250  | 15         | 20         | 30      |
| 500  | 15         | 15         | 20      |
| 1000 | 10         | 10         | 10      |
| 2000+| 0          | 0          | 0       |

En 1000 Hz y en agudos las tres coinciden; la diferencia está sólo en
250-500 Hz.

Pendiente:
- [ ] **Preguntarle a la docente de dónde sale la tabla.** Puede ser una
      fuente distinta (hay bibliografía que promedia, y algunos protocolos
      usan un valor único para toda la zona grave), un criterio propio de
      la cátedra, o una simplificación deliberada para la enseñanza. Hasta
      entonces manda lo que ella enseña: el alumno tiene que poder resolver
      el caso con lo que le enseñaron.
- [ ] Anotar la fuente en el código cuando se sepa, para que nadie la
      vuelva a "corregir" (el comentario en `oclusive_efect` avisa que el
      cambio está pendiente de esa respuesta).
- [ ] Insertos: reducen mucho el efecto oclusivo (queda casi en 0 con
      inserción profunda). Hoy no hay transductor de inserto modelado --es
      el mismo pendiente que aparece en la nota del dilema-- así que la
      tabla asume supraaural siempre.
- [ ] `oclusive_efect` devuelve 0 para índices de alta frecuencia (>= 9) en
      vez de romper, pero la vía ósea no se administra ahí de todos modos.

Cubierto por `tests/test_masking_tonal.py::EfectoOclusivoTest` y
`::TablaOclusivaTest`.

## Parámetros de audiometría configurables por curso (futuro)

Disparado por la tabla del efecto oclusivo: distintos docentes enseñan
valores distintos para los mismos parámetros, y hoy están **hardcodeados en
el cliente**. Si un curso enseña otra cifra, el alumno resuelve bien el caso
según lo que le enseñaron y el simulador le dice que no. Fijar el valor "de
manual" tampoco sirve: la bibliografía tampoco se pone de acuerdo.

La infraestructura ya existe y no hay que inventarla: `app_config` en el
backend (`labsim_backend/src/AppConfig.php`, con override por curso resuelto
del lado servidor) sincronizado al cliente en `core/app_config_store.py`,
que ya sirve `normative_data.abr` y `normative_data.vemp` con la key
genérica `normative_data.<examen>`. Cuando no hay fila, `get()` devuelve el
default y quien llama sigue con su tabla local: el mismo patrón sirve acá.

Candidatos, todos hoy literales en el código:

| parámetro | dónde | valor actual | por qué varía |
|---|---|---|---|
| Efecto oclusivo por frecuencia | `response.py:oclusive_efect` | `[15,15,15,10,0,...]` | los de la docente; Studebaker y Yacullo dan otros (ver sección anterior) |
| Atenuación interaural aérea | `response.py:__init__` (`self.attenuations`) | `[35,40,40,40,40,45,45,50,50]` | hay cátedras que enseñan 40 dB plano para supraaural |
| Atenuación interaural ósea | `response.py:_masking_calc` | `0` | algunos textos usan 0-10 dB según frecuencia |
| Atenuación interaural del habla | `logoaudiometry.py` (`logo_attenuation`) | `45` | suele darse 45-50 dB |
| Coeficiente de enmascaramiento (CE) | `response.py:_masking_calc` (`ce`) | `0` | depende del tipo de ruido y del margen de seguridad que enseñe la cátedra (ver sección siguiente) |
| Promedio tonal (PTA) | `response.py:calc_sdt`, `logoaudiometry.py:sdt_calcule` | mejores 2 de 500/1000/2000 | hay cátedras con promedio de 3 y con promedio de 4 (agregando 4000) |
| Techo de transmisión | `DebugMkg.py:GAP_MAX_DB` y `CaseProfile.php` | `60` | ya está duplicado en cliente y backend |
| Gap significativo | `DebugMkg.py:GAP_SIGNIFICATIVO` | `15` | criterio de cuándo un gap es patológico (10 o 15) |

Pendiente:
- [ ] Definir una key, en la línea de las que ya existen: algo como
      `audiometry_params` (un solo blob con todo) o
      `audiometry_params.<parámetro>` si conviene editarlos por separado.
      Un solo blob es más simple para la UI y para el default local.
- [ ] Default local que siga mandando cuando no hay fila: hoy cada valor
      vive en el módulo que lo usa, así que conviene juntarlos en un solo
      lugar del cliente (un `audiometria/params.py`) y que ese lugar
      consulte `app_config_store` con el literal actual como default. Sin
      eso, cablear la config obliga a tocar cada archivo.
- [ ] UI de edición: ya no se escribe a mano -- es una entrada más en el
      registro `src/CourseParams.php` (grupos, filas, campos con min/max y
      defaults) y la card se pinta sola. Ojo: son parámetros que cambian cómo
      responde el paciente, no sólo cómo se informa -- conviene mostrar en el editor qué implica cada
      uno (mecánica, no clínica) y no dejar que se guarde algo imposible
      (AI negativa, CE enorme).
- [ ] Decidir qué pasa con los casos ya armados cuando un curso cambia un
      parámetro: los umbrales de la ficha no se tocan, pero el rango de
      enmascaramiento válido sí se mueve. Probablemente no haga falta
      migrar nada, pero hay que confirmarlo antes de habilitar la edición.
- [ ] `GAP_MAX_DB` está duplicado (cliente y backend): al centralizar,
      unificar contra la misma fuente.

## Tipo de ruido enmascarante y CE (cableado 2026-09-10)

El audiómetro ofrece cuatro ruidos (`config_audiometer.json:stim_list`):
índice 3 = Narrow Band Noise, 4 = Withe Noise [sic, así está en el JSON],
5 = Speech Noise, 6 = Pink Noise.

**Lo que estaba mal:** el motor tonal entraba en la rama de enmascaramiento
sólo con `if 3 in stim`. Enmascarar con ruido blanco, speech noise o pink
noise **sonaba pero no hacía nada**: el paciente respondía como si no
hubiera ruido, sin ninguna señal de que el enmascaramiento no se aplicaba.
El alumno veía la curva sombra y creía haber enmascarado bien.

**Lo que se hizo:** los cuatro ruidos entran ahora en la fórmula, cada uno
con su CE (coeficiente de enmascaramiento), que es el término que ya existía
en `_masking_calc` y estaba fijo en 0. El CE dice cuántos dB de más hay que
subir, respecto del NBN, para lograr el mismo enmascaramiento sobre un tono:
lo que tapa un tono es la energía que cae **dentro de su banda crítica**, y
el NBN es el único que la concentra ahí (por eso su dial ya viene calibrado
en dB EM y su CE es 0). Un ruido de espectro ancho reparte la energía y
desperdicia la parte que queda afuera.

```python
CE_TONAL = {STIM_NBN: 0, STIM_PN: 5, STIM_WN: 10, STIM_SN: 10}
CE_LOGO  = {STIM_SN: 0, STIM_PN: 5, STIM_WN: 5, STIM_NBN: 20}
```

Ambas tablas viven en `src/audiometria/masking_params.py`, un modulo nuevo
que existe por dos razones: `response.py` ya importa (via `response_A`) a
`logoaudiometry.py`, asi que compartir constantes al reves cerraria el
ciclo; y es el lugar natural donde aterrizarian estos valores cuando se
hagan configurables por curso (ver la seccion de parametros configurables).

Sobre el **pink noise**: cae 3 dB por octava, así que en los graves tiene
densidad espectral parecida a la del NBN y en los agudos se parece más al
blanco. Por eso queda entre los dos. El speech noise está conformado al
espectro del habla (cae en agudos), así que para tonos rinde como el blanco
--y al revés, es el que corresponde en logoaudiometría.

Tocado: `_masking_calc` y `_resolve_masked_threshold` reciben `ce`,
`_canal_ruido()` ubica el canal enmascarante y su tipo,
`response_aerea_w_msk` / `response_osea_w_msk` ya no filtran por NBN, y el
tone decay con `contra == 'mask'` también aplica el CE. El panel muestra el
CE que se aplicó y cuánto sube el mínimo efectivo. Cubierto por
`tests/test_masking_tonal.py::TipoDeRuidoMotorTest` y
`tests/test_debug_mkg.py::TipoDeRuidoTest`.

**Los valores del CE son de arranque y falta confirmarlos**, igual que la
tabla del efecto oclusivo. Lo que no es opinable es el orden
(NBN < PN < WN/SN); las cifras exactas sí.

Pendiente:
- [ ] Confirmar los valores de `CE_TONAL` con la docente, y de paso
      preguntarle si en la cátedra se enseña un CE como margen de seguridad
      sobre el mínimo efectivo (hay protocolos que suman 5-10 dB fijos
      además de la corrección por tipo de ruido). Hoy el CE es sólo lo
      segundo.
- [ ] Que el CE dependa también de la frecuencia: la banda crítica se
      ensancha hacia los agudos, así que un ruido de espectro ancho
      desperdicia menos energía en 4000 Hz que en 250 Hz. Hoy es un escalar
      por tipo de ruido. Entra con los demás parámetros configurables por
      curso.
- [x] **Logoaudiometría: hecho.** Tenía el mismo bug que la tonal pero al
      revés: `Audiometer._mkg_intensity` exigía literalmente `"Speech
      Noise"`, así que enmascarar habla con NBN, blanco o pink sonaba y no
      llegaba al motor. Ahora el stim del canal enmascarante viaja por
      `datasignal_speech[7]` -> `ListWords.update_state` -> `playable[5]` ->
      `CalculateLogo.get(..., stim_mkg)`, y se aplica `CE_LOGO` con el orden
      invertido al tonal (SN 0, PN/WN 5, NBN 20: una banda estrecha deja
      pasar casi todo el espectro del habla). Sin `stim_mkg` se asume el
      ruido correcto, así que las llamadas y casos viejos no se penalizan.
      Cubierto por `tests/test_logo_masking.py::TipoDeRuidoLogoTest` y
      `tests/test_listwords_state.py` (la cadena entera).

      De paso salió un bug que tapaba todo esto: el constructor de
      `ListWords` llamaba a `la_super()` (que arma `self.prev` con el caso) y
      cuatro líneas después lo pisaba con `self.prev = None`. El caso que
      llega por el constructor se perdía y `calculate()` salía sin hacer nada
      hasta que `main._hydrate_modules()` volviera a llamar `la_super()`.
- [ ] Decidir si el equipo debería impedir directamente elegir un ruido que
      no corresponde a la prueba, o si tiene más valor pedagógico que el
      alumno lo elija mal y vea que necesita más nivel.

## Curva sombra en logoaudiometría: atenuación interaural plana

`CalculateLogo.get` usa una atenuación interaural única de 45 dB para todo
el espectro del habla: lo que cruza al oído contralateral se evalúa en su
curva a `intensidad - 45`, sin más. Con eso, un OD anacúsico con OI normal
da la progresión:

| habla en el OD | llega al OI | discrimina |
|---|---|---|
| 50 dB |  5 dB |   0% |
| 60 dB | 15 dB |   4% |
| 70 dB | 25 dB |  40% |
| 80 dB | 35 dB |  80% |
| 90 dB | 45 dB | 100% |

El 100% no está puesto a mano: es lo que ese OI da a 45 dB, porque su UMD
es 100% a 40 dB. La curva sombra es progresiva y sale de la curva real del
oído que recibe el cruce.

Lo que **no** está modelado: el cráneo no transmite plano. La atenuación
interaural por vía ósea es menor en los graves y mayor en los agudos (del
orden de 40 dB en 250 Hz y 50-55 dB en 4000 Hz). El habla que cruza llega
filtrada, con menos consonantes, así que la discriminación por curva sombra
debería ser algo peor que la que ese mismo oído lograría con habla
presentada directamente al mismo nivel de sensación.

Se dejó plano a propósito: el fenómeno clínico que el alumno tiene que
detectar es justamente que **el paciente con un oído muerto repite palabras
casi perfecto sin enmascarar**, y por eso el enmascaramiento es obligatorio
en logoaudiometría. Penalizar la sombra con un número inventado diluye ese
engaño sin ganar nada verificable.

Pendiente:
- [ ] Si se quiere el filtrado, la forma honesta es una atenuación
      interaural del habla por bandas en vez de un escalar (hoy
      `logo_attenuation = 45`), y derivar la penalidad de ahí en vez de
      restar un porcentaje fijo. Entra con los parámetros configurables por
      curso.
- [ ] Preguntarle a la docente qué discriminación espera de una curva
      sombra en un caso de anacusia unilateral: es la forma más directa de
      calibrar esto sin inventar.

## Catálogo de cuadros: lo que el motor todavía no puede armar

El backlog de `patologias_proximas.md` se volcó a `CaseProfile::SCENARIOS`
el 2026-09-10: el catálogo pasó de 21 a 70 cuadros (9 conductivas, 18
sensoriales --con las genéticas y congénitas--, 16 neurales que estrenan los
presets de ABR que ya existían, y 6 mixtas). Todo eso se valida en
`tests/test_case_profile.php` y **no se probó en el navegador**.

Lo que quedó afuera no es olvido: son cuadros que el motor no puede
escribir sin mentir. Ordenado por cuántos cuadros desbloquea:

- [ ] **Reflejo presente con gap** (`gap_con_reflejo` declarado por el
      cuadro). Hoy `reflexThreshold()` apaga el reflejo con cualquier gap
      >= `REFLEX_PROBE_GAP_DB` (10 dB), sin excepción. Sin esto no se
      pueden escribir la **dehiscencia del canal semicircular superior** ni
      el **acueducto vestibular dilatado**: el reflejo presente CON gap es
      justo lo que los separa de una otoesclerosis. Va de la mano del
      siguiente punto.
- [ ] **Ósea supranormal** (umbrales negativos, -5/-10 dB en graves). El
      generador recorta a 0 (`aCinco()` hace `Math.max(0, …)`). Misma
      familia que el anterior: la tercera ventana necesita los dos, más
      decidir si el VEMP de ese cuadro sale del rango por subtipo o del gap
      (hoy son excluyentes por test). Con eso entran también **Pendred** y
      **Mondini**.
- [ ] **Eje temporal / fluctuación.** Un caso es UNA foto. Sin esto, el
      Ménière y el `hidrops_retardado` no fluctúan, el `cmv_congenito` y la
      `nihl_cronica` no progresan, los `salicilatos` y el
      `toxico_metabolico` no revierten, y la **tuba abierta (patulous)** no
      se puede escribir en absoluto: su hallazgo es la fluctuación
      respiratoria del timpanograma, no el audiograma (que es casi normal).
      Es el cambio más grande de esta lista.
- [ ] **Asimetría declarada por el cuadro.** Hoy la asimetría solo se
      sortea cuando los dos oídos traen el mismo cuadro y el mismo grado.
      El `autoinmune` y el `cmv_congenito` son bilaterales asimétricos por
      definición y hay que armarlos a mano.
- [ ] **Otoscopia ligada al cuadro.** `otitis_media_aguda` (tímpano
      abombado), `colesteatoma`, `perforacion`, `glomus_timpanico` (masa
      retrotimpánica) y `estenosis_atresia_cae` tienen hallazgo otoscópico
      obligado, y hoy se carga aparte del cuadro.
- [x] **Timpanograma "no registrable".** Hecho 2026-10-15 como `NR`, ver
      "Impedanciometría no realizable (NR)".
- [ ] **Eje no orgánico** (respuestas inconsistentes, SRT que no cuadra con
      el PTA, Stenger positivo). No hay nada de esto en el perfil y es un
      ejercicio entero.
- [ ] **Procesamiento auditivo central**: audiograma normal con pruebas
      dicóticas alteradas. No hay módulo donde vivan esas pruebas.
- [ ] **Hiperacusia / misofonía**: el LDL es un campo del formulario, no un
      eje del perfil.

## Edad del paciente: qué examen existe a esa edad (pediátrico)

Hoy la edad solo alimenta `CaseProfile::ageNorm()` (el piso ISO 7029). Le
falta la otra mitad: **qué método es posible a esa edad**. Sin eso, el motor
puede devolver un audiograma tonal limpio de un lactante de cuatro meses, y
eso le enseña al alumno que se puede. Es el mismo criterio del fallback
sintético: sin datos válidos, no se genera nada.

| Edad | Conductual válida | Objetiva | Impedancia |
|---|---|---|---|
| 0-6 m | ninguna (observación, sin umbral) | ABR/ASSR, OEA | sonda 1000 Hz |
| 6 m - 2.5 a | VRA (refuerzo visual) | ABR/ASSR, OEA | 226 Hz ya sirve |
| 2.5 - 5 a | juego condicionado | ídem | ídem |
| 5 a+ | tonal convencional | ídem | ídem |

Cae solo de la misma tabla: la logoaudiometría necesita lenguaje (listas por
edad, no la del adulto), el SDT antes que el SRT y el SRT antes que la UMD,
y la sonda de 226 Hz en un lactante da una curva que no significa lo que el
alumno cree que significa.

### Tres capas, y cuál manda

1. **Ficha (docente): coherencia, no permiso.** Al guardar, el mismo tipo de
   chequeo que ya hace `CaseBuilder::normalCoherenceError()`: si la edad del
   paciente no admite tonal y el caso trae audiograma tonal cargado, se
   reclama como pendiente (vía `CaseCompleteness`). El docente puede armar
   un lactante; lo que no puede es armarlo con datos que ese paciente no
   puede dar.
2. **Equipo (alumno): la capa que importa.** El módulo tonal **se abre
   igual**. Lo que cambia es el paciente: un lactante no da respuestas
   replicables --falsos positivos sueltos, nada a 90 dB, respuestas que no
   se repiten en el descenso-- y el módulo **se niega a cerrar un umbral**.
   El alumno concluye solo que el método no aplica. Mismo mecanismo que el
   enmascaramiento obligatorio en logoaudiometría: lo aprende porque le
   falla, no porque un cartel se lo prohibió. Reusa lo que ya existe:
   `paciente_confiabilidad` y `conciencia` al piso por edad, y el
   acompañante (rama `feat/sala-acompanantes`) contestando por el niño en la
   entrevista, que además es la pista.
3. **Informe / stats (docente).** El intento queda registrado ("intentó
   tonal convencional en paciente de 7 meses, 14 min"). No es castigo
   automático: es lo que el docente necesita para corregir. Va con las
   stats que ya viven embebidas en `launch.php`.

**Decisión:** manda la capa 2; la 1 evita el caso incoherente y la 3 hace
visible el error. El bloqueo duro (que el módulo ni abra) queda como opción
**por curso**, apagada por default: si el tonal no se abre nunca, el alumno
nunca elige mal y nunca aprende a elegir -- y aprende, peor, que el software
decide por él.

### Antes de tocar nada hay que decidir

- [ ] **¿VRA y juego condicionado se implementan, o el caso pediátrico se
      resuelve solo por vía objetiva?** Sin VRA el alumno queda sin salida
      conductual y el ejercicio pediátrico se reduce a "hacé un ABR": mucho
      más barato y bastante más pobre.
- [ ] **¿La edad la fija el docente o la sortea el generador?** Es el punto
      urgente: los cuadros congénitos que entraron al catálogo el 2026-09-10
      (`gjb2`, `waardenburg`, `jervell_lange_nielsen`, `rubeola_congenita`,
      `kernicterus`, `prematuro`) caen naturalmente en lactantes, así que
      esto deja de ser hipotético apenas se use el catálogo nuevo.
- [ ] **Sonda de 1000 Hz:** ¿entra como opción del impedanciómetro o el
      lactante queda fuera de impedancia? Sin ella la timpanometría del bebé
      miente igual que el tonal.

## Ficha del caso en PDF (2026-09-10)

`case_sheet_pdf.php?id=<caso>` arma la hoja de respuestas completa del caso
--perfil, audiograma, acumetría, impedanciometría con timpanogramas,
reflejos, logoaudiometría, supraliminares, deterioro tonal, ABR, OEA y
VEMP-- con los mismos gráficos del editor. Entra por el botón "PDF" de
Fichas Clínicas y por "Ficha completa en PDF" al editar un caso.

Decisiones:
- **Se arma en cada pedido, no se cachea** (a diferencia de los informes de
  alumno, que sí se guardan en `ReportFile`): el caso se edita, y un PDF en
  disco quedaría mintiendo desde la primera edición.
- **Los gráficos se dibujan en PHP** (`CaseCharts`), no se exportan del
  navegador: el backend no tiene headless Chrome ni GD garantizado. La
  contra es que las escalas y los símbolos están escritos dos veces --acá y
  en `public/js/case/*.js`--, y cada función dice de cuál JS es espejo.
- **El ABR, la OEA y el VEMP se imprimen como lo que el caso DECLARA**
  (umbral por estímulo, desviación por banda, umbral por subtipo), no como
  una curva simulada: el generador de curvas vive en Python, en el cliente,
  y duplicarlo en PHP sería una segunda fuente de verdad.

### El hosting corre PHP 7.4

Salió a la luz con este PDF: `str_starts_with()` es de PHP 8.0 y allá es un
"Call to undefined function". Al buscar el resto apareció que
`ReportPdfBuilder` usaba `match` (también 8.0) en dos lugares, así que ese
archivo **ni siquiera parseaba** en el hosting: `report_pdf.php` devolvía 500
y el PDF de los informes del alumno nunca se generó ahí. Los dos `match`
ahora son `switch`/mapa.

`tests/test_php_baseline.php` escanea `src/` y `public/` y falla si vuelve a
entrar sintaxis de PHP 8. Es una red, no una garantía; la comprobación
completa es parsear con un 7.4 de verdad, y el comando está en el docblock
de ese test (la suite entera corre en `php:7.4-cli`).

Pendiente:
- [ ] **Probarlo en el navegador con un caso real.** Acá no hay pdo_sqlite:
      lo único ejecutado es `CaseSheetPdf::build()` sobre un caso sintético
      (tests/test_case_sheet_pdf.php) y la revisión visual del PDF que sale
      de ahí. El endpoint, los permisos por curso y los dos botones están
      sin ejecutar una sola vez.
- [x] Fotos incrustadas (2026-09-10): la del paciente en la portada y las de
      otoscopia debajo del texto de cada fase. Se guardan en webp y png, y el
      PDF solo lleva JPEG: convierte `src/PdfImage.php` con GD, en memoria y
      sin cachear (una foto se reemplaza desde el editor, y un JPEG guardado
      al lado quedaría mostrando la vieja). Sin GD, o con una foto ilegible,
      se omite esa foto en vez de tumbar la ficha.
- [x] **Ficha de estudio (2026-09-14):** vuelve la versión recortada, pedida
      de nuevo pero con otro enfoque -- no es "la ficha con menos secciones",
      es una ficha clínica real para repartir al alumno. `build(...,
      estudio: true)` (`?modo=estudio` en el endpoint, botón "PDF estudio" en
      Fichas Clínicas y "Ficha de estudio en PDF" en el editor) mantiene
      TODOS los exámenes con sus gráficos y números medidos, y saca solo lo
      que es la solución del caso o un mando del generador: el resumen de
      "Perfil auditivo" entero, la tabla de patrón retrococlear y la de
      "Captura y FSP" del ABR, "Perfil del oído" y "Caída del perfil" de la
      OEA, la patología cargada en el título de cada trazo (ABR y VEMP), las
      desviaciones cargadas a mano, la disposición del paciente (0-100), el
      aviso de "Borrador IA" y el de fichas sin decidir (ambos son para el
      docente). Sigue siendo un PDF solo para el docente -- el gate es el
      mismo `Auth::requireAdminSession()` de siempre -- es él quien decide
      cuándo y a quién repartírsela. La versión anterior (2026-09-10) se
      había sacado del todo por no tener caso de uso; esta vez el pedido fue
      explícito, así que si se vuelve a tocar este criterio, que quede
      anotado acá por qué.
      En impedanciometría (mismo día) el recorte por título no alcanzaba:
      compliance estática y presión del pico se guardan como RANGO (la app
      sortea el valor real ahí dentro, distinto por paciente) y ese rango sí
      es la respuesta del caso. La ficha de estudio no los saca: los reduce
      a un único valor -- el centro del rango, el mismo que ya usa la curva
      para dibujarse (`CaseCharts::valoresTimpanograma()['estatica'|'pico_dapa']`)
      -- como leería el alumno la pantalla de un equipo real. También se
      saca la gradiente recalculada "del equipo" (duplicado interno) y la
      morfología de los reflejos (sí es un hallazgo/respuesta).
      **La letra de Jerger NO se saca** (a diferencia de un primer intento
      el mismo día): se lee directo de la curva, así que no es una
      respuesta escondida. Va en las dos versiones, en la tabla y --desde
      este cambio-- también impresa sobre el propio gráfico del
      timpanograma, como en un equipo real: OD arriba a la izquierda en
      rojo, OI arriba a la derecha en azul, con margen (no pegada a la
      esquina, para no comerse la curva ni el eje).
      Ver el bloque final de `tests/test_case_sheet_pdf.php` --ojo ahí con
      dos trampas de encoding: una palabra con tilde nunca matchea contra el
      PDF (MiniPdf reescribe a WinAnsi/cp1252, bytes distintos del literal
      UTF-8 del test) y un paréntesis literal sale escapado en el content
      stream (`\(Jerger\)`), así que los needles van sin tildes y sin
      paréntesis.
      En audiometría se sumaron dos ajustes más, mismo criterio:
      - **Rótulo "LDL:" sobre el propio audiograma** (`CaseCharts::audiogram()`),
        no solo en la leyenda lateral: 125 Hz no mide ni vía ósea ni LDL (ver
        `FREQS_OSEA`), así que esa celda de la grilla queda libre y ahí va el
        texto, con margen del cruce de líneas. Es un rótulo, no una
        respuesta, así que va en **las dos versiones** del PDF (y es un
        cambio del audiograma en sí, no solo de la ficha de estudio).
      - **La tabla de enmascaramiento SÍ se saca** de la ficha de estudio (y
        con ella el aviso "El enmascaramiento lo infiere el motor, no se
        carga a mano" de al lado de la leyenda): a diferencia de la letra de
        Jerger, acá la tabla ES la cuenta hecha --el rango mín-máx de ruido
        útil por frecuencia-- que el alumno tiene que decidir solo en la
        cabina. Los umbrales del audiograma (círculo/cruz/corchetes) se
        quedan igual, es solo la tabla de abajo la que no va.

## UMD por niveles, no un solo punto (2026-09-14)

En logoaudiometría, la fila "UMD" del PDF (`CaseSheetPdf::logoaudiometria()`)
era un solo dato: "96 % a 70 dB". Cambia a como se prueba de verdad: el UMD
sube de 5 en 5 dB hasta el máximo, y esos escalones intermedios son parte
del examen, no un detalle de procedimiento a esconder.

Regla (confirmada con el usuario): hasta 3 niveles de 5 dB terminando en el
nivel del máximo, sin bajar de 45 dB (piso de la prueba). Si el máximo ya
sale a 45 dB no hace falta seguir probando y queda un solo nivel. Ejemplos:
máximo a 50 → 45,50; a 55 → 45,50,55; a 60 → 50,55,60 (la ventana se corre,
ya no lleva el 45). Implementado en `CaseSheetPdf::nivelesUmd()`.

Esto **solo pasa en este informe** (aclaración explícita del usuario): no
hay cambio en cómo el caso guarda el UMD (`data.UMD` sigue siendo un solo
`{int, percentage}` por oído, ver `case_create.php`) ni en el motor. Los
niveles intermedios se DERIVAN en el momento de armar el PDF, con la misma
curva por tramos que ya dibuja el logoaudiograma
(`CaseCharts::logogramPoints()`: plano en 0 hasta el SDT, recta hasta el
UMD, plano --o con rollover, cayendo-- de ahí en más). Nueva función
`CaseSheetPdf::pctEnNivelUmd()` replica esa misma curva para poder leer el
% en cualquier dB, no solo en el punto guardado.

Cada oído puede llegar a su máximo en un nivel distinto (ej. OD a 70,
OI a 65): la tabla trae la UNIÓN de los niveles de los dos oídos, así que
un nivel puede quedar "de más" para uno de los dos oídos -- para ese oído,
el % en ese nivel se lee de la misma curva (plano o con rollover más allá
de su propio UMD), nunca inventado ni "--". Ver los asserts nuevos al final
de `tests/test_case_sheet_pdf.php` para los números exactos con y sin
rollover.

Y en la ficha de estudio, la fila **"Rollover: Sí/No" se saca** (mismo día):
es el veredicto, no un dato de lectura. Con la ventana de niveles de arriba
ya puesta, el rollover se ve solo --el % de OI baja de 80 a 75 pasado su
propio UMD-- así que decirlo aparte sería resolverle el hallazgo al
alumno. La caída sigue estando en los números (eso no se toca, es el
examen); lo único que se corta es la etiqueta "Rollover".

Mismo día, tres veredictos más que se cortan de la ficha de estudio por el
mismo motivo (dicen la respuesta en vez de dejar que se lea del símbolo o
del trazo):
- **Weber, "Lateraliza a OD/OI"**: la flecha ya apunta para el lado que
  lateraliza -- decirlo también en texto sería sobrante. La flecha se
  queda igual en las dos versiones, se corta solo el texto de al lado
  (`CaseBuilder::WEBER_LABELS`).
- **Impedanciometría, fila "Función tubaria"**: es un veredicto cargado a
  mano (Normal/Disfunción tubaria), no algo que se lea de una curva del
  timpanograma -- no tiene ningún trazo propio en la ficha del que
  deducirse, así que se corta entera.
- **ABR, el párrafo "Trazo reconstruido de los parámetros del caso: sin
  ruido, sin promediación y sin artefactos..."**: mecánica del software
  (avisa que la curva es sintética y no una pantalla de equipo real), no
  algo que le sirva al alumno para leer el trazo.

## ABR: cada nivel repetido y escalón bajo el umbral sin V (2026-09-14)

La pila de trazos del click (`CaseSheetPdf::abr()`) mostraba un trazo por
nivel, terminando justo en el umbral. Pedido del usuario: los niveles van
DUPLICADOS (el equipo repite cada intensidad para confirmar que la V es
reproducible, no un artefacto de una sola pasada) y siempre tiene que haber
un nivel bajo el umbral que se quede SIN onda V -- así se decide que el
umbral de arriba es el umbral, y no un nivel más de la serie.

Implementado en `CaseSheetPdf::nivelesAbr()` (nueva, privada, solo para
esta pila de la ficha): toma `CaseWaveforms::serieIntensidades()` tal cual
(sin tocar esa función -- la comparte VEMP, que NO lleva este cambio) y le
agrega un escalón de 5 dB bajo el umbral (piso -10 dB) cuando hubo umbral
real (si fue "sin respuesta en todo el barrido" no hay umbral que
confirmar, así que no se agrega), y después duplica cada nivel de la
lista. El escalón sin V no es un truco de UI: con el modelo de amplitud de
`CaseWaveforms::ondasClick()` (`sl_min` de la onda V = -4), 5 dB bajo el
umbral el crecimiento da 0 exacto, así que el trazo sale plano de verdad,
no solo etiquetado como tal.

Como ahora hay hasta el doble de trazos (más el escalón extra), el alto de
la pila (antes fijo en 168pt) pasa a ser `max(168, cantidad_de_niveles *
26)`, calculado ANTES de dibujar (para que OD y OI, que pueden tener
umbrales distintos y por lo tanto distinta cantidad de niveles, compartan
la misma altura de caja). Verificado renderizando el PDF a PNG con
`pdftoppm` (no alcanza con leer el texto crudo para esto, hay que ver el
dibujo) -- sin superposición, el escalón bajo el umbral sale plano sin I/III/V
marcadas, en las dos versiones de la ficha (docente y estudio: esto no es
un veredicto que esconder, es cómo se ve un ABR real).

Tests: bloque nuevo en `tests/test_case_sheet_pdf.php` que prueba
`nivelesAbr()` por reflexión (duplicado, escalón, piso de -10 dB, caso sin
umbral real) y confirma con `CaseWaveforms::ondasClick()` que la amplitud
de la V cae bajo `AMP_VISIBLE` en el escalón de confirmación.

**Corrección el mismo día:** las dos réplicas de un mismo nivel salían con
la MISMA separación que entre niveles distintos -- parecían dos trazos más
de la serie, no un par. `CaseCharts::waveformStack()` ahora recibe un
`$replicasPorNivel` opcional (default 1, sin cambios para VEMP que no lo
pasa): agrupa de a N trazos con un hueco chico DENTRO del par (cerca, sin
pisarse) y el hueco grande de siempre ENTRE niveles distintos; el rótulo
del nivel se imprime una sola vez por par (dos números iguales pegados
leerían como un error de impresión). `abr()` llama con
`$replicasPorNivel = 2` y el alto de la pila pasa a calcularse por GRUPOS
(`ceil(niveles/2) * 34`), no por cantidad total de trazos. Verificado de
nuevo con `pdftoppm` -- ver captura del resultado en la sesión, pares
visiblemente juntos y niveles bien separados.

**Corrección 2026-09-15: el escalón de confirmación es de 10 dB, no de
5.** El usuario dio la regla real: la evaluación baja de 20 en 20 y, cerca
del umbral, de 10 en 10 -- nunca un paso de 5 ("nunca se hace un x5").
Con umbral a 30 dB la serie tiene que ser 80,60,40,30,20 -- el "20" es el
escalón de confirmación, a 10 dB del umbral, no a 5.

**Segunda vuelta, más importante:** el usuario preguntó "¿el nivel puede
llegar a 0, funcionará en algún caso?" -- al revisarlo aparece algo peor
que el 0 (que sí funciona bien: umbral 0 da -10,0,20,40,60,80, limpio).
El umbral del ABR se guarda redondeado a 5 dB (`CaseProfile::ABR_STEP_DB
= 5`), así que la MITAD de los casos el umbral YA es un "x5" (45, 35,
25...) -- de hecho el umbral de OD en `ficha_caso_demo()`, el fixture que
usan casi todos los tests, es 45. Con `$umbralClick - 10.0`, un umbral x5
se queda en la misma familia (45 → 35, sigue siendo x5) -- exactamente lo
que el usuario dijo que nunca pasa, y el primer arreglo no lo evitaba.

Fix real: `max(-10.0, floor(($umbralClick - 1) / 10) * 10)` -- el
PRÓXIMO MÚLTIPLO DE 10 de la grilla por debajo del umbral, no un
corrimiento relativo a él. Con umbral x0 eso da el mismo resultado que
"umbral - 10" (30 -> 20). Con umbral x5 da "umbral - 5" (45 -> 40): más
cerca de lo que uno esperaría, pero sigue siendo un múltiplo de 10 limpio
y sigue bien por debajo del `sl_min` de la onda V (-4), así que la
garantía de "esta curva no tiene V" no se pierde por el gap más chico.
`CaseWaveforms::serieIntensidades()` (la parte de 20 en 20 desde el
máximo) no se tocó en ninguna de las dos vueltas.

Tests: el ejemplo exacto del usuario (umbral 30 -> 80,60,40,30,20) y el
caso x5 real (umbral 45 -> 80,60,45,40, no 80,60,45,35) quedaron los dos
fijados -- el segundo es el que hubiera fallado con el primer arreglo.

## Impedanciometría: reflejos en dB SPL, no dB HL (2026-09-14)

El pie de la tabla de reflejos acústicos decía "Umbrales en dB HL"; los
reflejos se informan en dB SPL. Corregido el texto en las dos versiones
(`CaseSheetPdf::impedanciometria()`) -- no es un cambio de valores, los
números no se tocan, era la unidad mal puesta.

**Actualización 2026-10-15:** los números sí eran HL (85 = umbral normal en
HL, Metz relativo al umbral en HL). Desde ese día el modelo sigue en HL y el
caso guarda SPL con el RETSPL de cada transductor (ver "Reflejos en dB SPL de
verdad: RETSPL por transductor").

## Fowler: el criterio de calificación no va en la ficha de estudio (2026-09-14)

Cuando ninguna frecuencia califica para Fowler, el PDF explicaba la regla
completa ("Hace falta una diferencia interaural de 20 a 40 dB en una misma
frecuencia, con el oído bueno en rango normal y sin gap"). Es la mecánica
del test, no un dato de lectura -- se corta en la ficha de estudio
(`CaseSheetPdf::supraliminares()`, ahora con `$estudio`). Cuando SÍ
califica alguna frecuencia, la tabla con los niveles medidos se queda
igual en las dos versiones (eso es examen real, no la regla de detrás).

## UMD: la ventana es POR OÍDO, no la unión de los dos (2026-09-14)

Corrección sobre [[UMD por niveles, no un solo punto]] (más arriba, mismo
día): la primera versión armaba la tabla con la UNIÓN de los niveles de
los dos oídos y, para el oído "de más" en un nivel ajeno, calculaba el %
extrapolando su propia curva -- lo que hacía que un oído que ya llegó a su
máximo (sin rollover, sin motivo clínico para seguir) apareciera con la
intensidad "subiendo" en niveles que en realidad no se le probaron. El
usuario lo marcó como absurdo: las restricciones y la dinámica del UMD son
por oído.

Fix: `CaseSheetPdf::nivelesUmdEar(umdInt, recruit)` (nueva) es la ventana
de UN oído -- `nivelesUmd()` de siempre (≤3 escalones hasta el máximo) y,
SOLO si ese oído tiene rollover, un escalón más ARRIBA del máximo (ahí es
donde se ve la caída, así que ahí sí hay motivo para seguir subiendo). La
tabla sigue mostrando la unión de niveles como filas compartidas (para
leer los dos oídos uno al lado del otro), pero la celda de un oído en un
nivel que no es de SU PROPIA ventana queda en "--", no en un número
extrapolado.

Y el pedido que venía con la corrección: **cada punto de la tabla tiene
que verse en el gráfico**, no solo la curva continua. `CaseCharts::logogram()`
ahora dibuja un círculo chico en cada punto de `cfg['puntos']` (la lista la
arma `logoaudiometria()` con los mismos niveles y el mismo
`pctEnNivelUmd()` de la tabla, salvo el punto que coincide con el propio
UMD -- ese ya lo marca el triángulo). Verificado con `pdftoppm`: los
círculos caen sobre la curva en los niveles de la tabla, y en el oído con
rollover se ve el punto de la caída más allá del pico.

Tests: bloque de `tests/test_case_sheet_pdf.php` reescrito -- ya no se
espera el % extrapolado (ej. "51 %" para OD a 55 dB, que ahora es de OI),
se agregó el caso de "45 dB con rollover sigue a 50" además del de "45 dB
sin rollover se queda solo", y `nivelesUmdEar()` se prueba directo por
reflexión.

**Corrección importante el mismo día:** la curva del logoaudiograma es
CÚBICA (Fritsch-Carlson), no una recta entre SDT y UMD -- así que
calcular el % con una recta (lo que hacía la primera versión) daba un
número cercano pero el punto marcado en el gráfico quedaba visiblemente
AFUERA de la curva impresa. Nueva `CaseCharts::pctLogoEnDb(cfg, db)`: lee
el punto sobre los mismos segmentos bezier que dibuja `curvaSuave()`
(bisección sobre el parámetro t, la x de una cúbica no se invierte a
mano). `CaseSheetPdf::pctEnNivelUmd()` ahora es un `use` de esa función.
Cambia los números de la tabla (ver test actualizado: 74/90/96 % para OD
en vez del viejo 66/81/96, y 64/76/80/79 % para OI en vez de 57/69/80/75)
-- son los correctos, los viejos eran la aproximación lineal.

**Y la tabla ganó enmascaramiento (mismo día, pedido del usuario):** SDT,
SRT y cada UMD se prueban con su propio mkg si hace falta, mismas fórmulas
que el motor (`src/audiometria/logoaudiometry.py::CalculateLogo`, no una
versión inventada para el PDF) -- portadas a PHP en un rincón nuevo de
`CaseMasking.php`:
- `CaseMasking::AI_HABLA` = 45 dB (atenuación interaural del habla, fija,
  no por frecuencia como en tonal).
- `CaseMasking::boneSdt($osea)` = Fletcher (mejores 2 de 500/1k/2k Hz) al
  PISO de 5 dB (floor, no redondeo) -- replica uno a uno
  `CalculateLogo._bone_sdt()`, no es el BIAP ni ningún promedio de
  catálogo.
- `CaseMasking::logo($intensidad, $boneEstudiado, $boneNoEstudiado, $sdtNoEstudiado)`
  = `{cruza, min, max}`, mismas fórmulas que `_logo_vias()`/`_masking_range()`
  (CE en 0, el del Speech Noise, el ruido correcto para esta vía).

El mkg que se IMPRIME es un solo valor -- el mínimo efectivo (`min`), el
que de verdad se usaría (de más solo tapa y arriesga sobre-enmascarar) --
no el rango entero como en la tabla tonal (ahí sí importa mostrar el
rango completo porque el alumno tiene que encontrarlo). Formato de celda:
`"{dB propio} dB[/{mkg mínimo} dB] {%}"`, con la barra y el mkg solo
cuando `cruza` es cierto.

**Colores por tramo, no por celda:** el dB propio y el % van del color
del oído de la fila (rojo OD, azul OI); el mkg va del color del oído
CONTRARIO, porque el ruido que enmascara se pone en el auricular del otro
oído. `tablaEn()` pinta cada celda entera de un solo color, así que esta
tabla NO la usa: `CaseSheetPdf::tablaHablaColoreada()` (nueva, privada) la
dibuja a mano, con varios `$pdf->text()` seguidos por segmento (mismo
patrón que ya usan otras líneas sueltas del archivo, ej. "OD · tipo ·
umbral cargado" del ABR) y `$pdf->textWidth()` para no pisarlos.
**Ojo con esto al testear:** cada tramo de color es un `Tj` separado en el
content stream, así que un string armado como "65 dB/30 dB 90 %" NO
aparece contiguo en los bytes crudos del PDF -- un `strpos()` sobre eso
falla aunque el PDF esté bien. La cuenta se prueba con
`CaseMasking::logo()`/`boneSdt()` directo, y el layout se verificó
renderizando a PNG con `pdftoppm` (ver captura en la sesión).

**Iteración de layout, dos vueltas:** un intento en el medio armó la tabla
con 7 columnas (dB/mkg/% separados por oído) para darle más ancho, pero
eso empujó la sección a una página de más (la ficha pasó de 6 a 7 páginas,
rompiendo la paginación fija por examen) y además no era lo pedido -- el
usuario quería UNA columna combinada por oído con formato "dB/mkg %", no
columnas separadas. Se volvió a 3 columnas (rótulo, OD, OI) en la misma
posición de siempre (al lado del gráfico, ancho 40%), y el Rollover volvió
a ser la última fila de la MISMA tabla (no una tabla aparte): así entra
todo en las 6 páginas de siempre. Moraleja: cuando el layout se pone
difícil, el camino no es agrandar la tabla -- es achicar el contenido de
la celda.

## Audiograma: el símbolo óseo se corre de la intersección (2026-09-14)

Con umbral óseo igual al aéreo (lo más común, sin gap) el corchete óseo
quedaba dibujado EXACTAMENTE encima del círculo/cruz de la vía aérea, en
el mismo punto -- se tapaban. Pedido del usuario: correr el símbolo (no la
línea que lo une entre frecuencias) lo suficiente para que las dos marcas
se vean, OD hacia la izquierda y OI hacia la derecha.

`CaseCharts::DESPLAZAMIENTO_OSEA = 4.0` (pt): se resta a la X del corchete
de OD y se suma a la de OI (y a su flecha de "sin respuesta", que tiene
que moverse con el símbolo). La línea punteada que une los umbrales óseos
entre frecuencias NO se toca -- sigue pasando por la frecuencia real, es
el símbolo suelto el que se corre.

Espejado en `public/js/case/audiogram.js` (`BONE_OFFSET = 4`, mismo
criterio) para no romper la paridad PDF/editor que ya cuida
`tests/test_charts_vs_js.php` -- ese test no compara coordenadas exactas
(solo que ciertos patrones existan en el código), así que no hizo falta
tocarlo, pero la paridad visual real solo se sostiene si las dos copias
llevan el mismo desplazamiento. Verificado renderizando el PDF a PNG con
`pdftoppm`: antes las marcas se superponían al pixel, ahora quedan
separadas y las dos se leen.

## Audiograma: la vía ósea normal se esconde en la ficha de estudio (2026-09-14)

Pedido del usuario: en un examen real no se prueba vía ósea en una
frecuencia donde el aéreo de ESE oído ya está en rango normal (<=20 dB,
`CaseCharts::LIMITE_NORMALIDAD_DB`) -- no hay nada que diferenciar (no
puede haber gap si no hay pérdida), así que un audiólogo de verdad ni se
molesta en tomarla. Mostrarla en la ficha de estudio sería un dato que el
examen real nunca habría generado.

Nueva `CaseCharts::freqsOseaVisibles(freqs, aereaLado, estudio)` (pública,
para poder testearla directo): en la ficha docente devuelve `FREQS_OSEA`
completo (250-4000 Hz) sin importar el aéreo -- es el perfil que cargó el
generador, se sigue mostrando entero. En la ficha de estudio, recorta a
las frecuencias donde el aéreo de ESE oído (ojo: por oído, no compartido)
es > 20 dB. El límite es inclusive: exactamente 20 dB ya se esconde.

Se llama por separado para OD y OI (`audiogram()` ahora recibe `$estudio`
y arma `$freqsOseaPorLado['od']`/`['oi']` cada uno con su propio aéreo) --
un oído puede tener el aéreo normal en una frecuencia donde el otro no, y
la línea/símbolo de UNO no tiene por qué desaparecer solo porque el OTRO
se esconde ahí. El LDL usa su propia lista sin filtrar (`$freqsOsea`, sin
sufijo `PorLado`): no es vía ósea, la regla no le aplica.

Ojo con lo que SÍ se sigue mostrando igual en las dos versiones: la línea
punteada solo se corta en las frecuencias que desaparecen (no se estira
por encima saltándolas), y el símbolo desplazado (`DESPLAZAMIENTO_OSEA`,
ver más arriba) sigue su misma regla de posición cuando corresponde
dibujarlo.

Verificado renderizando a PNG con `pdftoppm`: en el caso de prueba (OI con
aéreo normal a 250 y 500 Hz), la ficha docente muestra la ósea completa de
OI y la de estudio la corta justo ahí, sin tocar la de OD (que no tiene
ninguna frecuencia normal en ese caso). No se puede probar por texto crudo
(es dibujo vectorial, no hay marca de texto) -- el test nuevo llama
`CaseCharts::freqsOseaVisibles()` directo.

## ABR del PDF: VI/VII/SN10, efecto de tasa y ruido de fondo (2026-09-14/15)

Pedido tras un análisis de brecha (fork, sin editar nada) comparando
`CaseWaveforms.php` (el mirror del PDF) contra el generador real
(`src/abr/ABR_generator.py`): "agregá VI/VII/SN10, el efecto de tasa y el
ruido, en serio quiero verlas realistas -- pero SOLO el PDF, no el
editor". Portado a PHP tal cual está en el generador real, no una versión
inventada -- mismas constantes, mismas fórmulas.

**SN10 y VII** (`ondasClick()`, después del loop de I/III/V): geometría
DERIVADA de la V ya final (con tasa, tipo y patrón neural aplicados), no
ondas con su propio crecimiento por SL:
- SN10 (el valle que sigue a la V, contra el que se mide su amplitud
  pico-a-valle): `lat = lat_V + 0.9 + sigma_V*2`, `amp = -amp_V * 0.45`,
  `sigma = 0.55 * (sigma_V / SIGMA['V'])` (el factor de ancho de V, ya que
  el PHP no guarda un `width` aparte -- va todo adentro de `sigma`).
- VII (bump tardío chico): `lat = lat_V + 2.5`, `amp = amp_V * 0.18`,
  `sigma = 0.40` fijo (NO escala con el ancho de V, así sale en el
  generador real).
- `trazo()` ya sumaba genérico sobre lo que tuviera `$ondas` -- agregarlas
  ahí alcanzó, sin tocar esa función. Los `foreach (['I','III','V'])` que
  marcan picos en el trazo (CaseSheetPdf::abr()) siguen sin tocar SN10/VII,
  a propósito: no se marcan con texto, son parte de la forma, no un pico
  que el alumno tenga que encontrar.

**Efecto de tasa** (`ondasClick()` gana `float $tasa = RATE_REF`):
`RATE_REF=21.1` (donde están medidos los valores normativos, ahí no
cambia nada), `RATE_LAT_SLOPE`/`RATE_AMP_DECAY` por onda (I la más
sensible, V la que mejor aguanta), y `RATE_NEURAL_FACTORES` que multiplica
el corrimiento/caída si el oído es neural (clave = `neural.sensibilidad_tasa`,
ya existía en el PHP). Verificado con números: a 90/s un oído normal
corre la V +0.41 ms y cae a 79 % (el generador real dice "~25-30 % y
~0.4-0.6 ms", justo en rango); un oído neural "severa" a la misma tasa
corre más y cae más.

**Corrección: sin fila extra en el PDF.** Un primer intento le agregó a
`CaseSheetPdf::abr()` un par MÁS a 80 dB con `TASA_ESTRES = 90.0` al final
de cada oído (rotulado "80·alta") para MOSTRAR el efecto. El usuario lo
frenó: el pedido era que la GENERACIÓN de la onda fuera sensible a la
tasa (que `ondasClick()` supiera calcularla si se le pide), no que
apareciera una curva nueva en la ficha -- y aparte "80·alta" no es
notación clínica reconocible ("soy experto en electro[fisiología] y no
tengo idea qué es", con razón). Se sacó la fila; `ondasClick()` sigue
siendo sensible a `$tasa` (con `RATE_REF` de default, o sea sin efecto si
no se pide otra cosa) y `CaseSheetPdf::abr()` vuelve a llamarla sin ese
argumento, como antes. `TASA_ESTRES` queda como valor de referencia SOLO
para los tests que ejercitan la sensibilidad del modelo, no para dibujar
nada.

**Ruido de fondo** (`CaseWaveforms::trazo()` gana `?int $ruidoSemilla`):
antes dos pasadas al mismo nivel salían pixel a pixel iguales, y una curva
"sin respuesta" salía perfectamente plana -- ninguna de las dos cosas pasa
en un registro real. `ruidoDeFondo()` es una textura determinística por
semilla (no una simulación de la promediación entera del generador real,
que tiene EEG pink+EMG, impedancia, rechazo de artefacto -- eso es
fidelidad al EQUIPO, no al examen, y el PDF a propósito no busca eso).

**Historia de ida y vuelta sobre cuánto ruido (mismo día):** con 5
sinusoides graves (0.6-8 ciclos en 12 ms) normalizadas por la SUMA de sus
pesos y `RUIDO_AMPLITUD_UV = 0.05`, el usuario lo vio "casi plana, eso no
pasa en el de PC" (con el generador real abierto al lado). Se probó una
versión más fuerte -- más componentes en frecuencias altas (2-36 ciclos) +
jitter de muestra a muestra, normalizado por RMS en vez de por la suma
(sumar sinusoides de fase independiente rara vez suma en fase, así que
dividir por la suma llana dejaba el resultado muy por debajo de lo
nominal) y `RUIDO_AMPLITUD_UV = 0.10` -- y esa versión el usuario la vio
"horrible", pidió deshacerla.

**Decisión final: volver a la primera versión** (5 sinusoides graves,
normalización por suma, `RUIDO_AMPLITUD_UV = 0.05`) -- es la que quedó.
No es que esa versión estuviera "mal" técnicamente; el juicio de cuánto
ruido se ve bien en una ficha impresa es del usuario, no algo que una
fórmula "correcta" (RMS vs. suma) resuelva sola. Si se vuelve a tocar esto,
confirmar con él antes de subir la amplitud de nuevo -- no asumir que
"más realista técnicamente" es "se ve mejor".

`CaseSheetPdf::abr()` arma la semilla con `crc32($caseId . '|' . $lado .
'|' . $i)`, `$i` el ÍNDICE dentro de la lista ya duplicada -- las dos
réplicas de un mismo nivel quedan con índices distintos, así que su ruido
sale distinto (se parecen, no son la misma pasada dibujada dos veces) y el
PDF sigue siendo reproducible (mismo caso -> mismo PDF byte a byte, ver
test nuevo).

**Ojo con el PRNG:** el primer intento usó un finalizador tipo Murmur3
(XOR + multiplicar por una constante de 32 bits) y PHP tiraba warnings
"not representable as an int" -- el producto de dos enteros de 32 bits se
pasa de los 64 con signo de un int de PHP en la mitad de los casos, cae en
punto flotante, y el `&` que sigue explota. Cambiado a un LCG de 32 bits
(Numerical Recipes, `estado = (estado*1664525 + 1013904223) % 2^32`): el
producto más grande que hace (2^32 * 1664525 ≈ 7*10^15) no se acerca ni de
lejos al límite de un int de 64 bits.

Tests: bloque nuevo en `tests/test_case_sheet_pdf.php` -- SN10/VII
(signo, proporción, orden de latencias), efecto de tasa (cero en RATE_REF,
neural degrada más que normal a la misma tasa), ruido (misma semilla =
mismo trazo, semillas distintas = trazos distintos, la diferencia es chica
frente a la señal) y reproducibilidad end-to-end (mismo caso, mismo PDF
byte a byte). Verificado además renderizando a PNG con `pdftoppm`: se ve
el valle+bump después de la V, las dos réplicas de un mismo nivel ya no
son idénticas a simple vista, y sigue en 6 páginas.

- [x] Revisión del docente sobre el PDF, 2026-09-10 (todo aplicado en el PDF
      **y** en la vista previa del editor donde correspondía):
      ósea unida con línea punteada y LDL con guiones más largos (dos
      discontinuas distintas); ósea y LDL solo de 250 a 4000 Hz, que es
      donde se miden; línea de 20 dB gruesa marcando el límite de la
      audición normal (sale de `CaseProfile::GRADES`, no de un 20 escrito a
      mano); logoaudiograma redondeado con cúbica monótona (Fritsch-Carlson,
      que no se pasa de 100 % ni baja de 0); promedios al paso de 5 dB y con
      las frecuencias entre paréntesis; timpanograma con eje Y al doble del
      pico de su curva, y la B --que no tiene pico-- tomando la escala del
      otro oído; reflejos en la tabla espejada del editor; acompañantes con
      su versión de la historia y sus rasgos de entrevista; la tabla de
      umbrales reemplazada por el detalle de enmascaramiento (`CaseMasking`,
      fórmulas copiadas de `response.py`/`DebugMkg.py`); curvas de ABR
      (serie del click por intensidad) y de VEMP (tres subtipos por oído),
      reconstruidas de los parámetros del caso en `CaseWaveforms`; y OEA con
      las cuatro pruebas --TEOAE, DP-grama, SFOAE y SOAE-- cada una en sus
      bandas y con su área normal (`CaseOae`).
- [x] Las escalas duplicadas entre PHP y JS ya no pueden separarse en
      silencio (2026-09-10): `tests/test_charts_vs_js.php` lee
      `public/js/case/*.js` y compara contra `CaseCharts` la tabla de
      atenuación interaural, el gap que enmascara la ósea, los rangos de los
      tres gráficos, las seis campanas del timpanograma y la fórmula del
      rollover. Unificarlos de verdad --que el editor lea las constantes
      desde PHP-- implicaba reescribir el dibujo del editor, que funciona;
      no vale el riesgo. Falla el test si alguien mueve un solo lado.

## El update mentía la versión (arreglado 2026-09-10)

Una docente reportó que la logoaudiometría seguía mal **después de
actualizar**: oído sano a 40 dB no entendía, y sólo entendía con 20 dB de
ruido en el oído malo. Esa conducta es el motor viejo de `CalculateLogo`
(rango `[mkg_min, mkg_max]` + curva sombra, hasta `ca161de`). En el motor
nuevo es **imposible**: `get()` devuelve `max(propio, cruce)` y el ruido
sólo aparece restando en los dos términos, así que enmascarar nunca puede
subir el puntaje.

El binario publicado estaba bien (verificado abriendo el PYZ del `LabSim`
de `rde8b2be`: el módulo `audiometria.logoaudiometry` trae el texto nuevo y
ya no trae `curva sombra`). El problema era el swap:

- `_UPDATER_SCRIPT` corre desacoplado con stdout/stderr a `/dev/null` y,
  después del `set +e`, ignoraba el resultado de cada `cp`.
- Al final escribía `BUILD_VERSION` **siempre**, hubiera copiado o no.

O sea: si la copia del ejecutable fallaba (permisos de una instalación con
sudo, disco lleno, lo que sea), el cliente quedaba con **código viejo y
etiqueta nueva**. Y como el updater compara contra `BUILD_VERSION`, el
update no se reintentaba nunca más: quedaba clavado ahí para siempre.

Ahora el script loguea a `resources/local_cache/update.log`, marca cada
copia fallida y sólo escribe `BUILD_VERSION` si no falló ninguna. Si falló,
la versión queda en la vieja y el próximo arranque vuelve a ofrecer el
update.

Para diagnosticar un cliente dudoso: `sha256sum LabSim` contra el hash de
`LabSim` en el `manifest.json` de la release que dice tener. Así se cazó
este caso: `BUILD_VERSION` decía `0.9.8-rde8b2be` y el ejecutable tenía el
sha de `rca161de`.

Y como el updater compara contra `BUILD_VERSION`, esa instalación **ya no
volvía a ver ninguna actualización**: quedaba clavada para siempre. Por eso
`check_for_update` ahora, cuando no hay nada más nuevo que ofrecer, compara
el sha256 del ejecutable contra el `manifest.json` de su propia release y
ofrece reinstalar el paquete completo si no coincide
(`_check_install_integrity`). Se hace una sola vez por build_id --marca en
`resources/local_cache/.install_verified`-- y si no se puede comprobar (sin
red, release sin manifest) no se molesta al usuario. Cubierto por
`tests/test_updater_integrity.py`.

Para destrabar a mano una instalación ya mentida, sin reinstalar: escribir
en `BUILD_VERSION` la versión real (la que diga el sha) y volver a abrir.

Pendiente de esta misma revisión (no tocado todavía):
- [ ] `Audiometer._mkg_on` exige `"Invertido"` en el canal del ruido. Si el
      alumno lo deja en Normal, el ruido **suena** pero llega
      `with_mkg=False`/`int_mkg=None` al motor y no enmascara nada: lo que
      se oye y lo que se simula no coinciden.
- [ ] `response.py:response_sdt_w_mkg` (mano levantada del SDT) exige
      literal `Speech Noise` (índice 5) → con cualquier otro ruido hace
      `downHand()` siempre; y sigue con el modelo viejo de rango + curva
      sombra, distinto del "mejor de las dos vías" que usa
      `CalculateLogo`. Son dos modelos para el mismo fenómeno.

### Los trazos del PDF no son el generador

`CaseWaveforms` (ABR y VEMP) y `CaseOae` reconstruyen la FORMA del examen a
partir de los parámetros del caso: mismas latencias normativas, misma
función latencia-intensidad (Hood, quiebre en 70 dB), mismas reglas del
patrón retrococlear --incluido que solo se aplican si el oído es neural, que
es lo que hace `if is_neural` en el generador-- y misma ley de atenuación de
la OEA. Lo que NO tienen es ruido, promediación, artefactos ni FSP: eso vive
en Python y sigue siendo la única fuente de verdad de la señal. El pie de
cada gráfico lo dice.

La copia de los normativos (`CLICK_BASE`, `CaseOae::TEOAE/DPOAE/SFOAE/SOAE`)
existe porque `resources/abr/` y `resources/oae/` no se despliegan con el
backend. Pendiente:
- [ ] Un test que compare esas constantes contra
      `resources/*/normative_data.json` del repo (como hace
      `test_charts_vs_js.php` con el JavaScript). Hoy se copiaron a mano y
      nada avisa si el JSON cambia.
- [ ] La normativa por curso (`AppConfig`, `normative_data.abr`) no se
      consulta: el PDF siempre dibuja con los valores por defecto. Si un
      curso tiene su propia tabla, su ficha debería usarla.

### Los chirp del ABR están mal catalogados

`CaseProfile::STIM_WEIGHTS` y el resto del módulo tratan "CE-Chirp" y
"LS-Chirp" como dos estímulos de banda ancha, y eso no existe: el CE-chirp
es de banda ancha y el **NB-chirp es frecuencial** (banda estrecha centrada
en una frecuencia), que es otra cosa y se lee contra el umbral de ESA
frecuencia. "LS" es el tipo de chirp (level-specific), no una familia
aparte: hay CE-chirp LS y NB-chirp LS.

Por eso la columna de umbral conductual de la ficha deja los chirp en `--`:
poner ahí un promedio de banda ancha sería tapar el error con un número.

- [ ] Decidir el catálogo real de estímulos (click, tone burst por
      frecuencia, CE-chirp de banda ancha, NB-chirp por frecuencia) y con
      qué umbral conductual se compara cada uno.
- [ ] Tocar los dos lados a la vez: `STIM_WEIGHTS` y `STIM_NHL_CORRECTION`
      en CaseProfile.php, y `STIM_MAP` en src/abr/ABR_generator.py, que son
      la misma lista escrita dos veces.

### La ficha de OEA no configura las transientes

El formulario guarda UN perfil de emisión por oído (tipo, umbral, caída por
banda, atenuación, ruido, sello, variabilidad) más el modo y los picos del
SOAE. Con eso el cliente arma las cuatro pruebas, pero **el TEOAE no tiene
ningún parámetro propio**, y son los que deciden si la prueba pasa o no:

- reproducibilidad (%) y estabilidad (%) del registro -- los normativos
  traen `min_reproducibility_pct` 70 y `min_stability_pct` 80, pero el caso
  no puede moverlos;
- nivel del click y número de barridos (`default_level_db_spl` 60,
  `default_n_sweeps` 260), que es lo que decide dónde termina el piso de
  ruido;
- jitter del estímulo y su tolerancia (`stim_jitter_db`), que es el control
  de que la sonda no se movió.

Un caso no puede, hoy, pedir un TEOAE con reproducibilidad baja: el
ejercicio de "la prueba no pasa porque el registro es malo, no porque el
oído esté mal" no se puede armar. Mismo hueco, más chico, en SFOAE
(supresor) y DP (niveles L1/L2).

- [ ] Agregar esos campos a la ficha de EOA (por oído, como el resto) y
      mandarlos en `cases.data['EOAS'][lado]`.
- [ ] Que el cliente los lea en lugar de sus defaults
      (`resources/oae/normative_data.json`), igual que ya hace con el
      umbral y las desviaciones.
- [ ] Mostrarlos en la ficha en PDF, al lado de los que ya están.

### La razón V/I normal es mayor que 1

Corregido el 2026-09-11: `NORM_VI_RATIO_MIN` estaba en 0.5, o sea daba por
normal una onda V de la mitad de la I. En un oído normal la V es MAYOR que
la I; por debajo de 1 la V está desproporcionadamente chica y ese es el
hallazgo retrococlear. Cambiado a 1.0 en los dos lados a la vez
(`src/abr/ABR_generator.py` y `CaseWaveforms::NORM_VI_RATIO_MIN`), porque si
se separan la ficha marca como alterado lo que el módulo da por normal.

Queda por revisar lo que cuelga de eso:

- [ ] `v_i_factor` del caso tiene default **0.45** y su ayuda dice "1.0 = sin
      caída" (ver ABR_NEURAL_DEFAULTS y views/case/_perfil.php). Con el
      criterio nuevo, un factor de 0.45 no es "la razón V/I" sino un
      multiplicador sobre la amplitud de la V; el nombre y la ayuda inducen
      a leerlo como la razón, que ahora tiene otro piso. Decidir si se
      renombra el parámetro o se recalibra su escala.
- [ ] `amplitude_v_i_ratio` en resources/abr/normative_data.json dice
      [2.5, 5.0] para la coclear: eso sí es una razón V/I de verdad y no la
      usa nadie para juzgar. Ver si el límite normal debería salir de ahí,
      por población y patología, en vez de una constante única.
- [ ] Los presets neurales (`ABR_NEURAL_PRESETS`) tienen v_i_factor entre
      0.30 y 1.0 pensados contra el piso viejo. Revisar si siguen dando el
      contraste que buscan.

### "Sin respuesta" (130) ya no es un umbral de 130 dB

Arreglado el 2026-09-11 en el backend. El audiómetro llega a 120: un 130
significa que el paciente no oyó ni al máximo, y tomarlo como número inflaba
los promedios 60 dB e inventaba gaps (restarle la ósea a un 130 da una
diferencia que nadie midió).

Qué hace ahora `CaseProfile::decompose`: recorta esos umbrales al tope del
audiómetro --ese oído es al menos así de malo, y eso sí es un dato-- y deja
la lista de frecuencias afectadas en `sin_respuesta`, para que quien derive
algo de ahí sepa que el número es un piso. El ABR de un estímulo cuyas
frecuencias no respondieron devuelve `null`, que la ficha y la vista previa
muestran como "sin respuesta"; lo que se guarda en `cases.data` sigue siendo
un entero (el tope), porque el cliente lee un número.

Pendiente, del lado del cliente:
- [ ] `src/audiometria/` y `src/abr/` siguen leyendo `Aerea`/`Osea` crudos.
      Si el alumno mide un caso con 130 cargado, el motor de la app va a
      tratarlo como 130 dB HL igual que hacía el backend.
- [ ] El formulario no distingue "no se midió" de "no hubo respuesta": los
      dos se guardan 130. En el LDL el 130 es "no se buscó" (lo pone el
      checkbox) y en la tonal es "no respondió". **No son lo mismo**: sin
      respuesta se anota con su símbolo y una flecha hacia abajo (ya se
      dibuja así en la ficha y en la vista previa, 2026-09-11), y no medido
      no se anota. Hoy sólo el LDL tiene cómo decir "no medido", con el
      checkbox por oído; la tonal necesita algo equivalente, por frecuencia
      --una casilla, o un valor reservado distinto del 130-- antes de que se
      pueda cargar un caso con frecuencias sin probar.


### La gradiente del timpanograma no discrimina nada

La ficha ya la muestra (2026-09-11), calculada igual que el equipo: altura de
la curva a ±50 daPa del pico sobre la altura del pico, entre 0 y 1
(`Z.move` en `src/impedanciometria/Z.py`, replicado en
`CaseCharts::gradienteTimpanograma`).

El problema es que da **0,85 en toda curva con pico**, sea A, As, Ad, C o Cs.
`Z_225.curve_z` arma la curva con `pressure_max = 200` fijo, así que todas
tienen el mismo ancho: a ±50 daPa del pico el coseno alzado siempre va en
`0,5 + 0,5·cos(π/4) = 0,854`. Lo único que la mueve es el ruido de medición,
y sólo en las curvas de compliance muy baja (As, Cs), donde el ruido pesa
respecto del pico; un B da 0,00 porque su compliance redondea a cero.

Además el sentido está invertido respecto de la gradiente clásica: acá 1 es
una curva ancha y 0 una en punta.

- [ ] Que el ancho de la curva salga de la letra y no sea fijo (un As/Cs
      rígido es ancho, un Ad puntiagudo) para que la gradiente signifique
      algo. Toca `Z_225.curve_z` y, en espejo, `CaseCharts::curvaTimpanograma`
      y `public/js/case/tympanogram.js`.
- [ ] Decidir si se informa la gradiente clásica (1 - esta) o se deja la del
      equipo. Hoy la ficha muestra las dos: la de la curva impresa, que sí
      distingue los tipos, y abajo la del equipo, que es la que el alumno lee
      en pantalla.

**Actualización:** el ancho por letra se resolvió el mismo día (ver
"Rangos de compliance y presión por letra") y el sentido el 2026-10-15: la
app, la ficha y el libro informan la gradiente clásica (ver "Gradiente del
timpanograma en el sentido clásico").

Decisión del 2026-09-11: la ficha **no** dibuja la curva de la app. Se probó
--el coseno alzado de ancho fijo, redondeado en el ápice-- y se volvió a la
curva impresa de siempre: ápice en punta, ancho por letra, eje fijo de 0 a
2 mL. Un timpanograma en papel se lee así, y esa es la convención de la
ficha; un Ad se sale por arriba de los 2 mL y se avisa en el rótulo, igual
que pasa en el equipo si el alumno no sube el cc. El costo es que hay dos
gradientes, y por eso están las dos filas.

### La compliance y la presión del timpanograma no se pueden anticipar

El caso guarda sólo la letra de Jerger. La compliance y la presión concretas
las sortea la app al abrir el equipo (`Z_225.create_auto`), con una semilla
`(id del paciente, oído, sonda)` que es un `random.Random` de Python y no se
puede reproducir desde PHP.

Por eso la ficha informa el **rango** por letra y dibuja el centro, en vez de
un número que no va a coincidir con el que vea el alumno.

- [ ] Si se quiere el número exacto en la ficha, hay que sortearlo en el
      backend al crear el caso y guardarlo en `cases.data`, y que la app lo
      lea en vez de sortear. Es el mismo patrón que ya se usa para todo lo
      demás del caso.

### Rangos de compliance y presión por letra (2026-09-11)

Los rangos que sortea la app venían mal y la ficha los imprimía tal cual:

- `Cs` sorteaba 0,01 a 1,3 mL, o sea una C normal con nombre de rígida: la
  ficha informaba "Cs, 0,01 a 1,30 mL" y dibujaba 0,66 mL, indistinguible de
  una C. Ahora `As` y `Cs` van 0,10 a 0,30 mL (rígidas de verdad) y no se
  solapan con `A`/`C`, que llevan la compliance normal 0,3 a 1,6 mL.
- El pico de `C`/`Cs` llegaba a -400 daPa, que es el borde mismo de la
  ventana de barrido: no quedaba pico que leer ni en la app ni en la ficha.
  Ahora va de -250 a -110 daPa.
- `Ad` llegaba a 4,0 mL. Topa en 3,0: igual queda sobre la escala de 2 mL y
  por eso la ficha lo rotula "pico sobre 2 mL, fuera de escala" --aviso que
  el PDF ya tenía y que ahora también muestra el editor.

Los tres rangos viven en tres copias (`FORMAS_JERGER` en
`src/impedanciometria/z_generator.py`, `CaseCharts::FORMAS_TIMPANOGRAMA`,
`SHAPES` en `public/js/case/tympanogram.js`) y `test_charts_vs_js.php` ahora
compara las tres --antes sólo comparaba PHP contra JS, que era por donde se
había colado el desfase.

La gradiente fija se arregló el mismo día: el ancho de la curva pasó a ser
función de la letra (`ANCHOS_JERGER`, en TW = ancho a media altura), en vez
de los 200 daPa fijos que daban 0,85 en cualquier curva con pico. Queda
A/As 80 daPa (la rigidez baja el pico, no lo angosta), Ad 60 (disyunción:
pico alto y en punta), C 100 y Cs 160 (la redondeada de la retracción con
efusión incipiente). El ancho es fijo por letra y no sorteado a propósito:
la ficha anticipa la gradiente que el alumno va a leer, y eso sólo se puede
prometer si no cambia entre barridos. Ahora el equipo informa 0,31 / 0,31 /
0,07 / 0,50 / 0,78.

El ancho viaja en el dataset (índice 6) porque al recargar una curva
guardada `Z.preCharger` la reconstruye con `manual=True` y ahí ya no hay
letra de dónde sacarlo.

Y la curva impresa de la ficha dejó de tener su propio ancho: se deriva del
mismo TW con `w = TW / (2 ln 2)` (`CaseCharts::anchoImpreso`). La forma
sigue siendo distinta a propósito --ápice en punta contra coseno alzado--
pero el ancho es un hallazgo y tiene que ser el mismo en la ficha y en la
pantalla. Por eso siguen siendo dos gradientes y dos filas.

- [ ] El sentido de la gradiente está invertido respecto de la clásica: acá
      1 es una curva ancha y 0 una en punta, y la de Brooks es al revés
      (`1 - esto`). No se tocó porque cambia lo que el alumno lee y la
      convención la define el docente, pero dar vuelta la resta en
      `Z_225._calc_gradient`, `Z.move` y `CaseCharts::gradienteDe` es todo
      lo que hace falta.

## Otoscopia: cono del espéculo e informe por cuadrantes (2026-09-11)

La ventana de otoscopia pasó a tener dos pestañas. "Otoscopio" es lo de
siempre (las dos fotos tapadas salvo el círculo que sigue al mouse) más dos
botones de tamaño de cono: pediátrico (radio 42 px, lo que se veía hasta
ahora) y adulto (84 px, el doble de diámetro). "Informe" es nueva: el
esquema de la membrana timpánica por oído, con los cuatro cuadrantes y la
pars flácida clickeables, una paleta de ocho hallazgos, las casillas del
CAE y observaciones libres.

El esquema y las claves (`anterior_superior`, `perforation`, `cae_cerumen`,
…) son los de OtoReport (proyecto aparte, `src/components/otoscopy/`) a
propósito: es la misma herramienta que el alumno va a usar en clínica, y
así un informe de LabSim se puede leer con lo que ya existe allá.

Decisiones que se tomaron sin preguntar:

- El informe viaja por el camino que ya existe para ABR/EOA/VEMP
  (`report_upload.php`, tabla `reports`) con un tipo nuevo `OTOSCOPIA`, y
  el docente lo ve como PDF desde admin/chat_detail.php igual que los
  otros. La alternativa era una tabla propia y una vista HTML aparte:
  misma información, el doble de superficie nueva.
- No se suben imágenes con este informe: lo que el alumno informa son las
  marcas, y la foto del caso ya la tiene el backend (`OtoscopiaPhoto.php`).
- El CHECK de `reports.tipo` no se puede ampliar con ALTER TABLE en
  SQLite: `Db::migrateReportsOtoscopiaIfNeeded()` reconstruye la tabla
  conservando los id (el PDF y las imágenes en disco se nombran a partir
  de `reports.id`). Corre desde admin → Base de datos → Aplicar schema.
  **Hasta que eso no se corra en el hosting, subir un informe de otoscopia
  falla con CHECK constraint.**

La subventana del MDI pasó de 520x340 a 940x580 y dejó de tener máximo
(`Layout::APPS['OT']`, `fix = [false, true]`): con dos pestañas y el
esquema por oído no entraba nada. El informe se acomodó para que quepa ahí
--esquema y paleta lado a lado, CAE en tres columnas-- y queda en 908x517
de mínimo. Como el layout viene del backend, esto solo cambia cuando se
despliega `Layout.php` y el cliente refresca su cache.

Los visores crecen con la ventana (Expanding), así que el círculo del cono
dejó de medirse en px y pasó a ser fracción del lado menor del visor
(0,19 pediátrico / 0,38 adulto): los 42 px de antes, sobre un visor de
220 px, eran ese 19%, pero con la ventana grande habrían dejado ver una
porción cada vez menor de la foto.

- [ ] Falta probarlo contra el backend real: el guardado se probó sin
      sesión (dice "no hay sesión iniciada con el servidor") y el PDF con
      el builder directo, no con una atención de verdad.
- [ ] No hay otoscopía neumática (movilidad de la membrana) ni checklist
      de hallazgos de membrana sin localización, que OtoReport sí tiene.
      Se dejó fuera porque el módulo de LabSim no simula insuflación.
- [ ] El informe no se guarda local: si el alumno lo llena sin conexión y
      cierra la atención, se pierde (sube best-effort, como los demás
      módulos). Distinto de ABR/EOA, ahí el informe al menos queda en
      pantalla para reintentar.

## Consola: los volcados de depuración solo para docente (2026-09-11)

Al empezar a atender, el impedanciómetro imprimía el caso entero
(`Z.preCharger` → `print(self.data)`: umbrales, letra del timpanograma,
volumen) y el motor de respuestas del paciente iba imprimiendo umbrales,
LDL y decisiones a medida que el alumno estimulaba. Para el alumno eso es
la respuesta del ejercicio servida antes de medir, y no alcanza con que la
consola no se vea: todo lo que pasa por `print()` queda además en el log
local (`core/Logger.py`).

`helpers.debug_print()` imprime solo si la sesión guardada es docente/admin
(lee `session.json`, cachea el permiso y lo invalida en
`reset_backend_session()`, que corre en cada login). Sin sesión no imprime:
el criterio seguro es callar. Se pasaron a `debug_print` los volcados de
`Z.py`, `h_z.py`, `response.py`, `Fowler.py` y el de la ficha en
`Agenda.py`.

- [ ] Los `print()` de los módulos de examen que quedan (ABR, EOA, VEMP)
      son mensajes de error, no volcados de datos, y siguen saliendo para
      todos. Si algún día imprimen datos del caso, tienen que pasar por
      `debug_print` también.

## Otoscopia: varios hallazgos por cuadrante (2026-09-11)

El informe guardaba un hallazgo por cuadrante (`cuadrantes[clave] = "x"`),
así que el segundo click pisaba al primero. En una misma zona se encuentra
más de una cosa --una perforación con timpanoesclerosis alrededor, una
retracción con placa-- y eso se estaba perdiendo.

Ahora cada cuadrante guarda una lista, y los hallazgos se dibujan según
qué clase de marca son (`TIPO_HALLAZGO` en OtoscopiaInforme.py):

- **De área** (retracción, efusión, timpanoesclerosis, colesteatoma,
  inflamación, miringitis): rellenan el cuadrante. Con varios, los 90° se
  reparten en franjas iguales -- con uno solo queda igual que antes. En la
  pars flácida son bandas verticales: un pie dentro de ese óvalo no se
  leería.
- **Puntuales** (perforación, tubo): marcador encima del relleno, a 0.78r
  para no caer sobre las siglas AS/AI/PS/PI, abiertos en abanico si hay
  más de uno. El tubo va como anillo y la perforación como disco: con dos
  discos del mismo tamaño y distinto color no se distinguen en el esquema
  chico.

La clasificación área/punto la decidió el código, no el docente: es cómo
se dibuja, no una afirmación clínica. Si alguna tiene que cambiar de clase,
es una línea en `HALLAZGOS`.

Click suma al cuadrante; volver a marcar el mismo hallazgo lo saca; sin
hallazgo elegido, el click vacía el cuadrante (está en el tooltip del
esquema). Al pasar el mouse, el tooltip dice qué hay marcado ahí: con
varios hallazgos encimados el dibujo solo no alcanza.

`ReportPdfBuilder::otoscopiaBody` acepta lista o string suelto, para que
los informes ya subidos con la primera versión sigan imprimiendo sus
hallazgos en vez de salir en blanco.

Los botones de la paleta son la leyenda del esquema, así que llevan el
mismo símbolo con que se dibuja el hallazgo (■ relleno de área, ● disco,
○ anillo) además del color, con el borde en 3 px para que el color se lea.
`glifo_hallazgo()` tiene que seguir a `_dibujar_marcador()`: si una marca
cambia de forma, cambian las dos. Los botones quedaron más anchos y la
subventana pasó de 940 a 1000 px (`Layout::APPS['OT']`).

## Consumo de la API del LLM (2026-09-12)

DeepSeek **no expone ningún endpoint de consumo**: su API solo devuelve el
saldo que queda (`GET /user/balance`), y el desglose por día o por modelo
vive únicamente en su panel web. Por eso la cuenta la lleva LabSim, llamada
por llamada, con el bloque `usage` de cada respuesta -- tabla `llm_usage` y
`src/LlmUsage.php`, panel en Admin -> IA Paciente.

Lo que se anota por llamada: tarea (`chat_paciente`, `sala`, `anamnesis`,
`oirs`, `prueba`), modelo, proveedor, curso, alumno, el corte de prompt
entre cache hit y miss, respuesta, razonamiento, total, la franja horaria y
si el texto salió usable.

Sobre el **horario diferido**: DeepSeek cobra precio pleno solo de lunes a
viernes, 01:00-04:00 y 06:00-10:00 UTC; el resto vale la mitad. En Chile
esa franja cae de madrugada, así que todo el horario de clases ya paga la
tarifa rebajada sin que haya que hacer nada. Se registra igual la ventana de
cada llamada porque el precio depende de CUÁNDO se hizo, y calcularlo
después con la franja en que uno mira el panel daría cualquier cosa.

Decisiones que quedaron tomadas, por si alguna hay que revisar:

- **Se guardan tokens, no plata.** El costo se calcula al mostrar con las
  tarifas de `llm_config` (tres: cache hit, cache miss y respuesta, en USD
  por millón, a precio pleno). Corregir una tarifa mal escrita arregla el
  histórico entero. Sin tarifas cargadas el panel cuenta tokens y no inventa
  ningún precio por defecto.
- **El prompt va separado en cache hit / miss.** Es lo que decide la
  factura: un token que pegó en cache cuesta unas 50 veces menos. Si el
  proveedor no reporta el corte, todo entra como miss -- de más, nunca de
  menos.
- **Una sola tarifa para todos los modelos.** Si conviven dos modelos con
  precios distintos (el general y el de anamnesis), el costo es una
  aproximación; el panel lo dice en la tabla por modelo.
- **Los días se cortan a medianoche hora de Chile**, no en UTC: con el corte
  en UTC "hoy" arrancaba a las 21:00 del día anterior. El desfase de una
  hora del horario de verano mueve una llamada de borde entre dos días, no
  el total, y no se persigue.
- **Retención de 365 días** (`LlmUsage::RETENCION_DIAS`), purgada al abrir el
  panel y no en cada INSERT: la limpieza no tiene urgencia y el camino del
  chat del alumno no debería cargar con un DELETE que no le sirve.
- **La llamada se anota aunque el texto no sirva** (`ok = 0`). El caso más
  caro de todos es el modelo de razonamiento que gastó miles de tokens
  pensando y devolvió `content` vacío: verlo subir es la señal de que hay que
  tocar el máximo de tokens.
- **`registrar()` nunca lanza.** Quedarse sin la estadística es molesto;
  cortarle la conversación a un alumno por no poder escribir una fila de
  contabilidad sería peor.
- Sin FK a `courses`/`users` en `llm_usage`: es contabilidad, y no tiene que
  bloquear el borrado de un curso o un alumno.

Pendiente:
- [ ] **Cargar las tarifas reales** en Admin -> IA Paciente (hoy quedan en 0,
  así que el panel muestra tokens y no costo).
- [ ] **Probarlo en el backend real**: nada de esto corrió contra la base
  viva -- acá no hay `pdo_sqlite` (solo `php -l`, balance de tags y el SQL
  validado aparte con `sqlite3`). Antes de mirar el panel hay que aplicar el
  schema en Admin -> Base de datos.

## Rediseño de la gestión de cursos en el backend (2026-09-12)

`admin/courses.php` llegó a 937 líneas en una sola vista de scroll: identidad,
tabla de alumnos, docentes, tablero de grupos, módulos, normativa ABR,
normativa VEMP y área de pruebas, todo apilado. Es insuficiente (no muestra
ningún **estado** del curso) y repetitivo:

| Repetición | Dónde |
|---|---|
| El roster dos veces | tabla "Alumnos" y tablero "Grupos" listan los mismos alumnos en la misma página |
| Normativa copy-paste | el bloque ABR y el VEMP son ~210 líneas gemelas (POST + render); la audiometría por curso (sección "Parámetros de audiometría configurables por curso") sería el tercero |
| Control de acceso | `require_course_access` clonada en `courses.php`, `inbox_send.php`, `group_move.php` y `agenda.php` |
| Selector curso -> grupo -> alumno | reimplementado en `agenda.php` y en `inbox_send.php` |
| N+1 en la lista de cursos | `Courses::teachers()` + `Courses::students()` por cada fila del `foreach` |

Decisión de diseño: **el tablero de grupos es el roster**. La tabla de alumnos
se elimina; lo único que aportaba y hay que conservar es el username, el
origen de Moodle, "quitar del curso" y la matrícula de candidatos.

### El tablero como única vista de personas

- Columnas: "Sin grupo" + un grupo cada una. La tarjeta del alumno lleva
  nombre, username en chico, badges de avance (citas pendientes / atendidas /
  última actividad) y menú (ver ficha en `student.php`, quitar del curso).
- Panel lateral "Matricular", colapsado: buscador, candidatos
  (`Courses::enrollableStudents()`) con los chips de origen Moodle que ya
  existen, alta manual y alta por texto. **Arrastrar un candidato al tablero
  matricula y asigna grupo en un solo gesto** (mismo `group_move.php` con
  `enroll=1`).
- Selección múltiple en el tablero: mover a grupo, quitar, generar códigos,
  exportar CSV.
- "Repartir en N grupos": crea los grupos y distribuye a los que están sin
  grupo. Hoy hay que crearlos de a uno y arrastrar cuarenta veces.
- Renombrar grupo en línea (`Courses::renameGroup()` ya existe y no está
  cableado a ninguna UI).

### El curso como hub con pestañas

`course.php?id=N&tab=...`, cada pestaña un partial en `views/course/_*.php` y
el POST centralizado en `src/CourseAdmin.php` (mismo patrón que el refactor de
`case_create.php`):

1. **Resumen** (nuevo): checklist de "curso listo" (módulos elegidos, al menos
   un docente, alumnos matriculados, grupos, citas futuras, LTI vinculado),
   próximos 7 días de agenda y alumnos sin actividad. Cada ítem enlaza a su
   pestaña.
2. **Personas**: el tablero de arriba, más docentes.
3. **Módulos y parámetros**: el checklist actual más las normativas unificadas.
4. **Agenda del curso**: `agenda.php` filtrada.
5. **Pruebas**: demo y limpieza de datos de prueba (ya existe).
6. **Vínculos**: contexto LTI (hoy vive en la vista de lista, donde no se
   encuentra).

### Un registro para las normativas por curso

`src/CourseParams.php` con la definición declarativa de cada key:

```php
'normative_data.abr' => [
    'module' => 'ABR', 'label' => ..., 'help' => ...,
    'shape' => [grupo => [campo => ['type' => 'number', 'step' => 0.0001, 'min' => 0]]],
    'defaults' => [...],
]
```

Un solo renderer (`views/course/_params.php`) y un solo handler genérico
(parseo, validación de rango, reemplazo completo del override, "volver a
default") sirven a ABR, VEMP y a la audiometría cuando llegue: agregar un
módulo pasa a ser una entrada en el registro, no otro card. Los defaults hoy
están copiados a mano del `normative_data.json` del cliente -- va un test que
falle si divergen (mismo criterio que `test_php_baseline.php`).

### Contexto de curso en el header

Selector "Curso: X" en `_layout.php` guardado en sesión; agenda, fichas,
dashboard y bandeja leen ese contexto y borran su propio `<select>`. Para un
docente con un solo curso, el selector no aparece.

### Fases

- [x] **F0** (2026-09-12): `Courses::canAdminister()` / `assertAdministers()`
      única (courses.php, inbox_send.php, group_move.php, agenda.php),
      `Courses::listWithCounts()` contra el N+1 de la lista, registro
      `src/CourseParams.php` + `views/course/_params.php` (los editores de
      ABR y VEMP salen del registro; `tests/test_course_params.php` compara
      los defaults contra los JSON del cliente y cubre `parse()`). De yapa:
      `rename_group`/`delete_group` ahora verifican que el grupo sea del
      curso (`groupBelongsTo()`), que era un agujero -- el `group_id` venía
      del POST sin comprobar.
- [x] **F2** (2026-09-12): el tablero es el roster. Se eliminó la tabla de
      alumnos; las tarjetas llevan usuario, citas asignadas, cerradas y
      última atención (`Courses::rosterProgress()`), link a la ficha y
      quitar del curso. Panel de candidatos al costado: arrastrar matricula
      (`group_move.php` con `enroll=1` -> `Courses::enrollStudent()`),
      marcar + botón para tandas, chips por curso de Moodle, alta manual y
      pegar lista. Además "repartir en N grupos"
      (`splitUngroupedIntoGroups()`) y renombrar grupo en línea. El JS salió
      a `public/js/course/board.js`.
- [x] **F1** (2026-09-12): `courses.php` pasó de 937 a ~195 líneas de
      controlador; la vista vive en `views/course/_{tabs,resumen,personas,
      modulos,agenda,vinculos,pruebas,lista,params}.php` y todo lo que
      escribe, en `src/CourseAdmin.php`. Cada pestaña carga solo sus datos
      (el tablero de personas es lo caro y no se arma para mirar la agenda).
      Dos decisiones al pasar: (a) la URL sigue siendo
      `courses.php?id=N&tab=...` y no `course.php`, para no romper los links
      que ya existen; (b) después de un POST se vuelve a la pestaña de donde
      salió el formulario, deducida de la acción
      (`CourseAdmin::TAB_BY_ACTION`), en vez de meter un `<input hidden
      name="tab">` en los diecisiete formularios. `tests/test_course_admin.php`
      cuida las dos costuras: acción sin pestaña y pestaña sin partial.
- [x] **F3** (2026-09-12): pestaña Resumen con `src/CourseOverview.php` --
      checklist de "curso listo" (docente, alumnos, módulos, citas por
      delante, y grupos/Moodle como opcionales), próximos 7 días de agenda y
      alumnos que todavía no atendieron a nadie. La ventana de fechas se
      resuelve en PHP porque `appointments.fecha` es texto `dd-MM-yy`; hay
      test, incluido el cruce de año.
- [x] **F4** (2026-09-12): curso en foco en el header
      (`admin_course_context()` en `_layout.php`, guardado en sesión,
      `?curso=N` / `?curso=todos`). Lo leen agenda (borró su `<select>` de
      curso; quedan los de grupo y alumno), bandeja de entrada (borró el
      suyo) y dashboard (antes mezclaba las dos cohortes de un docente con
      dos cursos en el mismo promedio). Entrar a la página de un curso lo
      pone en foco. **Fichas clínicas queda afuera a propósito**: una ficha
      no pertenece a un curso, se comparte, y esconderla por estar parado en
      un curso haría creer que hay que volver a armarla.
- [ ] **F5**: ciclo de vida -- `code`/`term`/fechas en `courses`, clonar curso
      para el semestre siguiente, purga de datos por semestre, export CSV del
      roster. **A conversar antes de tocar nada** (2026-09-12): cómo se llama
      un periodo acá, si "clonar" arrastra casos/agenda o solo la
      configuración, y qué pasa con los datos del semestre viejo.

Se arrancó por F0 y F2 (lo que estorbaba); F1 después, porque partir en
pestañas encima del código duplicado hubiera sido mover basura de lugar.
Nada de esto se probó todavía en el navegador (acá no hay `pdo_sqlite`): los
partials sí se renderizaron en seco con datos de mentira y `E_ALL` como
excepción, que es lo que cazó una clave `origin` faltante en las tarjetas.

## Bandeja de entrada: lo que reciben los alumnos (2026-09-12)

`admin/inbox_send.php` lista de corrido todo lo que llegó a la bandeja de
los alumnos del docente (avisos de OIRS + mensajes de cualquier docente del
curso), con filtros por alumno, tipo, leído y texto. El ámbito es
`Courses::studentScopeSql()` -- única copia de "sus alumnos", con test
(`tests/test_inbox_scope.php`): un docente nunca ve el buzón de un alumno de
otro curso, ni editando `course_id` o `alumno_id` en la URL.

Decisión de tamaño (no había una respuesta obvia): abre en **resumen de 5**
mensajes y, apenas se filtra, muestra **todas las coincidencias** con tope
duro de 500 por página. El tope existe porque un filtro ancho en un curso
grande mandaría miles de filas de una; pasado el tope el listado sigue
completo, paginado.

- [ ] Probar en el navegador (acá no hay `pdo_sqlite`): las consultas sí se
      corrieron contra `sql/schema.sql` en sqlite con datos de mentira.
- [ ] A conversar: "Todos mis cursos" usa `teacherCourseIds()`, que incluye
      cursos inactivos -- o sea también alumnos de cursos archivados. Queda
      así a propósito (es historial), pero depende de F5.

## Fichas Clínicas: orden de botones y Eliminar como ícono (2026-09-15)

Feedback del usuario sobre `patients.php` (biblioteca de fichas): no se
entendía la diferencia entre "Reagendar" y "+ Otra cita", el orden de los
botones no era lógico (Editar debería ir primero) y "Eliminar" -- un botón
de texto del mismo tamaño que los demás, pegado al lado -- era fácil de
apretar de refilón (borra el caso completo con citas/rondas/atenciones,
sin deshacer).

- **Orden nuevo:** Editar ficha → Agendar/Reagendar → + Otra cita → PDF →
  PDF estudio → Eliminar (al final, separado).
- **Diferencia aclarada con `title`:** "Reagendar" cambia la fecha/hora de
  la cita que YA tiene (la reemplaza); "+ Otra cita" agrega una cita nueva
  SIN tocar la existente (para una segunda ronda). No cambió el
  comportamiento, solo el texto del tooltip.
- **Eliminar pasa a ícono** (`.action-btn-icon` en `patients.css`, nuevo):
  un tacho chico, gris, con más margen a la izquierda que separa del resto
  de la fila, mudo hasta el hover/foco (ahí se pone rojo). Es el primer
  botón-ícono del panel admin -- no había ningún precedente en el resto de
  `public/admin/*.php` (todos los "Eliminar" de ahí son botones de texto
  `.danger`) -- así que si se homogeniza el resto más adelante, el patrón
  ya está acá para copiar.

**Corrección posterior (mismo día):** el usuario volvió sobre esto -- ni
con el tooltip aclarado tenía sentido tener DOS botones para crear citas
en la misma fila. Se colapsaron "Reagendar"/"Agendar" y "+ Otra cita" en
un solo botón **Agendar**, que siempre apunta a
`agenda.php?schedule=<id>` (sin `force_round`). La decisión de
reemplazar la cita existente vs. agregar una ronda nueva se mueve
adentro del modal de `agenda.php`, que YA la tenía resuelta: cuando el
caso tiene cita, el modal se abre en modo "editar esta cita" y ofrece
un link "agendar una cita nueva →" (línea ~679, con `force_round=1`) sin
tocar la existente. No hizo falta tocar `agenda.php` -- el fork ya
vivía ahí, solo sobraba la entrada duplicada desde `patients.php`.

## Ficha de estudio: anamnesis redactada con IA como ficha clínica real (2026-09-15)

Pedido del usuario: la página 1 de la ficha de estudio ("Quiénes vienen a
la consulta" y el resto de la anamnesis) se leía como campos de
formulario, no como una ficha clínica real. Se acordó explícitamente NO
mandar esto a través de un LLM en cada pedido -- se genera **una sola
vez** con IA y se **cachea en el caso**; las fichas siguientes reusan lo
guardado.

**Precedente que se reusó, no se reinventó:** `AnamnesisDraft.php` ya
hace algo parecido (convertir hallazgos del caso en prosa clínica vía
`LlmChat::reply()`), pero para OTRO fin -- inventa antecedentes plausibles
para que el docente arme el caso. Lo nuevo (`EstudioRedactor.php`) no
inventa nada: toma los hechos que el docente YA decidió y los redacta
como prosa. Reusa el modelo/presupuesto/reintento de `AnamnesisDraft`
(`maxTokens()`, `model()`, `retryBudget()`) en vez de agregar un campo de
configuración aparte -- es la misma categoría de tarea (varios párrafos,
capaz con un modelo de razonamiento de por medio).

**Tres decisiones tomadas con el usuario antes de programar** (por
`AskUserQuestion`, no asumidas):
1. **Sin verificación docente** (a diferencia de `Anamnesis.ia`, que
   bloquea agendar hasta que se verifica): el docente es el único que
   puede pedir esta ficha igual, así que si algo sale raro lo nota él
   mismo. Un paso de verificación de más no aporta acá.
2. **Invalidación automática por hash**, no un botón "Regenerar": se
   hashean los HECHOS de origen (`EstudioRedactor::fuente()`), no la
   redacción; si el docente edita el caso y algo del hash cambia, la
   ficha de estudio se regenera sola la próxima vez que se pida, sin que
   nadie tenga que acordarse.
3. **Diseñado extensible**: la clave en `cases.data` es
   `EstudioRedaccion.<sección>` (hoy solo `'clinica'`, la constante
   `EstudioRedactor::SECCION_CLINICA`) para poder sumar otras secciones de
   la ficha de estudio a este mismo mecanismo más adelante sin rehacer el
   cacheo.

**Cómo queda armado:**
- `EstudioRedactor::fuente($data)`: arma los hechos que puede ver el
  modelo -- el MISMO recorte "seguro para el alumno" que ya usa
  `CaseSheetPdf::clinica()`/`sala()` en la ficha de estudio (antecedentes
  marcados, medicamentos/cirugías/otros, acúfeno vía
  `CaseSheetPdf::acufeno()` -que pasó a `public`-, comportamiento general,
  y cada acompañante con su versión/comportamiento -- nunca umbral, tipo
  de patología, disposición, ni conciencia/confiabilidad/interrumpe). Por
  construcción el modelo nunca VE un dato interno: no hace falta
  pedírselo por prompt, ese dato no llega al mensaje.
- `EstudioRedactor::hash($fuente)`: sha256 de esos mismos hechos.
- `EstudioRedactor::generate()`: arma el mensaje (los hechos en JSON) y
  llama a `LlmChat::reply()` con el `SYSTEM_PROMPT` (pide un relato de
  ficha clínica real, en 2-4 párrafos, SIN agregar ni un hecho que no
  esté en lo que se le dio, sin mencionar umbrales/dB/diagnóstico -- esto
  último es cinturón y tirantes, ya es imposible por construcción de
  `fuente()`). Responde JSON `{"texto": "párrafo1\n\npárrafo2"}`, mismo
  pelado de ``` que `AnamnesisDraft::parse()`.
- `EstudioRedactor::ensureFresh($caseId, $data, $usuarioId)`: el único
  punto de entrada del endpoint. Compara el hash guardado contra el
  actual; si coinciden y hay texto, no hace nada (deja `$data` como
  está). Si no, intenta generar y persistir (`Cases::actualizarDatos()`,
  nuevo método -- mismo criterio que `Cases::snapshotBeforeAppointmentDelete()`:
  NO toca `updated_by`, porque quien escribe es el sistema, no un
  docente editando la ficha). **Si el LLM falla por lo que sea (sin
  api_key, sin red, proveedor caído), atrapa el `Throwable` y devuelve
  `$data` sin tocar** -- ni rompe la ficha ni borra un texto viejo que ya
  hubiera. Verificado con test: con hash desactualizado y sin LLM
  configurado, el texto viejo sigue ahí.
- `CaseSheetPdf::clinica()`: si `$estudio` y hay
  `data.EstudioRedaccion.clinica.texto`, lo imprime como prosa corrida
  (`explode("\n\n", ...)` + un `parrafo()` por cada uno, bajo el
  subtítulo "Historia clínica") y OMITE el detalle mecánico (campos de
  Historia, aviso de Borrador IA, "En la consulta", `sala()` entera). Sin
  texto guardado, cae al detalle mecánico de siempre -- la ficha NUNCA
  depende de que el LLM haya contestado. La ficha DOCENTE nunca usa la
  redacción, tenga o no el caso una guardada: sigue con el detalle
  completo de siempre (verificado con test).
- Otoscopia (fotos + texto por fase) **no se tocó**: son fotos reales con
  su propio texto por fase, ya se lee como hallazgo de examen, no como
  formulario -- no era lo que el usuario señaló como el problema.

**Sin ciclo de `require`:** `EstudioRedactor.php` sí requiere
`CaseSheetPdf.php` (para reusar `acufeno()`), pero `CaseSheetPdf.php` NO
requiere `EstudioRedactor.php` de vuelta -- la clave `'clinica'` va
escrita a mano en `clinica()` con un comentario que dice que tiene que
coincidir con `EstudioRedactor::SECCION_CLINICA`, en vez de referenciar
la constante (que sí crearía el ciclo).

**Pendiente:** probar en el navegador con un caso real y una API key de
verdad configurada (acá no hay red ni `pdo_sqlite`; todo lo de arriba se
probó con `EstudioRedactor::fuente()/hash()/parse()` y con
`CaseSheetPdf::build()` inyectando una redacción ya guardada a mano, no
con una llamada real al LLM).

## Ficha de estudio: párrafos de la anamnesis redactada, justificados (2026-09-15)

La prosa de `EstudioRedactor` (arriba) salía con `textBlock()` alineada
solo a la izquierda, con el borde derecho irregular -- se veía mal al
lado de una ficha con tablas de bordes rectos.

- `MiniPdf::textBlock()` suma un parámetro `bool $justificado = false`.
  Con `true`, cada línea salvo la última del bloque se dibuja con
  `drawJustifiedLine()` (nuevo, privado): usa el operador `Tw`
  (espaciado entre palabras) del content stream de PDF para estirar la
  línea hasta `$maxWidth` exacto, y lo resetea a 0 antes del `ET` --si
  no, el espaciado le queda pegado a texto no relacionado que se dibuje
  después en el mismo bloque. Una línea sin espacios (no hay dónde
  meter `Tw`) cae al dibujo plano de siempre.
- `CaseSheetPdf::parrafo()` suma el mismo parámetro y lo pasa directo.
- Solo se usa en `clinica()`, en el loop que imprime los párrafos de
  `EstudioRedaccion.clinica.texto`: `$this->parrafo($p, 8.5, null, null,
  true)`. Ningún otro `parrafo()` del documento cambió --la ficha
  docente (sin redacción IA) sigue con el detalle mecánico de siempre,
  sin justificar.
- Verificado con `pdftoppm` (borde derecho parejo, última línea de cada
  párrafo suelta) y con la suite completa (3740 asserts, sin
  regresión).

## Deterioro tonal: "/" en vez de "0" (2026-09-15)

Primer intento: tratar solo la clave AUSENTE (`Carhart`/`Stat`/`Rosemberg`
no existe en el JSON, caso de antes de esta prueba) como "no
administrado", asumiendo que 0 en una celda presente era un hallazgo real
("sostiene el tono de inmediato"). **El usuario corrigió la premisa
clínica completa:** el valor que se guarda es el nivel al que se
estimuló, y ESE nunca es 0 -- si fuera 0 no se habría hecho la prueba. La
ayuda del formulario que decía "0 = sin deterioro" estaba mal.

- `CaseSheetPdf::supraliminares()`: la regla es por CELDA, no por clave --
  cualquier valor `<= 0` (sea porque la clave no existe, sea porque el
  campo del formulario nunca se tocó) imprime "/" en vez del número,
  mismo símbolo que ya usan las tablas de enmascaramiento para "no
  aplica". Esto incluye a propósito los casos AUTO-DERIVADOS del perfil
  auditivo: `CaseProfile::toneDecay()` sigue devolviendo 0 para oídos
  normales (no se tocó, es el motor el que mira las fórmulas, no la
  ficha), así que un caso derivado con oído sano va a mostrar "/" donde
  antes mostraba "0" -- tradeoff explícito, aceptado por el usuario vía
  AskUserQuestion en vez de agregar un flag "administrado" aparte.
- Verificado con `pdftoppm` sobre el fixture de test (que ya trae ceros
  reales mezclados con valores reales) y con la suite completa (3740
  asserts, sin regresión).

## Weber: revisado, ya estaba correcto (2026-09-15)

El usuario preguntó por el color/lado de las flechas de Weber. Se
verificó con render (`pdftoppm`): flecha izquierda roja = lateraliza a
OD, flecha derecha azul = lateraliza a OI -- ya coincidía con la
convención pedida, sin necesidad de cambios en `CaseSheetPdf::acumetria()`.

## Weber: flechas grises en "sin lateralización" (2026-09-15)

En el caso "centrado" (sin lateralización) `acumetria()` dibujaba las DOS
flechas en gris (`GRIS_SUAVE`), reservando el color OD/OI solo para
cuando lateraliza. El usuario lo notó: cada flecha debe ir siempre del
color de su lado, lateralice o no -- el color identifica el LADO de la
flecha (posición fija: izquierda=OD, derecha=OI), no si ese lado "ganó".

- `CaseSheetPdf::acumetria()`: la flecha izquierda siempre
  `CaseCharts::COLOR_OD`, la derecha siempre `CaseCharts::COLOR_OI`,
  se dibuje o no dependía ya de si lateraliza o está centrado (sin
  tocar esa condición). Verificado con `pdftoppm` y con la suite
  completa (3740 asserts, sin regresión).

## EstudioRedactor: sin juicios de valor sobre acompañantes (2026-09-15)

El redactor con IA (ver sección de arriba) sacaba prosa como "la madre...
se muestra conversadora, se va por las ramas y hay que traerla de
vuelta" -- un juicio de valor sobre un TERCERO (el acompañante), no un
hallazgo del paciente que es el sujeto de la ficha. El campo
`comportamiento` de un acompañante existe en `Sala` para que el LLM DE
LA SALA sepa cómo actuar ese personaje en el chat -- no es contenido
para la ficha clínica.

- `EstudioRedactor::fuente()`: el campo `comportamiento_en_consulta`
  ahora SOLO se arma para la persona con `es_paciente = true`. Un
  acompañante nunca lo recibe -- por construcción, no por instrucción al
  modelo (mismo principio que ya usa el resto de esta clase: el dato
  simplemente no llega al mensaje).
- `SYSTEM_PROMPT`: además, explícito por si el dato volviera a filtrarse
  algún día -- de un acompañante entra SOLO su versión de la historia del
  paciente, nunca un comentario sobre su propia actitud/personalidad en
  la consulta.
- El comportamiento del PACIENTE (si lo hay) sigue entrando, porque es el
  sujeto del procedimiento y sí es clínicamente relevante.
- Cambia el hash de `fuente()`: casos con redacción ya cacheada se
  regeneran solos la próxima vez que se pida la ficha (el mecanismo de
  invalidación ya estaba pensado para esto).
- Verificado llamando `EstudioRedactor::fuente()` con un acompañante con
  `comportamiento` cargado y confirmando que no aparece en el JSON que
  ve el modelo; suite completa sin regresión (3740 asserts).

## Botón manual para regenerar la anamnesis de la ficha de estudio (2026-09-15)

`EstudioRedactor::ensureFresh()` solo regenera si cambian los HECHOS de
origen (hash). No se entera si lo que cambió fue el PROMPT (como la regla
de no opinar sobre acompañantes, arriba) ni sirve si el docente quiere
simplemente probar de nuevo con los mismos hechos porque la redacción
salió mediocre. Pedido explícito del usuario: un botón manual.

- `EstudioRedactor::regenerate($caseId, $data, $usuarioId)`: fuerza una
  redacción nueva IGNORANDO el hash guardado. A diferencia de
  `ensureFresh()`, NO atrapa el error del LLM -- quien aprieta el botón
  necesita saber si falló, no quedarse con la redacción vieja en
  silencio.
- `patients.php`: nueva acción POST `regen_estudio` (case_id), con
  try/catch que arma `$error`/`$success` como el resto de la página.
- UI: menú de "tres puntitos" nuevo por fila (`<details class="row-menu">`,
  sin JS propio -- reusa el mismo cierre-al-clickear-afuera que ya tenían
  los `nav-group` del header, ahora `_layout.php` cierra
  `nav-group, row-menu` genérico) con un único ítem por ahora: "Redactar
  de nuevo anamnesis (IA)". Se eligió menú y no otro botón visible más
  porque la fila ya tiene cinco acciones -- deja espacio para sumar otras
  acciones secundarias después sin volver a amontonar la fila.
- Estilos nuevos en `patients.css` (`.row-menu`, `.row-menu-btn`,
  `.row-menu-dropdown`, `.row-menu-item`), sin CSS nuevo compartido: es
  específico de esta tabla, igual que `.action-btn-icon`.
- Verificado con `php -l` en los tres archivos tocados, suite completa
  (3740 asserts) y una llamada directa a `EstudioRedactor::regenerate()`
  confirmando que propaga la excepción del LLM en vez de un fatal error
  (acá no hay red para probar el camino feliz).

## Otoscopia: sin "Fase N", fotos al doble de tamaño y centradas (2026-09-15)

`CaseSheetPdf::clinica()` imprimía cada fase de otoscopia como una fila
de tabla "Fase N | <hallazgo>" seguida de las dos fotos (108pt de ancho
cada una) pegadas al margen izquierdo. El usuario lo corrigió: "Fase N"
es la lógica interna con la que se PROGRAMÓ el caso (progresión de
hallazgos en el generador), no algo clínico -- y las fotos quedaban
chicas para todo el espacio libre de la hoja.

- El texto del hallazgo (si lo hay) se imprime como párrafo simple, sin
  el rótulo "Fase N".
- `fotosOtoscopia()`: ancho de cada foto pasa de 108pt a 216pt (el
  doble), y el bloque OD/OI se centra en `anchoContenido` en vez de
  arrancar en el margen izquierdo -- `$x = MARGEN + (anchoContenido -
  anchoTotal) / 2`, con `anchoTotal` calculado sobre la cantidad de
  fotos que realmente existan (1 o 2), así que si falta una queda esa
  sola centrada, no descuadrada a la izquierda.
- Verificado con `pdftoppm` generando dos fotos JPEG de prueba en
  `data/otoscopia_photos/` (borradas después, no se suben al repo) --
  salen centradas, simétricas respecto al margen, y el texto sin "Fase
  N". Suite completa sin regresión (3740 asserts).

## Otoscopia: mismo título con franja que el resto (2026-09-15)

`Otoscopia` usaba `subtitulo()` (texto simple, sin franja) como si fuera
una subsección de la anamnesis ("Historia", "En la consulta"). El
usuario lo notó: no es una subsección de la entrevista, es un examen
propio (como la audiometría o la impedanciometría) y debe llevar el
mismo título con franja de fondo (`titulo()`) que todos los demás.

- `CaseSheetPdf::clinica()`: `$this->titulo('Otoscopia')` en vez de
  `subtitulo()`. Reserva por defecto (60pt), sin pasarle una reserva más
  grande pensando en las fotos -- `fotosOtoscopia()` ya reserva su propio
  espacio antes de dibujar, duplicarlo ahí metía a la ficha de prueba en
  una séptima página de más (falló `test_case_sheet_pdf.php` hasta
  sacarlo: la ficha tiene que seguir siendo generales+anamnesis, tonal,
  impedanciometría, ABR, OEA, VEMP -- 6 páginas fijas).
- Verificado con `pdftoppm` (franja igual a "Perfil auditivo"/"Anamnesis
  y hallazgos clínicos") y suite completa sin regresión (3740 asserts,
  6 páginas).

## Impedanciometría: letra de Jerger más separada de la esquina (2026-09-15)

La letra de Jerger sobre el timpanograma (OD arriba-izquierda, OI
arriba-derecha) quedaba pegada al eje "2.0 mL" y muy cerca del borde del
gráfico. El usuario pidió duplicar el corrimiento hacia el centro (y de
paso, hacia abajo -- mismo margen gobierna las dos direcciones).

- `CaseSheetPdf::impedanciometria()`: `$margenLetra` de 10.0 a 20.0pt.
  Un solo valor controla el desplazamiento horizontal (hacia el centro,
  desde cada esquina) y el vertical (hacia abajo, desde el techo del
  gráfico) -- duplicarlo mueve la letra en ambos sentidos a la vez.
- **Corrección:** con 20.0 la letra de OD ("As") seguía sobre la línea
  del eje izquierdo -- `CaseCharts::plotBox()` corre el marco del
  gráfico `EJE_IZQ = 24.0`pt adentro de `$x`, así que un margen menor a
  eso todavía cae encima del borde. Subido a 35.0pt (deja ~11pt de aire
  antes del marco); OI no tenía este problema (su borde derecho queda
  mucho más cerca de `$x + $ancho` que lo que el margen le resta) pero
  se corre el mismo tanto por usar la misma variable para los dos lados.
- Verificado con `pdftoppm` (antes/después, recorte de cerca del borde
  izquierdo) y suite completa sin regresión (3740 asserts).

## ABR: catálogo real de estímulos y vía ósea que sí cambia el trazo (2026-09-20)

El combo de estímulos del ABR listaba "Chirp" y "Ls-chirp" como si fueran
dos chirps de banda ancha y no existía el NB CE-Chirp LS, que es el
estímulo frecuencia específico que se usa de rutina. Además, por vía ósea
los chirps caían al bloque del click del normativo: el alumno cambiaba el
estímulo y el potencial salía idéntico.

- `STIM_MAP`: 11 estímulos (Click, CE-Chirp, CE-Chirp LS, NB CE-Chirp LS
  500/1k/2k/4k, Burst 500/1k/2k/4k). `STIM_BY_BAND` agrupa los que llevan
  banda (burst y NB chirp) y `stim_key()` arma `<estimulo>_<freq>` para
  los dos. La vía sigue siendo del transductor (Parámetros Avanzados), no
  un ítem del combo: el mismo estímulo por aire y por hueso es otra curva.
- `resources/abr/normative_data.json`: `ls_chirp` -> `ce_chirp_ls` (mismos
  números, solo nomenclatura) y bloque nuevo `nb_ce_chirp_ls` por banda,
  derivado del burst de cada población (adelanto de la V de 0.90/0.55/
  0.30/0.15 ms según banda, menos en las ondas tempranas, y +35%/+25% de
  amplitud). Se generó con script, no a mano.
- `get_baseline_values()`: la cascada de fallback ahora termina en la vía
  AÉREA de la misma población. Los ratios son propiedad del estímulo, no
  de la vía -- sin esto el chirp por vía ósea era el click.
- Compatibilidad: `LEGACY_STIM_LABELS` (rótulos guardados) y
  `LEGACY_STIM_KEYS` (`ls_chirp` en la tabla de umbrales del caso y en la
  normativa por curso). Un caso viejo no puede quedar sin umbral por
  estímulo en silencio: eso es exactamente el bug que se está arreglando.
- Backend: `CaseProfile::STIM_WEIGHTS` / `STIM_NHL_CORRECTION` (NB chirp
  ~5 dB menos de corrección nHL->eHL que el burst de esa banda),
  `CourseParams` (editor de normativa por curso), `CaseSheetPdf`
  (`estimuloLabel`, y `conductual()` ahora SÍ da referencia conductual
  para el NB chirp, que es frecuencial; solo los de banda ancha van con
  "--") y el preview del perfil.
- La tabla de umbrales de la ficha pasó de 7 a 11 filas: se le agregó
  `espacio()` antes de dibujarla (`tablaEn()` no corta páginas) y en la
  versión del docente la primera columna va más ancha con cabecera corta.

**Pendiente (no pedido, anotado acá):**
- El vibrador óseo no tiene techo de salida. En el equipo real son ~45-50
  dB nHL; hoy se puede pedir un ABR óseo de 80 dB y el generador responde.
- La ficha PDF muestra solo los umbrales por vía aérea. El caso ya calcula
  `umbral_por_estimulo_oseo`, así que la tabla ósea es solo maquetación.
- Un override de normativa por curso guardado con la clave vieja
  (`ls_chirp`) se sigue aplicando en el cliente por el alias, pero el
  editor de `normativas.php` no lo muestra bajo "CE-Chirp LS".

## ABR: normativa anclada en bibliografía, con cita (2026-09-20)

El usuario aportó `labsim_backend/resources/normativa/ABR_valores_referencia_latencias_interpico.xlsx`
(483 filas, 27 fuentes). Reglas que fijó: bibliografía más fuerte primero,
cita en todo pero solo donde la ve el DOCENTE, lo que no está publicado se
calcula, y el vibrador óseo llega a 50 dB y eso no es un bug.

**Qué se reancló (cada valor con su fuente, en el JSON y en normativas.php):**

| | antes | ahora | fuente |
|---|---|---|---|
| Click adulto ♀ I/III/V | 1.62/3.68/5.47 | 1.46/3.65/5.54 | F01 Sanfins 2026, n=244 |
| Click adulto ♂ | 1.65/3.85/5.70 | 1.47/3.75/5.68 | F01 |
| Amplitudes adulto (♀) | 0.21/0.37/0.60 | 0.44/0.47/0.54 | F27 Da Silva, n=100 oídos |
| Razón V/I generada | 2.85 | 1.23 | publicada: 1.66 ± 0.89 (F01) |
| Click niño | 1.58/3.78/5.60 | 1.48/3.50/5.50 | F04 Chalak (70 dB, llevado a 80) |
| Click neonato | 2.10/4.70/6.80 | 1.79/4.56/7.00 | F25 Rosa + F07 |
| Click adulto mayor | 1.75/4.00/5.90 | 1.84/3.91/5.84 | F21 Aguilar, n=196 |
| CE-Chirp LS | +3% amplitud | +22%, V −0.08 ms | F24 Cargnelutti, n=60 oídos |
| `LAT_SHIFT_FACTOR` onda I | 0.85 | 1.15 | F26 Hood (serie 80→40) |
| Función L-I bajo 70 dB | 0.3 ms/10 dB | 0.28 (70-50) y 0.50 (<50) | F26 vs F22 Delgado |
| Tasa, onda V 10→90/s | +7.6% | +13.6% | F13 Jiang (publicado 12-15%) |
| Polaridad | ×1.1 a todas las ondas | I ×0.82 y III ×0.85 en condensación | F27 (mismo click, dos polaridades) |
| Vibrador óseo | sin techo | 50 dB nHL (`BONE_MAX_OUTPUT_DB`); subido a 55 el 2026-09-21 (84bc3f19, la revisión lo ubica entre 45 y 55) | F18, que normaliza a 50/30/10 |

**El hallazgo de fondo (neonato):** lo teníamos al revés. El neonato real
tiene la periferia casi madura (onda I 1.79, contra 1.46 del adulto) y el
centro claramente inmaduro (I-V 5.21 contra 4.08). Nosotros le habíamos
puesto +30% en la onda I y +15% en el interpico. Con la regla de derivación
que entró antes (parte periférica escala con la onda I, parte central con
el I-V), ese error se propagaba a TODOS los estímulos del neonato.

**Lo que se calcula porque nadie lo publica:** ondas II, IV, VI y VII,
microfónica, amplitudes de niño y neonato, toda la vía ósea, el CE-Chirp de
banda ancha (no LS) y los cuatro NB CE-Chirp LS. Regla: conservar la forma
(posición relativa entre las ondas ancladas para la latencia, fracción de la
onda V para la amplitud) y fijar el nivel con lo que sí está publicado.

**Dos trampas que dejó el reanclaje, ya arregladas:** escalar la amplitud
onda por onda contra la tabla vieja dejaba la onda I más grande que la V en
vía ósea (dispara el criterio V/I en todo registro óseo), e interpolar la
amplitud de II y IV por posición las dejaba casi tan grandes como sus
vecinas. Las dos tienen test.

**Dónde se ven las citas:** `admin/normativas.php` (bloque "Fuentes", con n,
protocolo y enlace por fuente, y qué ancla cada población) y la ficha PDF
del docente, bajo la tabla de referencia. En la ficha de estudio y en el
panel del alumno NO aparece ninguna cita: el alumno lee un examen.

**Todo lo que el docente necesita está en el BACKEND, que es lo único que
él ve** -- el repo del cliente no lo abre nunca. Por eso la planilla vive en
`labsim_backend/resources/normativa/` (se descarga desde normativas.php, con
sesión de admin), las citas completas en `src/AbrReferences.php`, y los sets
publicados --Sanfins 2026, Aguilar-Madrid 2015, Hood, pediátrico (Chalak +
Rosa)-- aparecen en el selector de autor del caso junto con los suyos. Un
set publicado cubre solo lo que esa serie publica: el resto lo completa el
default campo por campo, y un set propio con el mismo id lo pisa. El JSON
del cliente conserva solo el ID de fuente por bloque, para no tener la cita
duplicada en dos repos.

**Pendiente:**
- El tramo de 1 a 3 años cae en `child`, que ya tiene valores de adulto;
  F11/F19 dicen que la equivalencia se alcanza entre los 9 meses y los 3
  años.
- Burst de 1-4 kHz: única fuente F23 en dB HL y sin click propio; nuestros
  valores siguen derivados. No usable sin el click de esa misma serie.
- Sexo y edad: nuestro salto ♂/♀ en la onda V (0.14) y el de adulto mayor
  quedaron dentro de lo publicado al reanclar; no hizo falta tocarlos.

## ABR: la forma de la onda cambia con el estímulo (2026-09-20)

Faltaba lo que el alumno ve antes que cualquier número: el burst de 500 Hz
tiene que dar ondas **anchas y romas** y el chirp, angostas. Hasta ahora el
estímulo solo movía latencia y amplitud, así que dos estímulos muy distintos
se dibujaban con la misma forma.

**Un solo motor**: cuánto se desparraman en el tiempo los aportes de la
partición coclear que el estímulo excita. Eso sale del retardo de la onda
viajera (tarde en el ápex, temprano en la base); el burst no lo compensa y
el chirp sí -- por eso el chirp "sincroniza". `STIM_DISPERSION` normaliza ese
desparramo al del burst de 500 Hz y `STIM_COMPENSATION` le resta lo que
compensa cada chirp (banda estrecha 0.5, banda ancha 1.0).

De ahí salen las dos consecuencias, con la misma cuenta:

- **Ancho** (`stimulus_width`, aplicado en `calculate_wave_parameters` junto
  al ensanchamiento por nivel y por desincronía). FWHM medido en el trazo:
  onda V 0.41 ms con click, 0.52 con NB chirp de 500 y 0.63 con burst de
  500; los chirp de banda ancha quedan apenas por debajo del click.
- **Amplitud de las ondas tempranas**. La tabla tenía el burst con la onda I
  **más grande** que la del click (ratios 1.05 a 1.52), al revés de F23
  (Pinto y Matas, n=40): *"con tone burst a 80 dB HL solo se identificó la
  onda V; las ondas I y III estuvieron ausentes en todas las frecuencias"*.
  Ahora la I del burst de 500 queda en 0.049 µV (0.11× la del click) y 2.2
  veces más ancha -- o sea, no se identifica. Se conserva gradiente por
  banda (a 4 kHz la I se sigue viendo) porque esa serie está en dB HL, que
  a 500 Hz es bastante menos nivel de sensación que a 4 kHz.

El NB CE-Chirp LS es el que muestra el argumento completo: misma banda que
el burst, pero la onda I vuelve a 0.146 µV (3× la del burst) y el trazo se
angosta de 1.15 a 0.84 ms. Eso es lo que el alumno tiene que poder ver.

F24 no reporta anchos, así que el afinamiento del chirp de banda ancha
(0.92 en la onda I, 0.96 en el resto) es derivado, no publicado, y está
marcado como tal.

## ABR: el caso registra con qué se construyó (2026-09-20)

Idea del usuario, y corrige algo que yo había planteado mal: no es que al
alumno se lo evalúe contra otro autor --nadie corrige sus marcas, la banda
normativa es ayuda de lectura-- sino que **el caso no dejaba rastro de con
qué set se armó**. Las desviaciones ya viajan con el offset autor-vs-default
adentro (ver `public/js/case/abr.js`, `buildValues`), así que después de
guardar un caso hecho con Hood y otro hecho con Sanfins son
indistinguibles, y la diferencia entre sets es del orden de la desviación
que el docente carga a mano.

Ahora `cases.data['ABR']['autor']` guarda `set`, `label`, `poblacion` y el
**baseline resuelto** -- no solo el id: los sets del docente se editan, y un
caso de hace seis meses tiene que poder decir con qué números se armó aunque
ese set ya no sea el mismo. El select del editor postea (antes no tenía
`name`) y vuelve a su valor al reabrir el caso. La ficha del docente lo
imprime bajo la tabla de referencia; la de estudio no.

**Bug que apareció haciendo esto:** `public/js/case/abr.js` tenía su PROPIA
copia de la tabla normativa por defecto, y se quedó vieja al reanclar (onda
I en 0.21 µV, neonato en 2.10 ms). O sea: los casos nuevos se armaban contra
una tabla que la app ya no usa. Había cuatro copias de los mismos números
--el JSON del cliente, `CaseWaveforms::CLICK_BASE`, `normativas.php` y el
JS--; quedan dos: la del cliente y la del backend, y las otras dos salen de
`AbrReferences::defaults()`, que las deriva de `CLICK_BASE`.

## ABR: rellenar los huecos de población y vía (2026-09-21)

Quedaban tres combinaciones sin cubrir, y una de ellas era la peor posible.

**1. Vía ósea en neonato y en adulto mayor: no existía.** Ninguno de los dos
tenía bloque óseo, así que caían a su propia vía aérea y devolvían la curva
**idéntica**: el vibrador dejaba de hacer efecto justo en el paciente donde
el ABR óseo *es* el examen -- el recién nacido que no pasó el screening y
hay que separarle transmisión de sensorineural. Ahora se deriva del aéreo de
su población con el mismo corrimiento que ya tenían adulto y niño (+0.20 ms
parejo, amplitud al 0.89).

**2. Sexo, solo entre 18 y 59.** Un hombre de 70 se dibujaba con la curva de
una mujer. `elderly` se parte en `elderly_male` / `elderly_female` con los
valores que F21 publica por sexo en su grupo de 45 o más (y con el III de
hombre-izquierdo corregido por la errata). En pediatría **no** se separa, y
eso no es un hueco: la diferencia por sexo aparece con la pubertad. La clave
vieja `elderly` sigue resolviendo (`LEGACY_POPULATIONS`) para los casos ya
guardados.

**3. De 1 a 3 años caía en `child`,** que ya tiene valores casi de adulto.
Población nueva `toddler`, interpolada entre el neonato de término y el niño
con una fracción por onda (0.88 la I, 0.84 la III, 0.80 la V: la onda V
madura última, F11 n=535 y F19). Control independiente: el I-V queda en 4.28
ms, entre los 4.81 que F25 mide a los 6 meses y los 4.02 del niño de 7 años.

Resultado: **7 poblaciones × 2 vías × 11 estímulos = 154 combinaciones, y
ninguna devuelve la curva del click**. Antes eran 5 poblaciones con dos de
ellas sin vía ósea.

**Trampa que apareció:** `CaseWaveforms::poblacion()` la comparte el VEMP,
cuya tabla no tiene ni `toddler` ni el adulto mayor por sexo -- caía al
fallback de mujer adulta en silencio. Se agregó `VEMP_POP_ALIAS`
(toddler -> child, elderly_* -> elderly) para que traduzca en vez de
perderse. El VEMP del cliente tiene su propia `Normativa.poblacion` y no se
toca.

Las franjas viven en tres lugares que tienen que decir lo mismo:
`ABR_generator.select_population`, `CaseWaveforms::poblacion` y
`public/js/case/abr.js`. Hay test en los dos primeros.

## Recién nacido: horas de vida y su transitorio (2026-09-21)

La edad se guardaba en años enteros, así que un bebé de seis horas y uno de
once meses eran los dos "0 años". No había forma de armar el caso más común
del screening neonatal, ni en el generador automático ni en la ficha.

**El campo.** `edad_valor` + `edad_unidad` (horas / días / meses) en la ficha
del paciente, solo cuando la edad va en 0. Se normaliza a `edad_horas` en
`cases.data` y vuelve a la unidad más legible al reabrir el caso (horas el
primer par de días, después días, meses pasado el mes y medio). La ficha PDF
imprime "6 horas de vida" en vez de "0 años".

**El hallazgo, que es el punto.** Antes de las 24 horas el conducto tiene
vérnix y restos de líquido amniótico y el oído medio todavía tiene
mesénquima: es una pérdida de transmisión REAL pero transitoria, que se
resuelve sola en dos o tres días. Por eso el screening con EOA antes de las
24 horas refiere mucho más que a las 48. `CaseProfile::neonatalTransientDb()`
lo modela como atenuación que decae exponencial (28 dB a las 0 h, τ = 24 h,
nada pasada la semana), y `project()` la reparte según lo que cada examen
atraviesa:

| horas | ABR aéreo | ABR óseo | atenuación EOA | lectura |
|---|---|---|---|---|
| 0 | 35 nHL | 20 nHL | 61.6 dB | EOA ausente |
| 6 | 35 nHL | 20 nHL | 48.0 dB | EOA ausente |
| 24 | 25 nHL | 20 nHL | 22.7 dB | EOA reducida |
| 48 | 20 nHL | 20 nHL | 8.3 dB | EOA presente |
| 168 | 20 nHL | 20 nHL | 0 dB | normal |

La EOA va al doble (cruza conducto y oído medio de ida Y de vuelta, mismo
criterio que la conductiva en `oae_attenuation_db`) y el ABR aéreo a 0.6. La
**vía ósea no se toca**: el vibrador saltea conducto y oído medio, y ese
contraste --aérea elevada, ósea normal-- es lo que dice que es transitorio y
no hipoacusia. El `type` del oído sigue siendo `normal`: si se derivara como
conductivo, el alumno leería una patología donde no la hay.

El cliente no necesitó cambios: la EOA ya lee `atten_db` del caso y el ABR
su `umbral_por_estimulo`, los dos proyectados por el backend.

**Pendiente de lo mismo:** la plasticidad craneal del neonato también hace
que el timpanograma de 226 Hz no sirva (hay que usar 1000 Hz) y que la vía
ósea neonatal tenga su propia calibración. Nada de eso está modelado: hoy el
timpanograma del recién nacido se dibuja como el de un adulto.

## Timpanometría del lactante: la sonda de 226 Hz no sirve (2026-09-21)

Segunda mitad del escenario neonatal. Bajo los 6 meses la pared del conducto
todavía es cartilaginosa y blanda, y su movimiento **domina** la admitancia
medida: con sonda de 226 Hz el equipo dibuja un pico que es de la pared, no
del oído medio. Un timpanograma "normal" a esa edad no descarta nada, y por
eso el estándar es sonda de **1000 Hz**.

El módulo ya tenía las dos sondas y `map_letter_for_probe()` ya convertía la
letra de Jerger en positivo/negativo para la de 1000. Lo que faltaba era el
error: a 226 Hz el lactante daba la letra real del caso, así que elegir mal
la sonda no tenía consecuencia y el hallazgo no existía.

Ahora, con sonda de 226 Hz y paciente bajo 6 meses, un oído cargado **B o N
se dibuja como A**. Las rígidas (As, Cs) se siguen leyendo como tales: lo que
la pared blanda agrega es movimiento, así que puede inventar un pico donde no
hay, pero no puede hacer que una compliance baja se vea alta.

El simulador tiene que **dejar cometer** el error: si a 226 Hz saliera plana,
el alumno nunca se entera de que eligió mal la sonda.

La edad sale de `edad_horas` cuando está (ver la sección anterior) y, si no,
de `edad` en años: con 0 se asume lactante, porque es el caso que hay que
poder armar. Con la edad exacta cargada, un bebé de 8 meses se comporta como
corresponde.

La ficha del DOCENTE lo avisa --si no, el caso parece mal armado cuando el
alumno informa timpanograma normal en un oído que el docente cargó lleno-- y
dice explícitamente cuál es el error que el ejercicio deja cometer. La ficha
de estudio no lo dice.

**Queda pendiente del mismo tema:** la calibración de la vía ósea del
lactante (suturas abiertas, menor atenuación interaural) sigue siendo la del
adulto.

## Vía ósea del lactante: calibración propia (2026-09-21)

Cierra el escenario neonatal. Los valores de referencia del vibrador --la
fuerza que equivale a 0 dB-- están definidos sobre **cráneo adulto**, en la
mastoides. El cráneo del lactante tiene las suturas abiertas y los huesos sin
fusionar, y eso lo hace más eficiente transmitiendo por vía ósea, sobre todo
en graves: el mismo nivel de dial le llega más fuerte a la cóclea.

`CaseProfile::INFANT_BONE_CALIBRATION_DB` = 15 dB en 500 Hz, 10 en 1 k, 5 en
2 k, 2 en 3 k y nada en 4 k. Se aplica pesando las mismas frecuencias que el
estímulo (un burst de 500 se lleva los 15 enteros, el click casi nada porque
lo domina la base coclear) y **solo a la vía ósea**: la aérea entra por el
conducto y no le importa el cráneo. Se desvanece con el cierre de las
suturas: completa bajo los 6 meses, nada pasados los 24, lineal en el medio.

Umbral óseo de un oído normal (10 dB HL parejo):

| edad | 500 Hz | 1 kHz | 2 kHz | 4 kHz |
|---|---|---|---|---|
| adulto | 30 | 25 | 20 | 15 |
| lactante 3 meses | 15 | 15 | 15 | 15 |
| 12 meses | 20 | 20 | 15 | 15 |
| 24 meses | 30 | 25 | 20 | 15 |

**La consecuencia es el punto:** como el gap se calcula restando, el lactante
normal muestra un **gap aéreo-óseo aparente de 15 dB en 500 Hz** que no es
conductivo, es de calibración. Es un error de lectura clásico en screening y
ahora el simulador lo reproduce. La ficha del docente lo avisa explícito; la
de estudio no, porque ahí es justamente lo que el alumno tiene que resolver.

Con esto el recién nacido queda coherente en los cuatro exámenes: EOA ausente
por el transitorio, ABR aéreo algo elevado, ABR óseo con su propia
calibración, y timpanograma que engaña con la sonda equivocada.

## Screening neonatal: calibrado contra tasas de pase publicadas (2026-09-21)

El usuario aportó las tasas de pase por franja horaria (TEOAE y AABR), los
modificadores y las 10 referencias. Eso cambia el modelo de raíz: **la
bibliografía no publica decibeles, publica porcentajes de pase**, así que
ahora la tabla manda y los dB son su consecuencia. La curva exponencial que
yo había estimado el día anterior queda reemplazada.

`NewbornScreening` (backend, con las 10 citas en el docblock):

| franja | TEOAE pasa | AABR pasa |
|---|---|---|
| 0-12 h | 0,40 | 0,85 |
| 12-24 h | 0,55 | 0,92 |
| 24-36 h | 0,75 | 0,95 |
| 36-48 h | 0,85 | 0,96 |
| 48-72 h | 0,93 | 0,97 |
| >72 h | 0,95 | 0,97 |

**Cómo se invierte.** Los dos umbrales en dB no se inventaron, se midieron
contra nuestros propios generadores: la TEOAE de este simulador cae bajo
criterio pasando los ~7,5 dB de atenuación total (o sea 3,75 dB de
conductiva, porque el sonido cruza de ida y vuelta), y el AABR de screening
a 35 dB nHL deja de pasar con ~25 dB de conductiva. Con esos dos puntos, la
función cuantil por tramos lineales reproduce **exactamente** las dos
columnas de la tabla en todas las franjas (verificado con 2000 percentiles
por franja, ±0,01).

**Cada oído tiene su percentil**, sorteado una vez y guardado en el caso: dos
recién nacidos de la misma edad no tienen la misma cantidad de líquido, y los
dos oídos del mismo bebé tampoco. Por eso uno puede referir y el otro no, que
es lo que se ve en el turno. Al reabrir el caso el percentil vuelve tal cual:
el mismo ejercicio no puede cambiar de resultado entre dos clases.

**Modificadores** (bloque "Recién nacido: circunstancias del parto" en la
ficha del paciente): cesárea (−12 h para la EOA, −4 h para el AABR: sin
trabajo de parto no se exprime el líquido), pretérmino tardío --derivado de
las semanas de EG, no es un campo aparte-- (−13 h / −6 h), pequeño para edad
gestacional (+8 h, pasa mejor), vérnix limpiado antes de medir (corta a la
mitad lo que refiere la EOA) y líquido persistente (deja de ser cuestión de
horas: 0,20 / 0,80).

**Tope de un mes**: pasado eso ya no es screening neonatal. El 5% que sigue
refiriendo a las 72 h es sonda, ruido y oído medio de verdad, no el
transitorio del parto; sin el tope, un bebé de ocho meses heredaba la tasa
del recién nacido.

La ficha del docente anticipa el resultado por oído con su porqué; la de
estudio no.

Lo que la tabla de "condición real" describe ya salía solo del modelo: la
hipoacusia sensorial ≥35-40 dB borra la EOA por el audiograma, y la
neuropatía deja la EOA normal con el ABR alterado (es el contraste que
`type = neural` ya hacía).

## A decidir: ¿los pacientes están congelados o envejecen? (2026-09-21)

Sale de querer "hacer nacer a un paciente X horas antes del turno del
alumno". Hoy el sistema no puede: no es una función que falte, es que nunca
se decidió qué es la edad de un paciente. **Hay que elegir una de las dos, no
las dos.**

**Cómo está hoy (congelado, aunque no esté escrito en ningún lado):**
- `edad` es un número estático en `cases.data`, puesto a mano por el docente.
- `fecha_nac` se DERIVA de la edad, con día y mes al azar (ver
  `views/case/_paciente.php`): es decoración para la ficha, no la fuente de
  verdad. Si el docente pone 30 años, la fecha se inventa para que cierre.
- Nadie recalcula nada con el paso del tiempo. Un caso de hace seis meses
  sigue teniendo 30 años.
- `edad_horas` (recién nacido) sigue el mismo criterio: son 6 horas para
  siempre, las abra el alumno hoy o el mes que viene.

O sea: lo que se implementó estos días es **coherente con el modelo
congelado**. Lo que no puede expresar es "nace X horas antes de la cita".

**Qué costaría el modelo que envejece.** No es solo cambiar un campo:

1. La fuente de verdad pasa a ser la fecha (y hora) de nacimiento, y `edad`
   se calcula. Eso invierte la relación actual y toca la ficha del paciente,
   la agenda y los PDF.
2. **El caso es un snapshot.** `api/sync.php` manda `cases.data` tal cual y
   solo re-manda lo que cambió (`updated_at > since`), así que una propiedad
   que depende del tiempo no puede vivir horneada adentro: al día siguiente
   está vieja y el sync no la refresca porque el caso no se editó.
3. Entonces el transitorio neonatal habría que resolverlo **en el momento del
   examen**, no al guardar: o el backend lo recalcula al entregar el caso, o
   el cliente lo hace al abrirlo. Lo segundo es lo único que sobrevive a la
   caché del sync, y obliga a portar `NewbornScreening` a Python (mismo
   patrón que `CaseWaveforms` espeja al generador, con test cruzado).
4. Hay que decidir **contra qué instante** se mide: la hora de la cita (que
   es lo que el docente quiere fijar) o el reloj real del alumno. Con la
   cita, "nace 6 h antes del turno" es exacto y el alumno que llega tarde ve
   un bebé de 6 h igual. Con el reloj real, el que llega dos horas tarde ve
   un bebé de 8 h -- más realista y más difícil de preparar.
5. Y lo incómodo: si los pacientes envejecen de verdad, un caso de "3 meses"
   guardado en marzo es un bebé de 9 meses en septiembre, y su audiograma
   pediátrico y su timpanograma dejan de corresponder. O los casos caducan,
   o envejece solo el recién nacido, o se congela todo salvo la edad exacta.

**Sugerencia para cuando se retome:** el híbrido más barato es congelar todo
como está y agregar UN campo al caso del recién nacido, "horas de vida al
momento de la cita", resolviéndolo contra la hora de la cita y no contra el
reloj. Cubre el caso de uso real (preparar el turno) sin abrir la lata de que
el resto del padrón envejezca.

## Vía ósea del ABR: ley por nivel, lactante invertido y solo onda V (2026-09-21)

Segundo aporte bibliográfico del docente (12 referencias: Beattie 1998, Cobb
y Stuart 2016 I y II, Yang 1987, Stuart 1993, Türkman 2018, Seo 2018).
Contraste contra lo que teníamos:

**Lo que ya estaba bien.** La onda V del click óseo del adulto cae dentro del
rango publicado en los tres niveles medidos (45, 30 y 15 dB nHL), con menos
de 0.1 ms de diferencia. Y el tope de salida del vibrador que pusimos ayer
(50 dB) coincide con el "45 a 55 dB nHL" de la revisión. Los interpicos por
edad también caen en rango: neonato 5.21 contra 4.9-5.3 publicado, 1-3 años
4.28 contra 4.2-4.5, adulto 4.08 contra 3.9-4.2.

**Lo que estaba mal: el signo del lactante.** El modelo le sumaba a TODAS las
poblaciones el mismo +0.2 ms por vía ósea. La bibliografía dice lo contrario
para el bebé: su onda V por vía ósea es **más corta** que por vía aérea, y
más corta que la del adulto. El cráneo sin suturar transmite mejor y el
vibrador saltea un oído medio que todavía tiene mesénquima, así que **por vía
ósea el bebé se parece mucho más a un adulto que por vía aérea**. Con el
offset de adulto, el neonato quedaba 0.5-0.6 ms tarde en los tres niveles --
justo en el examen que define su conducta clínica.

**Lo que faltaba: la corrección no es fija, depende del nivel.** Beattie
1998 (B-71): +0.3 ms a 40 dB, +0.4 a 30, +0.5 a 20, +0.8 a 10, y a 55 dB no
hace falta corregir. Es la misma idea que la función latencia-intensidad pero
de la VÍA: el vibrador rinde menos cerca del umbral. Ahora está como
`BONE_LAT_CORRECTION` e interpola entre esos puntos.

Al lactante no se le aplica esa corrección: su función latencia-intensidad
por vía ósea es más plana (0.45 contra 0.52 ms/10 dB en la tabla publicada).
Se pondera por cuánto cráneo sin suturar le queda (`INFANT_POPULATIONS`:
neonato 1.0, 1-3 años 0.5). Resultado: 6 de las 9 celdas de la tabla caen
dentro del rango y las otras tres se pasan por 0.03, 0.05 y 0.15 ms.

**Lo que faltaba: por vía ósea solo la onda V es confiable.** La I y la III
rara vez se identifican --menos energía, espectro más pobre en agudos (que es
la zona que genera la I) y el artefacto del transductor tapando los primeros
milisegundos--. `BONE_WAVE_AMP` las reduce y `BONE_WAVE_WIDTH` las ensancha.
En el trazo, click de 50 dB en adulta normal: por aire la onda I sale en
0.168 µV y por hueso en 0.018, bajo el piso de lectura, mientras la V
sobrevive (0.350 contra 0.368). Buscar interpicos en un registro óseo es un
error que el ejercicio ahora deja cometer.

**Dos cosas que NO toqué, porque son decisión del docente:**

1. **El chirp por vía ósea.** La fuente nueva da la onda V del CE-Chirp entre
   1.0 y 1.5 ms más corta que la del click, y ella misma aclara "depende de
   cómo el equipo referencia el tiempo cero". Eso contradice de frente a F24
   (Cargnelutti, click y chirp en los MISMOS sujetos), que no encuentra
   diferencia significativa de latencia. No son datos incompatibles: son dos
   convenciones de tiempo cero. Aplicar los 1.0-1.5 ms rompería el anclaje de
   F24 que ya está en el modelo. Hay que elegir qué equipo simulamos.
2. **La referencia de umbral de la vía ósea.** El dato de Cobb y Stuart es
   fuerte: adultos con audición normal dan 3.75 dB nHL por aire y **18.75 por
   hueso**, mientras los lactantes dan 3.75 y 1.25. O sea, en el adulto el
   0 dB nHL óseo está referenciado mucho más "duro" que el aéreo. Nuestro
   modelo hoy los deja comparables (mismo umbral por las dos vías en un oído
   normal). Adoptarlo tal cual significa que **todo adulto normal mostraría
   15 dB de gap aéreo-óseo en dB nHL**, que es real pero exige que el alumno
   sepa que cada vía tiene su propia referencia. Es un cambio de fondo en
   cómo se lee el examen y afecta todos los casos existentes.

## Vía ósea: referencia propia de 0 dB nHL y tope de 55 (2026-09-21)

Aplicado lo que quedaba pendiente del aporte bibliográfico. Cobb y Stuart
2016 miden con click y audición normal: **adultos 3,75 dB nHL por aire
contra 18,75 por hueso; lactantes 3,75 y 1,25**. O sea, el 0 dB nHL óseo no
está referenciado como el aéreo --la fuerza que lo define se mide sobre
cráneo adulto-- y el que muestra un gap aparente es el ADULTO, no el bebé.
Eso da vuelta la nota que yo había escrito el día anterior.

`boneNhlOffset()` pasa de +15 dB en el adulto a −2,5 en el lactante, con el
cierre de las suturas en el medio (entero bajo 6 meses, nada pasados los 24).
Reemplaza la tabla por frecuencia que yo había inventado: la fuente es de
click, así que se modela lo que la fuente mide y no una dependencia de
frecuencia sin respaldo.

Click, con el tope del vibrador en **55 dB nHL** (la revisión lo ubica entre
45 y 55; se toma el tope, decisión del docente):

| caso (dB HL aire/hueso) | aéreo | óseo | aire − óseo |
|---|---|---|---|
| adulto normal 0/0 | 10 nHL | 25 nHL | −15 dB |
| recién nacido 0/0 | 10 nHL | 10 nHL | 0 dB |
| conductiva 40/0 | 50 nHL | 25 nHL | +25 dB |
| conductiva 60/10 | 70 nHL | 35 nHL | +35 dB |
| sensorial 30/30 | 40 nHL | 55 nHL | −15 dB |
| **sensorial 35/35** | 45 nHL | **sin respuesta** | -- |
| mixta 60/30 | 70 nHL | 55 nHL | +15 dB |

**La ventana útil es angosta y esa es la enseñanza**: un adulto normoyente ya
gasta 25 de los 55 dB, así que con una sensorial de 35 dB HL el umbral óseo
se va del alcance del vibrador. Por vía ósea no se encuentra nada, y no es
un error del examen: el ABR óseo sirve para separar transmisión de
sensorineural en pérdidas leves y moderadas, y deja de servir enseguida.

**Bug previo que destapó esto.** El backend escribe `null` para decir "sin
respuesta" (ninguna frecuencia respondió, o el umbral se fue del vibrador),
pero el cliente lo leía como "sin dato" y caía al umbral escalar del oído:
dibujaba una respuesta que en el caso no existe. Ahora `case_threshold`
distingue la clave ausente (cae al escalar, como siempre) de la clave
presente en null (`NO_RESPONSE_DB`, no responde nunca). Afectaba también a
la vía aérea, no solo a la ósea.

## Enmascaramiento: la IA del ruido es la del fono, no la del estímulo (2026-09-21)

Bug que encontró el docente. El enmascaramiento se le entrega al oído
contrario **con un fono**, aunque el estímulo vaya por hueso. El modelo
usaba la atenuación interaural del ESTÍMULO para decidir cuánto ruido cruza
de vuelta al oído que se está midiendo, así que con vibrador (IA = 0)
cualquier nivel de masking sobreenmascaraba: 70 dB de ruido le subían el
umbral a 70 al oído en estudio.

Y entre fonos tampoco da igual. Conductiva en OD (óseo 30 nHL), estímulo de
55 por vibrador, ruido al OI:

| masking | inserción (IA 65) | copa TDH-39 (IA 45) |
|---|---|---|
| 70 dB | umbral 30, ok | umbral 30, ok |
| 80 dB | umbral 30, ok | **umbral 35, sobreenmascarado** |
| 90 dB | umbral 30, ok | **umbral 45, sobreenmascarado** |

Eso es el motivo clínico de preferir inserción cuando hay que enmascarar
fuerte, y ahora el simulador lo muestra. `masking_transducer` en la config
técnica; si no se declara, se usa el fono del estímulo, y con vibrador la
inserción (que es lo que se usa).

**Pendiente del mismo tema: el efecto de oclusión.** Tapar el oído contrario
con un fono de copa mejora su umbral óseo en graves 15-20 dB (con inserción
profunda, mucho menos). O sea, el fono que entrega el ruido cambia también
cuánto ruido hace falta. No está modelado, y para modelarlo bien habría que
decidir si el panel declara con qué fono se enmascara o se asume.

## A revisar: la respuesta justo en el umbral es demasiado clara (2026-09-21)

Salió comprobando el tope del vibrador. La amplitud de la onda V contra el
nivel de sensación, en oído normal:

| SL | amplitud | % de la de SL 40 |
|---|---|---|
| +40 dB | 0.480 µV | 100% |
| +20 | 0.378 | 79% |
| +10 | 0.279 | 58% |
| +5 | 0.216 | 45% |
| **0** | **0.150** | **31%** |
| −5 | 0.091 | 19% |
| −10 | 0.048 | 10% |

Estimulando JUSTO en el umbral del oído, la onda V sale en 0.113 µV con SNR
de 7.8 en un registro de 2000 barridos: se lee clara. Clínicamente, en el
umbral la respuesta es mínima y ambigua por definición -- es lo que obliga a
promediar más y a repetir para confirmar. Con esta curva, buscar umbral es
demasiado fácil y la maniobra pierde sentido.

Hay que empinar `WAVE_AMP_GROWTH` cerca del umbral (que a SL 0 quede en
~10-15% y no en 31%). Afecta TODOS los exámenes y todos los casos, no solo
la vía ósea, así que no se toca sin decidirlo: es de los cambios que
cambian la dificultad del ejercicio.

## Transductores: IA por población, topes de salida y artefacto EM (2026-09-21)

Tercer y cuarto aporte del docente. Contraste fila por fila:

| | nuestro | publicado | |
|---|---|---|---|
| IA inserción ER-3A | 65 dB | 60-70 | OK |
| IA supraaural TDH-39 | 45 dB | 40-50 | OK |
| IA vibrador, adulto | 0 dB | 0-10 | al borde → **5** |
| IA vibrador, **lactante** | 0 dB | **10-25, baja con la edad** | **no estaba** |
| Retardo supraaural vs inserción | −0.9 ms | 0.1 vs 0.9-1.0 → −0.8 | corregido |
| Tope aéreo | **el panel permitía 120** | 90-100 | **no estaba** |
| Tope óseo | 55 | 45-55 | OK |

**La IA ósea del lactante importa de verdad.** La cabeza es chica y el cráneo
sin suturar no conduce de lado a lado como el bloque rígido del adulto:
`interaural_attenuation()` da 5 dB en adulto, 13.5 a 1-3 años y 22 en
neonato. Es parte de por qué el screening óseo neonatal es viable sin
enmascarar en asimetrías moderadas.

**Topes de salida**: `AIR_MAX_OUTPUT_DB = 100`. El panel dejaba pedir 120 y
el generador lo tomaba como bueno; ningún fono entrega eso.

**Artefacto electromagnético.** El transductor es una bobina con un imán y la
corriente del click induce voltaje en los electrodos. Dos cosas nuevas:

1. **Se cancela con polaridad alternada** (se invierte con el estímulo, la
   respuesta neural en buena parte no). Ahora es la razón principal de
   alternar, más allá de la microfónica -- y explica por qué una onda I "que
   solo aparece en rarefacción" hay que mirarla con desconfianza. Antes el
   artefacto se sumaba igual en las tres polaridades.
2. **El vibrador es el peor de los tres y quedaba como el mejor.** La escala
   del artefacto se refería a 80 dB para todos, pero 80 está por encima de lo
   que el vibrador puede entregar: a su tope de 55 daba 0.02 µV, el más chico
   de los tres, cuando físicamente va apoyado SOBRE el hueso a centímetros
   del electrodo. Ahora cada transductor tiene su nivel de referencia (fonos
   80, vibrador 50) y en su nivel alto de trabajo queda:

   | transductor | nivel | artefacto | dura |
   |---|---|---|---|
   | inserción | 95 dB | 0.199 µV | 0.8 ms |
   | supraaural | 95 dB | 0.478 µV | 1.0 ms |
   | **vibrador** | **55 dB** | **0.475 µV** | **1.2 ms** |

   Sumado a que por vía ósea las ondas tempranas ya vienen reducidas
   (`BONE_WAVE_AMP`), eso es por qué se pierden tan seguido.

Y el supraaural es el caso feo por partida doble: artefacto grande Y casi sin
retardo acústico, así que el artefacto y la onda I quedan pegados en el
tiempo. A nivel alto la tapa o la deforma, y se lee una I temprana y grande
que es puro estímulo.

**Efecto colateral en un test previo:** `test_a_high_high_pass_eats_the_amplitude`
medía con polaridad alternada y su margen estaba calibrado con el artefacto
sumando. El artefacto es de baja frecuencia, así que el pasa-alto también se
lo comía y exageraba la diferencia. Se recalibró contra 500 y 750 Hz, donde
el efecto es inequívoco.

## Umbral, polaridad y sobreenmascaramiento: los cuatro puntos (2026-09-21)

**1. La respuesta en el umbral era demasiado clara.** Salía en el 31% de su
amplitud máxima estimulando JUSTO en el umbral, así que encontrar el umbral
era trivial. Ahora la ley es
`A(SL) = A_ref · (1 − e^(−SL/tau)) / (1 − e^(−SL_ref/tau))`, con el codo
suave reducido de 0.3·tau a 0.05·tau: queda en ~3% a SL 0 y 49% a SL 10.

Medido en una búsqueda de umbral real (oído de 30 dB, 2000 barridos):

| dB | SL | onda V | ruido | SNR | lectura |
|---|---|---|---|---|---|
| 40 | +10 | 0.184 | 0.012 | 15 | clara |
| 35 | +5 | 0.117 | 0.015 | 7.7 | clara |
| **30** | **0** | **0.023** | 0.011 | **2.0** | **dudosa** |

**Trampa que apareció**: anclar la normalización en SL 40 (como decía la
propuesta) invertía la razón V/I a nivel alto. Nuestras amplitudes
normativas están medidas a 80 dB nHL en oídos normales, o sea SL ~70, no 40.
Con el ancla en 40 cada onda crecía distinto por encima de ese punto --la
onda I, que arranca más tarde y satura más rápido, se iba 21% por encima de
su valor normativo-- y terminaba siendo más grande que la V. `AMP_SL_REF = 70`.

**2a. La cancelación del artefacto al alternar no es completa por vía ósea.**
El vibrador no es simétrico entre polaridades (empuja contra el hueso, que
no responde igual en los dos sentidos): queda un residuo del 15%
(`ARTIFACT_ALT_RESIDUAL`). En los fonos sí cancela.

**2b. Alternar ensancha las ondas** un 5%: promedia dos respuestas con
latencias apenas distintas.

**2c. La maniobra del tubo YA estaba** y es la que distingue artefacto de
respuesta: con el tubo pinzado el artefacto persiste y la onda V desaparece
(0.477 → 0.047 µV). Es el `ch_clamp` del panel, que se relee en cada tick de
la promediación.

**3. El sobreenmascaramiento se juzgaba contra el umbral equivocado.** El
ruido que cruza el cráneo llega a la cóclea **por vía ósea**, así que se
compara contra el umbral ÓSEO del oído medido. Con el aéreo se subestimaba
justo en las conductivas, que es donde el enmascaramiento importa. Conductiva
con aéreo 70 y óseo 25, estímulo aéreo de 80, ruido con inserción:

| masking | cruza | antes | ahora |
|---|---|---|---|
| 80 dB | 15 dB | ok | ok |
| 95 dB | 30 dB | ok (30 < 70) | **sobreenmascara** (30 > 25) |

**4. Efecto de oclusión: postergado**, con el aval del docente. Se concentra
bajo 1 kHz y el click y el chirp de banda ancha generan la respuesta desde
regiones más agudas; con inserción profunda además es chico. Solo va a pesar
cuando se agregue tone burst de 500 Hz por vía ósea con supraaural en el
oído contrario.

**Pendiente que quedó a la vista:** nuestro ruido residual es ~11 nV a 2000
barridos cuando el equipo tiene configurado un objetivo de 40 nV, y la
propuesta del docente usa 0.05 µV / √(barridos/1000) = 35 nV. O sea, el
trazo sale ~3 veces más limpio de lo que el propio equipo declara. Eso hace
el umbral más fácil de lo que debería incluso con la amplitud ya corregida.
No se tocó: la calibración del ruido tiene sus propios tests y toca FSP,
rechazo de artefacto y monitor de EEG.

## Ruido residual: calibrado y dependiente de los barridos (2026-09-21)

Dos defectos, y el segundo era peor que el primero.

**1. El trazo salía 3.7 veces más limpio de lo que el propio equipo
declaraba** (11 nV medidos con el objetivo en 40). El ruido se genera con
RMS 1 y DESPUÉS pasa por la banda de registro, que se queda con una
fracción -- el EEG es 1/f y el EMG es de alta, así que la mayor parte de su
energía cae fuera de 100-3000 Hz. El equipo mide el residual sobre el trazo
ya filtrado, así que la escala tiene que definirse ahí
(`NOISE_BAND_CALIBRATION`).

**2. El ruido dependía de la FRACCIÓN del objetivo, no de los barridos.**
El bloque era `objetivo / NOISE_BLOCKS`, así que al llegar al objetivo
siempre había los mismos bloques: pedir 4000 barridos daba exactamente el
mismo ruido final que pedir 1000. **Promediar más no servía de nada**, que
es justo la maniobra con la que se confirma una respuesta cerca del umbral.
Ahora el bloque es absoluto y el residual cae como 1/√N desde
`NOISE_REF_SWEEPS`.

Las dos cosas juntas cambian el ejercicio. Oído con umbral real de 30 dB,
SNR de la onda V:

| dB | SL | 1000 | 2000 | 4000 | 8000 |
|---|---|---|---|---|---|
| 45 | +15 | 5.4 | 8.9 | 13.0 | 18.9 |
| 40 | +10 | 4.1 | 6.6 | 11.2 | 13.3 |
| **35** | **+5** | **2.2** | **2.9** | **4.5** | **8.1** |
| 30 | 0 | 2.0 | 2.1 | 1.8 | 2.4 |

Con el criterio habitual (SNR ≳ 3), el alumno que promedia 1000 barridos
informa umbral 45; el que promedia 4000 llega a 35. El umbral real (30)
nunca se ve claro, que es la definición de umbral. Es exactamente lo que
pasa en la clínica y antes no pasaba.

**Tres tests se cayeron y los tres estaban midiendo el defecto:**

- El techo de seguridad del ruido (`NOISE_MAX_UV`) estaba expresado en
  unidades del ruido sin filtrar y quedó mordiendo en el caso normal: con
  la escala nueva, cualquier objetivo de 40 nV para arriba daba el mismo
  trazo y el ajuste del equipo dejaba de hacer efecto. Ahora está en
  unidades del trazo que se ve.
- El de rechazo de artefacto comparaba con el paciente QUIETO, donde
  apagar el rechazo casi no cambia nada. Ahora compara donde importa: con
  inquietud 0.8, el rechazo descarta 760 barridos y aun así deja el
  residual en menos de la mitad.
- El de la falsa onda V tenía margen de 1.5 calibrado contra el trazo
  demasiado limpio. Con el ruido real, la misma falsa onda pesa
  proporcionalmente menos: sigue siendo la pista, pero no tapa el
  registro.

## ABR: el FSP sale del trazo y el umbral del caso es el que se mide (2026-09-21)

Tres cambios encadenados que cierran el hueco que dejó la batería de
verificación (`verificacion_abr_eoa.md`, tests D6 y H1).

### 1. El FSP se calcula, no se declara

`fsp_puntos` del caso era el número que el equipo mostraba, degradado por
ruido y electrodos. Daba lo mismo con respuesta clara que sin respuesta, y
por eso D6 no salía solo. Ahora:

- `expected_fsp()` es la razón entre la señal que hay en la ventana de
  análisis (filtrada, como la ve el equipo) y el ruido residual medido
  sobre A−B: `1 + (A_rms / residual)²`.
- `observed_fsp()` sortea alrededor de ese valor con una F no central
  (df1 = 5, df2 = 250, la de Elberling & Don), así que dos registros
  iguales no dan el mismo número. Criterio 3.1.
- Que el FSP suba con el nivel, suba con los barridos y caiga con
  impedancias altas, paciente inquieto o banda mal elegida no se programa:
  sale de que todo eso ya está en el residual.

### 2. El ruido del paciente se declara por las CONDICIONES

`nivel_referencia` + `barridos_criterio` (N*) + `respuesta_en_referencia`
reemplazan al FSP declarado: "a tal nivel hicieron falta tantos barridos
para llegar al criterio". De ahí sale σ = A_rms·√(N*/2.1) y ese ruido vale
para todos los niveles. Los casos viejos se convierten al vuelo con
N* = 2.1·2000/(FSP@2000 − 1), que no depende del caso porque la amplitud
se cancela.

**El default del nivel de referencia es VACÍO = el propio umbral**, con
N* = 2000. Es lo que hace que las dos definiciones de umbral coincidan: el
umbral que declara el docente es el nivel donde el equipo dice "presente"
en la mitad de los registros con 2000 barridos. Correrse de 2000 es correr
el umbral que va a encontrar el alumno, y es la perilla para un paciente
más ruidoso o más quieto.

`residual_noise_nv` de Parámetros Avanzados dejó de escalar el ruido: es el
criterio con el que el alumno decide cuándo parar, no una propiedad del
paciente. Sigue siendo el respaldo del caso que declara AUSENTE la
respuesta en la referencia, donde no hay amplitud de la que despejar σ.

### 3. Umbral fisiológico ≠ umbral clínico

`PHYSIOLOGICAL_OFFSET_DB = 9.0`: la onda V se apaga 9 dB por DEBAJO del
umbral que informa el equipo, así que en el umbral clínico vale la mitad de
su amplitud. Sin esto, o la respuesta en el umbral era invisible (P de
detección 0.05, que era D6) o había que regalar amplitud.

El desfase solo corre el origen del nivel de sensación, así que **todo lo
que se mide lejos del umbral queda igual**: los `sl_min` de cada onda, el
ancla del normativo (`AMP_SL_REF`) y la referencia de la función L-I
coclear se corrieron los mismos 9 dB. El golden del modelo lo confirma:
solo se movió la onda V, y más cuanto más cerca del umbral (0.401 → 0.464
a 40 dB; 0.535 → 0.537 a 80).

El reclutamiento bajó de 0.65 a 0.8 de τ: contando el SL desde el umbral
fisiológico, un oído con umbral 60 estimulado a 80 dB llegaba al 95% de la
amplitud del oído sano, o sea se veía sano.

### 4. El zumbido de red se lleva puesto el FSP

Hallazgo al correr la regresión: sin tierra el equipo dibujaba el zumbido
pero el residual y el FSP no se enteraban, porque la interferencia se
generaba IGUAL para las dos mitades y se cancelaba exacto en A−B. Ahora se
reparte en cuadratura entre lo que sobrevive al promediado (`MAINS_COHERENT`
0.8, lo que se ve dibujado) y lo que entra con la fase de cada barrido
(`MAINS_INCOHERENT` 0.6, lo que no se cancela). Sin tierra: residual de 59
a 742 nV y FSP de 7.9 a 1.0.

### Barridos y umbral: 6 dB por cada mitad

Consecuencia medible del punto 3 y de la curva de crecimiento anclada en F1
(50 % de amplitud a 10 dB sobre el umbral fisiológico) combinada con el
1/√N del promediado: **cada vez que se parten los barridos a la mitad, el
umbral que encuentra el alumno sube unos 6 dB**. Medido sobre un umbral
declarado de 10 dB nHL: 500 barridos → 24,7 · 1000 → 17,7 · 2000 → 12,2 ·
4000 → 9,5.

El piso de esa serie no es el umbral declarado sino el **fisiológico** (1 dB
nHL en el ejemplo), así que promediando mucho se encuentra respuesta POR
DEBAJO del declarado y el escalón se va achicando (7,0 · 5,5 · 2,7 dB):
cerca del umbral fisiológico la amplitud tiende a cero y agregar barridos
rinde cada vez menos. Por eso el umbral del caso está **referido a 2000
barridos**, y el campo de la ficha lo dice.

Sirve para armar casos: con N* = 800 al nivel de referencia, el que se
detiene a los 400 barridos informa ~6 dB de más. Y explica por qué no hay
que empinar la curva de crecimiento para acortar esa diferencia: rompe F1,
que es la condición fuerte.

## Casos de recién nacido: se podían proyectar pero no armar (2026-09-21)

El motor neonatal estaba entero --transitorio por horas, tamizaje por franja,
referencia ósea del lactante, sonda de 1000 Hz-- pero el camino para ARMAR el
caso no llegaba hasta ahí. Lo que faltaba:

1. **`age = 0` bloqueaba el guardado** con "Falta la edad". O sea que ningún
   caso de maternidad se podía guardar, justo cuando la edad es el dato del
   ejercicio. Ahora 0 es válido si viene la edad exacta.
2. **El armado rápido no sabía de recién nacidos**: pedía años enteros y no
   escribía las horas de vida, así que el caso salía como "lactante de 0
   meses" sin transitorio ni tamizaje. Ahora tiene su bloque, y el botón
   sortea el turno (6-36 h, 37-41 semanas, 2700-3900 g) cuando la edad va en
   0 y el campo está vacío. Lo ya cargado no se pisa.
3. **El catálogo no filtraba por edad**: le ofrecía presbiacusia, NIHL y
   otoesclerosis a un bebé de diez horas, con los cuadros del turno perdidos
   entre setenta. `CaseProfile::SCENARIO_EDAD` (rangos) y `SCENARIO_NEONATAL`
   (los del turno, que van primero) más `scenariosParaEdad()`, espejados en
   `generator.js`.
4. **La población normativa iba por años enteros**: un bebé de ocho meses
   tomaba las latencias del recién nacido. Ahora las horas de vida mandan:
   menos de 3 meses `neonate`, hasta los 3 años `toddler`. Espejado en
   `select_population`, `CaseWaveforms::poblacion` y `abr.js`.
5. **La ficha del docente mentía sobre el tamizaje**: `resultado()` mira solo
   el transitorio, así que un GJB2 de 80 dB salía como "AABR pasa".
   `resultadoOido()` cruza transitorio, umbral ABR y estado de la EOA, y da
   el patrón que importa: neuropatía = TEOAE pasa + AABR refiere.

### Campos nuevos del nacimiento

`peso_g`, `torch` (+ `torch_sintomatica`), `uci_dias`, `ototoxicos` y
`exanguinotransfusion`, además de las semanas que ya estaban. De los números
salen los derivados, que no son campos aparte: `pretermino` (< 34 semanas,
distinto del tardío 34-36) y `muy_bajo_peso` (< 1500 g, JCIH 2019).

Los dos primeros mueven el tamizaje --prematuro −20 h TEOAE / −12 h AABR,
muy bajo peso −10 / −8, y se acumulan, que es la razón de que la UCIN refiera
varias veces más que la sala cuna--. **Las TORCH NO lo mueven**, y es a
propósito: no son líquido en el conducto, son riesgo de hipoacusia de verdad,
muchas veces progresiva o de aparición tardía. Un CMV que pasa el tamizaje y
a los seis meses ya no pasa es el caso que hay que poder armar, y taparlo con
un "refiere" al nacer lo arruinaría. Los indicadores de riesgo van a la ficha
del docente como antecedente y obligan a seguimiento; no inventan hipoacusia.

### Cuadros nuevos

`efusion_neonatal` (transmisión: el oído medio que no terminó de airearse, la
causa más común de "refiere" repetido en el rescreening), `pendred` /
acueducto vestibular dilatado (sensorial que puede PASAR el tamizaje y caerse
después) y `asfixia_perinatal` (neural: el otro camino a la neuropatía en la
UCIN, junto con la bilirrubina). Con eso el turno del recién nacido tiene
material en las tres categorías que hay que poder distinguir ahí --5
conductivas, 15 sensoriales, 5 neurales-- que es el ejercicio.

## Equipo de AABR (2026-09-21)

El backend razonaba en AABR --las tasas de pase de `NewbornScreening`, el
`resultadoOido()` de la ficha docente-- pero en la app no existía: el único
protocolo implementado era el ABR diagnóstico. El alumno podía emularlo
estimulando a 35 dB nHL y leyendo el rótulo del FSP, que es el mismo
estadístico, pero sin nada que le impidiera diagnosticar con un equipo de
tamizaje.

`src/abr/AabrMainWindow.py` es **otro equipo**, no un modo del ABR: comparte
generador, criterio y ruido del paciente, y no deja marcar ondas ni buscar
umbrales. Nivel fijo, y el equipo contesta PASA o REFIERE cuando el FSP cruza
el criterio o cuando se acaban los barridos.

**Un botón y una sola pantalla.** La secuencia la corre el equipo solo, en el
orden en que se toma de verdad, y se detiene donde falla:

1. **Sonda** — la comparte con el equipo de EOA, así que es la misma pantalla
   de probe fit (`oae/widgets/probe_check.py`) y el mismo sello del caso
   (`EOAS['sello_pct']`). Con el sello bajo 60 % se detiene ahí.
2. **Impedancias** — se muestran y listo, siempre OK a 20 kΩ. En tamizaje el
   límite es mucho más ancho que en el ABR diagnóstico, así que no frenan nada
   y no se modelan: el ejercicio del AABR no es el montaje.
3. **Registro** — promedia **mostrando la curva**: los equipos de tamizaje la
   muestran mientras registran. Lo que no hay es marcado de ondas ni escala de
   intensidades: una sola curva, al nivel del tamizaje.
4. **Resultado** — PASA o REFIERE, y el informe.

Al **ritmo real**: 900 barridos son unos 30 segundos, no uno. El tiempo sale de
la tasa (`EFICIENCIA_BARRIDOS`, ~1 de cada 3 barridos entra al promedio entre
el rechazo y las pausas del equipo), así que subir la tasa acorta la prueba
—que es la razón por la que los equipos de tamizaje estimulan tan rápido—.

Cambiar de oído vuelve al paso 1: la oliva se saca y se pone del otro lado.

### El informe

Un tamizaje no informa morfología, informa PASA o REFIERE; pero algo hay que
dejar escrito. El bloque de informe trae el resultado por oído precargado con
lo que dio y **editable** (informar distinto de lo que salió también es un
error y tiene que poder cometerse), las condiciones escritas solas (estímulo,
nivel, barridos, segundos, FSP, impedancias) y dos campos de texto:
observaciones y conducta.

Sube al cerrar la atención con tipo `AABR` --nuevo en `REPORT_TIPOS` y en
`ReportPdfBuilder`, que le dibuja su propio cuerpo sin curvas-- por el mismo
camino que los demás módulos de examen: `report_upload.php` resuelve la
atención con `appointment_id` + el alumno del token, así que el informe queda
colgado de SU atención. Sin tamizar y sin texto no se sube nada.

El panel de configuración queda a la vista y editable (nivel, estímulo,
transductor, tasa, barridos máximos, criterio, rechazo de artefacto, banda de
registro), que era el pedido: poder mover los parámetros delante del curso y
ver qué le pasa al resultado. "Restaurar valores de fábrica" los devuelve a
35 dB nHL / CE-Chirp / 6000 barridos / FSP 3,1.

### Cómo se habilita

`AABR` entra en `Layout::APPS` y en el Box de Electrofisiología, al lado de
ABR, pero **no** tiene switch propio en `Courses::MODULES`: se habilita con
ABR vía `MODULE_ALIAS` en `core/ui_helpers.py`. Ofrecer el tamizaje sin el
diagnóstico no tiene sentido, y así el docente prende una cosa y le aparecen
los dos botones. Es el primer alias de módulo; si aparece otro caso igual,
el patrón ya está.

### Lo que los tests fijan

Oído sano pasa y pasa rápido; hipoacusia real refiere; **neuropatía refiere
aunque la cóclea esté viva** (el patrón que justifica tamizar con AABR y no
solo con EOA); cortar el promedio antes de tiempo refiere a un sano --el
error de procedimiento que el ejercicio tiene que dejar cometer--; y el mismo
oído de umbral 45 refiere a 35 dB nHL y pasa a 60, así que subir el nivel
para "conseguir un PASA" se ve como lo que es.

### La hoja de tamizaje en el PDF

`CaseSheetPdf::aabr()`, **después de las OEA** y antes del VEMP: es la otra
mitad del mismo turno --se tamiza con las dos pruebas-- y se lee con los dos
resultados a la vista.

No repite el informe: dice qué tiene que contestar el equipo en este paciente
y **por qué**, que es lo que separa un rescreening de una derivación. La
columna "Por qué" distingue los tres caminos: transitorio de las primeras
horas, umbral por encima del nivel de tamizaje, o TEOAE presente con AABR
ausente (desincronía). En el recién nacido, debajo va el tamizaje esperado
por franja horaria con las circunstancias del parto y los indicadores de
riesgo del JCIH.

La hoja sale en todos los casos, también en un adulto: el AABR es un equipo
que el alumno puede usar con cualquier paciente y el docente necesita saber
qué debería dar. Lo que cambia es la nota de abajo.

## Parámetros avanzados del ABR: lo que faltaba (2026-09-21)

Los alumnos los buscaban y no estaban --el **2-1-2 del tone burst** es el
ejemplo que se repite--. Ahora el diálogo los tiene todos, repartidos en tres
pestañas (Estímulo, Registro, Promediación), pero **el modelo todavía no los
lee**: se dibujan, se guardan y viajan en el `technical_config` con la clave
con la que se van a leer.

Los que quedan pendientes están listados en `ABR_generator.UNCONNECTED_SETTINGS`,
que es documentación interna: **en pantalla no se distinguen** de los que sí
funcionan. Llegaron a estar en gris con un tooltip que decía que no afectaban
al trazo, y se sacó: es un equipo simulado y un equipo no le avisa al operador
cuáles de sus perillas están implementadas. Marcarlos rompe la simulación.

| pestaña | pendientes |
|---|---|
| Estímulo | duración del click, envolvente del burst (2-1-2, 2-0-2, 1-0-1, 2-2-2, 5-0-5, en ms), ventana (Blackman/Hanning/gaussiana/lineal), unidad de nivel, jitter de la tasa, presentación, ruido y offset de enmascaramiento |
| Registro | canales, ganancia, notch de red, pendiente del filtro, frecuencia de muestreo |
| Promediación | promedio ponderado, parada automática, ventana de análisis del FSP, suavizado |

**Conectar uno** es leerlo en el generador, darle su test, y sacarlo de
`UNCONNECTED_SETTINGS`: el test del diálogo exige que todo lo que siga en esa
lista esté dibujado y marcado, así que la lista se achica sola.

### El Storage de módulos se indexaba con len(APPS)

Abrir el AABR reventaba con `IndexError: list index out of range` en
`Storage.is_full`. La causa no era el módulo nuevo: `self.modules =
Storage(len(APPS))` asume que los `pos_z` del layout son un índice denso
desde 0, y no lo son --falta el 12, y los pos_z llegan hasta 21 con 21 apps--.
El último módulo del layout quedaba siempre justo afuera del Storage; hasta
ahora el máximo coincidía con `len(APPS) - 1` de casualidad. Ahora manda el
pos_z más alto, no cuántas apps hay.

## Oído sano de un chico: cero clavado (2026-09-21)

Generar "Normal para la edad" en un paciente joven daba umbrales de 0 a 10 dB
repartidos por frecuencia: la forma del cuadro (3-5 dB) más el jitter de ±4.
Eso es un normal de adulto. **A esa edad un oído normal oye en 0 dB HL en
todas las frecuencias y no hay otra forma**: la dispersión que trae la
audiometría del adulto es envejecimiento temprano, ruido y otitis viejas,
cosas que ese paciente todavía no tuvo. Dibujárselas le enseña al alumno un
normal que no existe.

`CaseProfile::EDAD_AUDICION_PERFECTA = 18`, expuesta en `CASE_CONST` y leída
por `generator.js` (`esCeroClavado`): bajo esa edad, el cuadro normal se
escribe en 0, sin jitter, sin norma por edad y sin gap. El corte va en 18 y no
en 15 porque es donde arranca ISO 7029 -- antes de esa edad la norma no dice
nada, justamente porque no hay nada que decir. Los demás cuadros no cambian:
un chico con otitis tiene su otitis sobre un oído de cero.

## Timpanograma de alta frecuencia en la ficha (2026-09-21)

El cliente ya modelaba la sonda de 1000 Hz --protocolo binario, positivo o
negativo, sin letra de Jerger-- pero la ficha no la mencionaba: el resultado
salía sorteado de la letra de 226 Hz con un gradiente de probabilidad, y el
docente no podía ni verlo ni fijarlo.

`Z1000_OD` / `Z1000_OI` en el caso, con tres valores: **derivado de la curva
de 226 Hz** (el default, y lo que traen los casos viejos), **positivo** y
**negativo**. El cliente lo respeta en `map_letter_for_probe(..., forzado=)`.

Es el mismo criterio que la SOAE: el caso que NECESITA un resultado concreto
--el lactante con el oído medio ocupado que a 226 Hz se ve normal y solo la
sonda de 1000 Hz delata-- no puede quedar librado a que la moneda acompañe.

## Recién nacidos: tres cosas que se notaron probando (2026-09-21)

### Las EOA salían presentes siempre

Un recién nacido de 14 horas con los dos oídos normales daba las EOA
presentes en todos los casos. La vista previa (`admin/case_project.php`)
proyectaba **sin las circunstancias del parto**, así que usaba el percentil
de líquido por defecto (0,5) -- y a esa edad 0,5 cae justo del lado que pasa.
Como al guardar **lo posteado le gana a la proyección**, ese default quedaba
escrito en el caso y el sorteo de `parseNacimiento` no se veía nunca.

Ahora la vista previa proyecta con `CaseForm::parseNacimiento($_POST)` --la
misma función que el guardado, ahora pública-- y el generador **sortea el
percentil de cada oído** al armar el caso y lo escribe en el formulario. Con
eso los dos caminos usan el mismo número y el turno del tamizaje vuelve a
tener sorpresa: a las 14 horas la TEOAE refiere en el 45 % de los recién
nacidos sanos, que es lo que dice la tabla.

### La madre habla y el bebé no

Bajo los 3 años (`Sala::EDAD_SIN_RELATO`, que ya era el corte de `CAP_NULO`)
el paciente no produce frases. Dos incoherencias:

- El acompañante podía quedar con "espera su turno: habla solo cuando le
  hablan a ella" mientras el paciente no puede hablar. `nivelInterrupcionCon()`
  lo fuerza a "contesta por el paciente" cuando el paciente es una guagua, y
  el generador escribe la tendencia a responder en 100.
- **Bug del prompt**: con conciencia bajo 40 --que es lo que le corresponde a
  un lactante-- el prompt le hacía decir al bebé que escucha bien y que la
  culpa es de la tele. Negar el problema es una conducta de RELATO: ahora esa
  línea solo entra si el paciente puede hablar. El generador además pone la
  conciencia en 0 por edad, no por cuadro.

## El informe de la TEOAE reventaba al cerrar la captura (2026-09-21)

`KeyError: 0` en `_store_report`, justo al terminar de medir el oído --con el
paciente en atención y la medición ya hecha--. `snr_per_band` y
`pass_per_band` vienen indexados **por frecuencia** (`{1000: 8.2, 2000: ...}`),
que es como los arma el generador recorriendo `normative['bands_hz']`, y el
informe los leía por posición.

No saltó antes porque el dibujo de las barras sí los trata como diccionario:
la pantalla se veía bien y el error aparecía solo al guardar. Ahora se leen
por frecuencia, tolerando la clave como texto (un caso guardado o un JSON la
pueden traer así), con tests que fijan que cada banda conserve SU número.

## Electrococleografía: el motor (2026-09-21)

`src/abr/ecochg.py` es el modelo del examen y `ABRGenerator.build_ecochg_curve`
el enganche. El ECochG cuelga de la ventana del ABR --mismo equipo, mismos
electrodos, mismo promediador, mismo ruido, mismo FSP-- y se separa solo en la
curva objetivo y en la ventana de análisis. La UI de medición y el bloque del
caso en el backend todavía NO están: ver "lo que falta" al final.

### Decisiones tomadas con el docente

- **El PA va hacia abajo.** El electrodo activo es el del oído (timpánico o de
  conducto), no el vértex, así que la negatividad coclear queda hacia abajo en
  pantalla. Es la convención opuesta a la del ABR de la misma ventana y es
  correcta: el montaje está invertido.
- **Se marca haciendo clic en la curva**, como en VEMP v2, con cuatro marcas:
  BL (línea de base), PS, PA y FIN (retorno a la base).
- **Las cuatro medidas**: razón de amplitudes PS/PA, razón de áreas, latencia y
  ancho del PA, y corrimiento por tasa.

### Decisiones de modelado (no había de dónde sacarlas)

1. **La altura del PS se despeja sobre la curva armada** (`calibrate_sp`), no
   con una fórmula cerrada. El hombro del PS cae sobre la rama ascendente del
   PA, así que en ese punto el trazo ya trae la cola de la gaussiana del PA; y
   con polaridad alternada el trazo es además el promedio de dos curvas con el
   PA en distinta latencia y amplitud. Con la fórmula cerrada un caso declarado
   en 0.55 se medía 0.43: el docente no podía poner un oído en el borde del
   límite y saber de qué lado iba a caer. Ahora lo medido es lo declarado
   (`test_the_measured_ratio_is_the_one_the_case_declares`, tolerancia 0.05).
   Se descartó calibrar a mano los coeficientes de la morfología: cualquier
   cambio posterior de anchos los habría vuelto a desalinear en silencio.
2. **La meseta se calibra SIEMPRE sobre la curva alternada**, sea cual sea la
   polaridad del equipo. Es la única sin microfónica encima, y la microfónica
   --que en una desincronía es más grande que el propio PS-- no tiene por qué
   cambiar cuánto PS produce esa cóclea. Así el PS es el mismo en las tres
   polaridades y lo único que cambia entre ellas es la MC, que es el punto del
   examen.
3. **La latencia de la MC sale de la normativa** (clave `MC` del bundle) más el
   retardo del transductor, y NO se deriva de la del PA. Derivándola del PA, la
   polaridad le corría 0.1 ms y la MC de rarefacción no cancelaba con la de
   condensación al alternar -- justo lo que el examen usa para separarla del PS
   y del PA. Era un bug real, no una simplificación.
4. **Las dos áreas se separan con una línea horizontal a la altura del PS**, no
   con un corte en el tiempo: área PS = lo que aporta la meseta, que corre por
   debajo de todo el complejo; área PA = lo que la espiga agrega por encima de
   esa meseta. Es la separación que reproduce los valores publicados (normal
   ~1.0, límite 1.94 con electrodo timpánico). Cortando por tiempo en el hombro
   la razón daba ~0.3 y no había contra qué compararla.
5. **El sumación se prolonga además de crecer** (`SP_TAIL_PER_RATIO`), desde la
   razón de un oído sano y no desde el límite. Sin eso, la razón de áreas y la
   de amplitudes decían exactamente lo mismo y la segunda no agregaba nada; con
   eso, el área cruza su límite un poco antes que la amplitud, que es el
   comportamiento clínico descrito.
6. **El límite de áreas se escala por electrodo** igual que el de amplitudes
   (1.94 timpánico → 2.43 de conducto → 1.70 transtimpánico, desde el
   2026-10-06; antes 1.46 con el límite viejo de 0.30). Un mismo oído no
   puede cambiar de diagnóstico al cambiar de electrodo
   (`test_the_electrode_moves_the_ratio_and_its_limit_together`).
7. **Ventana de 10 ms, no 5.** La razón de áreas se integra hasta que el
   complejo vuelve a la línea de base, y en un hidrops marcado la meseta se
   prolonga bastante más allá del PA: con 5 ms el examen no se podía terminar
   justo en el caso que interesa. Se descartó dejar 5 ms y que el alumno abriera
   la ventana: el equipo no avisa por qué no hay número, y el ejercicio pasaba a
   ser sobre la ventana en vez de sobre el hidrops.
8. **Ganancia del electrodo recalibrada**: 2.5 / 8.0 / 25.0 (conducto,
   timpánico, transtimpánico) contra el Cz-mastoides. El valor viejo de
   `tympanic` era 2.5 y con eso el ECochG salía con PEOR relación señal/ruido
   que un ABR, porque su banda (10-3000 Hz contra 100-3000) deja entrar unas 3
   veces más ruido. Un electrodo timpánico da PA de 1 a 5 µV, que es la razón
   clínica de meterse hasta la membrana.
9. **El PS necesita nivel** (`SP_SL_MIN` / `SP_SL_FULL`): el PA existe hasta el
   umbral pero el PS solo se hace medible con la cóclea bien empujada. Medir la
   razón a nivel bajo la da chica aunque el oído tenga hidrops, y el equipo no
   avisa: es el error que el ejercicio tiene que dejar cometer.
10. **Sin curva sombra ni canal contralateral.** Un electrodo timpánico está
    pegado a ESA cóclea; lo que capta del otro lado queda muy por debajo de su
    propia respuesta. El ECochG no es la prueba con la que se enseña
    enmascaramiento.

### Arreglo colateral: el pasa-alto sobre la época

`ABRGenerator.apply_filters` filtraba la época recortada con el padding corto de
`sosfiltfilt` (unas decenas de muestras), o sea le daba al filtro un tramo mucho
más corto que su propia respuesta al impulso (1/f = 100 ms para un corte de
10 Hz). Con eso el potencial de sumación --un desplazamiento DC de 2 ms dentro
de una ventana de 10-- desaparecía entero y el examen no se podía hacer. Ahora
la época se extiende con su propio borde (que es la línea de base, igual que en
el registro continuo del equipo) hasta cubrir tres constantes de tiempo del
corte, y después se recorta. Con cortes altos (100 Hz, ABR de 12 ms) el relleno
es corto y el resultado es el de antes: `tests/test_abr_generator.py` pasa igual.

### La medición (2026-09-21, misma tanda)

`src/abr/EcochgTable.py` es la tabla y el marcado vive en `AbrGraph`. Decisiones:

- **Las dos tablas conviven y se muestran según la prueba** (`apply_test_widgets`)
  en vez de una tabla que se reconfigura: el ABR y el ECochG no comparten ni una
  medida --ondas I-V e interpicos contra razones PS/PA-- y una tabla que sirviera
  para los dos iba a ser una con la mitad de las filas vacías siempre.
- **Solo el PA se pega al trazo.** La línea de base y el hombro del PS caen donde
  el alumno haga clic: ahí es donde decide, y de esa decisión sale la razón que
  informa. Pegarlos habría convertido el examen en apretar cuatro botones.
- **La marca recién puesta avisa solo en el ECochG** (`AbrGraph.notify_create`).
  En el ABR la marca la pone `measure_action` DESPUÉS de escribir la tabla con
  los valores de los cursores (latencia A, amplitud pico-pico A-B); avisar ahí
  habría pisado esos valores con la coordenada cruda del trazo.
- **El menú contextual "Eliminar marcas" se arma con las marcas de la prueba**
  y no con las cinco ondas fijas: un ECochG no tiene onda III.
- **El inicio del complejo no se marca**: es el último punto antes del PS en que
  el trazo seguía pegado a la base (dentro del 10% de la altura del PS). Pedir
  una quinta marca para un punto que el trazo ya define era ruido.
- **El corrimiento por tasa se arma con todas las curvas medidas del oído**, no
  con la seleccionada, y la fila dice entre qué dos tasas comparó: 0.3 ms entre
  11 y 21/s y entre 11 y 91/s no significan lo mismo.

Cubierto por `tests/test_ecochg_panel.py` (la costura completa: combo → equipo →
captura → marcas → tabla) y `tests/test_ecochg.py` (el modelo).

### El caso y el informe (2026-09-21, misma tanda)

El bloque `ecochg` viaja **dentro** del bloque ABR de cada oído
(`cases.data['ABR']['OD']['ecochg']`) y no en una clave propia: es la misma
prueba en el mismo equipo, una opción del combo de potenciales, y el cliente ya
lee ese diccionario como `preferences`. Tres campos: `sp_ap` (la razón medida
con electrodo TIMPÁNICO, que es la posición de referencia), `tasa` (cuánto más
se adapta el PA que uno sano) y `rar_cond_ms` (separación entre polaridades).

- **La microfónica no tiene campo propio**: se copia del patrón retrococlear
  (`neural.microfonica`). El ABR y el ECochG registran LA MISMA microfónica con
  distinto electrodo, y dos campos para el mismo potencial terminan
  contradiciéndose.
- **El eje `ecochg` del cuadro está solo en `meniere` e `hidrops_retardado`**,
  y el rango arranca sobre el límite pero pasa por el borde (0.42-0.68): un
  Ménière con la razón en 0.42 es tan real como uno en 0.65, y es el que obliga
  a mirar la razón de áreas. Un test verifica que ningún otro cuadro lo declare
  y que los rangos quepan en los topes del formulario.
- **Un oído sano tampoco sortea siempre el mismo número** (0.15-0.32): un valor
  calcado delata cuál es "el" valor normal.
- **Un campo fuera de rango se recorta, no rechaza el guardado**
  (`CaseForm::clampNum`): son parámetros de modelado, no datos clínicos, y
  frenar un caso entero por una razón en 1.5 cuesta más de lo que evita.
- **Cambiar de prueba en el combo borra las curvas, y pregunta antes.**
  *Revertido el 2026-10-08: ver "ABR y ECochG en la misma atención".* El ABR y
  el ECochG no se apilan en el mismo gráfico (ventanas distintas, y el ECochG
  tiene el PA hacia abajo) y el informe se sube con UN tipo. Se descartó
  permitir sesiones mezcladas: el informe habría quedado mal rotulado o habría
  que subir dos, con las mismas imágenes en los dos.
- **El informe sube como `ELECTROCOCLEO`** y `ReportPdfBuilder::ecochgBody` lo
  imprime con sus medidas, sin el gráfico latencia-intensidad: el ECochG no se
  registra en serie descendente. El corrimiento por tasa va aparte porque es una
  comparación entre dos curvas, igual que la razón de asimetría del VEMP. El PDF
  no interpreta nada -- qué razón es patológica lo dice quien informa.

### "No veo que promedie": tres bugs del ruido (2026-09-21)

El docente probó y dijo que la curva se ve igual desde el primer barrido. Era
cierto, y detrás había tres cosas distintas. Un primer parche
(`ELECTRODE_NOISE_GAIN`: hacer que el electrodo de oído tomara más ruido) se
escribió y después se sacó -- tapaba el síntoma de la primera.

**1. El ruido del paciente dependía de qué prueba se corría.** `sigma` se
despeja de la referencia que declara el caso ("a tal nivel hicieron falta
tantos barridos"), y la curva de esa referencia se armaba con la morfología de
la prueba activa. Al nivel de referencia --que es el umbral-- el potencial de
sumación vale cero, así que la referencia del ECochG daba ~0, `sigma` caía al
piso (`MIN_PATIENT_SIGMA_UV`) y **el mismo paciente resultaba cuatro veces más
silencioso en ECochG que en ABR** (0.50 µV contra 2.22). Con la respuesta ocho
veces más grande, el complejo salía entero en el primer bloque. Ahora la
referencia se arma SIEMPRE con la morfología del tronco y se mide en la
ventana del tronco: el ruido es del paciente, no del examen.

**2. El rechazo de artefacto era el del ABR para todas las pruebas.** ±25 µV
con la banda del ECochG (10-3000 Hz, que deja entrar excursiones de base
mucho más grandes) descartaba dos tercios de los barridos. Eso no es un
paciente inquieto: es la banda, y se paga promediando el triple para nada.
Ahora cada protocolo trae el suyo (`Protocol.reject_uv`): 25 µV el ABR, 40 el
ECochG.

**3. El ancho de banda se cobraba como ruido parejo.** `band_noise_factor` dice
que con el pasa-alto en 10 Hz entra 3.16 veces más ruido que en 100, y ese
factor multiplicaba el ruido ENTERO. Pero en una ventana de diez milisegundos
no entra ni un ciclo de 10 Hz: lo que un pasa-alto bajo deja pasar son
períodos de 10 a 100 ms, o sea un escalón o una rampa por barrido, no pasto.
Se ve como una línea de base que se va para arriba o para abajo en cada
barrido --y en el promedio, como la ondulación lenta que tiene cualquier ABR
registrado en 3.3 Hz-- y una medida de base a pico se la come casi entera,
porque las dos marcas están a menos de un milisegundo y la ondulación las
mueve juntas.

Ahora el exceso entra con esa forma (`sweep_noise(band_factor=...)`: escalón,
rampa y un ciclo de seno/coseno, nada más rápido) y el RMS total sigue siendo
el mismo, así que el ruido residual que declara el equipo y el FSP no cambian.
Importa porque **la banda de 10 Hz es la obligatoria del ECochG**, no un error
del alumno: cobrándola como ruido de alta frecuencia, la razón PS/PA quedaba
con 40% de dispersión y no se podía separar un oído normal de uno con hidrops.

Resultado, a 2000 barridos con electrodo timpánico (12 capturas por fila):

| declarada | razón medida | razón de áreas |
|---|---|---|
| 0.25 | 0.232 ± 0.108 | 1.31 ± 0.52 |
| 0.40 | 0.380 ± 0.066 | 2.08 ± 0.80 |
| 0.55 | 0.546 ± 0.076 | 3.92 ± 1.80 |

Esa dispersión (±0.07-0.11) es la que reporta la bibliografía para el
test-retest de la razón de amplitudes, y es la razón de ser de la razón de
áreas. El ABR no cambia: con el pasa-alto en 100 Hz el residual sigue en 56 nV
y abrirlo lo sigue arruinando (77 nV en 33, 501 en 10, 928 en 3.3).

Cubierto por `test_the_trace_settles_while_it_averages`,
`test_getting_closer_to_the_cochlea_buys_signal_to_noise` y
`test_the_band_does_not_charge_high_frequency_noise_for_low_cuts`.

### Marcado automático (2026-09-21)

Botón `Auto` en la barra de marcas: pone las cuatro y de ahí salen las medidas,
como cualquier equipo real (el clínico corrige después). Detecta **sobre el
trazo** y nada más -- no mira el caso, ni la razón declarada, ni la latencia
que el modelo usó para dibujar. Con la banda mal puesta o el nivel bajo marca
igual y la medida sale mal, que es lo que tiene que pasar.

Cómo encuentra cada punto y por qué:

- **PA: el PRIMER mínimo hondo del rango fisiológico (0.8-3.5 ms), no el más
  hondo.** Con un sumación grande el N2 corre montado sobre la meseta y llega a
  medir el 91% de lo que mide el PA, así que el mínimo absoluto se iba al N2
  justo en los oídos con más hidrops, que son los que importan. Se acepta el
  primer mínimo local que llegue al 80% del más hondo.
- **FIN: el primer punto en que el trazo vuelve a pegarse a la base** (dentro
  del 10% de la profundidad del PA), no un cruce estricto: basta un poco de
  deriva lenta para que el trazo se quede del lado de abajo toda la ventana y
  el retorno no exista, justo en los registros donde importa.
- **PS: por convención, a `SP_SHOULDER_MS` del PA.** Se probaron tres
  detectores geométricos y ninguno aguantó: (1) caminar hacia atrás desde el
  pico hasta que la bajada afloje -- pone la marca encima del propio PA, porque
  acercándose a un mínimo la pendiente vuelve a cero sola; (2) el primer cambio
  de signo de la curvatura después de la caída más pronunciada -- no encuentra
  nada en los oídos normales y se dispara en los demás; (3) el punto menos
  empinado entre la caída y el pico -- queda pegado al PA (razón 0.75-0.92).
  El motivo de fondo: con un click el complejo entero dura alrededor de un
  milisegundo y los dos potenciales se superponen, así que el hombro no tiene
  firma geométrica confiable. Es una limitación real de la técnica con click
  --por eso los protocolos fijan el punto en vez de buscarlo-- y no del
  simulador. Fijar el INSTANTE no regala el resultado: la amplitud sale del
  trazo igual.

Qué tan bien anda, contra la razón que declara el caso (6 capturas por celda):
conducto ±0.13 (y a veces no encuentra el complejo), timpánico ±0.04,
transtimpánico ±0.02. Es el mismo orden que la dispersión del marcado manual:
el marcado automático no arregla un registro malo.

De paso quedó medido el efecto de la banda sobre la razón, con el marcado
automático como regla fija (declarada 0.55): pasa-alto en 10 Hz da 0.558, en
33 Hz da 0.580, en 100 Hz da 0.497 y en 200 Hz da 0.380. No es que el
sumación "desaparezca" con la banda del ABR --eso pasaba con el bug del padding
de la época, ya arreglado-- sino que se subestima, tanto más cuanto más alto el
corte. La constante de tiempo de un corte en 200 Hz es 0.8 ms y la meseta dura
un par de milisegundos.

Queda por decidir si el botón lo ve el alumno o solo el docente. Hoy lo ven los
dos: los equipos reales marcan solos y reconocer una marca mal puesta es parte
del examen. Sacarlo para el alumno es esconder el botón en `EcochgTable._build`.

### Mirarlo de verdad, y separar el generador (2026-09-21)

El docente probó otra vez: "no logro ver nada de electrococleo, no veo
promediaciones ni animación fluida". Todo cierto. Hasta acá se había validado
solo con tests headless, que confirman números y no miran el gráfico. Se
exportó el trazo a JPEG y se lo miró: **era ilegible**. Cinco cosas.

**1. El generador está separado** (`src/abr/ECochG_generator.py`), que es lo que
pidió el docente. Era una rama adentro de `ABRGenerator.generate_curve` y ahora
es su propio `generate_curve` con su propio flujo: sin curva sombra, sin canal
contralateral, sin falsa onda V, sin reflejo post-auricular, con su ventana de
FSP. Lo que sí se comparte es el EQUIPO --normativa, ondas, ruido, filtros,
electrodos, rechazo-- importando las piezas de `ABRGenerator`, porque ahí es
donde viven y duplicarlas era garantizar que se desincronizaran. `ABR_Curve`
volvió a ser solo del ABR.

**2. La escala del gráfico no seguía al electrodo.** El ABR se dibuja en 6 µV
de alto porque sus ondas son de medio µV. Un ECochG timpánico tiene el PA en
3.5 µV: se salía por abajo y se pisaba con la curva de al lado. Ahora la
escala sale del electrodo (`ecochg.display_scale_uv`: 2 µV por unidad de
ganancia, o sea 5 / 16 / 50 µV) y el apilado la sigue. Es lo primero que
cambia entre un registro y el otro y estaba clavado.

**3. La morfología estaba estirada para que diera un número.** `SP_TAIL_MS`
estaba en 1.35 ms para que la razón de áreas llegara al 1.94 publicado, y el
precio era que el trazo dejaba de parecerse a un ECochG: en vez de una espiga
con un hombro quedaba un bolsón ancho del que no se sacaba ni dónde estaba el
PA. Se bajó a 0.6 ms (que es lo que dura con click) y la ventana de 10 a 6 ms.
La razón de áreas terminó dando 1.95 en el límite de amplitudes igual, porque
el punto 5 mejoró la relación señal/ruido. Morfología primero.

**4. La promediación llegaba al tope en el 40% de la captura.** `graph()` pasaba
`count * total * 2.5` como avance, que crece con la cantidad de ticks: el
promedio se completaba a un tercio de camino y el resto de los ticks
redibujaban el mismo trazo. **Esto ya pasaba en el ABR.** Ahora pasa la
FRACCIÓN (`count / total`) y la promediación avanza pareja de punta a punta:
el ABR va de 24 a 2000 barridos aceptados con el residual cayendo de 554 a
63 nV, en vez de congelarse a mitad de camino.

**5. Tres cuadros por segundo.** `TIEMPO_ENTR_PROM` era 300 ms. Un tick cuesta
~30 ms de cálculo, así que había lugar de sobra: ahora es 100 ms y la cuenta de
ticks se multiplicó por tres (`CUADROS_POR_TICK_VIEJO`), así que la captura
dura exactamente lo mismo repartida en el triple de cuadros.

Cómo quedó, con el marcado automático sobre el trazo (8 capturas por celda):

| electrodo | declarada 0.25 | 0.40 | 0.55 |
|---|---|---|---|
| conducto | 0.308 ± 0.044 | 0.471 ± 0.047 | 0.526 ± 0.176 |
| timpánico | 0.232 ± 0.010 | 0.398 ± 0.015 | 0.532 ± 0.029 |
| transtimpánico | 0.182 ± 0.006 | 0.288 ± 0.005 | 0.399 ± 0.006 |

(las dos últimas columnas del conducto y del transtimpánico van contra sus
propios límites, 0.50 y 0.30, no contra 0.40)

Y el efecto de la banda, que es el ejercicio: con el pasa-alto en 10 Hz una
razón declarada en 0.55 se mide 0.532; en 100 Hz, 0.380; en 200 Hz, 0.080.

**Sigue sin probarse en la app corriendo de verdad.** Lo que se verificó acá es
el trazo exportado a JPEG desde la ventana real, con sus marcas y su tabla.

### Lo que falta

- Nada de esto se probó en la app real ni en el navegador todavía: el hosting
  local no tiene `pdo_sqlite`, así que las vistas PHP se validaron con `php -l`,
  balance de `<div>` y `node --check`.
- La **ficha de estudio** (PDF del docente) no muestra ECochG todavía.

## ECochG con tone burst, límites por electrodo y rarefacción/condensación (2026-10-06)

Pedido del docente: medir un hidrops con burst 1-10-1 ms y con sus valores de
referencia. Lo que se decidió:

- **Límites de la razón PS/PA por electrodo**: promontorio (transtimpánico)
  0.35, tímpano 0.40, conducto (TipTrode) 0.50. El transtimpánico estaba en
  0.30. El docente llama "extratimpánico" al electrodo sobre el tímpano; en el
  código `extratympanic` sigue siendo el de conducto (el rótulo del combo dice
  "Conducto / TipTrode"). La razón de áreas sigue en 1.94 en el tímpano y se
  escala por electrodo igual que antes (2.43 conducto, 1.70 promontorio).
- **La envolvente del burst del equipo ya hace efecto** (`burst_envelope`, se
  sacó de `UNCONNECTED_SETTINGS`) y se agregó "1 ms - 10 ms - 1 ms"
  (`ms-1-10-1`). La lee SOLO el ECochG; el ABR sigue sin mirarla. El default
  sigue en 2-1-2 ciclos: elegir la envolvente es parte del ejercicio.
- **Con burst el PS es una meseta que dura lo que dura el estímulo**
  (`ecochg.burst_timing` / `_trapezoid`), arranca con la llegada del sonido a
  la cóclea (la latencia de la MC) y el PA queda como espiga del comienzo,
  montada encima con su amplitud entera. La MC también sigue la envolvente
  entera. Con 2-1-2 a 1 kHz la meseta dura 5 ms; con 1-10-1 ms, 12.
- **La altura de la meseta con burst se refiere al PA del CLICK** al mismo
  nivel (`sp_ref_amp`), por la razón del caso. El PA del burst de 1 kHz es la
  cuarta parte del del click (sincroniza mal) y escalando con él el sumación
  quedaba invisible justo con el estímulo que se usa para mirarlo. Con burst
  NO se calibra la meseta (`calibrate_sp`): se lee en la mitad, donde no llega
  la espiga del PA, así que la altura nominal ya es la medida.
- **Con burst la tabla no pinta las dos razones**: los límites publicados son
  de click, y con burst un oído sano da razones muy por encima (PA chico, PS
  sostenido). Se miden y se muestran igual.
- **La ventana del ECochG llega a 25 ms** (`Protocol.window_max`). El default
  sigue en 6 ms, que es la del click: con burst largo hay que abrirla a mano en
  Parámetros avanzados, como en el equipo. Con 6 ms la meseta se corta.
- **El pasa-alto de 10 Hz se come la meseta** de un burst de 12 ms (constante
  de tiempo de 16 ms). No se corrigió: es el filtro real y con 3.3 Hz se
  sostiene. Es otro error que el ejercicio tiene que dejar cometer.
- **Marcado automático con burst**: el PS va a la mitad de la meseta del
  estímulo que mandó el equipo (`burst_ps_ms`: retardo del transductor +
  subida + meseta/2) y el retorno se busca después de esa mitad. Lo sabe el
  equipo, no el caso.
- **Diferencia de latencia del PA rarefacción-condensación** (`d_rc`, límite
  0.38 ms): fila nueva de la tabla, armada con una curva de cada polaridad del
  mismo estímulo y nivel (`ecochg.polarity_shift`; si hay varios pares, el de
  nivel más alto). Va en valor absoluto. Sube al informe como `polaridad`, una
  entrada por oído, y el PDF la imprime con dos decimales (`num()` redondea a
  uno y 0.38 salía 0.4).
- **La MC del click dura 0.6 ms y no 1.0.** Con 1.0 seguía sonando cuando
  llegaba el PA y, en una sola polaridad, le corría el pico ±0.15 ms en
  sentidos opuestos: una separación declarada de 0.30 se medía 0.48 (pintada
  de hidrops) y la medida saltaba de a 0.25 ms. Con 0.6 la medida sigue a la
  declarada a ±0.02 (`test_the_measured_polarity_shift_follows_the_case`).
  Clínicamente la MC del click es un ringing breve antes del N1.
- **Configuración estándar solo para el docente** (`protocols.STANDARD_SETUP`,
  definida por el docente): al elegir ECochG queda click, alternada, 90 dB,
  11.1/s, 5-3000 Hz, 1500 barridos, timpánico, ventana 10 ms, ganancia 100000.
  Con burst pasa a envolvente 1-10-1 ms y ventana de 20 ms (en 10 no entra la
  meseta), y al volver al click, 10 ms. El alumno no la recibe: sigue con el
  protocolo y tasa/promediaciones al azar. Se agregó 5 Hz al combo del
  pasa-alto.
- **El N2 se ve** (`N2_RATIO` 0.22→0.30, σ 0.30→0.22, positividad final
  corrida a +1.9 ms y angosta). Antes era un hombro de 0.04 µV que la
  positividad tapaba; ahora un valle de ~0.5 µV en un oído sano. Con 0.40 se
  veía más, pero la razón de áreas cruzaba 1.94 recién en ~0.46 (después que
  la de amplitudes); con 0.30 la calibración queda como estaba (tímpano: sano
  1.10, 0.40 → 2.02).
- **FIN automático = retorno real a la base**; "donde deja de subir" queda
  solo de respaldo cuando nunca vuelve. Con el N2 visible, el primer tope era
  el P1 y el área se cortaba antes de la cola del PS.
- **Área PA = solo el lóbulo del N1** por encima de la meseta (el tramo
  continuo alrededor del pico). Un N2 que pase la altura del PS no es la
  espiga del acción.
- **Línea de base dibujada** de BL a FIN (hasta el borde sin FIN), **cursores
  A/A' ocultos en el ECochG** (el A en 0 ms tapaba la zona de BL) y **botón ↕
  para invertir el eje Y** en los dos oídos; con el eje invertido se apagan los
  números de la grilla porque salen espejados.
- **Razón de áreas = método publicado** (Devaiah, Dawson, Ferraro y Ator 2003,
  electrodo timpánico, click alternado a 90 dB; controles 1.34 ± 0.30, límite
  1.94). Área PS = el complejo ENTERO contra la línea de base, desde el inicio
  de la respuesta hasta el retorno a la base después del N1; área PA = desde
  el inicio del N1 (marca PS) hasta el primer pico positivo después del N1
  (P1). Reemplaza la separación con una línea horizontal a la altura del PS
  (decisión 4 del motor), que no era la publicada: el docente lo detectó
  porque el área del PS tiene que poder ir más allá de la del PA. Con esto:
  tímpano sano 1.41 ± 0.14, 0.40 → 2.15, 0.55 → 2.76 (en el hidrops varía más
  entre capturas, porque la cola vuelve despacio a la base).
- **`SP_TAIL_PER_RATIO` 3 → 12**: con el método publicado es la prolongación
  del PS la que hace crecer la razón; con 3 un 0.55 medía 1.64.
- **Límite de áreas 1.94 en los tres electrodos**: con el método publicado el
  electrodo mueve las dos áreas juntas (sano ~1.35-1.45 en los tres).
- **Cursores A (inicio) y A' (retorno)** son los límites del área en el ECochG
  (marcas `INI` y `FIN` de la curva). FIN dejó de ser marca con flecha. Si A no
  se movió, el inicio es donde el trazo se despega de la base. El marcado
  automático pone los dos.
- **El ruido del paciente se despeja en la ventana del ABR** (12 ms) y no en la
  del ECochG. Era un bug: con 6 ms la ventana de análisis del ABR quedaba
  cortada y el paciente traía la quinta parte del ruido que con 10 ms (σ 0.5
  contra 2.47). Las mediciones "estables" en 6 ms eran artificiales.
- **Ventana del ECochG 10 ms** (el estándar del docente): con la cola larga del
  hidrops, 6 ms no alcanzaba.
- **Retorno automático** buscado sobre un trazo más suavizado (0.4 ms), y el
  ancho del PA a media altura limitado al P1 (con la meseta honda daba 3.5 ms).
- **En clase no se podía marcar a mano (2026-10-06), solo con Auto.** Dos
  causas, las dos con test que reproduce el mouse real
  (`test_a_mark_is_placed_even_if_the_mouse_moves_a_little`,
  `test_cursor_a_can_be_dragged_before_any_mark`):
  1. Apretar y soltar con el mouse algo movido (casi siempre con touchpad) era
     para Qt un arrastre del gráfico y no un clic: la marca armada no se
     ponía nunca. Ahora, con una marca armada, ese arrastre la pone donde se
     suelta.
  2. Los cursores A/A' se recolocaban en cada recálculo y, sin todas las
     marcas, volvían al arranque: el A no se dejaba mover. Ahora un límite
     sin dato deja el cursor donde está.
  El botón Auto también respeta el modo solo lectura.
  Y dos más, que siguieron después del primer arreglo ("aprieto PA y BL y no
  marca nada"):
  3. La marca se armaba solo en el gráfico del oído de la tabla: un clic en
     el otro gráfico no hacía nada. Ahora se arma en los dos y la pone el
     gráfico que recibe el clic (el botón dice QUÉ, el clic dice DÓNDE).
  4. Seleccionar la curva después de apretar el botón la desarmaba (el
     recálculo soltaba la marca). Ahora solo se suelta al poner una marca.
  Si igual no se puede poner, la barra de estado dice por qué (solo lectura,
  o no hay curva seleccionada en ese oído).
- **Marcado del ECochG como el del ABR (2026-10-07).** Lo anterior seguía sin
  servir en clase: el docente movía la bandera A, apretaba PA y no pasaba
  nada, porque el botón solo "armaba" la marca y había que hacer además un
  clic sobre la curva. Ahora el botón pone la marca en la latencia de la
  bandera A (PA se pega al pico más cercano). Los límites del área dejaron de
  ser los cursores y son dos marcas más, **Ini** y **Fin**, con su botón; las
  banderas quedan libres para marcar, igual que en el ABR. Se sacó todo lo de
  "armar" (clic y arrastre sobre el gráfico).
- **Cada bandera dice su latencia** ("A 1.35 ms"), en el ABR y el ECochG: no
  se veía en ninguna parte de la pantalla.
- **Arrastrar la bandera mueve la línea adonde está el mouse.**
  `InfiniteLineLabelMod` la corría una fracción del movimiento (/60).
- **Forma y ruido del ECochG rehechos (2026-10-07)**, a pedido del docente ("en
  un normal el PA no se ve claramente, la curva no tiene la forma deseada"):
  - **El electrodo de oído capta menos EEG** (`ecochg.EEG_PICKUP`: timpánico
    0.35, promontorio 0.30, conducto 0.55 del Cz-mastoides). El ruido de fondo
    es EEG cortical y el activo del ECochG está lejos de la corteza; sin esto,
    con el pasa-alto en 5 Hz la base ondulaba ±1-2 µV alrededor de un PA de 3.
  - **Complejo sano clásico**: hombro del PS corto que sube rápido
    (`SP_RISE_MS` 0.06, empieza 0.45 ms antes del hombro, hombro 0.50 ms antes
    del N1), N1 angosto (σ 0.18), **P1** positivo a +0.5 ms (`P1_RATIO` 0.30)
    para que el trazo vuelva a cruzar la base antes del N2, y cola del PS de
    0.30 ms. Antes el complejo arrancaba 0.8 ms antes del N1 con una bajada
    lenta (un "cuenco") y no volvía a la base.
  - Con el PS a medio subir en el hombro, la calibración lo inflaba al doble y
    en el hidrops el N2 quedaba más hondo que el N1 (con 0.68, −16 µV). Por
    eso la subida rápida.
  - **Hidrops**: `SP_TAIL_PER_RATIO` 25 sobre la cola de 0.30 ms; vuelve a la
    base ~4-5 ms (antes 6). Calibración timpánico: sano ~1.1-1.2, cruza 1.94
    cerca de 0.40, 0.55 → ~2.9.
  - **El pasa-alto alto ya no hunde la RAZÓN PS/PA** (antes 0.55 → 0.08 con
    200 Hz): eso salía del bolsón largo del PS. Ahora el filtro se come los µV
    del PS (−⅓ con 200 Hz) pero también la parte de meseta del PA. El test lo
    pide en µV.
  - Límite del ancho del N1 a media altura: 0.65 → 0.50 ms (N1 más angosto).
- **BL, Ini y Fin son puntos de color** (gris, verde, rojo; el botón lleva el
  mismo color) y no flechas: marcan un nivel o un límite, no un pico.
- **Áreas con color de fondo**: PS celeste translúcido, PA naranja encima. Con
  dos achurados cruzados no se distinguía cuál era cuál.
- **Marca MC** (botón, en la bandera A): latencia y amplitud pico a pico de un
  ciclo alrededor de la marca (±0.2 ms). Se lee en rarefacción o condensación;
  en alternada se cancela. Sale en la tabla y en el PDF.
- **Achurado de las dos áreas** (`ecochg.area_shading`, `AbrGraph.set_area_shading`):
  PS en azul, PA en naranja, con diagonales cruzadas. Sale de las mismas
  cuentas que la tabla (`_area_zones`), así que lo achurado es el número.
- **El área del PA termina en el P1** (primer repunte después de 0.3 ms del
  pico), como en el método publicado: el N2 no entra.

## El test del timpanograma fallaba una de cada cuatro corridas (2026-09-21)

`tests/test_z_generator.py` era intermitente y venía de antes: en el árbol
anterior a todo el ECochG falla 8 de 25 veces, y en el de ahora 4 de 25. Es la
misma tasa -- la diferencia es el sorteo.

Importa porque una suite con un test que falla solo deja de servir para lo
único que sirve. En esta misma sesión mandó a buscar un bug inexistente en el
módulo de impedanciometría, que ni siquiera importa nada de `abr`.

Eran dos tolerancias puestas justo en el borde de la aleatoriedad que el
propio generador declara:

- **Compliance** (`test_el_mismo_paciente_lee_siempre_lo_mismo`): el jitter por
  barrido multiplica cada lectura por un uniforme en [0.97, 1.03], así que dos
  lecturas pueden diferir 6%, y la tolerancia era 5%. Además la compliance se
  informa redondeada a dos decimales, y en las curvas rígidas (As, Cs:
  compliance ~0.1) ese paso de 0.01 pesa más que el jitter, cosa que una
  tolerancia puramente relativa no cubre nunca. Ahora es `7% + 0.02`.
- **Gradiente** (`test_el_ancho_viaja_en_el_dataset`): se mide sobre la curva ya
  dibujada, que lleva ruido encima, así que reconstruirla no da el mismo número.
  En las rígidas el pico es chico y el ruido el mismo, así que son las menos
  reproducibles: sobre 300 reconstrucciones el percentil 95 da 0.08 y el peor
  caso 0.13. La tolerancia era 0.05; ahora es 0.15.

No se tocó el generador: la aleatoriedad es deliberada (el mismo paciente
tiembla un poco entre lecturas, que es lo que hace un equipo real). Lo que
estaba mal era lo que el test esperaba de ella. Medido: 0 fallas en 100
corridas.

## Y el del recién nacido fallaba media jornada (2026-09-21)

Mismo patrón que el del timpanograma, en el backend: `test_case_form.php`
exigía que un bebé de diez horas de vida hubiera nacido HOY. Qué día sea
depende de la hora a la que se corra la suite -- diez horas antes de las nueve
de la mañana es ayer --, así que fallaba durante las primeras diez horas de
cada día. A qué hora de pared corresponde eso depende de la zona que tenga
configurada el PHP donde corra: en este entorno de desarrollo es UTC, en el
hosting no se sabe (el repo no fija ninguna, sale del php.ini del servidor).

También venía de antes: se comprobó corriendo la suite en el árbol anterior a
todo el ECochG (4189 asserts, mismo fallo).

Ahora se exige lo que importa: que la fecha salga de las horas de vida y no de
un sorteo, que sea hoy o ayer según la hora, y que nunca caiga adelante.
Verificado a las 0, 3, 9, 10, 11, 18 y 23 horas.

**Los dos tests intermitentes juntos hacían que la suite completa no pudiera
usarse como semáforo**, que es exactamente para lo que hace falta cuando se
toca el motor compartido.

### El reloj: una sola zona, declarada, y un reloj para verla (2026-09-21)

`src/Clock.php`, `api/clock.php` y el bloque de reloj en admin/index.php
(Estado). Había tres relojes que no se hablaban:

1. **SQLite**: `CURRENT_TIMESTAMP` es UTC, siempre.
2. **PHP**: `date()` usa la zona del php.ini del hosting, que el repo no fijaba
   -- así que el mismo código daba fechas distintas en el servidor y en
   desarrollo, y no se podía saber cuál desde afuera.
3. **La pantalla**: algunas fechas se convertían a mano a America/Santiago
   (`patients.php`) y otras no (`CaseBuilder::fechaNacFromHoras`, con `date()`).

El síntoma era el test del recién nacido: un bebé de pocas horas podía quedar
con fecha de ayer según la hora y la zona del servidor.

**Lo que se hizo**: `bootstrap.php` fija la zona de la aplicación en cada
request, así que el php.ini deja de importar. Se guarda en UTC, se calcula y se
muestra en `Clock::ZONA`. Probado con cuatro hostings imaginarios muy separados
(Madrid, Tokio, UTC, Kiritimati): el mismo código da el mismo resultado en
todos (`test_clock.php`).

**Lo que NO se hizo, y es la parte importante de la decisión.** El docente
propuso que la app leyera la zona del PC y se hiciera un "match" con el
servidor. Para los DATOS eso es un error: las horas de una cita son del CURSO,
no del que las mira. Con render por zona del cliente, dos alumnos de la misma
clase con los relojes distintos verían horarios distintos para la misma cita, y
el que tuviera la zona mal configurada llegaría tarde convencido de que llegaba
a tiempo -- el error se volvería invisible en vez de evidente.

La zona del cliente sí se lee, pero solo para AVISAR que no coincide:
- `admin/index.php` muestra la zona de la app, la hora del servidor, la que
  trae el php.ini, si la base está realmente en UTC, y compara contra el reloj
  del navegador.
- `BackendClient.clock_skew()` hace lo mismo desde la app de escritorio,
  comparando contra el epoch UTC del servidor (lo único que no depende de
  zonas). Tolerancia de 2 minutos: menos que eso es latencia y deriva normal,
  más que eso mueve una cita de hora.

Queda por decidir DÓNDE avisa la app de escritorio: hoy `clock_skew()` existe y
está testeada pero no la llama nadie. El lugar natural es el arranque de sesión
o el mismo cartel que ya informa "sin conexión".

**Lo que sigue sin saberse, y no hace falta**: en qué zona está el php.ini del
hosting. Antes era necesario y no se podía averiguar; ahora el reloj de Estado
lo muestra y, sobre todo, ya no cambia el comportamiento.

## Biblioteca de fichas: carpetas y archivado (sin probar en el navegador)

`admin/patients.php` pasó de "una lista con todo" a una biblioteca que se
puede mantener: carpetas, archivado y acciones en tanda (`src/CaseLibrary.php`,
`cases.folder_id` / `cases.archived_at`, tabla `case_folders`). Lo decidido, y
por qué, para no rediscutirlo:

- **Una carpeta por ficha, no etiquetas.** Una ficha vive en un lugar, como un
  archivo, y así "mover" se entiende sin explicar. Si alguna vez hace falta que
  una ficha esté en dos lados a la vez, eso son etiquetas y es otra tabla, no
  este campo.
- **Carpetas planas, sin árbol.** Con doscientas fichas lo que ordena es
  separar por semestre o por práctica; un árbol obliga a navegar en vez de
  filtrar y esconde justo lo que se busca.
- **Borrar una carpeta no borra fichas**: quedan sueltas (`folder_id = NULL`).
  Que "eliminar carpeta" se llevara doscientos casos armados sería la peor
  sorpresa posible de esa pantalla.
- **Archivar es reversible y no toca nada más**: la ficha sale de la lista y
  del selector de "agendar caso nuevo" (`agenda.php`), pero sus citas,
  atenciones e historial quedan intactos, y una ficha archivada con citas
  vivas se sigue atendiendo. Es el lugar donde van a parar los casos de
  semestres pasados sin tener que decidir si se borran.
- **Archivadas es una VISTA aparte, no un filtro más de la barra**: lo
  archivado no se mezcla con lo vivo ni por accidente.
- **El borrado en tanda informa el impacto antes y después**: el confirm dice
  cuántas fichas, y el mensaje de vuelta cuántas citas y atenciones de alumnos
  se llevó puestas (`CaseLibrary::impactoDeBorrado`). Todo en una transacción:
  una tanda interrumpida no puede dejar casos sin citas y citas sin atenciones.
- **Densidad**: el comentario del docente tenía columna propia de 22rem y un
  párrafo por fila -- tres casos llenaban la pantalla. Ahora va recortado a
  una línea bajo el nombre, con el texto completo en el tooltip, y las nueve
  columnas quedaron en seis (Ficha, Estado, Uso, Autoría, Acciones).

**El orden de la migración importa**: `migrateCaseLibraryIfNeeded` va ANTES
del paso `schema.sql` en `admin/database.php`, porque ese archivo trae un
`CREATE INDEX ... ON cases(folder_id)` que en una base ya existente muere con
"no such column: folder_id" (pasó en el hosting). Y la migración se salta sola
si `cases` todavía no existe: en una instalación nueva la crea schema.sql, ya
con las dos columnas.

**Qué se probó y qué no**: acá no hay `pdo_sqlite`, así que las dos secuencias
(base existente con el schema viejo, y base vacía) se replicaron en SQLite con
Python, junto con las consultas nuevas -- carpetas, impacto del borrado, lista
filtrada, selector de agenda sin archivadas, borrado en tanda y borrar carpeta
sin perder fichas. Falta verlo en el navegador: la barra de acciones en tanda,
el menú de carpetas y la densidad de la tabla.

## Parámetros avanzados conectados (2026-10-07)

Estaban en el diálogo sin hacer nada (`UNCONNECTED_SETTINGS`). El docente pidió
conectarlos todos; van por grupos, cada uno con su test en
`tests/test_abr_parametros_avanzados.py`.

### Filtros y red

- **Notch 50/60 Hz.** El zumbido dura todo el registro y la época (10-12 ms) es
  más corta que un ciclo de 50 Hz, así que el notch no se aplica filtrando la
  época recortada: `mains_interference` saca la componente que cae en su
  frecuencia (uno de 60 con red de 50 no saca nada; uno de 50 deja los
  armónicos de 150/250 Hz, que son los que sobreviven al pasa-alto del ABR).
  Sobre la respuesta sí se filtra (`ABRGenerator.notch`, fase cero, Q 25). Al
  ruido de EEG no: filtrar cada época recortada le dejaba una oscilación de
  red en los bordes. Como es angosto, solo deforma lo que vive cerca de la red
  (latencia media, Na-Pa); al ABR y al ECochG casi no les hace nada. Se
  probó primero la idea de que deformaba el PS del ECochG y no es así.
- **Pendiente** (6-48 dB/oct): orden del Butterworth = pendiente / 6. Por
  defecto 24 (orden 4), casi lo que el modelo usaba fijo (4-6 según el corte).
  Fase cero: no corre latencias. Pendiente fuerte = más ringing; suave = más
  energía fuera de la banda (curva "peluda"). Con ruido blanco una pendiente
  suave da MENOS desvío total, porque también atenúa dentro de la banda.
- **Jitter de la tasa**: la parte del zumbido enganchada al estímulo
  (`MAINS_COHERENT`) se multiplica por exp(-jitter/5%): con 10% queda un
  octavo y el resto se promedia como ruido.

### Estímulo

- **Duración del click** (`stimulus_settings_effects`): uno más largo
  concentra la energía en graves (porción más apical y lenta de la cóclea):
  por octava sobre 100 µs, +0.08 ms de latencia, ancho ×1.10 y amplitud
  ×0.94 (500 µs = +0.19 ms). Más corto que el de rutina casi no cambia
  nada. **Sin fuente numérica**: tamaños chicos a propósito, para afinar si
  aparece una referencia.
- **Ventana del burst**: la rampa lineal tiene más salpicadura espectral y
  sincroniza un poco mejor (ancho ×0.93, amplitud ×1.06 contra Blackman);
  en el ECochG con burst es además la forma de la rampa del PS y la MC
  (lineal o coseno). Sin fuente numérica.
- Se aplica a la respuesta, a la curva sombra y al PA del ECochG.

### Promediador

- **Promediación ponderada**: cada bloque pesa 1/f² (f = su factor de
  agitación). Con el paciente quieto da el promedio simple; inquieto y sin
  rechazo, los barridos sucios pesan menos y el residual baja.
- **Ventana del FSP**: el valor del diálogo es dónde TERMINA la ventana del
  registro (en automático, la de la edad). La referencia del ruido del
  paciente sigue con la automática: el paciente no cambia de ruido.
- **Suavizado** (media móvil de N puntos): sobre el trazo que se muestra y
  se mide, después del FSP y del residual (como en el equipo, que los
  calcula sobre los barridos).
- **Parada automática**: el valor por defecto pasó de "FSP o ruido" a **"No
  parar solo"**: cuándo parar es parte de lo que el alumno aprende, y con el
  otro valor todas las capturas se habrían cortado solas al conectarlo.
  Actúa desde 250 barridos aceptados y avisa en la barra por qué paró.

### Equipo y presentación

- **Ganancia**: rango de entrada = 5·10⁶ / ganancia µV (50 µV con ×100.000).
  Un barrido que satura se descarta igual que uno que cruza el rechazo, así
  que el umbral efectivo es el menor de los dos (`effective_reject_uv`). Con
  la ganancia de rutina no cambia nada (rechazo de 25 y 40 µV); con ×150.000
  satura en 33 µV y el ECochG (rechazo 40) pierde barridos. Con el rechazo
  apagado no descarta.
- **Muestreo**: el trazo que se entrega está en la grilla del equipo (30 kHz
  por defecto, antes salía a los 41.7 kHz internos del modelo). Las sesiones
  guardadas pesan menos. El suavizado actúa sobre esas muestras.
- **Canales**: por defecto 2 (el contralateral se registraba desde siempre;
  el diálogo traía 1, que conectado lo habría sacado). Con 1, no hay contra.
- **Presentación**: binaural = el otro oído recibe el estímulo entero (sin
  atenuación interaural ni enmascaramiento posible) y su respuesta entra
  como sombra; alternando oídos = cada oído se lleva la mitad de los
  barridos. En el ECochG solo aplica alternando.
- **Enmascaramiento**: el offset distinto de 0 pasa a modo relativo
  (estímulo + offset, como programan los equipos); en 0 manda el valor del
  panel. El tipo de ruido cambia cuánto enmascara contra el estímulo
  (`MASKING_NOISE_EFFECT_DB`: banda estrecha −15 dB contra un click y +5
  contra un burst; ruido de habla −10/−5). Sin fuente numérica.

### Unidad de nivel

- Solo cambia cómo se muestra el nivel (etiquetas de las curvas, barra de
  captura y detalle); el equipo sigue trabajando en nHL (`level_label`).
- **peSPL** = nHL + RETSPL del transductor y el estímulo (`RETSPL_PE_DB`).
  **Valores aproximados a ISO 389-6, para verificar contra la norma**: click
  35.5 (inserto) / 30 (copa); bursts de 500 a 4000 Hz entre 21.5 y 32. Con
  vibrador óseo no hay peSPL y se muestra nHL.
- **HL** = el mismo número (el equipo está calibrado en HL para ese
  estímulo).
- **SL** = nivel − umbral aéreo del audiograma del caso en ese oído
  (`sl_reference`): el de la frecuencia del burst, o el promedio de 2-3-4 kHz
  para el click. Es dato clínico del paciente, no el umbral del ABR (que es
  la respuesta). Sin audiograma, queda en nHL.
- El rótulo pasó de "dBnHl" a "dB nHL".

Con esto `UNCONNECTED_SETTINGS` quedó vacío: todo lo del diálogo hace algo.


## Karime, la secretaria: avisos que apuran la atención (2026-10-07)

Avisos emergentes dentro del MDI durante la atención, como si la secretaria
asomara la cabeza para decir que el paciente siguiente ya llegó
(`src/core/secretaria.py`).

- **Cuándo**: hasta tres avisos, a los minutos configurados desde que se
  presiona "Atender" (default 20/30/40). Corren junto al cronómetro: se
  programan en `_atender_caso` y se cancelan en `_stop_cronometro` /
  `_reset_cronometro`, o sea al cerrar la atención, al cerrarla de prueba y
  en el logout. Retomar la atención reinicia la cuenta, igual que el
  cronómetro. Sin sorteo de minutos: el docente fija el apuro.
- **Por curso**: key `secretaria.avisos` en `CourseParams` (módulo AGENDA),
  con el editor genérico de admin → Cursos. 0 apaga ese aviso. El default
  vive en `resources/json/secretaria_avisos.json` y el test de
  `test_course_params.php` lo compara con la copia del backend.
- **Qué dice**: si el alumno tiene otra cita pendiente el mismo día, Karime
  la nombra con su hora (la más temprana sin atender: un paciente que se
  saltó también está esperando). Si no hay, habla del tiempo que lleva la
  atención y del box. Nunca nombra un paciente que no está en la agenda. El
  siguiente se calcula una vez al atender con la agenda que ya se bajó:
  `Shedule()` es un pull completo al backend y no se puede repetir en el
  hilo de la UI cuando salta cada aviso; mientras dura la atención no se
  puede abrir otra, así que no cambia.
- **Cómo se ve**: tarjeta abajo a la derecha, hija del `QMdiArea` y no del
  viewport, para quedar encima de cualquier subventana aunque el alumno
  active otra. Aparece y se va con fundido, dura 9 s, se cierra con la ✕ y
  no roba el foco (el alumno puede estar tecleando). Si se juntan varios, se
  apilan.
- **Sin sonido**: con audífonos puestos un "ding" en medio de un umbral
  contamina la audiometría.
- **Frases variadas y editables** (misma fecha, pedido del docente): el
  resto de la app conversa con IA, y una secretaria que dice siempre lo
  mismo se nota enseguida. Cada aviso trae 12 frases con paciente siguiente
  y 12 sin, y sortea una cada vez, sin repetir la que dijo la vez anterior
  en ese mismo aviso (dentro de la sesión de la app). No se generan con IA
  en el momento: cada aviso sería una llamada de red en el hilo de la UI y
  el docente no podría escribirlas él.
- Se editan en la misma tarjeta del curso, una frase por línea.
  `CourseParams` sumó el campo `'type' => 'lines'` (textarea → lista de
  strings, tope de 60 frases de 300 caracteres) y `'layout' => 'stack'`.
  Marcas: `{nombre}` y `{hora}` de la cita siguiente, `{minutos}` del aviso.
  Se reemplazan a mano y no con `str.format`, así que una llave suelta del
  docente no rompe nada. Una frase que pide un dato que no hay (un
  `{nombre}` sin paciente siguiente) se salta. Si se borran todas las
  líneas, vuelven las de la app.

## Electrococleografía: el hidrops salía normal (2026-10-08)

El docente vio Ménière e hidrops retardado con la razón PS/PA baja. Dos
causas sumadas:

- **El PS pedía 70 dB SL para estar entero** (`SP_SL_MIN/FULL` en
  `src/abr/ecochg.py`). Un Ménière con el umbral del click en 30 dB nHL,
  medido a 90, quedaba en 60 SL y perdía un cuarto del PS: declarado en 0.42,
  medía 0.32. Pasa a 20-50 dB SL. En la literatura la razón es estable entre
  68 y 78 dB nHL en oídos sanos (Margolis: 0.29 y 0.22), así que exigir 70 SL
  no tenía respaldo; el error de medir a nivel bajo sigue existiendo (70 dB
  con umbral 30 ya pierde un tercio).
- **El rango del cuadro arrancaba pegado al límite** (0.42 contra 0.40). Pasa
  a 0.46-0.70 (Ménière) y 0.48-0.72 (retardado), siempre con electrodo de
  tímpano. Equivale a promontorio 0.40-0.61 y conducto 0.575-0.875: los tres
  sobre su límite, y el techo bajo el tope de forma del complejo (0.90).

No se tocó la separación rar/cond (0.25-0.55 contra límite 0.38): en la
literatura agrega poco y muchos Ménière confirmados la tienen normal.

Tampoco se tocan los límites por electrodo (0.35/0.40/0.50, decididos con el
docente el 2026-10-06). Revisados contra la bibliografía: promontorio 0.35 es
el corte transtimpánico de Wuyts 1997, tímpano 0.40 el extremo bajo del
percentil 95 de Margolis 1995, conducto 0.50 el techo observado de Roland
1993 (no un corte estadístico).

Las citas, con n, protocolo y enlace, viven en `src/EcochgReferences.php` y
se muestran solo al docente en `admin/normativas.php#ecochg` (mismo criterio
que `AbrReferences`). Dos datos que circularon en la primera revisión NO se
pudieron verificar y no se citan: una media transtimpánica de Ménière de
0.46 atribuida a una serie coreana y una serie de 1976 oídos con corte 0.40.

La ficha ahora dice qué electrodo es el de referencia y muestra, debajo del
campo, la razón y el límite con tímpano, conducto y promontorio, en rojo la
que pasa.

Lo que la literatura dice y el generador NO reproduce a propósito: un 30-40%
de los Ménière definidos tienen el ECochG normal. El cuadro del generador da
siempre el hidrops alterado; un Ménière con ECochG normal se arma a mano.

## Bibliografía en un solo lugar (2026-10-08)

`admin/bibliografia.php` (menú Configuración) junta todas las citas por
examen —ABR, ECochG, tamizaje neonatal, normas— y cada una dice a qué
corresponde. El registro es `src/Bibliografia.php`; las fichas del ABR y del
ECochG siguen en `AbrReferences` y `EcochgReferences`, y su "corresponde a" se
arma solo desde `ANCLAJE`, `SETS` y `LIMITES` para que no se desincronice.

- Las 27 fuentes de la planilla están cargadas. Las 13 que no respaldan ningún
  número quedan aparte, en "sin ningún número de la app detrás".
- Las del generador del ABR que no están en la planilla (Elberling y Don,
  Beattie, Cobb y Stuart, Yang, Seo) pasan a ser A01-A06. Las que no se
  pudieron confirmar van marcadas "sin verificar" con lo que falta; no se
  completan de memoria.
- Las del tamizaje neonatal salen del comentario de `NewbornScreening`, que
  ahora apunta a `Bibliografia::TAMIZAJE`.
- Normativas ya no lista fuentes: enlaza a Bibliografía.

## ABR y ECochG en la misma atención; informes sin botón "Guardar" (2026-10-08)

A un paciente se le toma más de una prueba, y el alumno tiene que poder
volver a corregir sus conclusiones en la misma atención. Cambiar de prueba en
el combo del ABR preguntaba y **borraba** las curvas y el informe escrito
(revierte la decisión "Cambiar de prueba en el combo borra las curvas" de la
sección del ECochG).

- Cada prueba es un registro aparte (`AbrMainWindow.otras_pruebas`): al
  cambiar, la que se deja queda guardada entera (curvas, marcas, informe
  escrito y equipo) y vuelve tal cual al elegirla de nuevo. Siguen sin
  apilarse en el mismo gráfico.
- Se suben las dos, cada una con su tipo (`ABR`, `ELECTROCOCLEO`): la tabla
  `reports` ya tenía `UNIQUE(attendance_id, tipo)`, el backend no cambió. Las
  imágenes de la que se deja se exportan al dejarla, porque después ya no está
  en pantalla.
- El autoguardado acepta varios informes por módulo (`report_jobs()`).
- Retomar la atención trae las dos: la última guardada a pantalla, la otra
  aparte. La que se recuperó y no se volvió a abrir no se resube (no hay
  gráficos de donde sacar sus imágenes; las del servidor quedan).
- `es_ecochg()` sigue a la prueba registrada (`test_actual`), no al combo: al
  cambiar, el combo ya muestra la nueva mientras se guarda la anterior.

EOA y Otoscopia tenían un botón "Guardar informe" que los demás módulos no
tenían. Sobraba desde el autoguardado: sin apretarlo el informe se subía
igual. Se sacó, y **todos** los módulos de examen (ABR, AABR, EOA, VEMP,
Otoscopia) muestran bajo la conclusión el mismo aviso
(`core/estado_informe.py`): "informe guardado a las HH:MM" o "no se pudo
guardar (motivo). Se reintenta solo", una línea por tipo en el ABR. Lo
actualiza el autoguardado después de cada subida.

Tests en `tests/test_ecochg_panel.py` y `tests/test_report_autosave.py`. Sin
probar en la app real.

### Bibliografía de los cuadros del generador (2026-10-08)

Los 73 cuadros de `CaseProfile::SCENARIOS` tienen bibliografía en
`src/BibliografiaPatologias.php` (155 citas). Se buscó por grupo de cuadros,
y cada cita se comprobó contra PubMed o Crossref: el título y el primer autor
coinciden con el PMID o el DOI. El porqué de cada eje no se copió: la página
lo lee de los comentarios del cuadro en `CaseProfile.php`.

Cada cita dice si la literatura coincide con lo que arma el generador: 64 sí,
78 en parte y 13 no. **Ninguna discrepancia se aplicó al generador**: son
cambios a decidir con el docente, y la página los marca ("la literatura NO
coincide").

### Cuadros corregidos contra la literatura (2026-10-08)

Se aplicaron las 13 citas que contradecían al generador (la cita y el dato
están en `BibliografiaPatologias`, con la nota "Aplicado"):

- **Fractura de cadena:** el gap sube hacia los agudos (24 → 40 dB), no plano.
- **Timpanoesclerosis:** el gap es mayor en graves (rigidez), no en agudos.
- **Fijación congénita del estribo:** lleva muesca de Carhart; la separa de la
  otoesclerosis la historia, no el audiograma.
- **GJB2:** el comentario ya no dice "estable"; el caso sigue siendo una foto.
- **Alport:** curva en surco con el fondo en 1-3 kHz, leve a moderada.
- **Pendred:** gap en graves con timpanograma A (tercera ventana). Queda bajo
  ~12 dB en 500 Hz para que el perfil no lo lea como transmisión y dibuje un
  ABR conductivo.
- **Neuropatía auditiva:** VEMP neural (alterado), no conservado.
- **Infarto:** se separa en `infarto_pontino` (intraaxial, el de antes) e
  `infarto_aica` (sensorioneural: súbita coclear moderada a profunda con
  vestíbulo caído).
- **Chiari / HIC:** se separa en `chiari_hic` (Chiari) e `hic_idiopatica`
  (graves y acúfeno pulsátil, como el glomus).
- **Tóxico-metabólico → Hipotiroidismo:** pérdida coclear (cce 70-95) con ABR
  enlentecido. La encefalopatía hepática sale del catálogo: su ABR es normal.
- **Hipotermia:** el preset alarga también los interpicos (I-III +0,6,
  III-V +0,5, global +0,4 ms; unos 33 °C).

El Ménière se queda con el ECochG siempre alterado aunque la literatura dé
~50% normal: el generador muestra el cuadro típico y la variabilidad se
enseña aparte (decisión del docente).

## Oído sano en cero a cualquier edad joven: el ruido va solo donde hay lesión (2026-10-08)

Reemplaza "Oído sano de un chico: cero clavado" (2026-09-21). Ese arreglo
cortaba en 18 años: un paciente normal de 20 o 30 seguía saliendo con 5, 10 y
hasta 15 dB sueltos. Venían de tres lados: la forma del cuadro normal (3-5
dB), el jitter de ±4 por frecuencia y la asimetría de 0-8 dB entre oídos.
Como el redondeo a 5 no baja de 0, el ruido solo podía subir el umbral.

Ahora el ruido y la asimetría van **solo a las frecuencias que el cuadro
daña**, desde `CaseProfile::LESION_MIN_DB = 10` dB de daño (`conLesion()` en
`generator.js`). El resto queda exactamente en la mediana ISO 7029 por edad.
El cuadro 'normal' tiene la forma en cero, así que vale eso: 0 dB HL en todo
para un joven y su presbiacusia esperable para un mayor, sin caso especial.
Lo mismo pasa con las frecuencias sanas de un oído enfermo: una muesca de 4
kHz ya no ensucia los graves. Se eliminó `EDAD_AUDICION_PERFECTA`.

## Las 78 coincidencias parciales, revisadas (2026-10-08)

Se revisaron las 78 citas que coincidían "en parte" con el generador y se
buscó bibliografía para `infarto_pontino`, que no tenía. Ahora los 75 cuadros
tienen bibliografía (170 citas, todas verificadas en PubMed) y ninguna queda
como parcial: o se aplicó al generador (la nota empieza con "Aplicado") o el
generador difiere a propósito (la nota empieza con "Decisión docente:", por
el criterio de cuadro típico). `test_bibliografia` exige las dos cosas.

Lo que cambió en el generador:

- **Vía ósea sana en 0.** Casi todas las conductivas tenían 5-10 dB de forma
  ósea en todas las frecuencias, y en un joven eso se leía como 5-10 dB. Una
  conductiva pura no mueve la ósea: queda en 0 salvo donde hay literatura. Esas
  excepciones son la muesca de Carhart en otoesclerosis y fijación congénita
  (0,5-4 kHz, máximo 15 en 2 kHz, Perez 2009), la muesca de 2 kHz de la OME
  (Ahmad 2002), la ósea ascendente de la OMA y la de graves de la disfunción
  tubaria. Lo mismo vale para los graves de muesca 4k, ototóxica, trauma
  acústico, conmoción, Stickler, compresión microvascular y TEC de tronco.
- **Audiograma normal sin grado** en los neurales donde la literatura lo
  describe normal: esclerosis múltiple, leucodistrofia, neuropatía
  hereditaria e infarto pontino. También en los cuadros que ya eran normales
  pero tenían 3-8 dB de forma: prematuro, bloqueo proximal e hipotermia.
- **Formas:** disyunción (gap plano, mayor en graves), cuerpo extraño (gap
  ascendente), fractura longitudinal y TEC completo (gap con valle en 2 kHz),
  ANSD (más pérdida en graves), Usher pasa a ser el tipo 2 (caída desde 1 kHz,
  moderada a severa) y CMV (llega a profunda).
- **Otros ejes:** kernicterus con VEMP neural de umbral normal, NF2 con el
  oVEMP casi ausente, parotiditis con VEMP caído, siderosis hasta severa con cce
  20-55, salicilatos solo leve (asíntota de ~40 dB), Chiari unilateral,
  conmoción bilateral, prematuro con +0,10 ms de III-V (Stipdonk 2016).

Límite del modelo: el VEMP del generador sortea umbral y no latencias, así que
el VEMP de latencia larga de la EM y de la CMT no queda representado. Esa
latencia la carga el docente a mano.

## Sin internet: LabSim no se cierra, no pierde lo hecho y se puede reportar (2026-10-08)

Reporte: "cuando hay problemas de internet el programa se cierra", y al volver
a abrir el ABR no había nada.

**Por qué se cerraba.** Qt aborta el proceso entero si se destruye un QThread
que sigue corriendo ("QThread: Destroyed while thread is still running"); no
hay try/except que lo ataje. Con la red lenta los hilos de red viven más y
eso pasaba en varios lugares:
- Cerrar sesión borra los módulos y con ellos sus hilos hijos (agenda, sala,
  avatar y turno del chat, foto de otoscopia, feriados).
- `ReportAutosave.esperar()` hacía `deleteLater()` del hilo de subida aunque
  el `wait(35 s)` hubiera vencido (el timeout de requests es por operación,
  no total).
- `stop()` de SyncThread/LogUploader esperaba 2 s y soltaba la última
  referencia a un hilo que seguía en una petición de 10.
- Una agenda que no se pudo armar sin red se llevaba el hilo de feriados.

Ahora `core/hilos.py`: `soltar(hilo)` lo desengancha de su dueño y lo guarda
hasta que termina solo. Se usa en todos esos puntos. Además: el contador de la
bandeja se consulta en el hilo de sync (antes congelaba la ventana cada 15 s),
el updater ataja `http.client.HTTPException` (respuesta cortada al arrancar),
y abrir o cerrar una atención sin red avisa en vez de tirar una excepción.

**Lo hecho no se pierde.** `core/respaldo_informes.py`: cada vez que un informe
de examen cambia se escribe en el disco del equipo *antes* de subirlo (datos +
JPEG), por usuario/cita/tipo. Al retomar la atención lo pendiente del equipo
gana sobre lo del servidor y el autoguardado lo sube. Cerrar la atención sube
también lo pendiente de vueltas anteriores, y **si algo no sube no se cierra**:
el servidor no acepta informes de una atención cerrada, así que cerrar sin red
los dejaba afuera para siempre. La evolución escrita no se borra.
El aviso del módulo distingue "guardado en este equipo, se sube cuando vuelva
la conexión" (naranjo) de "no se pudo guardar" (rojo).

Lo que sigue necesitando red, a propósito: iniciar sesión (ya era así, ver la
actualización obligatoria del kiosko), abrir una atención (trae el caso y
marca "atendiendo") y cerrarla. Una vez abierta se trabaja sin red.

**Carpeta de datos** (`core/rutas.py`): `%LOCALAPPDATA%\LabSim` en Windows,
`~/.local/share/LabSim` en Linux; `LABSIM_DATA_DIR` la cambia. Lo que vive al
lado del programa se reemplaza en cada actualización, y el respaldo y el
registro no pueden irse con eso. Lo ya subido se borra a los 30 días; lo
pendiente nunca.

**Registro y reportes.** El registro (`core/registro.py`) pasa a
`<datos>/logs/labsim.log` en el build (desde el código sigue en
`src/log_file.txt`), se rota al arrancar (5 MB, 3 copias) y cada arranque
deja una línea con versión, equipo y sistema. En Configuración → "Reportar un
problema" (`core/soporte.py`) cualquier usuario logueado describe qué pasó y
manda los últimos 4 MB del registro, comprimidos. Antes se le muestra todo lo
que sale del equipo (versión, nombre del equipo, SO y versión, arquitectura,
Python/Qt, pantalla, si es del laboratorio) y tiene que aceptarlo; el backend
(`api/ticket.php`) exige esa aceptación igual. Tope de 5 por usuario por hora.
Al usuario no se le contesta: los tickets se ven en Sistema → "Tickets de la
app" (`admin/tickets.php`, solo admin completo) con estado abierto/cerrado y
una nota interna, para abrir issues después. El registro se guarda en
`data/tickets/` (fuera de public/, como los informes).

## VEMP tarde y oído contrario del hidrops: que no se le pasen al docente (2026-10-08)

Dos cosas de la revisión que quedaban "a mano" y que un docente podía
olvidar:

- **Latencias del VEMP.** El generador solo sorteaba el umbral, y el VEMP de
  una lesión central está PRESENTE y tarde, no ausente. Ahora el cuadro puede
  declarar `vemp.lat_ms` (ms sobre la normativa, por subtipo y pico) y
  `generarVemp()` los escribe en los campos de desviación, que el cliente ya
  aplicaba. Lo hace con un solo sorteo por subtipo, para que la p13 y la n23
  se corran juntas. Lo usan tres cuadros:
  - Esclerosis múltiple: umbral normal, p13 +2 a +4,5 ms y oVEMP corrido
    (Murofushi 2001, Gazioglu 2012). Pasa de VEMP normal a patológico por el
    criterio de cuadro típico.
  - CMT: p13 +7 a +11 ms y n23 +3,5 a +7 ms, que da los 23 y 29 ms de
    Poretti 2013.
  - Kernicterus: p13 +1,1 a +2,2 ms y n23 +1,6 a +3,2 ms (Ozkiraz 2012). La
    magnitud es 1-2 DE de la normativa neonatal del mismo grupo (Erbek
    2007).
- **Hidrops retardado.** Sin el otro oído sordo, el cuadro no existe. Ahora
  declara `contralateral` (parotiditis, laberintitis, fractura transversal):
  - Al elegirlo, el editor pone uno de esos cuadros en el otro oído, en
    profunda.
  - Al generar, si el otro oído quedó sano o al azar, lo completa solo.
  - Si el docente eligió otra patología en ese oído, se respeta y el estado
    lo avisa con un "OJO".

## "Para su teoría": la fracción normal, a la vista del docente (2026-10-08)

El generador muestra cada cuadro en su forma típica y patológica. Por
ejemplo, el Ménière sale con la ECochG alterada y la esclerosis múltiple con
el VEMP alterado. En la realidad, una parte de esos pacientes tiene ese examen
normal, y eso el docente lo enseña en la teoría. Ese dato estaba enterrado en
la nota de una cita. El docente pidió tenerlo marcado para leerlo.

`Bibliografia::decisiones()` junta las citas cuya nota empieza con "Decisión
docente:", sin una segunda lista que mantener. `admin/bibliografia.php` las
muestra en dos lugares:

- en una sección propia, "Para su teoría", enlazada desde el índice;
- en un recuadro arriba de cada cuadro, que además lleva la etiqueta en el
  título.

Las notas del Ménière y de la EM ahora dan la cifra de la realidad: ECochG
normal en cerca de la mitad de los Ménière, y VEMP normal en el 69-75 % de
las EM. `test_bibliografia` exige que las dos aparezcan.

## Auditoría de estabilidad: que no se cierre ni se pierda lo del alumno (2026-10-08)

Auditoría de punta a punta (ciclo de vida, avance del alumno, módulos de
examen). Lo que se cambió y por qué:

**Cierres del proceso.** Al cerrar sesión solo se soltaban los hilos de las
subventanas que se habían abierto alguna vez; las que nunca se mostraron no
tienen padre y el GC las destruía con su hilo corriendo (la agenda se
refresca cada 15 s aunque esté cerrada; la foto de otoscopia se pide al
atender). `_soltar_hilos_de_ventanas()` suelta los de todas, al cerrar sesión
y al cerrar la app. Al salir, `hilos.quedan_vivos()`: si algún hilo de red
sigue, `os._exit` en vez de dejar que el intérprete lo destruya (abortaba:
"LabSim dejó de funcionar"). La espera al salir es de 4 s en total, no por hilo.

**Evolución escrita.** Vivía solo en la ventana y `set_contexto` la borraba
al reabrir. Ahora es un borrador en el equipo (`respaldo_informes.
guardar_borrador`, 1,5 s después de cada cambio, al esconder la ventana, al
cerrar sesión y al apagar), por usuario y cita; vuelve al reabrir aunque la
app se haya caído y se borra solo cuando el cierre de la atención salió
bien. No se sube sola: viaja como la nota del cierre, como antes. Es lo único
que deja el alumno de audiometría, logo e impedanciometría.

**Cierre de la atención.** `attendance_action.php` evaluaba OIRS (LLM, hasta
30 s) antes de responder y la app cortaba a los 10: creía que no se había
cerrado y quedaba en un bucle de "sin conexión" con la atención ya cerrada.
OIRS corre ahora después de responder (`register_shutdown_function` +
`fastcgi_finish_request`/`litespeed_finish_request`), el cliente espera 40 s
en ese POST, y si algo falla pregunta si quedó cerrada antes de decir que no.
Si la cita desapareció de la agenda la evolución no se borra. El aviso dice el
motivo real (sin conexión / sesión vencida / el servidor no aceptó + detalle).

**Recuperar al retomar.** Si el servidor no respondía, el módulo arrancaba
vacío y el autoguardado subía la atención en blanco encima de lo hecho. Ahora:
- lo que trae el servidor queda también en el equipo (`anotar_del_servidor`),
  y sin red vuelve lo último del equipo aunque ya estuviera subido;
- cada informe lleva `version` en el servidor; la app manda `version_base` (la
  versión sobre la que armó el informe) y si no coincide **el servidor aparta
  la versión que pisa** en `report_versions` en vez de perderla. No se
  rechaza la subida: el alumno sigue trabajando y nada se pierde. El docente
  ve "(N ant.)" junto al informe en la ficha del alumno y puede restaurar una
  (`admin/report_versions.php`; la actual pasa a la lista). Se guardan solo los
  datos, las imágenes son las de la última subida.
- `report_upload.php`/`my_report.php` ponen la tabla al día solos
  (`Db::ensureReportVersioning`): entre el despliegue y "Aplicar schema" cada
  subida fallaba por la columna nueva.

**AABR no se guardaba nunca.** El CHECK de `reports.tipo` no incluía 'AABR'
(se agregó a `REPORT_TIPOS` pero no a la tabla): cada informe de tamizaje daba
500. La migración (`migrateReportsTiposIfNeeded`, reemplaza a la de
otoscopía) reconstruye la tabla con AABR y `version`.

**Pendientes de otro equipo.** Lo que no subía solo se mandaba al cerrar esa
cita en ese equipo. Ahora se suben todos los pendientes del usuario al
iniciar sesión y con cada sync (`SubidaPendientes`), salvo la cita abierta,
que la sube el autoguardado. Al salir no se resube lo que ya subió con la
misma huella (pisaba lo que el alumno siguió haciendo en otro equipo).

**Respaldo en disco.** Datos cada 5 s (sin exportar gráficos; los gráficos
siguen cada 30 s). Escritura con temporal propio + fsync del archivo y de la
carpeta (antes un corte de luz podía dejar un archivo vacío) y con lock (la
subida marcaba desde otro hilo y revertía lo nuevo). Un JSON roto se aparta
como `.danado` en vez de ignorarse. Las imágenes que no vienen en un respaldo
nuevo se conservan (la EOA retomada vuelve sin gráficos y borraba los de la
vuelta anterior). Apagado del kiosko: todo al disco y nada a la red.

**Otros.** `_hydrate_modules` aísla cada módulo (un dato raro del caso cortaba
la carga de todos los siguientes, que quedaban sin caso ni autoguardado). El
login se deshace entero ante cualquier error, no solo de red. Un layout nuevo
con la sesión abierta reinicia al cerrar sesión, no en plena atención. El
refresco de la agenda tras atender/cerrar va en segundo plano. Las acciones
de `logs.db` llevan el usuario (en un equipo sin red las subía la sesión
siguiente a su nombre) y la cola se aparta si está dañada. El registro rota
también en caliente. Arranque: layout sin SECTORS o error inesperado del
chequeo de actualización ya no impiden abrir.

**Módulos de examen** (sin cierres del proceso, pero estados rotos):
logoaudiometría con UMD fuera de grilla, impedanciometría (cambio de oído a
mitad del barrido, paciente nuevo con el timpanograma del anterior, reflejos
como lista o texto), umbral ABR/AABR 'NR' o texto, VEMP con números como
texto, tono del audiómetro que seguía sonando escondido, EEG/EMG de fondo
pausados con la ventana oculta, OAE (Iniciar durante la captura, Limpiar con
captura pendiente, Detener en la sonda guardaba la corrida anterior),
`Preferences.get` devuelve None como decía su comentario.

Impedanciómetro sin paciente: antes dibujaba una curva plana con 1,8 ml
inventados. Ahora no genera nada y la pantalla del timpanograma dice "SONDA
ABIERTA / sin paciente", como el equipo real cuando la sonda no sella;
Estímulo no barre ni suena (`ZZscreen.set_sonda_abierta`).

## Audiometría: leer el examen del alumno desde el registro (2026-10-08)

Pregunta: ¿se puede saber qué audiograma anotó el alumno en su hoja mirando
lo que hizo en el audiómetro? Sí: en umbrales el paciente es determinista
(`_resolve_masked_threshold`), así que lo que el alumno oyó se puede saber
y, con eso, el umbral que su procedimiento justifica. No es lo que escribió
(la hoja es de papel): un error al pasarlo a la hoja no se ve.

Se hace **en el backend** y **mixto**:
- **Exámenes nuevos (registro v2, hecho):** cada `audio_stim_button` trae la
  foto del equipo (`Audiometer._estado`: los dos canales, prueba,
  frecuencia, paso e instrucción vigente); la mano del paciente queda en
  `audio_respuesta` cada vez que cambia; hora con milisegundos (la duración
  de 1 a 2 s no se mide con segundos enteros); `audio_caso_cargado`,
  `audio_prueba_change` y lo que antes cambiaba sin rastro (estímulo puesto
  solo en el canal contrario, recorte al tope de intensidad, con
  `auto: true`). Todo evento del audiómetro lleva `v: 2`.
- **Exámenes pasados (sin `v`):** se reconstruye el estado repasando los
  eventos y la mano se recalcula con una copia en PHP de la lógica de
  `response.py`, con casos de referencia comunes a los dos lenguajes. Queda
  marcado "reconstruido" y la duración del estímulo como no evaluable.

Las instrucciones ya quedaban registradas (`audio_talkback_press`): el
paciente solo obedece una instrucción al apretar el talkback, y sin
instrucción no responde.

**Indicador de efectividad de los umbrales aéreos.** Se compara contra la
técnica T01 de la Bibliografía (`Bibliografia::TECNICAS`), escrita tal como
la enseña el docente y pendiente de contrastar con la literatura y la
normativa. Cada frecuencia tiene dos fases: familiarización (subir de 10 en
10 dB hasta la primera respuesta) y técnica (bajar 10 dB, subir 5 dB,
cerrar con 2 de 3 o 3 de 5). Un "subió 10 dB" está bien en la primera y es
un error en la segunda.
- **El otro oído va después, con la misma técnica completa**: familiarización
  en 1 kHz desde 40 dB HL, el mismo orden y la repetición de 1 kHz.
- **Orden de la audiometría (T00):** umbrales aéreos, logoaudiometría,
  tinnitumetría, supraliminares, umbrales óseos. Cada prueba se reconoce en
  el registro: la logo por el estímulo Habla o la prueba Logoaudiometría,
  las supraliminares por su instrucción en el talkback, la ósea por el
  transductor. La tinnitumetría no se simula todavía: el orden se evalúa
  sin ella hasta que exista.
- **Umbrales óseos (T02):** misma técnica, de 250 Hz a 4 kHz (el equipo
  deja 125, la técnica no), partiendo por el oído **peor** del caso. En un
  oído con el aéreo normal (20 dB HL o menos de 250 a 4000 Hz) la ósea no se
  exige; si el alumno la toma igual, queda como **observación** y la técnica
  se evalúa igual. Es el mismo corte que ya oculta la ósea normal en la
  ficha de estudio.
- **Oído mejor: lo define el caso**, no la anamnesis. Partir por el otro ya
  es un error. Mejor = menor promedio aéreo de 500, 1000, 2000 y 4000 Hz;
  con los promedios a 5 dB o menos, vale cualquiera de los dos (bajo un
  paso del equipo el alumno no tiene cómo saberlo).
- **Lo ven el docente y el alumno.** Ante el alumno se habla de "pasos de la
  técnica", no de errores (mismo criterio que la OIRS).
- Los parámetros de la técnica (nivel inicial, pasos, criterio, tolerancia
  de la repetición de 1 kHz) van configurables por curso.

### Cómo quedó (2026-10-08)

`AudiometriaPaciente` (la mano, copia de `response.py`), `AudiometriaRegistro`
(presentaciones de una atención), `AudiometriaTecnica` (reglas e
indicadores) y `AudiometriaTecnicaVista`. Se ve en "Ver atención" del
docente (`admin/chat_detail.php`, con los umbrales del paciente), en la
columna "Técnica" de la ficha del alumno (`admin/student.php`), en la
atención cerrada del alumno (`student/atencion.php`) y como una línea en su
última atención en Moodle (`launch.php`). Parámetros por curso en
`CourseParams` ('audiometria.tecnica', módulo Audiómetro).

Criterios que no venían dados y se decidieron:
- **Nivel = visita**: estímulos seguidos a la misma intensidad. El paso
  siguiente lo decide la respuesta al último estímulo de la visita.
- **2 de 3 o 3 de 5 son estímulos**, no ascensos completos: respuestas
  sobre los estímulos dados a ese nivel llegando desde abajo (mayoría y al
  menos 2), contando solo después de la familiarización. Tres estímulos
  seguidos a un nivel cierran el umbral igual que tres ascensos.
- Se sacó "dos estímulos por nivel": era una mala lectura de la técnica. Lo
  que hay es el 2 de 3.
- **Topes del equipo** (`AudiometriaTecnica::TOPES`, copia del
  `intency_dict` del audiómetro, con test): subir menos de 10 en la
  familiarización porque se llegó al tope no es un desvío (vía ósea 250 Hz
  tope en 45 dB). Llegar al tope sin ninguna respuesta cuenta como frecuencia
  terminada "sin respuesta", y corresponde si el paciente de verdad no oye hasta
  ahí.
- **"No verificó 2/3 ni 3/5"** (antes "sin cerrar"): el alumno cambió de
  frecuencia sin llegar a 2 de 3 o 3 de 5 respuestas subiendo en un nivel.
  Es un error de procedimiento y descuenta.
- **La tabla de umbrales va en el orden en que el alumno los tomó**, con la
  repetición de 1 kHz (o de cualquier frecuencia) como fila propia marcada
  "(repetición)". La exactitud se cuenta sobre todas las filas.
- **Repetir sin necesidad es advertencia, no error**: puede estar
  verificando. Es repetir una frecuencia ya verificada en ese oído; no
  cuentan la repetición de 1 kHz al final (el primer 1 kHz después de pasar
  por todas las demás), el oído completo cuando 1 kHz difiere más de lo
  permitido, ni volver a una frecuencia que no se había verificado. La
  advertencia dice cuáles y cuánto tiempo habría ganado (del primer al
  último estímulo de cada repetición). No descuenta en el orden de
  frecuencias (se mira la primera vez de cada una) ni en "un oído a la vez".
- **Orden de frecuencias y repetición de 1 kHz** son reglas separadas: no
  repetir 1 kHz descuenta una vez.
- **Porcentaje de logro**: pasos cumplidos sobre los evaluables, cada regla
  pesa lo mismo. General, por sección y por oído; verde desde 85 %, ámbar
  desde 60 %, rojo debajo. Las secciones van plegadas con su porcentaje en
  el título. En la ficha del alumno y en Moodle se ve el porcentaje.
- **Duración**: la regla se cumple con el 80 % de los estímulos entre 1 y
  2 s. Se mide solo con milisegundos en las dos puntas.
- **Frecuencia nueva**: no se evalúa el inicio de una frecuencia que se
  repite (la repetición de 1 kHz no tiene nivel de inicio en la técnica).
- **Exactitud**: un umbral "corresponde" a ±5 dB del paciente; "curva
  sombra" si coincide con lo que da el oído sin ruido en el otro y eso
  queda más de 5 dB mejor que el real. Sin respuesta al tope (130) y sin
  ninguna mano, corresponde.
- **El alumno no ve los umbrales del paciente**: ve si el suyo corresponde,
  no cuál era. Ve "Para revisar" donde el docente ve "No cumple".
- `audio_respuesta` y `audio_caso_cargado` no son acciones del alumno: se
  sacan de las sesiones de `Metrics` (la mano sube a las décimas del
  estímulo y contaba como "acción sin pausa").
- El enmascaramiento todavía no es una regla: la ósea sin enmascarar sale
  como "curva sombra" en la tabla, pero no descuenta como paso.

**Literatura (2026-10-08).** Se contrastaron T00-T02 con ASHA 2005, BSA
2018, ISO 8253-1 (1989 completa, 2010 parcial), ISP 2018 y 2012, PREXOR,
NTP 285 y fuentes secundarias
(`docs/investigacion/tecnica_audiometria_tonal/informe.md`). Lo que respaldan quedó como fuentes de cada técnica en la
Bibliografía; lo que difiere o no se pudo leer, en
`docs/observaciones_tecnicas.md`, para investigarlo. La vía ósea al final
es decisión docente (todo lo de fonos primero, un solo cambio de
transductor), aunque las fuentes la ponen después de la aérea.

Los casos de referencia de la mano están en
`labsim_backend/tests/fixtures/audiometria_paciente.json`, los corren
`tests/test_audiometria_paciente.py` (contra `response.py`) y
`labsim_backend/tests/test_audiometria_paciente.php` (contra la copia).
Cambiar `response.py` sin cambiar la copia rompe el de Python.


## Sin QThread: el trabajo de red va en hilos de Python (2026-10-09)

Tickets 1 a 14 del panel: con 0.9.9-rc84c5553 LabSim se cerró solo en los
cinco equipos del laboratorio, más o menos una vez por hora en cada uno,
hiciera el alumno el examen que hiciera (el ticket 2, "se actualiza
constantemente", eran tres cierres seguidos que el kiosko reabría). Los
volcados son siempre memoria corrupta en el hilo de la ventana: un `free()`
inválido al borrar un QObject (`DeferredDelete` → `Shiboken::Object::destroy`)
o un segfault del recolector de Python, casi siempre con el hilo de la agenda
(`_SheduleFetchThread`) a mitad de una consulta y con el frame de su `run()`
ya inválido. El arreglo del 2026-10-08 (borrar el QThread recién después de
`wait()`) venía en esa versión y no alcanzó.

El frame que borra es `QThreadWrapper::~QThreadWrapper` (QtCore.abi3.so
+0x12ca00 en el build de rc84c5553, desensamblado: `Shiboken::Object::destroy`
y después `QThread::~QThread`): se rompe **al borrar un QThread** cuyo
envoltorio de Python ya estaba liberado, aunque el hilo haya terminado. La
agenda y la subida de pendientes creaban y borraban un QThread de Python cada
15 s (y el sync pasaba un dict por una señal encolada en cada ciclo): miles
de envoltorios de Shiboken naciendo y muriendo entre dos hilos por jornada.
No se pudo reproducir en el PC de desarrollo (ni con el patrón viejo bajo
estrés), así que en vez de seguir parchando el ciclo de vida se sacó QThread
de la app:

- `hilos.en_fondo(funcion, ..., listo=, fallo=, dueno=)`: la consulta corre en
  un `threading.Thread` daemon; el resultado vuelve por una cola de Python y a
  Qt solo le llega un aviso sin argumentos (`_Correo.hay`). Si `dueno` ya no
  existe, no se avisa. Agenda, feriados, pendientes, autoguardado, recuperar
  informes, chat/sala/avatares, otoscopia, sesiones del ABR, login y tickets.
- `hilos.Ciclo` + `hilos.avisar()`: lo periódico (sync, subida de logs,
  reintento del layout).

Ya no hay `deleteLater` de hilos ni nada que Qt destruya corriendo, así que
`soltar`/`soltar_hijos`/`borrar_al_terminar` se fueron. Al cerrar se espera
hasta 4 s a lo que sigue en curso; si algo queda, `os._exit` como antes.

`_Correo.repartir` atiende solo lo que había al entrar: vaciar la cola hasta
el final dejaba a la ventana sin volver nunca al bucle de eventos cuando un
aviso lanzaba otra tarea que terminaba al instante.

Aparte, y no descartado como factor: el build mezclaba librerías del PC de
build con las del equipo. Ver "Build encapsulado".

## Build encapsulado: lo que carga la app viene del dist (2026-10-09)

El build de Linux trae ~70 librerías copiadas de `/usr/lib` del PC donde se
compila (mismo md5): pila X11/xcb, xkbcommon, glib/gio, dbus, fontconfig y
freetype, libstdc++, libgcc_s, pulse, krb5... Pero algunas se cargaban del
sistema del equipo: `libxcb` (PyInstaller la excluye a propósito),
`libharfbuzz`/`libgraphite2` (libfreetype las abre con dlopen, el análisis no
las ve), `libwayland-*`, `libpipewire` y la capa GL. En los equipos del
laboratorio, con libs de fines de julio, convivían su libxcb con nuestra
libX11 de fines de agosto, su harfbuzz con nuestra glib y freetype. No era la
causa de los cierres del 2026-10-09 (ver "Sin QThread"), pero es el mismo
tipo de memoria rota esperando pasar.

Ahora (`LabSim.spec`, "Build encapsulado"):
- `EMPAQUETAR_DEL_SISTEMA` mete en el dist libxcb, harfbuzz, graphite2,
  libwayland-client/cursor y libdrm (FFmpeg la pide para decodificar por
  hardware, que el audio no usa).
- `installer/hooks/rth_entorno_qt.py` pone `QT_XCB_GL_INTEGRATION=none`: la
  app es todo widgets raster, no usa OpenGL, y así el driver de video del
  equipo no se carga. Se sacan también los plugins de integración GL de
  Wayland (`wayland-graphics-integration-client`).
- Al final del build se revisa cada ELF del dist: si alguno pide (NEEDED) una
  lib que no está en el dist ni en `SISTEMA_PERMITIDO` (glibc y el despachador
  GL de glvnd), el build se corta.
- `scripts/verificar_bundle.py` (lo corre `build.sh`, en un Xvfb propio para
  que no aparezca una ventana que alguien cierre a media medición: así se
  cayó el release del 2026-10-27; sin Xvfb usa la sesión gráfica)
  arranca el dist unos segundos y lista lo que cargó de fuera; falla si hay
  algo más que glibc, sus módulos nss, glvnd y libpipewire (permitida: tiene
  que calzar con el daemon del equipo). Borra lo que la app escribe en el
  dist al arrancar (`resources/local_cache`), que si no terminaría en el
  paquete de la versión.

Medido en este PC, xcb y wayland: del sistema solo glibc, nss y glvnd (13
libs); el build anterior cargaba además libxcb, harfbuzz, graphite2,
libpipewire y libwayland.

Lo que no se puede encapsular es glibc: las libs copiadas exigen la del PC de
build (hoy 2.43, igual que el build anterior). El build la anota en
`_internal/glibc_minima.txt` y cada ticket trae la glibc del equipo y la que
pide el build: si el PC de build se actualiza y el laboratorio no, se ve ahí.

## Menos llamadas al servidor: la agenda con el delta, lo demás en cola (2026-10-09)

Antes, por cada equipo con sesión: `sync.php` con los cambios + `inbox.php` +
`sync.php` **desde 1970** (todos los casos, ~210 KB de JSON) cada 15 s, más
los logs de acciones cada 20 s y el autoguardado cada 30 s. Con 5 equipos,
~3 600 peticiones por hora y ~250 MB de descargas, para mostrar en vivo algo
que nadie mira en vivo. `inbox.php` además escribe (`Oirs::normalizarGuardados`)
en cada GET: 20 escrituras por minuto en el SQLite de producción.

Ahora:
- **Sync cada 60 s**, y al tiro (`Ciclo.ahora()`) tras una acción propia:
  atender, cerrar la atención, inasistencia (`MainWindow.sync_ahora`).
- **La agenda se arma con el delta** (`helpers.aplicar_delta`): se guarda en
  memoria lo que mandó el servidor (citas, casos y atenciones por id) y se le
  aplica cada delta. El delta no avisa borrados ni reasignaciones, así que
  `sync.php` manda además `appointment_ids` (las citas que hoy le tocan a ese
  usuario, solo los id) y lo que no está se saca. Se baja entera solo al
  iniciar sesión, con un backend sin `appointment_ids`, o si el docente ve la
  atención de un alumno que no está en su lista (admin_dump trae los nombres).
- **Bandeja**: `sync.php` trae `inbox_no_leidos`; la bandeja entera se pide
  solo al abrirla.
- **Logs de acciones**: se juntan en la cola local (sqlite, ya existía) y
  suben cada 5 min, o al tiro al atender, cerrar la atención o salir.
- **Autoguardado**: al disco cada 5 s como antes; al servidor cada 2 min
  (eran 30 s), al esconder el módulo y al cerrar la atención o la app. A
  otro equipo le llega a lo sumo 2 min atrasado.

Queda, por equipo, 1 petición por minuto en régimen más lo que dispare el
alumno. Carrera conocida y aceptada: si una descarga entera (rara ahora)
termina después de un delta que llegó mientras tanto, ese delta se pisa hasta
el próximo cambio de esas filas.

## Ícono, datos del programa y lo privado fuera del build (2026-10-09)

**Ícono.** `icons/Icon.ico` traía solo 228×228 y 229×229: Windows lo
reescalaba y en la barra de tareas o el Explorador quedaba borroso, con el
texto saliéndose del círculo. `scripts/generar_icono.py` lo dibuja en cada
tamaño (16 a 256 px): mismo círculo #5D1049 y DejaVu Sans, "LabSim" adentro
del círculo, y "LS" en 16-32 px, donde "LabSim" no se lee. También deja
`resources/img/icono_app.png` (512 px), que main.py le pone a la aplicación
(`setWindowIcon`): sin eso, Qt en Windows busca el recurso IDI_ICON1, que
PyInstaller no deja, y en la barra de tareas quedaba el ícono genérico.

**Quién lo hace.** El instalador (installer/labsim.iss) y el .exe
(`version` en LabSim.spec, solo Windows) dicen que LabSim se desarrolló en
TecMedHub, Universidad Austral de Chile: editor, copyright, descripción, y la
primera página del asistente. Autor: Nicolás Baier Quezada.

**Lo privado no va en el dist.** El tarball completo de Linux (asset de una
release pública) llevaba `resources/local_cache/` y `resources/json/session.json`
del PC de build: la cola de logs, imágenes y layout de desarrollo, y la sesión
de la app con un token de admin vigente. El paquete de actualización ya los
excluía (`scripts/update_diff.py`), el completo no. Ahora el spec no los copia
y corta el build si aparecen. Los tokens de admin que salieron así hay que
revocarlos en el servidor (tabla `tokens`).

## Sesiones de la app: 12 horas desde que se inician (2026-10-09)

Los tokens de la app (`tokens`) no vencían: solo se purgaban los que llevaban
30 días sin uso, así que uno en uso vivía para siempre (y el que se filtró en
el tarball público seguía vigente). Ahora cada sesión dura N horas **desde que
se inicia**, se use o no (default 12, entre 1 y 720), configurable en
Sistema → Sesiones (`admin/tokens.php`, guardado en `app_config` global,
clave `sesion.duracion`). `Auth::requireUserWithSession` rechaza con 401 el
token pasado de ese tiempo; los vencidos se borran al emitir uno nuevo y al
abrir la página. Bajar la duración cierra al guardar las que ya la pasan.

Vida máxima y no inactividad: con inactividad, un equipo sincronizando cada
minuto no vencería nunca.

La app (`SyncThread`) reconoce el 401: avisa una vez "tu sesión venció" y
vuelve al login. Lo hecho queda en el equipo (respaldo de informes, cola de
logs) y sube al volver a entrar; la atención abierta se retoma. Una versión
de la app anterior a este cambio no lo reconoce: deja de sincronizar en
silencio hasta que el alumno cierra sesión (cerrar la atención sí le avisa).

### Sesión perdida en cualquier llamada, y bloqueo de cuentas (2026-10-09)

**La app se entera venga de donde venga.** Antes solo el sync miraba el 401.
Ahora `backend/client.py` pone un hook de respuesta en la sesión de requests
de cada BackendClient: un 401 a una petición con token (sesión vencida o
revocada) o un 403 con `codigo: cuenta_bloqueada` llaman a
`al_perder_sesion`, que MainWindow pasa a la ventana con `hilos.avisar`. Se
avisa una sola vez: "Tu sesión venció → Volver a iniciar sesión" (cierra la
sesión y abre el login) o "Tu cuenta está bloqueada" (cierra la sesión). Lo
hecho queda en el equipo. El login muestra el motivo real que manda el
servidor (`LoginFallido`) en vez de "No es posible ingresar".

**Bloquear** (Sistema → Sesiones, o Bloquear en Usuarios) = `users.active = 0`
+ revocar todas sus sesiones; quién, cuándo y por qué quedan en
`admin_audit_log` (`user_block`), sin columnas nuevas (`src/Bloqueos.php`). El
bloqueado no entra ni con contraseña ni con el código de Moodle: 403 con
`codigo: cuenta_bloqueada` (la contraseña se verifica antes, para que el
mensaje no sirva para averiguar qué usuarios existen). Un token de una cuenta
desactivada por otro camino responde lo mismo y se borra. Nadie puede
bloquearse a sí mismo.

Como al bloquear se borran sus tokens, la app que el bloqueado tenga abierta
ve primero "sesión vencida" y, al intentar volver a entrar, "cuenta
bloqueada".

## "Tu última atención" del alumno: el logro de la técnica en gráficos, sin palabras (2026-10-09)

En la página de la actividad LabSim (`lti/launch.php`), "Tu última atención"
mostraba la franja de acciones del dashboard docente (una barra por acción,
ancho = demora) con su leyenda de colores, más "delta promedio · pausas
largas · sin pausa". Al alumno no le decía nada. Se reemplaza, si la
atención tuvo audiometría y ya está cerrada, por el **indicador de logro**
en SVG inline sin texto (`src/AudiometriaTecnicaGrafico.php`):

- **Anillo** con el % de logro de esa atención.
- **Curva del logro** de todas sus audiometrías cerradas (práctica libre
  incluida, como en Mis pacientes), con esa atención marcada, sobre las
  franjas verde ≥85 / ámbar ≥60 / rojo.
- **Un cuadrito por regla de la técnica**, verde o rojo, agrupado por prueba
  bajo su símbolo (→ orden, O X aéreos, < > óseos).

Colores = `AudiometriaTecnicaVista::color`, los mismos de Mis pacientes. Las
palabras quedan solo en los `<title>`. SVG del servidor y no Chart.js: se ve
igual en el iframe de la plataforma y en el celular. Sin audiometría, la
tarjeta queda con el paciente y el procedimiento. La franja sigue en el
dashboard del docente.

Primero se probó un **audiograma con los umbrales que obtuvo** (halo ámbar
en los que no corresponden, nunca el umbral real). El docente lo encontró
bueno pero pidió el indicador de logro acá; `audiograma()` queda en la clase,
con su test, para usarlo más adelante.

En la misma página se saca "Pacientes atendidos por semana" (barras de
Chart.js con la semana ISO, "2026-W37", ilegible para el alumno, y una cuenta
que ya dice la línea de arriba) y el "promedio entre acciones". "Tu
actividad" queda en pacientes atendidos (+ práctica libre) y minutos;
la página ya no carga Chart.js. `Metrics::attentionsByWeek` se borra: solo
lo usaba ese gráfico.

## Manuales del estudiante y del docente (2026-10-09)

Dos manuales en `docs/manual/`, con el formato del de PosAR: markdown +
`hacer_pdf.py` (WeasyPrint; correr con `/usr/bin/python`, que tiene
markdown/weasyprint; el env labsim no). Autores, en este orden: Nicolás
Baier-Quezada, Vanessa Uribe-Hernández, Fernanda López-Moncada, Cristina
Vargas-Bustamante. Portada con la versión y el commit, como la app
(`v0.9.9-r<sha>`, de `src/main.py` + `git rev-parse`), y el logo LabSim chico
en la fila de logos (grande arriba se probó y se veía ridículo: el círculo
repite "LabSim").

**Manual del estudiante: hecho** (57 páginas). Guía rápida en 8 pasos y seis
partes: I Entrar, II Atender, III Tu avance en la web, IV Box Audiología,
V Box Electrofisiología, VI Ajustes y problemas. Textos = cómo opera el
software, no clínica.

Capturas reales, con datos inventados (pacientes de práctica 33-42, en
`capturas/casos_demo.json`):

- **App**: `micromamba run -n labsim python docs/manual/capturas/capturar_app.py
  [grupo…]` desde la raíz. Offscreen; bloquea `requests` entero (sin eso el
  ABR consultó prod), un vigilante cierra los QMessageBox (offscreen
  cuelgan), procesa los DeferredDelete antes de cada foto, saca la
  subventana del MDI al tamaño de `Layout.php`. Correr los grupos en
  procesos separados: de corrido se cuelga a la altura del AABR. Fotos de
  otoscopía: `capturas/otoscopia/` (membranas reales del caso 28).
- **Portal web**: `docs/manual/capturas/capturar_portal.sh`. Copia el
  backend a un directorio nuevo (sin base ni config), siembra con
  `sembrar_portal.php` en podman php:7.4-cli, agrega un launch LTI firmado y
  un login de alumno falsos SOLO en la copia, y saca las fotos con Chromium
  por DevTools. Nunca toca prod ni el backend del repo.

Al sacar las capturas aparecieron y se arreglaron: los intentos de práctica
libre contados como atendidos en el resumen LTI, la sangría de los globos
del chat en el portal, acciones sin nombre en Metrics, "desde Moodle" en el
aviso de sesión vencida, el título "Otoscopia" solo en la ficha PDF y los
rótulos "trague" encimados en la ETF perforada. De paso, "Tu última
atención" pasó a mostrar el logro de la técnica (sección de arriba).

**Manual del docente: pendiente.** Plan en `docs/manual/ROADMAP.md`.

## Timpanograma en punta, no redondeado (2026-10-15)

El docente objetó la forma: un timpanograma real no es una campana con la
cima redonda, sube cóncavo y **quiebra en el pico**, como dos exponenciales
que se juntan en la punta. La app dibujaba un coseno alzado (pendiente cero
arriba) y la ficha PDF ya imprimía la punta, así que además no coincidían.

Ahora `Z_225.curve_z` (app) y `CaseCharts::curvaTimpanograma` (espejo PHP de
la gradiente) son `c · exp(-|x - p| / w)` con `w = TW / (2 ln 2)`: el ancho a
media altura sigue siendo `ANCHOS_JERGER` de cada letra. La gradiente de la
app (altura a ±50 daPa / pico) pasa de ~0,31 a ~0,42 en una A y conserva el
orden Ad < A < C < Cs. La grilla es de 10 daPa (el barrido dura lo mismo) más
5 daPa cerca del pico y el pico exacto, para no recortar la punta.

## Figuras del libro: motor propio en SVG (2026-10-15)

`docs/libro/figuras/`: un motor y un JSON por caso (`docs/libro/casos/`), no
un script por caso. Los datos salen de los mismos generadores que ve el
alumno: audiograma y reflejos de `cases.data`, timpanograma de `Z_225` con la
semilla del paciente, ABR de la ventana ABR real abierta sin pantalla (se
captura nivel por nivel). Las ondas se rotulan donde las puso el generador
(`waves` en la metadata de `generate_curve`, agregada para esto) y solo sobre
un máximo local real de la curva promediada.

El dibujo es SVG escrito a mano: ni los gráficos del backend (referenciales,
de baja calidad) ni matplotlib (descartado por feo). Estilo en
`motor/estilo.py`, fuentes del manual. `salida/` no se versiona: se rehace
con `micromamba run -n labsim python docs/libro/figuras/hacer_figuras.py`
(~25 s por caso por el ABR); `salida/index.html` es la hoja para revisarlas.

## Libro: casos por cuadro con el editor real, y el resto de las figuras (2026-10-15)

`docs/libro/figuras/armar_casos.sh` arma un caso pedido por cuadro
(`"caso": {"cuadro": {...}, "grado": {...}, "edad", "sexo", "semilla"}`)
abriendo `admin/case_create.php` en una copia aislada del backend (podman
php:7.4 + Chromium, como las capturas del manual) con `Math.random`
sembrado: elige cuadro y grado, aprieta "Generar caso", tilda la revisión
del Resumen y "Crear caso". No hay una segunda copia de generator.js ni de
CaseForm. El resultado queda versionado en `docs/libro/casos/generados/` y
es la fuente del caso: el volumen del conducto lo sortea PHP en el servidor
(`CaseBuilder::earVolume`, fuera de la semilla), así que rearmar puede
cambiarlo. Dos trampas del editor: la categoría tiene que ser la del cuadro
(con "al azar" el generador sortea otra y pisa el cuadro) y el Resumen
bloquea el envío hasta tildar las 11 fichas.

Figuras nuevas, todas con el código de la app: logoaudiometría
(`CalculateLogo`, curva propia por oído o la del alumno sin enmascarar),
TEOAE y DPOAE (generadores de `src/oae` con su semilla), ECochG
(`ECochG_Curve` + `auto_marks`/`measure_complex`, protocolo estándar) y
VEMP (`MotorVemp` promediado como la ventana; la app no lo siembra, el
libro sí, por paciente/oído/subtipo).

Timpanograma: además de la punta, el temblor de medición pasa de ruido
blanco (2 % de la compliancia por punto, se veía serrucho) a uno chico y
suavizado (1 %, media móvil de 7 puntos): la curva del equipo es lisa.

## Ósea sin respuesta: en el tope del vibrador, 70 dB HL (2026-10-15)

Decidido con el docente. La ósea "no responde" se dibujaba en 120 dB, como
la aérea, y el vibrador no llega ahí. Ahora la ficha PDF
(`CaseCharts::TOPE_OSEA_DB`), el editor (`BONE_MAX_DB` en
`public/js/case/audiogram.js`, con test de espejo en test_charts_vs_js) y
las figuras del libro dibujan en 70 dB con su flecha toda ósea guardada en
130 **o por encima de 70**, y no la unen a la línea punteada. El LDL no
cambia: comparte el recorte de frecuencias de la ósea, no su tope.

El audiómetro de la app también: en `resources/json/config_audiometer.json`
(transductor 1, óseo) la ósea de 1 a 4 kHz topa en 70 dB (antes 100), así el
alumno no encuentra una ósea que la ficha da como "no responde". Los graves
siguen en 40-50 dB (125-500 Hz, como un vibrador real) y 6-8 kHz no se miden
por ósea. Espejo en `AudiometriaTecnica::TOPES['oseos']` (el indicador de
técnica: llegar al tope sin respuesta es frecuencia cerrada).

## Libro: Bases, Caja de herramientas y capítulos clínicos con generador propio (2026-10-15)

El libro es la nueva versión del protocolo técnico de ORL del autor, con
sentido pedagógico. Tres tipos de capítulo, todos autónomos:

- **B1. Fisiología auditiva**: la escribe una colega; los bloques de
  fisiología de los clínicos quedan cortos y remiten a él.
- **H1-H14, Caja de herramientas**: cómo se hace cada examen (para qué
  sirve, fundamento, antes de empezar, paso a paso, cómo se informa, errores
  frecuentes, en LabSim, referencias). Ahí vive el "cómo se hace": la
  audiometría, la impedanciometría, el enmascaramiento y sus técnicas.
- **1-20, capítulos clínicos**: razonan desde un problema; su técnica es
  "Técnica en foco" (qué mirar en ESTE problema) con → a la herramienta.

Cada capítulo son dos archivos: `capitulos/NN-*.py` (generador: pacientes con
`demo()`/`cuadro()` y figuras con `fig.*`, ver `docs/libro/libro.py`) y
`capitulos/NN-*.md` (texto). `python3 capitulos/NN-*.py` arma los casos que
cambiaron, las figuras y el PDF de ese capítulo. `nuevo_capitulo.py todos`
crea los que falten sin pisar nada. Recién nacidos y lactantes con
`edad_horas=`/`edad_meses=`. Ilustraciones tipo BioRender con
`![qué muestra](ilustraciones/x.png)`: sale "pendiente" hasta que existe el
archivo (BioRender publica solo con plan pagado; Servier Medical Art, CC BY
4.0, es la alternativa de estilo parecido).

## Enmascaramiento tonal: curva gradual en vez de escalones (2026-10-15)

`_resolve_masked_threshold` (app) y su espejo `AudiometriaPaciente::umbralAparente`
(backend) devolvían tres peldaños: la sombra fija bajo el mínimo, el umbral
real entre mínimo y máximo, y 130 sobre el máximo. Con eso el método del
plateau de Hood no se podía practicar: el umbral saltaba de golpe. Lo encontró
la redacción de H4 del libro y lo confirmó el docente como error.

Ahora el paciente contesta por el camino que primero oye el tono, el menor de:

- por el oído estudiado: su umbral real, corrido dB a dB pasado el máximo
  (sobreenmascaramiento: el ruido cruza y lo tapa);
- por cruce al no estudiado: la sombra, corrida dB a dB desde que el ruido
  empieza a tapar ese oído (`inicio = mínimo - (real - cruce)`).

Entre mínimo y máximo queda la meseta. Con el mínimo sobre el máximo no hay
meseta: el dilema sale solo, sin programarlo (el rango que muestra el panel
de depuración sigue ordenado; ver TODO 10). Tests: `CurvaDeEnmascaramientoTest`
en tests/test_masking_tonal.py; dos escenas del fixture compartido se
reescribieron para el modelo nuevo (CE del ruido blanco por contraste con NBN,
y el sobreenmascarado que sube en vez de desaparecer).

## Cófosis: discriminación 0 %, no un número inventado (2026-10-15)

`CaseProfile::discrimination` calculaba igual cualquier pérdida y a un oído
sin respuesta le daba un porcentaje (el paciente de práctica 42 tenía 20 % a
110 dB en su OD cofótico). Ahora, sin respuesta por aérea en dos o más de
500/1000/2000 Hz, la discriminación es 0 % a 110 dB. Corregido el caso 42 en
`docs/manual/capturas/casos_demo.json`; en producción, pendiente de token de
consola.

## Libro: la vía ósea al final, explicada (2026-10-15)

El libro sigue el orden del laboratorio (ósea al final de la batería, un solo
cambio de transductor; es lo que evalúa T00) con la lógica del porqué, un
recuadro con lo que dicen ISO 8253-1:2010, ISP 2012, NTP 285, ASHA 2005 y BSA
2018 (después de la aérea), y cómo se trabaja así: enmascarar comparando
contra la aérea del no evaluado y revisar cuando aparece la ósea. Regla del
libro: las decisiones docentes se respetan y se explican; solo los errores
factuales se corrigen con bibliografía.

## Impedanciometría no realizable (NR) (2026-10-15)

Había cuadros donde la impedanciometría no se hace y el sistema igual
dibujaba una curva: la atresia salía con un `B` que nadie midió, y la otitis
externa con una `A` medida a través de un conducto edematoso con secreción.
El caso que lo destapó fue el herpes zóster ótico: con vesículas o secreción
en el conducto la oliva no entra -- duele y se ensucia la sonda.

**Decisión:** una opción más del timpanograma por oído, `NR` (no realizable,
`CaseBuilder::Z_NO_REALIZABLE`). No es una curva: es la decisión de no meter
nada a ese conducto.

- En un oído NR no va la sonda **ni el auricular del estímulo
  contralateral**. Quedan sin hacer: timpanograma, ipsi de ese oído, contra
  con la sonda ahí, contra estimulado por ese oído, decay y ETF
  (`CaseProfile::reflejoNoRealizable`). Los umbrales se guardan como
  `REFLEX_ABSENT_DB` (el dato sigue siendo numérico) y quien los muestra
  --ficha PDF, patrón del editor, libro-- los rotula "NR" mirando
  `Z_OD`/`Z_OI`: no es un reflejo ausente, es uno que no se buscó.
- Intentarlo es una **falta grave**, no un aviso (lo pidió él: meter la
  oliva en un oído con secreción es un error terrible y daña el equipo).
  La app no mide, lo dice en rojo, lo registra (`z_no_realizable`) y deja
  el impedanciómetro **fuera de uso el resto de la atención, en los dos
  oídos**: la sonda que entró a un oído con secreción no puede ir al otro.
  Con el paciente siguiente el equipo vuelve limpio. El aviso sale recién
  al intentar, no al elegir el oído: decidir no medir es parte del
  ejercicio y sale de la otoscopía y la anamnesis.
- La falta se muestra aparte de la técnica (`FaltasGraves`, no suma ni
  resta al %): recuadro rojo en la atención (docente en chat_detail.php,
  alumno en atencion.php) y etiqueta "⚠ Falta grave" en las listas
  (admin/student.php, student/mis_pacientes.php).
- **Perforación seca no es NR**: sigue siendo B con volumen alto y la ETF
  con tímpano perforado se hace. NR es por lo que no debe entrar al
  conducto (secreción, atresia, cuerpo extraño), no por la membrana.
- Cuadros que nacen NR: `estenosis_atresia_cae` (no hay dónde sellar),
  `otitis_externa` (conducto edematoso, doloroso, con secreción) y
  `cuerpo_extrano_cae` (se empuja hacia el tímpano). El docente puede
  ponerlo a mano en cualquier otro caso -- herpes zóster ótico, otorrea
  activa, cirugía reciente.
- `tapon_cerumen` queda como estaba: el timpanograma con el tapón es un
  hallazgo que se enseña.
- No hay cuadro de herpes zóster ótico (Ramsay Hunt) en `SCENARIOS`; se arma
  a mano con NR en el oído afectado.


## Libro: una sola edición, con la guía docente adentro (2026-10-15)

Había dos PDF por capítulo (estudiante y `--docente`) armados del mismo
`.md`. Él lo pidió así: **un solo libro**. Los recuadros `:::docente`
("Para el docente", verde) van siempre, dentro de cada caso; el flag
`--docente` desapareció de `hacer_libro.py` y `libro.py`. "Cómo usar este
libro" le pide al docente que, si trabaja el caso en ABP, el estudiante no
lea la guía antes de resolverlo.

## Libro: carpeta ordenada y libro.pdf siempre al día (2026-10-15)

Él pidió ordenar `docs/libro/` y tener el compilado al día después de cada
cambio.

- Scripts a `herramientas/` (`hacer_libro.py`, `libro.py`,
  `nuevo_capitulo.py`, `ilustrar.py`); PDF de capítulos sueltos a `salida/`
  (no se versiona); el protocolo privado a `fuentes/` (no se versiona).
  `LEEME.md` explica cada carpeta y los comandos.
- Armar un capítulo arma **después el libro completo** (`libro.pdf`, unos
  3 minutos); `--sin-completo` lo salta para pruebas. Se escribe en un
  temporal y se reemplaza de una vez, para no dejar un PDF a medias.
- Armador: las secciones a dos columnas ya no usan `column-span` (WeasyPrint
  perdía el resto del capítulo si caía en un salto de página): lo ancho
  corta las columnas. Los globos de las capturas se miden sobre la imagen
  (contenedor inline-block; `width: fit-content` no lo entiende WeasyPrint),
  admiten coordenadas negativas y `:::imagen ruta ancho=60% Título` achica
  la imagen.

## Stat y Stenger contra la clínica (2026-10-15)

**Stat.** El STAT (Jerger y Jerger 1975) presenta el tono a 100-105 dB HL
durante un minuto, con ruido contralateral: positivo si el tono se pierde
antes del minuto. Se pensó a nivel alto justamente porque el oído coclear
puede deteriorar cerca del umbral pero sostiene el tono a ese nivel, y el
retrococlear no. El motor leía el valor del caso como en el Carhart (dB
sobre el umbral para sostener el minuto) y exigía que superara 100 dB HL
menos el umbral: a 100 dB HL sobran 70-85 dB y casi ningún oído
retrococlear daba positivo (paciente demo 39, schwannoma OD, Stat 30 con
umbrales de 15-30 dB HL: negativo).

- Se mantiene el nivel fijo de 100 dB HL con ruido blanco de 80 dB o más,
  y el valor sigue en la escala del Carhart. Cambia cómo se lee:
  `STAT_POSITIVO_DB = 30` en `response.py`. Con 30 dB o más el oído es
  retrococlear y pierde el tono antes del minuto aunque le sobre margen;
  cuanto mayor el valor, antes (60 s × 30 / (2 × valor): 30 dB, unos 30 s;
  60 dB, unos 15 s). El hallazgo es no llegar al minuto, no el segundo
  exacto. Con menos de 30 sigue la regla de antes: negativo, salvo que a
  100 dB HL no alcance el margen sobre el umbral.
- 30 es el mismo corte que ya usa `CaseProfile::toneDecay()` para el
  retrococlear (30 retro, 20 mixto, 5 coclear), así que el perfil no se
  tocó: un caso derivado sale coherente en las tres pruebas, y el Stat
  positivo cae en el mismo oído que deteriora en Carhart y Rosemberg.
- Pacientes demo: el 39 pasa a Stat positivo en OD (500, 1000 y 2000 Hz) y
  sigue negativo en OI. El 36 (coclear bilateral, 0-5 dB) y el 38 (OI
  coclear, 5 dB) siguen negativos.
- Se actualizó la ayuda del formulario (`_audiometria.php`).

**Stenger.** Principio de Stenger: de dos tonos iguales y simultáneos se
percibe solo el de mayor nivel de sensación, medido contra los umbrales
**verdaderos**, y se oye en ese oído (Martin y Shipp 1982; Kinstler, Phelan
y Lavender 1972). Técnica clásica: 10 dB sobre el umbral del oído bueno y
10 dB bajo el que el paciente dio en el malo. El motor dejaba de responder
solo si el tono del oído malo pasaba el umbral que el paciente dio, así que
con la técnica clásica la pérdida no orgánica salía negativa.

- La casilla "Stenger" del caso marca el oído con pérdida no orgánica: sus
  umbrales son los que el paciente **da**. El verdadero no está en el caso
  y se toma el del otro oído (pérdida unilateral fingida en alguien que oye
  parejo), sin pasar del que da. Con los dos oídos marcados no hay
  referencia y se usa el que da: el Stenger necesita asimetría.
- `response_stenger()`: si el tono que gana en nivel de sensación es el del
  oído marcado y está bajo el umbral que dio, no levanta la mano
  (positivo); si no, responde (negativo). Ninguno audible, no responde;
  empate, responde.
- **Instrucción.** El Stenger se instruye como los umbrales ("cada pito que
  escuche, levante la mano"): avisar algo distinto le enseña al paciente a
  cuidarse. Se reconoce por el estímulo (el mismo tono, por vía aérea, a
  los dos oídos a la vez) con *Colocar fonos*. El botón *Mano levantada en
  ruido* anuncia un ruido en el otro oído y pide sostener la mano: es el
  Carhart con ruido contralateral y ahora corre ese motor (antes iba al
  Stenger). Los mapeos muertos (`command_voice.json`,
  `response_A.set_command`) dicen lo mismo.
- Registro: dos tonos iguales a los dos oídos cuentan como **supraliminar**
  y no entran en la técnica de los umbrales aéreos (`AudiometriaRegistro`;
  `AudiometriaTecnica::CACHE_VERSION` pasa a 3). `AudiometriaPaciente` no
  cambia: es la copia del motor para los registros viejos, y ahí dos tonos
  con *Colocar fonos* no movían la mano.
- Queda pendiente (TODO 45): cargar el umbral verdadero del oído fingido.
  Hoy un positivo exige suponerlo igual al del otro oído; una pérdida
  orgánica exagerada (parte real, parte fingida) no se puede armar.

Fuentes:
- Jerger J, Jerger S. A simplified tone decay test. Arch Otolaryngol.
  1975;101(7):403-407.
- Martin FN, Shipp DB. The effects of sophistication on three threshold
  tests for subjects with simulated hearing loss. Ear Hear.
  1982;3(1):34-36.
- Kinstler DB, Phelan JG, Lavender RW. The Stenger and speech Stenger tests
  in functional hearing loss. Audiology. 1972;11(3):187-193.

## Logoaudiometría: la curva anclada al SRT (2026-10-15)

Dos bugs del motor de las listas de palabras (`CalculateLogo`), y una
tercera cosa que los dejaba vivir: la app, el PDF y el editor dibujaban
curvas distintas para el mismo caso.

**Lo que estaba mal.**

- **El SRT medido no coincidía con el PTA.** La curva de la app iba de 0 %
  en el promedio de los dos mejores umbrales aéreos (250-4000 Hz) hasta la
  UMD del caso, que en un oído sano se guarda a 35 dB. El 50 % caía ~22 dB
  sobre el umbral: un oído sano medía SRT 20-25 dB HL con PTA 0, contra una
  ficha que guarda SRT = SDT = PTA. Clínicamente el SRT (50 % de palabras)
  queda a ±6-10 dB del PTA de 500/1000/2000 Hz (ASHA 1988), el SDT 5-10 dB
  por debajo del SRT, y con bisílabos el oído sano llega a su máximo 20-30
  dB sobre el SRT.
- **El rollover colgaba del reclutamiento y era un espejo de la subida.**
  Pasado el máximo la curva bajaba lo mismo que había subido: el paciente
  37 (coclear) caía de 100 % a 0 % a 85 dB, el 36 (coclear) tenía RI 0,61 y
  el 39 (retrococlear) no tenía rollover. Al revés de la clínica: el
  reclutamiento es coclear y no da rollover (o da uno leve, RI típico
  < 0,25-0,3, que crece con la edad: Gang 1976); el rollover marcado es
  retrococlear (corte RI ≥ 0,45 de Jerger & Jerger 1971; 0,35 con NU-6,
  Meyer & Mishler 1985). El backend, mientras, bajaba ~1 %/dB: otra curva.

**Lo que es ahora: una sola función, tres copias vigiladas.**
`CaseCharts::pctLogo` (PDF), `pctLogo` en `public/js/case/logogram.js`
(editor) y `pct_logo` en `src/audiometria/logo_curva.py` (lo que mide el
alumno con `CalculateLogo` y lo que dibuja `docs/libro/figuras/motor/logo.py`).
Con el máximo del caso (UMD: `percentage` a `int` dB HL):

- **Anclada al SRT de la ficha:** ahí pasa la MITAD de su máximo (50 % en
  un oído que llega a 100). El SRT "auto" de la ficha es el Fletcher, así
  que el SRT que mide el alumno con palabras cae sobre el PTA. Un oído con
  máximo bajo (retro) no llega al 50 % en el SRT tonal: es la disociación,
  no un error.
- **Pie:** 0 % hasta 10 dB bajo el SRT (`LOGO_PIE_DB`), o desde el SDT si el
  docente lo cargó más abajo.
- **Subida:** dos tramos cúbicos de Hermite que se juntan en el SRT con
  pendiente de 5 %/dB (`LOGO_PENDIENTE`, entre espondeos ~8-10 %/dB y
  monosílabos ~3-5 %/dB), acotada para que la curva sea monótona, y llegan
  al máximo con tangente horizontal. Oído sano (SRT 0, UMD 30-35): 82 % a
  +10 dB, 96 % a +20.
- **Pasado el máximo:** meseta, o rollover si el RI del oído es > 0: baja
  suave (smoothstep) hasta `máximo * (1 - RI)`, alcanzado 25 dB sobre el
  máximo (`LOGO_ROLL_DB`) o en el techo de 100 dB del canal de habla de la
  app (`LOGO_TECHO_DB`), lo que pase primero, y ahí se queda. Nunca colapsa
  a 0 salvo que el máximo ya sea 0.
- **El RI sale del perfil, no del flag de reclutamiento**
  (`CaseProfile::rolloverIndex`, espejo en `logo_curva.rollover_index`): un
  poco por la cóclea (0,15 × cce_pct, solo con pérdida sensorioneural) y el
  resto por la MISMA carga retro que le baja el máximo en
  `discrimination()` (80 puntos de % perdidos por lo retro = RI 1, con tope
  0,75 para lo retro y 0,9 en total). No es un campo nuevo del caso: se
  calcula del perfil normalizado y del audiograma guardado
  (`rolloverDeCaso`), así que vale para los casos viejos sin migrar nada. Si
  el docente quiere más o menos rollover, mueve `cce_pct` o el patrón retro.
- `CaseProfile::LOGO_SL_DB` baja de 35 a 30 dB: la UMD derivada del perfil
  cae en el rango de 20-30 dB sobre el SRT de los bisílabos.

**Pacientes de práctica, antes → ahora (app, lo que mide el alumno).** SRT
medido = donde la curva pasa el 50 %; PTA = mejores 2 de 500/1000/2000.

| Paciente | SRT medido (PTA) | Máx. | RI |
|---|---|---|---|
| 33 sano OD/OI | 22,5 → 0 (0) | 100 | 0 → 0 |
| 34 OD conductiva | 67,5 → 40 (42,5) | 100 | 0 → 0 |
| 35 OD/OI | 52,5 → 25 / 30 (27,5 / 30) | 100 | 0 → 0 |
| 36 OD / OI coclear | 38,8 / 46,2 → 21,5 / 27,3 (22,5 / 27,5) | 92 / 88 | 0,61 / 0,55 → 0,13 / 0,13 |
| 37 OD / OI coclear | 32,5 / 38,5 → 5 / 5,7 (5 / 7,5) | 100 / 96 | 1,00 / 1,00 → 0,14 / 0,14 |
| 38 OI | 51,2 → 37,1 (35) | 88 | 0,45 → 0,15 |
| 39 OD retro | 53,8 → 38,3 (17,5) | 52 | 0 → 0,62 |
| 40 neuropatía | no llega al 50 % | 32 / 36 | 0 → 0,76 |
| 41 OI | 63,8 → 51,3 (52,5) | 92 | 0,17 → 0,14 |
| 42 OD cófosis | -- | 0 | 0 → 0 |

En el PDF la curva era otra (SRT de la curva 17,5 dB en un oído sano, el
37 con RI 0,51); ahora da los mismos números que la app.

**Lo que acompaña:**

- `CalculateLogo.data` guarda la curva con un decimal (antes la grilla de
  4 en 4 de `por_logo`); las palabras que acierta siguen saliendo de ahí
  (`ListWords`, 4 % cada una). `_curve` ya no acota los niveles negativos a
  0 dB: el habla que cruza a la cóclea contraria a (intensidad - 45) puede
  quedar bajo 0 dB HL, y leerla como 0 le daba al oído sano el 20-50 % de
  su propio 0 dB (con la curva anclada al SRT). La curva sombra ahora
  aparece cuando el habla cruzada llega al pie de la curva del otro oído.
- PDF: la ventana de UMD de un oído con rollover suma el nivel donde la
  caída se completó (máximo + 25 dB o 100 dB), no un escalón de 5 dB: con
  la caída suave de ahora, 5 dB sobre el máximo casi no la mostraban. La
  fila "Rollover" de la ficha docente dice el RI ("RI 0,62") en vez de
  Sí/No; la de estudio sigue sin traerla.
- Editor: el RI llega con la proyección del perfil (`case_project.php`,
  `logo.ri`) y la proyección se pide aunque no haya ningún módulo en auto
  (no escribe campos, solo pinta).
- Libro: el logoaudiograma dibuja `pct_logo` de a 1 dB y el rótulo del
  máximo busca un lugar que no pise ninguna curva ni el otro rótulo (en el
  36 el "92 %" quedaba debajo de la curva del OI), del lado de su propia
  curva y de su color.
- Tests: `tests/test_logo_curva.py` (pacientes 33-42: SRT a ≤ 6 dB del PTA
  en todo oído con máximo ≥ 80 %, coclear con RI < 0,3, retro con RI ≥ 0,45
  y máximo bajo, conductiva corrida sin bajar el máximo, nunca cae a 0);
  `test_case_profile.php` (los mismos RI de los 10 pacientes);
  `test_charts_vs_js.php` (constantes del JS, y la función entera corrida
  con node contra la del PHP en todos los tramos, más los mismos puntos del
  36 OI que la app).

Lo que quedaba abierto (TODO 66, el SDT "auto" igual al SRT) se cerró el
mismo día: ver "Logoaudiometría: el SDT auto 5 dB bajo el SRT", justo abajo.

Fuentes:
- American Speech-Language-Hearing Association. Guidelines for determining
  threshold level for speech. ASHA. 1988;30(3):85-89.
- Jerger J, Jerger S. Diagnostic significance of PB word functions. Arch
  Otolaryngol. 1971;93(6):573-580.
- Gang RP. The effects of age on the diagnostic utility of the rollover
  phenomenon. J Speech Hear Disord. 1976;41(1):63-69.
- Meyer DH, Mishler ET. Rollover measurements with Auditec NU-6 word lists.
  J Speech Hear Disord. 1985;50(4):356-360.
- Bess FH, Josey AF, Humes LE. Performance intensity functions in cochlear
  and eighth nerve disorders. Am J Otol. 1979;1(1):27-31.
- Wilson RH, Margolis RH. Measurements of auditory thresholds for speech
  stimuli. En: Konkle DF, Rintelmann WF, eds. Principles of Speech
  Audiometry. Baltimore: University Park Press; 1983:79-126.

## Logoaudiometría: el SDT auto 5 dB bajo el SRT (2026-10-15)

Cierra el TODO 66. El SDT "auto" de la ficha era el mismo Fletcher que el
SRT (mejores 2 de 500/1000/2000 Hz, al piso de 5), así que la mano levantada
del SDT (`response.py::_resolve_sdt_threshold`, que lee el SDT de la ficha)
subía justo en el SRT: el alumno medía SDT = SRT.

**Clínica.** ASHA (1988) espera el SDT 8-9 dB bajo el SRT (lo toma de
Chaiklin 1959) y "consistente con el mejor umbral tonal entre 250 y
4000 Hz".

**Decisión: SDT auto = Fletcher - 5** (`CaseBuilder::SDT_BAJO_SRT_DB`,
`sdtAuto()`; espejo en `public/js/case/live-preview.js`, que es quien
escribe el campo en el editor, y en `CaseForm` como respaldo de un POST sin
el campo). Por qué 5 y no 10: el Fletcher va al piso de 5, en promedio
~2,5 dB bajo el PTA; menos 5 deja el SDT ~7,5 dB bajo el PTA, lo más cerca
de los 8-9 dB que permite la grilla de 5 dB del audiómetro. Menos 10 lo
dejaba ~12,5 dB abajo y, en un audiograma plano, 10 dB bajo el mejor tono,
contra el segundo criterio de ASHA. Un oído sin respuesta (130) sigue en 130
y el piso es -10 dB HL. Lo que escribe el docente no se toca: solo cambia
el auto, y el campo sigue editable. El editor lo rotula "auto (Fletcher − 5)".

**La curva de palabras no cambia:** su pie es `min(SDT, SRT - 10)`, y
SRT - 5 nunca le gana a SRT - 10 (test en `tests/test_logo_sdt.py`, de -10 a
120 dB en los diez pacientes).

**Lo que sí había que mover para que bajar el SDT no cambiara otra cosa.**
El motor usaba el SDT como "umbral aéreo de habla" para el gap del
contralateral (SDT - óseo de Fletcher). Con el SDT 5 dB más abajo el gap
salía 5 dB corto y el mínimo de enmascaramiento bajaba sin que el oído
cambiara. Ahora usan el SRT (sin SRT, el SDT; sin ninguno, el Fletcher):

- `CalculateLogo._air_bone_gap` y `_masking_range` (`_srt_aereo()`), y la
  línea del panel `DebugMkg`;
- `CaseMasking::logo` (el mkg de SDT/SRT/UMD del PDF) recibe el SRT del
  oído contrario.

Para los casos con SDT = SRT (todos los auto de antes) da lo mismo que
antes; el test lo compara en los diez pacientes.

**La mano del SDT** (`_resolve_sdt_threshold`): responde en el SDT del oído
estudiado. La voz que cruza (curva sombra) la detecta el otro oído a su
óseo + 45 menos lo que ese oído detecta bajo su SRT (`SRT - SDT`, 5 dB con
el auto), y el mínimo de ruido sube esos mismos dB. Sin ruido, el cruce
está tal cual: antes un ruido en 0 contaba como "en la meseta" cuando el
mínimo daba 0 y la sombra aparecía un escalón (5 dB) tarde. Paciente 42
(cófosis OD) sin enmascarar: la mano del OD sube a 40 dB (antes 50); con
5 dB de ruido en el OI a 45 dB, ya no.

**Pacientes de práctica** (`docs/manual/capturas/casos_demo.json`, todos
con el SDT en auto), SDT [OD, OI] antes → ahora; el SRT no cambia:

| Paciente | SDT antes | SDT ahora | SRT |
|---|---|---|---|
| 33 | 0 / 0 | -5 / -5 | 0 / 0 |
| 34 | 40 / 0 | 35 / -5 | 40 / 0 |
| 35 | 25 / 30 | 20 / 25 | 25 / 30 |
| 36 | 20 / 25 | 15 / 20 | 20 / 25 |
| 37 | 5 / 5 | 0 / 0 | 5 / 5 |
| 38 | 5 / 35 | 0 / 30 | 5 / 35 |
| 39 | 15 / 5 | 10 / 0 | 15 / 5 |
| 40 | 35 / 35 | 30 / 30 | 35 / 35 |
| 41 | 0 / 50 | -5 / 45 | 0 / 50 |
| 42 | 130 / 0 | 130 / -5 | 130 / 0 |

**Pendiente en producción:** los casos guardados conservan su SDT (al
abrirlos para editar, las casillas auto quedan apagadas a propósito, ver
`caseDataToForm`). Se corrigen reproyectando o reaplicando el auto en el
editor.

Tests: `tests/test_logo_sdt.py` (SDT de los pacientes demo, la mano en el
SDT y bajo el SRT, la sombra de la cófosis, curva, gap y rango invariantes);
`labsim_backend/tests/test_case_form.php` (`sdtAuto`, el auto del POST, lo
posteado gana, constantes del JS iguales a las de `CaseBuilder`).

Fuentes:
- American Speech-Language-Hearing Association. Guidelines for determining
  threshold level for speech. ASHA. 1988;30(3):85-89.
- Chaiklin JB. The relation among three selected auditory speech
  thresholds. J Speech Hear Res. 1959;2(3):237-243.
  doi:10.1044/jshr.0203.237

## Impedanciometría: tapón y perforación se distinguen por el volumen del conducto (2026-10-15)

Dos cuadros salían con una impedanciometría que no se ve en la clínica:

- `tapon_cerumen` daba **As**, que es un oído medio rígido. Con un tapón que
  ocluye, la sonda queda frente al cerumen y no ve la membrana: la curva es
  **plana (B) con volumen bajo**.
- `perforacion` daba B con el volumen **normal para la edad**
  (`CaseBuilder::earVolume` no miraba la membrana) y la ETF en `Normal`, que
  en LabSim es membrana íntegra: la pantalla ETF le hacía la prueba de
  Williams a un tímpano perforado. Una perforación abierta es **B con volumen
  alto**, porque la sonda suma el aire del oído medio al del conducto.

La BSA lo dice así (Recommended Procedure: Tympanometry and Acoustic Reflex
Thresholds, 2024, §11.1.4): la sonda ocluida da un volumen aparentemente
chico, la perforación abierta uno anormalmente grande, y las dos van con
curva plana. 90% normal del adulto 0,6-2,2 cm3; 3,6 cm3 o más, distinto del
otro oído, sugiere perforación. En niños de hasta 6,7 años, 1,0 cm3 o más
indica perforación o tubo permeable con el menor error (Shanks y cols. 1992).

**Cómo quedó.** El volumen sigue siendo un número que sortea el servidor,
pero ahora dentro de una **categoría por oído** (`CaseBuilder::VOLUMEN_CAE_OPTIONS`:
normal / bajo / alto), que el cuadro declara (`SCENARIOS[...]['volumen_cae']`,
eje nuevo de la Bibliografía) y el editor muestra en la ficha Timpanometría
("Volumen del conducto OD/OI"). Se guarda en `cases.data.volume_cae` para que
editar el caso no la pierda; un caso viejo sin el campo es `alto` si su ETF
es de membrana perforada y `normal` si no (`CaseBuilder::volumenCaeDe`).

- **bajo**: entre 0,10 cm3 y la mitad del mínimo normal de la edad. La BSA
  no da un número; lo que importa es que quede claramente por debajo.
- **alto**: el conducto de la edad más el oído medio
  (`CaseBuilder::VOLUMEN_OIDO_MEDIO_CM3`): 0,7-1,5 cm3 hasta los 5 años,
  1,0-2,0 hasta los 12, 1,5-3,0 hasta los 17 y 2,0-4,0 en el adulto. Así un
  niño nunca baja de 1,0 cm3 (Shanks) y un adulto queda en 2,8-6,0, por
  encima del 90% normal y sin pasar el rango de medida del equipo (AT235:
  0,1-6,0 ml).
- `perforacion`: `etf` pasa a **Permeable**. En 192 oídos perforados, 117
  tenían la trompa normal (Lee y cols. 2026), y es la prueba de membrana
  perforada la que lo muestra (la presión se iguala al tragar). Una
  perforación con trompa cerrada se arma eligiendo "No permeable".
- **Avisos del editor** (`CaseBuilder::avisosVolumenCae`, como los del perfil:
  se leen y se guarda igual): ETF de membrana perforada con volumen que no es
  alto, volumen alto con ETF de membrana íntegra, y volumen bajo o alto con
  una curva con pico.
- `colesteatoma`, `mixta_otitis_cronica`, `colesteatoma_fistula` y
  `oido_operado` quedan como estaban: los arma el generador con membrana
  cerrada (ETF de membrana íntegra). Si el caso tiene la membrana perforada,
  el docente elige la ETF y el volumen; el aviso le recuerda poner los dos.

Lo que dice la norma y LabSim no hace: la BSA (§8) no recomienda timpanometría
con una perforación evidente en la otoscopía, porque no agrega nada; sirve
cuando la membrana no se ve. LabSim la deja hacer a propósito (decisión de
"Impedanciometría no realizable (NR)": la perforación seca no es NR), y el
volumen alto es justamente lo que el alumno tiene que reconocer. Una
perforación con secreción sí es NR.

**Pendiente en producción:** los casos de tapón (As) y de perforación (volumen
normal, ETF Normal) que ya existen no cambian solos; hay que editarlos.
`tapon_cerumen` y `perforacion` en `BibliografiaPatologias` llevan las citas
nuevas (BSA 2024, Shanks 1992, Lee 2026) y la nota del tapón que pedía revisar
la As quedó resuelta. El capítulo 1 del libro tiene un comentario `verificar`
sobre esto que ya se puede cerrar.

## Reflejos en dB SPL de verdad: RETSPL por transductor (2026-10-15)

El 2026-09-14 se decidió informar los reflejos en dB SPL y se cambió solo el
rótulo. Pero `CaseProfile::reflexThreshold` calcula en HL: el umbral normal
de 85 es 85 dB HL (~85 dB sobre el umbral auditivo), Metz es el SL sobre el
umbral en HL y el techo de 110 es HL. El número que leía el alumno era HL con
la etiqueta SPL.

**Decisión:** se mantiene la del docente (dB SPL) y se hace verdad. El modelo
sigue pensando en HL y se convierte **a la salida**, con el RETSPL del
transductor que suena en cada modo (`CaseProfile::REFLEX_RETSPL_DB`):

| Hz | ipsi: sonda (ISO 389-2, EAR-3A, 2 cc) | contra: TDH39 (ISO 389-1) |
|---|---|---|
| 500 | 5,5 | 11,5 |
| 1000 | 0 | 7 |
| 2000 | 3,0 | 9 |
| 4000 | 5,5 | 9,5 |
| NBN | 3,5 (promedio) | 9,25 (promedio) |

Fuente: Interacoustics AT235, *Technical Specifications*, tabla 2 (valores de
referencia del estímulo; la misma hoja cita ISO 389-1 para el TDH39 e ISO
389-2 para el inserto ipsi en acoplador IEC 126 de 2 cc). Es un
impedanciómetro clínico común, de la misma marca cuyo protocolo ya sigue la
sonda de 1000 Hz: el contra suena por un TDH39 y el ipsi por la sonda.

- **NBN**: el modelo juzga esa fila sobre el promedio de 500-4000 Hz, no
  sobre una banda de ruido de verdad (un ruido daría un umbral más bajo que
  los tonos). Por eso su RETSPL es el promedio de los cuatro tonos del mismo
  transductor, no el de ruido de banda ancha del AT235 (-8 dB en el TDH39),
  que mezclaría dos modelos.
- Se redondea a 5 dB **recién en SPL** (no en HL y otra vez en SPL): el dial
  va de 5 en 5 y el alumno tiene que poder caer justo en el umbral de la
  ficha.
- `REFLEX_MAX_DB` (110) sigue siendo el techo del modelo en HL. El umbral más
  alto posible es 110 + 11,5 = 121,5 -> 120 dB SPL, que es el tope del dial
  de la app (`REFLEX_DIAL_MAX_DB_SPL` en `z_generator.py`, espejo
  `CaseProfile::REFLEX_DIAL_MAX_DB`; un test compara los dos). 130 sigue
  siendo "ausente".
- Oído sano: ipsi 90 / 85 / 90 / 90, contra 95 / 90 / 95 / 95 / NBN 95 dB SPL
  (antes 85 en todo).
- Consumidores: `project()` y `warnings()` pasan el modo; la app compara el
  dial (sus topes ahora son constantes en dB SPL) contra el número del caso,
  así que Z.py no cambia de lógica; el editor rotula "dB SPL"; `DebugMkg` contaba
  como ausente un reflejo de 105 o más y ahora solo el 130.
- Pacientes de práctica 33-42 en `docs/manual/capturas/casos_demo.json`
  reproyectados (todos tenían el reflejo en automático: el cambio es solo la
  unidad).

Lo que dicen las normas: la BSA (2024, §10.3) prefiere expresar el estímulo
en dB HL y acepta dB SPL con las correcciones para comparar con las normas, y
no recomienda pasar de 105 dB HL. LabSim informa SPL por decisión docente y
deja el techo del modelo en 110 dB HL.

**Pendiente en producción:** los casos guardados tienen los umbrales en HL.
Los de reflejo en automático se arreglan reproyectando; los cargados a mano
necesitan sumar el RETSPL de su fila (o que el docente los revise).

## Gradiente del timpanograma en el sentido clásico (2026-10-15)

Cierra el TODO 16. La app informaba `(y(p-50) + y(p+50)) / 2c`: 1 = curva
ancha, 0 = en punta, al revés de la gradiente clásica (Brooks 1968), que es
lo que el pico **sobresale** de la recta que une la curva a ±50 daPa, sobre
la altura del pico: `hp / c = 1 - (y(p-50) + y(p+50)) / 2c`. 1 = en punta,
0 = plana.

Cambiado en los tres lugares que la calculan: `z_generator.gradiente_clasica`
(usada por `Z_225._calc_gradient` y por `Z.move`, el cursor), y
`CaseCharts::gradienteDe` (las dos filas de la ficha). El libro la toma de
`Z_225`, así que no hubo que tocarlo. El recuadro amarillo (100 daPa por la
altura del pico) sigue igual y ahora se lee directo: la gradiente es la parte
de su alto que queda por encima de la curva en los bordes.

Con los anchos por letra queda Ad 0,69 > A/As 0,58 > C 0,50 > Cs 0,35, y B 0
(antes 0,31 / 0,42 / 0,50 / 0,65; la B daba 0 igual porque su compliance
redondea a cero, y en el sentido clásico una plana es 0, así que ahora además
es coherente). Koebsell y Margolis (1986) compararon ocho medidas de la forma
cerca del pico y prefirieron el ancho a media altura (TW), que es el que fija
`ANCHOS_JERGER`.

**Aprobado (2026-10-15):** él aprobó el cambio de la ventana de UMD de la
ficha PDF: en un oído con roll-over, el nivel que se agrega sobre el máximo
es donde termina la caída (máximo + 25 dB o el techo de 100 dB), no +5 dB.
Reemplaza la regla de +5 dB confirmada el 2026-09-14.

## STAT a los niveles del protocolo del laboratorio (2026-10-15)

El motor tenía el STAT a 100 dB HL en las tres frecuencias y aceptaba el
ruido contralateral desde 80 dB. Él pidió seguir su protocolo: **100 dB HL en
500 y 2000 Hz, 105 dB HL en 1000 Hz** (los 110 dB SPL de Jerger en fono
supraaural) y **ruido blanco a 90 dB** en el oído no evaluado
(`ResponseAudiometry.STAT_LEVEL_DB` por frecuencia, `STAT_NOISE_MIN_DB = 90`;
tolerancia de ±5 dB igual que antes). Ayuda del editor, manual del libro (H6,
cap. 11) y tests al día.


## Errores del simulador detectados al escribir el libro (2026-10-15)

Los siete de `docs/libro/ESTADO.md` ("Errores del simulador detectados y aún
NO arreglados"). Lo que se decidió en cada uno:

1. **Curva A con gap (Paget, fijación congénita).** El generador sorteaba la
   curva de la lista del cuadro sin mirar el gap que acababa de salir, y
   `CaseProfile::warnings` frena A con gap >= 20 dB. Se corrigió el generador,
   no la regla: `curvasPosibles()` (case/generator.js) descarta A con gap >=
   `WARN_TYMP_GAP_DB` y B con gap < `WARN_TYMP_NO_GAP_DB`, con los mismos
   umbrales y las mismas frecuencias (`CORE_FREQS`) que el aviso, que ahora
   viajan en `CASE_CONST`. Si ninguna curva del cuadro pasa, sortea entre
   todas y el aviso queda para el docente. Resultado: el Paget con gap chico
   sigue pudiendo salir A (lo que dice Monsell 2004) y la fijación, con su
   gap de 25-45 dB, sale As.
2. **VEMP presente y tarde (kernícterus, EM, neuropatía hereditaria).** Los
   tres declaraban `type normal` con `lat_ms` de +1 a +11 ms, y el validador
   de "Normal" no deja pasar más de 0,5 ms. Ninguno se podía guardar (el
   ESTADO solo nombraba el kernícterus). Se agregó el tipo **`central`** a
   `VEMP_TYPE_OPTIONS`: la vía está lesionada pero el órgano no, así que el
   motor (src/vemp/engine.py) no baja la amplitud ni corre la latencia por su
   cuenta; el retraso lo cargan las desviaciones del subtipo, que es lo que ya
   escribía el armado. No se aflojó la tolerancia de "Normal".
3. **Transitorio neonatal en cero.** Dos fallas encadenadas: la vista previa
   (profile-preview.js) le mandaba a `case_project.php` solo el `payload`, sin
   la edad ni el parto, así que proyectaba sin horas de vida; y nunca escribía
   `eoas[..][atten_db]`, con lo que el POST mandaba el 0 del campo y ganaba lo
   posteado. Además, con las horas ya cargadas el generador no sorteaba el
   percentil de líquido: el servidor sorteaba uno por viaje y CaseForm otro al
   guardar. Ahora la vista previa manda `age`, `edad_valor`, `edad_unidad` y
   `nacimiento[...]`, fija el percentil en el formulario si está vacío,
   escribe `atten_db` (0 sin transitorio) y vuelve a proyectar cuando cambia
   la edad o el parto; el generador sortea el percentil en cada Generar
   aunque las horas las haya puesto el docente. Verificado con el armado real:
   un RN de 20 h guarda exactamente 2 x `neonatalTransientDb` de su percentil.
4. **TEOAE: nivel y modo del click.** El nivel no movía la emisión (solo la
   estabilidad) y no había modo. Ahora `expected_response_db` es la respuesta
   a **80 dB SPL con click no lineal** (`reference_level_db_spl`), que es el
   protocolo; con otro nivel la emisión crece compresiva (0,4 dB/dB debajo de
   la referencia, 0,15 arriba), sobre el nivel que llega al conducto (descuenta
   el sello). **Lineal** suma 6 dB a la emisión --la secuencia no lineal
   (3 clicks + 1 invertido al triple) deja la mitad por click con saturación
   completa, (3E - E)/4 contra E: 6 dB es el mínimo-- y no cancela la cola del
   click, una resonancia del conducto que dura más con la sonda floja. Como es
   igual en A y en B sube la reproducibilidad, y con la sonda floja da PASS
   falso en un oído sin emisiones: es la razón clínica para medir en no
   lineal. El análisis (espectro, SNR, reproducibilidad) arranca a los 2,5 ms
   como en un equipo; el trazo que se ve es el entero. En el panel el nivel y
   el modo arrancan **al azar** (regla de no regalar el valor correcto), y el
   informe guarda `modo_click`. El libro dibuja la TEOAE con el protocolo.
5. **Motor de figuras.** (a) La ósea enmascarada se decidía con el gap del
   propio oído, y en una sensorioneural unilateral el oído malo salía con "<".
   La regla correcta compara la aérea del oído con la **mejor** de las dos
   óseas (sin enmascarar contesta la mejor cóclea): corregida en el motor, en
   `CaseCharts` (PDF) y en audiogram.js (editor), que comparten regla.
   (b) La "V" sobre el ruido: una onda se rotula si su amplitud supera 3 veces
   el ruido residual del promedio (RMS de (A-B)/2) y nunca bajo 0,05 µV.
   (c) `fig.abr()` acepta `transductor` (insercion/copa/oseo), `polaridad` y
   `tasa`; lo que queda en el valor de siempre no entra al JSON, así los casos
   ya armados no se rehacen. (d) `fig.campo_libre(ganancia=...)`: el campo
   libre se calcula del caso (oído mejor por frecuencia, 250-6000 Hz) porque
   LabSim no lo mide; la curva con audífono resta una ganancia funcional que
   declara el capítulo, no la inventa el motor. Símbolos S y A en negro
   (binaurales); los colores por oído con audífono siguen siendo pregunta
   para él (ESTADO, pendiente 3).
6. **Código muerto.** `response_A.py` quedó con lo único que se usa (voz del
   paciente y Fowler, vía `other_response`); se fueron las respuestas viejas a
   umbrales, SDT, LDL y Carhart, y `CalculateLogo.sdt_calcule`, que solo
   alimentaba ese SDT viejo. `CreatePatient.ear_volume` (copia sin uso de
   `CaseBuilder::earVolume`) eliminado.
7. **Armador.** Sin la regla `h3 + ol li` (listas en letra chica después de un
   `###`). La ficha del caso ya no abre página: no se parte y pasa entera a la
   siguiente si no cabe. `hacer_figuras.py` arma `figuras/salida/index.html`
   con todas las figuras de la carpeta, no solo las de la corrida.

## Pendientes del libro cerrados con él (2026-10-16)

- **Producción reproyectada** (consola remota, backup
  `labsim_2026-10-16_101001.sqlite`). Se calculó con el código del backend
  (`caseDataToForm` + `CaseForm::completarConProyeccion`, PHP 7.4) sobre los 38
  casos y se aplicó en una transacción: reflejos en dB SPL en los casos con el
  reflejo en automático (los 10-25, importados antes del arreglo del
  importador, tenían todos los reflejos en 130 aunque el auto estaba
  encendido: ahora tienen los del perfil); SDT 5 dB bajo el Fletcher **solo
  donde había quedado el auto viejo** (SDT igual al Fletcher; lo escrito a
  mano no se tocó); caso 42 UMD OD 20 -> 0 %. Los 33-42 quedaron idénticos a
  `casos_demo.json`, que es la comprobación. No había tapones ni
  perforaciones en producción. La UMD proyectada sale 5 dB más baja que la
  guardada en casi todos; no se tocó (en el editor también gana lo guardado).
- **Paciente 41 (Luis):** se corrigió la historia, no la impedanciometría. El
  cap. 3 lo enseña con la membrana cerrada (B con volumen normal); lo que no
  calzaba era "vuelve cuando le entra agua", que es de una perforación
  abierta. Ahora la otorrea aparece con los resfríos y se seca con gotas, el
  último episodio hace cuatro meses (`{{-120}}` en la historia).
- **Paciente 34 (Carolina):** control de embarazo `{{-1300}}` -> `{{-1150}}`
  (tres años, como dice la anamnesis).
- **H8, campo libre (lo dijo él):** paciente **de frente** a los parlantes, a
  1 m y con los parlantes a 45°. S y A en **verde**; si se quiere separar cada
  audífono, la A en rojo (OD) o azul (OI). Se agregó cómo enmascarar en campo
  libre (fono o inserto con ruido en el oído no evaluado). El motor
  (`fig.campo_libre`) dibuja en verde y acepta `audifono: OD|OI`.
- **H10:** tope de la vía ósea del ABR en 55 dB nHL, confirmado.

## LDL: la tolerancia es del paciente, no un número fijo (2026-10-16)

El simulador le ponía LDL 100 dB HL a todo oído sano o coclear
(`LDL_NORMAL_DB`), y con la regla del STAT que él pidió ("si le molesta a
100, a 105 le va a molestar más") el STAT no se le podía hacer a casi nadie.
Él: un oído normal no siempre tiene LDL; puede marcar molestia o no hacerlo
hasta 120 o más. Y el LDL no se hace a todos (protocolo: sensorioneural,
mixta, adaptación de audífonos, algiacusia; más el STAT).

- `Perfil.ldl_tolerancia_db`: el LDL de un oído sin pérdida, uno por paciente
  (los dos oídos toleran parecido). Se sortea con
  `CaseProfile::LDL_TOLERANCIA_PESOS` (90-120 dB HL, centro ~105; 120 = no
  marca molestia) en un caso nuevo y en el armado rápido; el docente lo
  cambia en la ficha Perfil. Coclear: el LDL se queda en la tolerancia aunque
  suba el umbral (mínimo 10 dB de campo); retro y conductiva suben. Un caso
  sin el dato proyecta con 100, como antes.
- App: en el STAT, si el nivel llega al LDL de esa frecuencia el paciente
  dice "molesta" y no hay resultado.
- Regla del libro (H6): STAT solo donde el nivel de la prueba no molesta (LDL
  sobre 100 dB HL; sobre 105 en 1 kHz).
- Producción (backup `labsim_2026-10-16_104436.sqlite`): 17 casos con
  supraliminares en automático y el LDL tal como lo había proyectado el
  motor recibieron tolerancia y LDL nuevo; los 10-27 tienen el LDL "no
  medido" (130) y los 4, 6 y 7 están en manual: no se tocaron. Tolerancias
  de los pacientes de práctica elegidas para el libro: Raúl (39) y Patricia
  (38) 110, así el STAT se hace (positivo y negativo); Hernán (36) 100, le
  molesta y no hay STAT; 33: 95, 34: 105, 35: 110, 37: 115, 40: 105,
  41: 100, 42: 120. El resto, sorteado con semilla por id.

## ISO 7029:2017 para la audición normal por edad (2026-10-16)

`CaseProfile::ageNorm()` (y su espejo `normaEdad()` en case/generator.js)
usaba `a * (edad - 18)^2` con coeficientes que no eran de ninguna edición de
ISO 7029 ni tenían fuente documentada. Comparados a los 70 años, daban menos
pérdida que la norma en todas las frecuencias, sobre todo en mujeres y en
agudos:

| 70 años, dB | 1 kHz H/M | 2 kHz H/M | 4 kHz H/M | 8 kHz H/M |
|---|---|---|---|---|
| ISO 7029:2017 | 13 / 14 | 21 / 19 | 33 / 27 | 50 / 39 |
| ISO 7029:2000 | 11 / 11 | 19 / 16 | 43 / 24 | 60 / 41 |
| LabSim antes | 10 / 10 | 15 / 12 | 31 / 16 | 37 / 28 |

Él pidió pasar a la norma vigente: **ISO 7029:2017**, fórmula 1 y tabla 1,
`alfa * (edad - 18)^beta` con alfa y beta por frecuencia y sexo; válida de
18 a 80 años (desde 3 kHz, sobre 70 es informativa); sobre 80 se usa la
mediana de los 80. La razón queda también en el docblock de
`ISO7029_COEF`. Tests: valores a los 70 calculados a mano desde la tabla y
la misma fórmula en el JS.

Alcance: solo los casos que se generen desde ahora. Los guardados
(producción, pacientes de práctica, casos del libro ya armados) conservan su
audiograma.

Fuente: ISO 7029:2017 Acoustics — Statistical distribution of hearing
thresholds related to age and gender, tabla 1 (vista previa pública de
iTeh Standards).

## ECochG: el retorno a la base aguanta una línea de base corrida (2026-10-16)

Al escribir H11 apareció un falso hidrops en el paciente 33 (normal): OD con
PS/PA 0,25 y razón de áreas 3,74. El marcado automático ponía el FIN a 7,6 ms:
el ruido lento corrió la línea de base +0,18 µV (se estima en 0-0,35 ms, un
tramo corto) y después una onda lenta negativa de 3,5 a 6,5 ms dejó el trazo
lejos del umbral de RETURN_FRACTION hasta el final.

- **Con click, un tope del trazo después del N2 que quede a menos de
  `RETURN_NEAR_FRACTION` (0,15) de la profundidad del PA es el retorno**, si
  llega antes que el cruce. Es lo que marca cualquiera mirando el trazo.
- Medido con los datos del paciente 33, 80 capturas por punto (OD y OI):
  sano 0,25 → falsos positivos de área 2 % → 0 %; hidrops 0,45 sensibilidad
  de área 92 % → 92 %; 0,55: 99 % → 96 % (la de amplitudes sigue en 100 %).
  Con 0,25 y sin esperar al N2 los falsos positivos también bajaban a 0, pero
  la sensibilidad del 0,45 caía a 49 %: cortaba la cola del PS.
- Paciente 33 OD: razón de áreas 3,74 → 1,81. Patricia (38) no cambia (0,60 /
  3,61 y 0,31 / 1,19): las figuras del libro siguen valiendo.
- No se tocó: el OI del 36 (presbiacusia, umbral 65 dB, declarado 0,25) mide
  0,77 / 4,33 porque a 90 dB queda poca señal y la marca cae en el borde de la
  ventana. Es la conducta buscada (con poca señal el marcado automático marca
  mal, como el equipo real).

## LDL: triángulo vacío; el relleno es la algiacusia (2026-10-16)

El umbral de molestia (LDL) se dibujaba con el triángulo rectángulo
RELLENO. En la simbología del curso (clase "Simbología en audiología", Unidad
2) el **umbral de disconfort es el triángulo vacío** y el **relleno es el
umbral de algiacusia** (dolor), con la flecha hacia abajo para "sin molestia
al máximo". La ASHA (1990) no trae símbolo para el LDL: es convención local,
y manda la del curso.

- Vacío en los cuatro lugares que lo dibujan: ficha PDF (`CaseCharts::ldl`),
  vista previa del editor (`audiogram.js`, `makeLdlMark`), motor del libro
  (`figuras/motor/audiograma.py`, `_ldl`) y la lámina de símbolos de H3, que
  ahora trae también la fila del umbral de algiacusia.
- LabSim no mide algiacusia: no hay dato que dibujar con el relleno.
- **Unión con guiones, pendiente de él:** la revisión del 2026-09-10 pidió el
  LDL unido con guiones largos; el audiograma de ejemplo de la misma clase
  lo deja sin unir. Se dejó como estaba hasta que lo decida.

## Libro: pasada de contenidos contra el checklist de la carrera (2026-10-18)

El libro se cotejó ítem por ítem con `docs/libro/checklist_de_contenidos_del_libro_de_orl.md`
(14 asignaturas). Mapa en `docs/libro/investigacion/pasada_contenidos_2026-10-18/`
(`CONSOLIDADO.md` y un informe por grupo). Lo que él decidió:

- **Capítulos nuevos: todos entran, pero no ahora** ("es un checklist, esto es un
  análisis"): acúfeno, potenciales de latencia media y larga, salud pública
  (asignatura 14), sueño y espirometría, olfato y prick test. Quedan como
  pendientes del índice; esta pasada solo llena huecos en capítulos que existen.
- **Marco legal chileno fuera de lo ocupacional:** el texto explica el
  principio general y la norma chilena va en un recuadro
  `:::comentario En Chile` en el capítulo que la usa (H1, H20, H22, cap. 34...),
  no en un apéndice. El libro sigue siendo de distribución mundial.
- **Fisiología básica:** lo que falta (transducción, neurotransmisión,
  codificación, binaural, eferente, cúpula, mácula, vías vestibulares
  centrales, acondicionamiento del aire, olfacción) se agregó a la lista
  "Qué tiene que tener" de B2 para la colega; no se duplica en otros
  capítulos, salvo cuando es el fundamento de una prueba (eferente en H9,
  binaural en H14). **B3 histología se escribe** (antes estaba fuera).

## Libro: herramientas renumeradas, H14-H25 pasan a H15-H26 (2026-10-18)

Él pidió un capítulo de potenciales de latencia media y tardía y que lo
electrofisiológico no quedara desordenado. Entra como **H14**, junto a H13
(estado estable) y antes del procesamiento central, que pasa a **H15**; todo lo
que seguía corre un número: vestibular H16-H20, audífonos H21-H22, ocupacional
H23, nariz H24-H26. Los nuevos de la nariz van al final: **H27 prick test** y
**H28 espirometría**.

- Hecho con un script (contenido y nombres a la vez, de mayor a menor): textos,
  generadores, ilustraciones y sus scripts, prefijos de casos (`h21_p36`...),
  índice, ESTADO, LEEME, incongruencias, autoría de `hacer_libro.py`.
- **No se tocaron** esta bitácora ni los informes de `investigacion/` anteriores:
  ahí H14-H25 significan la numeración vieja (sumar uno).

## Libro: promoción y prevención, mixto (2026-10-18)

La asignatura 14 (promoción y prevención) entra de dos formas, decidido por él:

- **Transversal:** cada capítulo clínico lleva un recuadro corto
  `:::comentario Prevención` (nivel de prevención primaria, secundaria,
  terciaria o cuaternaria; a quién; qué mensaje), con la epidemiología del cuadro
  en su capítulo y los programas y el GES en su recuadro "En Chile".
- **Base B5 "Salud pública y prevención en ORL"** (corta): historia natural y
  niveles de prevención, determinantes sociales, sistema de salud chileno
  (FONASA/ISAPRE, niveles de atención, redes, UAPO), indicadores, Leyes 19.966,
  21.353, 21.120 y 20.422, y diseño de proyectos comunitarios. Los recuadros remiten a B5.

Se hace después de los capítulos de sueño (H29, H30).
- Corrección (2026-10-19): la Ley 21.353 que nombra el checklist es tributaria
  (apoyo a pymes); B5 usa las de inclusión que corresponden: 21.168 (atención
  preferente), 21.303 (lengua de señas) y 21.380 (cuidadores), además de la
  20.422 y la 21.120. La "UAPO" de ORL se llama UAPORRINO.

## Libro: acúfeno como H23; H23-H30 pasan a H24-H31 (2026-10-19)

Para cerrar rehabilitación aural, el acúfeno (impacto, modelos, TRT y terapias
sonoras) entra como **H23**, junto a audífonos (H21-H22), y lo firma
Casanova-Torres. Corren un número: ocupacional H24, nariz H25-H27, prick H28,
espirometría H29, polisomnografía H30, CPAP y DAM H31. Mismo script que el
2026-10-18 (568 menciones, conteo cuadrado); las bitácoras anteriores conservan
la numeración vieja.
- 2026-10-19: entra **H28 Olfatometría** después de la rinometría; prick, espirometría,
  polisomnografía y CPAP pasan a H29-H32. Arreglado además un efecto de las
  renumeraciones: las referencias entre scripts de figuras (`hacer_hNN_*.py`)
  no se habían actualizado (22 arreglos).

## Libro: lo que queda del checklist (2026-10-19, él)

- **Técnicas emergentes** (asignatura 12): no entran al libro.
- **Fisiología celular** (transducción, neurotransmisión, codificación, aceleración
  lineal, olfacción): se le anotó a la colega en B2 ("lo que pide el checklist").
- **Casos integradores / diagnóstico diferencial** (asignatura 12): para después.
- **Ergonomía del profesional**: se amplía en H24 ("nadie se preocupa del profesional").
- **B3 histología**: se avanza un borrador para que lo revise López-Moncada.

## El libro se muda a su propio repositorio (2026-10-19)

El libro pasó de `docs/libro` a `~/Escritorio/Proyectos/libro-orl` (local, con
su historia por `git subtree split` e imágenes en Git LFS). Arma sin LabSim:
trae copia de las tipografías, `casos_demo.json` y las capturas que usa
(`labsim/`), y versiona las figuras generadas. Para rearmar casos y figuras del
motor usa este repositorio (`LABSIM`, por defecto `../LabSim`). Verificado:
`libro.pdf` completo, 1428 páginas en los dos lados. Las decisiones del libro
desde ahora van en `libro-orl` (`ESTADO.md` y su propio registro).

## Latencia media y tardía: MLR, CAEP, P300 y MMN en el equipo del ABR (2026-10-20)

Pedido para las clases 10 y 11 de Electrofisiología. Las cuatro pruebas estaban
en el combo *Test* desde siempre, deshabilitadas; ahora tienen generador. Se
integran como el ECochG: misma ventana, mismo equipo, generador propio
(`src/abr/cortical.py` = morfología y medidas, sin Qt;
`src/abr/Cortical_generator.py` = registro; `src/abr/CorticalTable.py` = tabla).

**Decisiones (las tres primeras, del docente):**

- **Las cuatro pruebas en la misma tanda**, no solo los exógenos.
- **El MLR se registra en C3, Cz y C4 a la vez**: lo que localiza no es la
  latencia sino la comparación entre hemisferios. Efecto electrodo (el
  electrodo sobre la lesión pierde Na-Pa con cualquier oído) contra efecto oído
  (un oído pierde en los tres). Los tardíos van en Fz, Cz y Pz (MMN máxima en
  Fz, N1-P2 en Cz, P3b en Pz).
- **Bloque `Central` a nivel paciente + cuadros propios.** No es por oído: el
  caso 3 de la clase (presbiacusia con P300 prolongada) necesita combinar un
  cuadro de oído con uno central. Los cuadros centrales viven en
  `CaseProfile::CENTRAL_SCENARIOS` (normal, niño dormido, ACV temporal, TPAC,
  privación/implante tardío, deterioro cognitivo) y se eligen aparte en el
  Armado rápido; su bibliografía está en `CentralReferences`. Sin bloque no se
  registra nada (`cortical.case_params` → None), igual que el ECochG: un caso
  viejo no tiene corteza hasta que se guarde desde el editor.
- **Cada canal es una curva del gráfico** (`R1.C3`, `R1.Cz`, `R1.C4`): se
  marca, se mide, se guarda y se vuelve a dibujar como cualquier curva. La
  captura (`R1`) lleva el FSP. En el oddball el frecuente (y en la MMN también
  el raro) va superpuesto en gris; el trazo principal es el que se lee: el raro
  en la P300, la diferencia en la MMN.
- **La reducción del caso es la del Na-Pa medido** (0,6 = 60 % menos en ese
  electrodo, el caso 1 de la clase). Medida pico a pico sobre un trazo con ruido
  sale algo menor (~40-55 %): el ruido infla más al electrodo chico. Es lo que
  pasa en clínica y no se corrige.
- **Lo técnico que enseña la clase sale del modelo, no de reglas:** tasa alta →
  habituación (período refractario 40 ms en el MLR, 1,5 s en los tardíos) y, a
  40/s, la superposición arma la respuesta de 40 Hz sola; pasa-alto del ABR
  (100 Hz) borra la Pa y 30 Hz la achica; PAM de 12-15 ms varias veces mayor
  con referencia en mastoides; niño dormido = Pa según la etapa de sueño (se
  sortea por captura); dormido o sedado no hay P300 ni conteo; frecuente igual
  al raro = sin P300 ni MMN; la MMN necesita ≥150 desviantes (con 200 barridos
  la diferencia es ruido).
- **El equipo llega del ABR** (mastoides, ganancia ×100.000 = tope de 50 µV):
  el alumno tiene que pasar a lóbulo y bajar la ganancia; con el rechazo apagado
  entran los parpadeos al promedio. El docente encuentra el estándar de la clase
  (`protocols.STANDARD_SETUP`); el alumno no, como en el resto del equipo.
- **Filtros de fase cero, como en el ABR**: el pasa-alto achica la Pa pero no le
  corre la latencia (ver "Plan artefactos ABR", por qué no hay filtrado causal).
- **La época arranca en el estímulo**: no hay pre-estímulo. La línea de base de
  la P3 y la MMN es el tramo inicial (0-40 / 0-60 ms).
- **El ruido es EEG de verdad**: espectro 1/f^1,5 con alfa, 12 µV RMS por barrido
  en 1-30 Hz (adulto despierto, más en el niño y dormido), EMG por la tensión
  cervical, 50 % común entre canales, parpadeos de 150 µV en Fz. Con eso el MLR
  sale con 1000 barridos y el CAEP con 150.
- Informes con tipo propio: `PEALM`, `CAEP`, `P300`, `MMN` (CHECK de `reports`
  migrado con `migrateReportsTiposIfNeeded`). El PDF no interpreta: tabla por
  canal, efectos electrodo/oído y conteo de la P300.
- No se modela el cruce del estímulo al otro oído (un oído muerto a 70 dB no da
  respuesta cortical aunque en la realidad podría cruzar).

Normas por edad (fuentes verificadas en PubMed el mismo día, en
`labsim_backend/src/CentralReferences.php` → Bibliografía, sección central):

- P1 = 155,6 − 32,746·ln(edad), la regresión publicada por Sharma 2002 (0,1-20
  años; fuera de ese tramo se usa el borde). La curva esquemática de la
  diapositiva 31 (300 ms al nacer, 125 a los 5 años) NO sale de ese trabajo: la
  fórmula da 231 ms a los 0,1 años y 103 a los 5. El límite superior (media
  + 24 %) es calculado: el trabajo dibuja el intervalo de 95 % pero no lo publica.
- P300: 300 ms + 1,3 ms/año desde los 20 (Polich 1985: ~65 ms entre 20 y 70;
  Duncan 2009: 300-400 ms). DE 20 ms calculada.
- MLR adulto: Na 18, Pa 30, Nb 41, Pb 52 ms (medias de Pialarissi 2007; los
  desvíos son calculados). Hall 2007 y Picton 2010 no respaldan números: solo
  se confirmó la edición.
- MMN 150-250 ms, 0,5-5 µV, ≥150 desviantes, rechazo ±100 µV: Duncan 2009.
- **Efecto electrodo/oído 50 %: criterio del docente.** Musiek 1999 y Weihing
  2012 leen la diferencia porcentual entre lados, pero el corte publicado no se
  pudo verificar (texto completo inaccesible); no se le atribuye a Musiek.

### Tarea del paciente en el oddball (2026-10-21)

Hasta acá el simulador daba por hecha la instrucción: en la P300 el paciente
contaba siempre y la MMN salía siempre pasiva. Ahora el panel trae el combo
**Tarea** (solo en P300 y MMN): sin instrucción, pasiva (video sin sonido),
contar los raros o apretar un botón con el raro.

- La P3b es endógena: sale solo con contar o botón. Sin instrucción o pasiva
  queda la P3a pasiva de una desviación grande y no hay conteo.
- En la MMN atender a los raros suma N2b y P3b al desviante: la diferencia
  queda contaminada (Duncan 2009 pide la atención en otra parte).
- Contando, el paciente dice un número; con el botón quedan aciertos y falsas
  alarmas. Las dos usan `conteo_error` del caso.
- Arranca en "Sin instrucción" para todos (ninguna de las dos pruebas tiene
  ahí su valor correcto); el docente la recibe puesta con el estándar
  (contar en la P300, pasiva en la MMN). Viaja con cada captura (`tarea` en
  la curva) y el PDF la dice por oído.
- Se descartó dar la instrucción por el chat con la IA: más realista, pero
  menos confiable y difícil de corregir.

### Onda V del recién nacido: 6,90 ms (2026-10-21)

La fila `neonate` tenía la V en 7,00 ms con la nota "Rosa 2014 no publica su
onda V; se interpola con los grupos vecinos". El resumen sí la publica (39-40
semanas: I 1,79, III 4,56, V 6,90; 7,05 a las 37-38). Lo detectó la revisión
del libro (`docs/limites_desde_el_libro.md`) y se verificó en Crossref.

- Neonato aéreo: V 6,90; IV, VI y VII conservan su posición relativa (IV
  5,786, VI 8,837, VII 10,319). Ósea = aéreo + 0,20, como antes.
- Interpicos: los publicados en la tabla 3 de Rosa (texto completo en
  SciELO), 2,77 / 2,42 / 5,08, y no la resta de las medias (2,34 / 5,11):
  la media de los interpicos de cada niño no es la resta de las medias, y el
  III-V trae un valor extremo (máx. 5,88, mediana 2,30). Solo centran los
  rangos de la tabla; las curvas salen de las latencias absolutas.
- Lactante de 1 a 3 años: se recalculó con la misma interpolación
  (neonato + f·(niño − neonato), f 0,88 a 0,80): V 5,78, I-V 4,26. Sigue entre
  los 4,81 de Rosa a los 6 meses y los 4,02 del niño.
- Copias: `resources/abr/normative_data.json` (cliente) y
  `CaseWaveforms::CLICK_BASE`/`CLICK_INTERPICOS` (backend); el set de autor
  "Pediátrico" de `AbrReferences` suma la V.

### Lactante de 3 a 12 meses: fila propia (2026-10-22)

Desde los 3 meses se usaba la fila de 1 a 3 años (`toddler`, V 5,78), casi
de adulto: un bebé de 6 meses salía 0,7 ms corto en la V contra los 6,50 que
publica Rosa (2014, tabla 4) a esa edad, y una V atrasada para la edad pasaba
por normal. Lo detectó la revisión del libro (H10, 14, 17).

- Población nueva `infant` (3 a 12 meses, por horas de vida): I 1,70, III
  4,37, V 6,50 e interpicos 2,65 / 2,16 / 4,81 de Rosa a los 6 meses. Las
  ondas II, IV, VI y VII y las amplitudes se interpolan entre neonato y niño
  con la fracción que da la latencia publicada (I 0,29, III 0,18, V 0,29).
  Ósea = aéreo + 0,20, como las demás pediátricas.
- Cráneo sin suturar (atenuación interaural ósea): 0,75, entre el neonato
  (1) y el de 1 a 3 años (0,5). Ventana del FSP 4,8-11,6 ms, entre las dos.
- La fila de 1 a 3 años no cambia: no hay serie publicada en las fuentes
  del proyecto y su I-V (4,26) ya queda entre el de 6 meses y el del niño.
- Sin horas de vida, "0 años" sigue siendo recién nacido.
- Espejos: `select_population` (cliente), `CaseWaveforms::poblacion` y
  `public/js/case/abr.js` (editor); el VEMP la traduce a `child`, como al de
  1 a 3 años.

### Duración del tono en los potenciales tardíos (2026-10-22)

La envolvente del burst solo la leía el ECochG: en el CAEP, la P300 y la MMN
daba lo mismo un 1-10-1 ms que el 2-1-2 ciclos del ABR (5 ms a 1 kHz), y el
estándar ni la fijaba. Pero los tardíos integran la duración: de 8 a 128 ms
el umbral del N1-P2 baja 24 dB a 1 kHz y 18 dB a 4 kHz, y a nivel fijo el
tono más largo da N1 y P2 más tempranos y grandes (Eddins y Peterson 1999,
CentralReferences C13).

- Se modela como nivel de sensación perdido contra el tono de rutina de
  10-50-10 ms (60 ms efectivos = meseta + media rampa por lado): 6 dB por
  duplicación a 500 Hz-1 kHz, 5,25 a 2 kHz, 4,5 a 4 kHz, recortado a 8-128
  ms. El 1-10-1 pierde ~15 dB y el 2-1-2 ciclos ~17; el click cuenta como 8
  ms. El MLR no: es de inicio, como el ABR.
- Efecto visible: a 70 dB en un normoyente el N1 se atrasa ~10 ms y la
  amplitud casi no cambia (sobra sensación); a 40 dB el N1-P2 cae ~35 % y
  el FSP a la mitad. Es lo que dice el trabajo, no un castigo inventado.
- Envolventes nuevas en Parámetros avanzados: 10-30-10 y 10-50-10 ms. El
  estándar del docente de CAEP, P300 y MMN trae 10-50-10.

### Tardíos: menos ruido de fondo y P3 más grande (2026-10-22)

Sesión del docente con el caso 46 (P300 a 250 barridos, 50 raros): "es
imposible encontrar algo ahí". El residual del raro era de ~2 µV de ruido
lento (1/f), con la misma forma ancha que la P3, contra una P3 de ~8 µV;
replicabilidad 0,4 y FSP 2-5. Los dos números eran calculados, sin cita.

- EEG de fondo de un barrido: 12 → 9 µV RMS (1-30 Hz, ojos abiertos con
  tarea). Vale para MLR, CAEP, P300 y MMN.
- P300 del joven: 12 → 15 µV (baja 0,08 µV por año desde los 20).
- Resultado con el caso 46: replicabilidad 0,7, FSP 6-12, P3 a ~450 ms
  visible en las dos capturas de cada oído. Normoyente: MMN clara en Fz; en
  el caso 46 (MMN −60 %) casi no se ve, que es el hallazgo.
- Después de capturar queda seleccionado el canal donde se lee la prueba
  (Fz la MMN, Cz el CAEP, Pz la P300), y las marcas angostas (P1, N1, P2,
  N2) buscan el pico a 8-12 ms del clic; la P3 y la MMN siguen a 20-25.

## ASSR de 80 Hz: panel propio con rastro, FFT, vectores y audiograma eHL (2026-10-26)

Pedido: un estado estable más informativo que los equipos de hoy, que sólo
muestran la tabla de umbrales: ver los rastros, entrar a la FFT, ver los
vectores y llegar al audiograma en dB eHL.

- **Es otra prueba del combo del ABR, pero no usa el gráfico de curvas.** El
  ASSR no se lee en el tiempo: `AssrPanel` ocupa el lugar de los dos gráficos
  y el Iniciar/Detener del panel de control corre su tick. El modelo está en
  `abr/assr.py` (sin Qt).
- **Ocho líneas a la vez** (500, 1000, 2000 y 4000 Hz por oído). Épocas de
  1,024 s; cada modulación cae exacto en un bin (OD 82/90/98/106, OI
  84/92/100/108 bins de 0,977 Hz), así que la respuesta tiene fase fija y el
  ruido no. Las épocas se sortean en frecuencia (bins 0-200 Hz); el rastro es
  la IFFT del promedio, o sea una suma de senoides.
- **Detección:** razón F del bin contra 24+ bins vecinos, F(2, 2·vecinos) de
  forma cerrada (sin scipy), alfa **0,005** y no 0,05: el equipo mira varias
  veces mientras promedia y con 0,05 un tercio de las líneas sin respuesta
  se "detectaba" en una corrida larga (medido 2026-10-26). "Sin respuesta" sólo
  es concluyente con ruido residual ≤ 12 nV; antes es "en curso".
- **Umbral del caso:** sale de `umbral_por_estimulo.tone_burst_<f>Hz` (nHL del
  ABR) menos la corrección nHL→HL del backend; `null` = no responde a
  ningún nivel. El umbral fisiológico del ASSR queda por encima del
  conductual (offset de trabajo 14/11/9/11 dB, que se achica con la pérdida
  por reclutamiento). Sin datos de un oído no se registra ese oído.
- **Cruce de sonido:** una línea también la puede evocar la cóclea contraria
  si `nivel − atenuación interaural (65 dB, inserto)` supera su umbral: un
  oído sordo "responde" a 105 dB. Sin enmascaramiento, es parte de lo que se
  aprende.
- **Corrección a eHL calibrable** (500/1k/2k/4k = 15/12/10/10 dB): es criterio
  de trabajo, no una cifra de fabricante ni una cita. El panel la deja editar
  y el audiograma muestra el umbral crudo (rombo) y el eHL (O rojo OD, X azul
  OI). El docente ve además el audiograma real del caso, el alumno no.
- **Niveles automáticos** opcionales: baja 10 dB tras respuesta, sube 10 dB
  tras "sin respuesta" concluyente, por portadora; termina con respuesta a L
  y nada a L−10.
- **Guardado e informe (2026-10-26):** tipo `ASSR` en `reports` (CHECK,
  migración, endpoints, rótulos). El payload lleva `data['assr']` con, por
  portadora, el espectro promedio, el vector y sus sub-promedios, el camino de
  la punta, la estadística y el historial de niveles; no las épocas (serían
  MB). Con eso se redibuja tal cual (`RecordingGuardado`): informe, sesiones
  anteriores y retomar una atención. Un registro guardado es de solo lectura;
  si había uno en vivo se aparta y vuelve al volver a la atención actual o a
  la prueba. El PDF lleva las cuatro vistas (JPEG `assr_rastro/fft/polar/audio`)
  y una tabla por oído con nivel, amplitud, ruido, F, p, estado, umbral HL y eHL.
  Detener es una pausa: el tramo de cada portadora sigue abierto.
- **Verificación de los seis informes del módulo** (`tests/test_informes_abr_e2e.py`):
  ECochG, PEALM, CAEP, P300, MMN y ASSR se registran en la ventana, arman su
  informe con su tipo e imágenes, y el backend (`ReportPdfBuilder`) los
  convierte en PDF con las imágenes embebidas y sus tablas.

## Voces sintéticas con Google: plan (2026-10-27)

Pregunta del autor, sin decidir todavía: generar con Google las voces que
faltan. Queda como plan (TODO 69 y 70).

- **Con qué:** Gemini TTS (`gemini-2.5-*-tts`; el proyecto ya usa Gemini para
  los rostros del libro y el tono se pide con texto) o Google Cloud
  Text-to-Speech (voz más repetible; sin voz chilena, la más cercana es
  español latino de EE. UU.).
- **Cómo entra a la app:** se generan una vez y se guardan como mp3 en
  `resources/audio/` con el nombre que ya se busca. La app no llama a Google:
  el laboratorio sigue funcionando sin internet.
- **Instrucciones del talkback** (`<clave>.mp3`, ver `audiometria/comandos_voz.py`):
  dos sin audio. Si se mezclan grabadas con sintéticas se nota la voz; la
  alternativa es regenerar las 23 con una misma voz. Igualar el volumen a las
  grabadas (vúmetro y nivel del talkback).
- **Paciente en las listas de palabras** (`LP_palacios_r_<voz>_<palabra>.mp3`,
  más `none1-3` para cuando no entiende): `ListWords` fija `gender = "feme"` e
  `id = 1`, así que todos los pacientes responden con la voz `feme1`, que
  tiene 50 de las 124 palabras de las cinco listas (`feme2`, sin usar, tiene
  75). Con TTS se podrían tener todas las palabras y voces por sexo y edad
  del caso (niños para las listas de términos conocidos), elegidas por
  paciente y fijas para el mismo paciente.

## "Cerrar ventanas" cierra también ABR, VEMP y EOAS (2026-10-27)

El botón de la barra escondía solo las subventanas normales y dejaba las de
pantalla completa, para no cerrar un examen por accidente. En el box de
Electrofisiología, donde casi todo es de pantalla completa, parecía no hacer
nada (lo reportó el autor como "no funciona"). Ahora esconde todas menos el
login. No se pierde nada: esconder no destruye el contenido, cada ventana
vuelve con su botón y al esconder un examen se sube su informe.

## Electrodos sobre una cabeza giratoria, sin 3D en vivo (2026-10-28)

Pedido del autor: poner los electrodos como en labyrinthus3d (cabeza 3D con
los sitios 10-20 y 10-10). labyrinthus3d dibuja con three.js en el
navegador; LabSim evita OpenGL a propósito (`LabSim.spec`: sin el plugin GL
de Wayland, build encapsulado, PC del laboratorio modestos) y un navegador
embebido sumaría ~150 MB. Se eligió **fotografiar la escena**: la misma
cabeza (`modelos/cabeza.glb`) y los mismos sitios (`js/electrodos.js`,
`apoyaSitios`) desde 1.620 ángulos (cada 2° de giro, cada 10° de inclinación
de -20° a 60°), con dónde cae cada sitio visible en cada cuadro
(`scripts/cabeza_electrodos/`, ~7,8 MB en `resources/cabeza/`). Al arrastrar
gira como 3D (~4 ms por cuadro) y anda en cualquier PC. El autor pidió pasos
finos ("menos grados para mayor fluidez"): la primera propuesta era cada 10°.
Si los datos de terreno muestran que los PC aguantan OpenGL, se puede pasar
a 3D en vivo sin tocar la lógica de los electrodos.

Cables (corregido por el autor el mismo día): con dos canales son **Ref.
derecha** y **Ref. izquierda**, no ipsi y contra (eso lo arma el equipo
según el oído que se estimula). Colores: activo blanco, derecha roja,
izquierda azul (como OD/OI en todo LabSim), tierra verde; con un canal la
referencia va azul. Los sitios del
cuerpo (ECM, esternón, clavícula, nuca) necesitan la persona de pie: no van
todavía.

Impedancias y preparación de la piel (2026-10-28, "falta medir
impedancias" y después cómo se limpia de verdad): el orden es el de la
práctica, **alcohol con algodón, gel exfoliante con algodón siempre en la
misma dirección, electrodos, medir**. Herramientas bajo la cabeza (Girar,
Alcohol, Gel exfoliante, Electrodo): con alcohol o gel, arrastrar sobre un
sitio es una pasada. Cuenta entera si va para un solo lado y para el mismo
lado que la anterior en ese sitio; de ida y vuelta cuenta media. La piel sin
preparar se sortea por sitio (cuero cabelludo 15-40 kΩ, frente/mastoides/
lóbulo 8-25, conducto 10-30): sin preparar ningún electrodo queda en norma.
Alcohol: 85 % con una pasada, 70 % con dos o más. Gel: 78 % por pasada (90 %
sin alcohol antes, la grasa sigue ahí), hasta un piso de 0,8-2 kΩ propio de
esa piel. Más de 10 pasadas de gel, o 3 de ida y vuelta, irritan la piel (se
ve roja) y ya no baja. Con el electrodo puesto no se frota: hay que sacarlo
(el botón "Limpiar piel" del primer prototipo se fue). Estas cifras son
criterio de trabajo para que el ejercicio funcione, no de una norma
(constantes al principio de `core/cabeza_electrodos.py`). Lo mal hecho
(gel sin alcohol, ida y vuelta, piel irritada, electrodo sin preparar) no
se avisa con mensajes: se ve en la piel o en la impedancia y queda en
`MontajeElectrodos.errores` para la evaluación. En norma con los mismos
límites que el generador del ABR (5 kΩ por electrodo, 2 kΩ de diferencia);
el anillo del electrodo en la cabeza toma el color de lo medido.

**Zonas libres en vez de puntos (2026-10-28, más tarde).** El autor: al
limpiar "se hace snap con los puntos", y la limpieza es de una zona; los
electrodos tienen que ir libres para ver si los ponen en su lugar y sobre lo
que limpiaron. Con las fotos va ahora la piel de `cabeza.glb`
(`resources/cabeza/malla.npz`, 48 mil caras) y la cámara exacta de la
captura: proyectar un sitio cae a menos de 0,1 px de lo que guardó la foto.
El mouse toca la piel 3D con un rayo (Möller-Trumbore en numpy, solo contra
las caras cerca de la recta: ~5 ms), así que cada pasada guarda su recorrido
sobre la piel y se dibuja en cualquier ángulo; un electrodo queda en el
punto exacto del clic. La impedancia de un electrodo sale de las pasadas que
cubrieron ese punto (algodón de 8 mm de radio), con la piel sin preparar de
la zona del sitio de la norma más cercano. Los puntos de la norma se ven
solo con **Ver puntos** (junto a 10-20 / 10-10), y entonces el panel dice a
cuántos mm de qué sitio quedó cada electrodo; `MontajeElectrodos.montaje()`
lo guarda siempre para la evaluación. Rayo rasante: un sitio visto de canto
queda 1 mm sobre la piel y el rayo puede pasarle por encima (three.js
también); en la práctica el clic cae en la piel de al lado. El autor
comentó que "era mejor el modelo 3D" pero que se siga con las fotos.

**Sin marcas que queden (2026-10-28, el autor: "que no queden las
marquitas").** Lo frotado se ve solo unos segundos (`MARCA_S` = 3 s) y se
desvanece: el blanco húmedo del alcohol, el rosado del gel y el rojo de la
piel irritada. La piel conserva lo hecho (impedancia, irritación, errores);
se ve en el panel ("piel irritada", "alcohol ✓ · gel 7") y en el tooltip al
pasar el mouse con alcohol o gel.

**Mención (2026-10-28):** la preparación de la piel (alcohol y gel con
algodón, siempre en la misma dirección, antes de los electrodos) fue idea de
Margarita Asenjo; la cabeza lo dice en una línea al pie.

**Conectado al ABR (2026-10-28).** El autor pidió sacar de Parámetros
avanzados los electrodos y su posición, y que la limpieza y el
posicionamiento se noten en las curvas. El ABR tiene una pestaña
**Electrodos**, la primera, con la cabeza; al abrir un paciente nuevo
arranca ahí, con la piel sin preparar (sembrada por atención). Lo que queda
puesto entra al `technical_config` (`MontajeElectrodos.equipo()`): qué
electrodo está conectado (vertex, right, left, ground), su impedancia
**real** --la de la piel donde quedó, se haya medido o no--, 1 o 2 canales y
una ganancia por el lugar (`electrode_gain`, con signo: activo en vértex 1,
en la frente 0,7, referencia en mastoides 1, lóbulo 0,9, sobre el cuero
cabelludo cerca del activo 0,15, activo y referencia cambiados −0,9). Con la
única referencia del lado no estimulado el registro es el canal
contralateral (sin onda I; `ABRGenerator.solo_referencia_contra`, no aplica
al ECochG). En el ECochG el activo tiene que ir en el conducto; en el cuero
cabelludo da un registro de superficie. Todo lo demás (sin electrodos no
hay registro, sin tierra entra la red, impedancia alta o desbalanceada da
ruido y zumbido) ya lo modelaba el generador y ahora lo alimenta el
montaje. Parámetros avanzados ya no tiene electrodos, canales ni montaje de
superficie; solo el tipo de electrodo del ECochG. El informe lleva dónde
quedó cada electrodo y los errores de la preparación. Tests en
`tests/test_abr_montaje.py`.

**EEG en la pestaña Electrodos (2026-10-28, el autor: "ponle un
electroencefalograma").** Mientras se está en Electrodos, el monitor de EEG
del ABR se muda bajo la cabeza (`AbrMainWindow.eeg_en_montaje`, una franja
de 150 px) y vuelve al monitor al salir. Es el mismo trazo de siempre: sin
activo o sin referencia no hay canal, sin tierra entra la red y con la piel
mal preparada sale grande y sucio, así que se ve limpiarse al corregir.

**Sin electrodos no se dibuja nada (2026-10-28).** El autor vio la curva
llena de ruido sin nada conectado. El generador, sin registro, dejaba un
barrido sin promediar ("ruido del amplificador al aire"). En el equipo, con
las entradas abiertas el amplificador satura y el rechazo de artefacto
descarta todos los barridos: el promedio no avanza. Ahora ABR, ECochG,
corticales y ASSR hacen eso: 0 barridos aceptados, curva plana, FSP 1, y el
monitor de EEG dice "sin electrodo". Sin tierra (con activo y referencia)
sí hay trazo, montado en la red: ese es otro error y se tiene que ver.

## Retomar la atención al abrir LabSim, con los electrodos puestos (2026-10-28)

El autor: si LabSim se cierra sin haber cerrado al paciente, al abrir hay
que volver a ese paciente de inmediato, sin pasar por la agenda, y los
electrodos tienen que seguir conectados. Al iniciar sesión
(`MainWindow._retomar_atencion_abierta`) se busca en la agenda ya cargada la
fila que quedó "atendiendo" con este usuario y se abre como desde la agenda
(caso, módulos, informes guardados de esa atención); el docente retoma su
atención base. El montaje (piel con sus pasadas, electrodos, canales,
impedancias medidas) se guarda en el equipo con cada cambio
(`montajes/<usuario>_<cita>.json`, 30 días) y viaja en el informe del ABR
(`montaje_estado`): al volver a esa atención se restituye del equipo o, si
no está (otro PC), del informe. Lo frotado vuelve sin marcas a la vista.
Una atención de "prueba" del docente (sin cita) no se guarda.
De paso: `test_informes_recuperar` todavía usaba el combo de oído del AABR
que el rediseño del 2026-10-27 cambió por botones.


## Audios ordenados por carpeta y voces de niños (2026-10-28)

`resources/audio` tenía 291 archivos sueltos y para saber de qué voz era un
mp3 había que leer el sufijo. Ahora va por carpeta (el árbol está anotado en
`audiometria/h_audio.py`, sobre `create_voice`):

- `comandos/<clave>.mp3`: lo que dice el examinador por talkback
  (`create_command`, antes `create_word`).
- `paciente/<voz>/<frase>.mp3`: frases sueltas del paciente (`create_voice`).
- `logo/estimulos/<palabra>.mp3`: la palabra de la lista (`create_word`).
- `logo/respuestas/<voz>/<palabra>.mp3`: el paciente la repite
  (`create_word_response`); `none1-3` es cuando no la entendió.

El prefijo `LP_palacios_` se fue del nombre: la carpeta ya dice qué es. El
cache `_panned` queda en la raíz de `audio/` (si no, se armaba uno dentro de
`logo/estimulos/` y el `.gitignore` no lo cubría).

Voces de niño (`nino1`) y niña (`nina1`) para las 124 palabras. Gemini TTS
(`gemini-2.5-flash-preview-tts`) se probó y se descartó: no suenan a niño.
Se usó `edge-tts` (gratis, sin clave): `es-CL-LorenzoNeural` a +45 Hz y
`es-CL-CatalinaNeural` a +40 Hz, las dos a -45 % de velocidad, silencio de
los bordes recortado y mp3 a 96 kbit/s. Edge no tiene voces infantiles en
español; son adultas con el tono subido y algunas suenan mal, se mejoran
después. Todavía no las usa nadie: `ListWords` sigue fijando `feme1`.

## Práctica libre también para el docente, aparte de su agenda (2026-10-28)

El autor quiere ver en la app la lista de práctica deliberada como la ven
los alumnos, para trabajar en mejorarla: separada de la lista general y
ordenada. Antes el docente no tenía el botón "Práctica libre" y esos
pacientes le salían mezclados en su agenda (la fila "sin cita" del caso y
cada intento de cada alumno).

- **Backend:** `GET api/practica.php` con rol admin devuelve
  `Practica::paraDocente()`: los pacientes de práctica de los cursos que
  dicta (el admin completo, de todos), en el orden del alumno (curso,
  apellido, nombre). Intentos, alumnos y último intento son de todos los
  alumnos; `abierto` y `ultimo_cerrado` van en null porque el docente no
  hace intentos.
- **App:** el docente tiene "Práctica libre", con la columna Curso en vez
  de "Último intento" (un paciente puede estar en dos cursos). "Atender
  (prueba)" lo abre como cualquier prueba del docente, sin crear intento ni
  dejar rastro, con la fila del caso (oculta en su agenda). Sin "Guardar esta
  atención" (pide una cita) ni ficha de estudio (está en Fichas del panel web).
- **Su agenda** ya no muestra los intentos de los alumnos ni la fila "sin
  cita" de los pacientes de práctica; las citas de prácticos con el mismo
  caso siguen.
- **Orden:** la tabla se ordenaba sola por la columna Estado, al revés
  (indicador de Qt en la columna 0 por defecto), también para el alumno. En
  práctica libre el indicador queda en -1 y se respeta el orden del backend;
  un clic en el encabezado la sigue ordenando.

## Agenda que se congelaba al rearmarse, y la prueba del docente sin informes (2026-10-28)

Leído de `core/tiempos.py` en el equipo del autor (40 arranques).

- **Agenda cuadrática.** Con las columnas en `ResizeToContents`, cada
  `takeItem`/`setItem` recalculaba los anchos mirando todas las filas. La
  primera carga era rápida, pero cada rearmado del sync con la tabla llena
  costaba: 300 filas, 80 s en la prueba (6,9 s de ventana congelada en la
  sesión del docente). Ahora las columnas quedan fijas mientras se llena y
  se ajustan al contenido una vez al final (`Agenda._poner_anchos`): 300
  filas en 0,2 s, 600 en 0,4 s.
- **La prueba del docente subía informes.** `report_autosave.iniciar()`
  corría también en modo prueba: sin atención en el servidor, cada subida
  respondía 404, el informe quedaba pendiente en el equipo y se reintentaba
  con cada sync para siempre (7 informes, unas 8 peticiones por minuto).
  Ahora `iniciar(prueba=True)` no respalda ni sube nada, tampoco al
  esconder un módulo; la prueba no deja rastro, como dice su nombre.
- **La agenda ya no se baja al construirla.** `Agenda.__init__` hacía
  `Shedule()` (el estado completo, ~450 KB) en el hilo de la ventana, dentro
  del login: 1,2 s congelado en la sesión medida. Ahora arranca vacía con
  "Cargando la agenda…", la baja con `refresh_async` y, con la primera carga,
  llama a `main.agenda_cargada()`, que retoma la atención abierta (antes se
  retomaba en el login mismo, con la agenda ya bajada). Si el servidor no
  responde lo dice y se reintenta con el sync. Lo que sigue congelando el
  login es construir los módulos: unos 2,6 s (EOAS 0,8, ABR 0,7, VEMP y
  audiómetro 0,3 cada uno, Z 0,3).
- **Los módulos de examen se arman después del login.** `load_sub_windows`
  deja pendientes audiómetro, listas de palabras, Z, ABR, AABR, EOAS y VEMP
  (`core/subventanas.py`) y `_armar_modulos_en_fondo` los arma de a uno,
  con 30 ms de bucle de eventos entre cada uno: el login baja de unos 4,5 s
  congelado a 0,3 s, y el resto tarda unos 2,4 s sin trabar la ventana
  (lo más largo, el EOAS, 0,8 s). `subw[nombre]` arma en el momento el que
  todavía falte (un clic en su botón), y antes de cargar un paciente
  (`_atender_caso`, ver un ABR anterior) se arman todos: tienen que existir
  para recibir el caso y lo guardado de la atención. Lo que load_sub_windows
  les hacía al crearlos (la_super, subir al esconder, las señales del
  audiómetro) va en el `despues` de cada uno.

## Limpieza de fichas en prod y fotos por la consola (2026-10-28)

Por la consola remota, con backups `labsim_2026-10-28_232431.sqlite` y
`labsim_2026-10-28_233720.sqlite`:

- Archivadas las fichas sin trabajo de alumnos (7, 8, 20-25, 27, 29, 30,
  43, 44, 47, 48) y borradas sus 4 citas vacías (11, 14, 16, 18, sin nada
  colgando). Las 10-17 ya estaban archivadas.
- Archivados los pacientes de práctica 33-42 y apagada toda la lista de
  práctica de los dos cursos: la práctica libre se rehace con los pacientes
  del libro (`docs/roadmap_practica_libro.md`). Sus 5 intentos (uno abierto
  en ese momento) se conservan: el sync sigue mandando las fichas
  archivadas y cerrar, subir informes y chatear no miran el archivado.
- Quedan activas las 11 fichas de prácticos con alumnos. Atenciones antes y
  después: 152.

La consola suma `otoscopia` y `rostro` (`Consola::subirFoto`): suben una foto
por el mismo camino que el panel, para cargar en lote las del libro.

## Práctica libre por carpetas (2026-10-28)

La práctica libre deja de ser una lista por curso y pasa a carpetas
globales (una por capítulo del libro), con orden propio de carpetas y de
pacientes dentro de cada una (`docs/roadmap_practica_libro.md`).

- **Tablas nuevas, no `practice_cases`:** su `course_id` es NOT NULL y la base
  corre con `foreign_keys = ON`, así que no sirve para algo sin curso sin
  rehacer la tabla. `practice_folders` + `practice_items` (UNIQUE por
  carpeta y caso: un paciente del libro aparece en varios capítulos) y
  `appointments.practice_item_id` para los intentos nuevos. Los viejos
  siguen en `practice_id`, como historia.
- **Hacia la app los dos son `practice_id`** (`Db::castAppointment`): para
  ella solo dice "es intento", y así las apps instaladas tampoco muestran un
  intento nuevo como cita. En el backend, lo que preguntaba
  `practice_id IS NULL` pasa por `Practica::sinPractica()` o `marca()`.
- **El intento no pide curso:** la cita lleva el primer curso activo del
  alumno, si tiene, para que su docente la vea.
- **Las tablas no se crean desde un endpoint de la app** (incidente de
  informes): las crea "Aplicar schema" o la página del panel; mientras
  tanto la práctica sale vacía (`Practica::carpetasListas`).
- **App:** el orden lo da el backend; la tabla no se reordena sola (ver la
  entrada del orden por Estado). N° va como número, para que un clic en el
  encabezado no ponga el 10 antes que el 2.

## Práctica libre: el Tomo II cargado (2026-10-29)

Una carpeta por capítulo del Tomo II, con sus pacientes en el orden del
libro, y el **N° es el número del caso en el libro** (caso 1.4 → 4) aunque
falten los que LabSim no simula: así el alumno encuentra en la app el mismo
caso que lee. Por eso subir/bajar en el panel intercambia los dos números en
vez de renumerar, y la app no les pone número a las carpetas (el nombre ya
dice "Cap. N"). Un paciente que aparece en dos capítulos es una sola ficha
en dos carpetas (Luis 41, Matías 42). Entran los pacientes con al menos un
examen de LabSim; los capítulos vestibulares (salvo el 20, VEMP) y los
nasales quedan fuera hasta que haya módulo. Detalle en
`docs/roadmap_practica_libro.md` (F2a).

## Ficha sin cita: la historia se cuenta desde hoy (2026-10-29)

Las líneas `{{-N}}` de la historia clínica son "hace N días" respecto de la
cita. Un caso sin cita con fecha (la práctica libre abierta por el docente,
un caso sin agendar) dejaba la llave a la vista con "sin fecha" al lado.
Ahora `render_ficha_html` usa la fecha de hoy cuando la fila no tiene una
válida: a ese paciente se lo está viendo hoy. `resolver_fechas_historia_clinica`
sigue dejando la llave si le llega una fecha inválida. El alumno no lo veía:
su intento de práctica es una cita con la fecha en que lo abrió, y la ficha
web (`HistoriaClinica.php`) siempre parte de una cita.
- **Tomo I (mismo día):** una carpeta por herramienta con pacientes (H1-H12,
  H21, H24), antes de los capítulos, como en el libro. Sus pacientes son
  casi todos los mismos del Tomo II (una ficha, varias carpetas). Los
  menores traen a la madre en la sala y el libro solo tenía la cara del
  paciente: las de las madres se generaron a partir de la cara del hijo
  (`scripts/libro/caras_acompanantes.py`) y se subieron por la consola.
  Los oídos sin otoscopía en el libro quedan sin foto en LabSim (decisión
  del autor, por ahora).

## Buscador por examen, ficha de estudio del docente y casos de ASSR (2026-10-29)

- **Buscador:** encuentra también por examen (`vista.texto_busqueda`). El
  procedimiento no nombra todo lo que se hace con el equipo: con el PEATC van
  ASSR, AABR, ECochG y los corticales; con la audiometría, logo y
  supraliminares; con la impedanciometría, timpanograma, reflejos, decay. Sin
  importar tildes ni mayúsculas, en la agenda y en la práctica libre.
- **Ficha de estudio:** el docente la ve siempre, en la agenda y en la
  práctica libre, de cualquier caso y aunque el paciente no la tenga
  liberada para el alumno (`api/practica_ficha.php?case_id=`, solo rol admin).
- **Casos de ASSR:** el libro no tenía ninguno (H13 sin pacientes). Se
  sumaron al libro y a la práctica H13.1 (lactante GJB2 severa, umbrales
  por frecuencia para audífonos), H13.2 (niño con TEA que no tolera los
  fonos, CMV congénito OD) y 28.5 (84 años con demencia, respuestas
  conductuales no confiables; vía central con deterioro cognitivo y la hija
  en la sala). Generados con el editor real (`armar_casos.sh`); en este
  equipo podman necesita almacenamiento vfs y `--network host` (envoltorio
  en la sesión). En la práctica dicen "+ ASSR" (`CON_ASSR` en
  `scripts/libro/sql_practica.py`). El texto de esos casos en el libro
  falta: lo escribe el autor.

## Update de Windows: cadena de instaladores delta y avisos (2026-10-29)

Los alumnos contaban que en Windows actualizar era ir a GitHub, bajar el
instalador y correrlo. El cartel "Actualización disponible" sí aparece; lo
que fallaba no se veía: la app lanzaba el setup y se cerraba sin esperar, y
si el setup no terminaba (archivo tomado, antivirus, descarga cortada) no
quedaba rastro, así que lo más rápido era instalar a mano.

- **Cadena delta, como en Linux.** `build-windows.yml` arma además
  `LabSim-windows-x86_64-update-setup.exe`: un Inno con solo lo que cambió
  respecto a la release anterior (contra su `manifest-windows.json`) y un
  `[InstallDelete]` con lo borrado. Se niega a correr si el `BUILD_VERSION`
  instalado no es su base. El cliente los corre en fila hasta la más nueva
  con instalador completo; si falta un eslabón, corre el completo. Los
  deltas y el manifest se conservan en las releases viejas; el completo,
  solo en la última.
- **Instaladores con Inno, no swap a mano.** En Windows hacer un swap con
  un script propio era posible después de cerrar la app, pero Inno ya sabe
  esperar archivos tomados, deshacer si falla y llevar el registro de
  desinstalación. Por eso el delta también es un instalador.
- **`aplicar.cmd`** (`_script_windows`) los corre con `/SILENT
  /SUPPRESSMSGBOXES /LOG`. Si uno falla deja `FALLO` y vuelve a abrir el
  LabSim que había. Adentro no lleva rutas absolutas (cmd lee el archivo en
  OEM y una carpeta de usuario con tilde se rompía); van por `%~dp0` y por
  argumento.
- **Marca de update pendiente.** Antes de cerrarse para actualizar (las dos
  plataformas) queda `local_cache/update_pendiente.json` con la versión
  esperada. Al abrir: si llegó, se borra junto con la descarga; si no, cartel
  con la cola del log y la sugerencia de mandarlo por "Reportar un
  problema". Se avisa una vez. En Windows, 15 min de gracia sin `FALLO` se
  toman como "el instalador sigue trabajando".
- **Descarga** con 4 intentos, reanudando con `Range`, y comparada con
  `size`/`digest` de la API de GitHub (el backend los reenvía); una distinta
  se descarta.
- **Temporal:** `limpiar_temporales()` barre al abrir las carpetas
  `labsim_update_*` de más de una hora (en Windows no se pueden borrar al
  lanzar el setup, que corre desde ahí).
- **Mutex `LabSimAppMutex`:** cada LabSim abierto lo toma. El setup en
  silencio espera hasta 30 s a que se suelte, y si se corre a mano pide
  cerrar LabSim. Con otra ventana de LabSim abierta, la app no ofrece
  actualizar.
- **Entorno limpio** para lo que se lanza: sin `_PYI_*` y con
  `PYINSTALLER_RESET_ENVIRONMENT=1`, para que el LabSim que relanza el setup
  no herede el entorno del bootloader viejo.
- **Prueba en CI** (`scripts/probar_update_windows.py`): antes de subir
  nada, el runner instala la release publicada y la actualiza con el mismo
  `aplicar.cmd`. Verifica archivo por archivo contra el manifest, que el
  delta se niegue sobre otra base y que el completo espere al mutex. Si el
  delta no pasa, no se publica; si el completo no pasa, el build falla. La
  primera release con esto no tiene delta (la anterior no tiene
  manifest-windows): la cadena empieza en la siguiente.

## Audiometría previa en la práctica libre (2026-10-29)

Los pacientes del libro traen todos los exámenes y el procedimiento salía de
las figuras del capítulo, así que casi todos decían "Audiometría + …" y en el
chat el paciente creía que venía a eso, también en los capítulos de PEATC o
VEMP.

- **El paciente llega con la audiometría hecha** en los capítulos 9, 11, 12,
  14, 18, 20 y 30 y en H12 (`AUDIOMETRIA_PREVIA` en
  `scripts/libro/sql_practica.py`). Ahí el procedimiento ya no la nombra
  (27 `practice_items` en prod, respaldo `labsim_2026-10-29_102210.sqlite`).
  Los capítulos donde la audiometría es parte de lo que se resuelve (13, 15,
  19, 34…) la siguen pidiendo.
- **En la ficha:** una entrada "Audiometría. Trae el informe." 14 días antes
  de la cita, con "Ver informe", que abre la hoja auditiva del libro
  (audiograma con Fowler, diapasones, logo y supraliminares) en su
  subventana del MDI, `PREVIO` (`core.ficha.HojaPrevia`), para tenerla al
  lado mientras se examina. Está en `Layout.php` (pos_z 22, sin botón ni
  switch por curso) y main.py la agrega si el backend todavía no la manda.
  Si la ficha pasa a otro paciente, la hoja abierta se cierra.
- **La ficha sigue a la agenda:** con la ficha abierta, elegir otro paciente
  la cambia sin traerla al frente (`Agenda._seguir_con_la_ficha`). El caso
  sale de lo ya bajado (`CasesOffline.en_memoria`); si no está, se pide en
  segundo plano y solo se muestra si la fila sigue elegida. Un paciente de
  práctica sin intento muestra que todavía no tiene ficha, en vez de dejar la
  del anterior.
- **La hoja va con la app**, no con el backend: `resources/libro/previos/<ficha>.svg`,
  hecha con el motor de figuras del libro (`scripts/libro/previos.py`, desde
  `generados/` y los demo, que son los mismos datos cargados en prod). Así la
  ve el kiosko. Se vuelve a correr si cambia un caso o el dibujo.
- **Regla en la app** (`core.ficha.audiometria_previa`): práctica libre +
  procedimiento sin "audiometr" ni "otoscop" + hay hoja para esa ficha. Si
  viene a otoscopía no la trae: la audiometría va después de la otoscopía
  (H1, Benjamín 35, la mostraba). H21 (ficha 36) tiene procedimiento propio,
  "Prueba de audífonos" (`PROC_PROPIO` en sql_practica.py): salía con el
  "Otoscopía + Acumetría" por defecto y perdía la audiometría que trae.
  Resumen para leer: `docs/audiometria_previa.md`. Por eso sale
  también en las herramientas que no son de audiometría (H7, H9) cuando el
  paciente tiene hoja, y nunca en un lactante sin audiograma en el libro ni
  en una cita del docente: qué trae el paciente en sus prácticos lo decide él.
- **No se bloquea nada:** si el alumno repite la audiometría, queda como una
  atención más en su historial.
- **El docente ve lo mismo** (`core.ficha.fila_de_practica`): en práctica
  libre abre la fila del caso sin cita, que no tiene `practice_id` y lleva
  el procedimiento de la ficha del caso. Para la ficha y para su prueba se
  usa una copia con el id y el procedimiento de la carpeta; la fila de la
  agenda no se toca. Probado en la app dev contra prod (ficha 78).
- **El chat sabe de dónde viene** (`LlmConfig::historiaPrevia`): al prompt
  se le suma la historia clínica del caso con las fechas dichas como las
  diría el paciente ("hace 2 meses: profesora jefe…") y, si la app avisa
  `trae_audiometria`, "hace 2 semanas te hicieron un examen de audición y
  traes el informe". Va fuera de la plantilla (como `OIRS_TONO`) para que
  una plantilla propia del admin no lo pierda, y vale para todos los casos,
  no solo los del libro. El aviso lo manda la app porque es la que sabe si
  hay hoja; con acompañantes se cuenta en tercera persona.

## Avance del alumno en el libro, y aviso al cambiar de paciente en prueba (2026-10-29)

- **Avance, no ranking.** Arriba de las carpetas de la práctica libre, el
  alumno ve "N de M casos" con una barra, y cada carpeta dice "(hechos/total)"
  con ✓ si está completa. Practicado = al menos un intento cerrado. Un
  paciente que sale en dos carpetas son dos casos (en cada una se practica
  otro examen). Sale de lo que ya manda `api/practica.php` (sus intentos por
  paciente), sin pedir nada nuevo. El docente no lo ve ahí: sus números son
  de todo el curso. Lo mismo en el portal del alumno (`lti/launch.php`, "Tu
  avance en el libro", con el detalle por capítulo plegado), con
  `Practica::avance()`. El ranking entre alumnos sigue descartado (ver el
  comentario en launch.php).
- **Atender a otro con una prueba abierta** pregunta antes de cambiar ("¿Lo
  cierras y atiendes a este paciente?"); antes cambiaba sin decir nada porque
  la prueba no guarda. Con "No" sigue con el que tenía y la agenda no lo
  marca. Con una atención real se sigue pidiendo cerrarla primero.
- **"Practicar" con otra atención abierta** avisa antes de crear el intento:
  antes el intento se creaba en el servidor y quedaba abierto aunque la app
  no dejara atenderlo.

## Agenda: Ver/Cerrar ficha y la fila marcada al cambiar de carpeta (2026-10-29)

- **"Cerrar ficha"** mientras la ficha está abierta (`Agenda.pintar_boton_ficha`,
  repintado por `visibility_changed` de la subventana, también al cerrarla con
  su ✕). La ficha ya sigue sola a la fila elegida; un "Ver ficha" a la vista
  invitaba a apretarlo a cada rato. Cerrarla cierra también la hoja del
  examen que trae el paciente.
- **Fila marcada sin elegir:** al rearmar la tabla sin una fila que recuperar
  (cambio de carpeta), Qt dejaba la primera pintada como elegida y la agenda
  no la tomaba: el clic no hacía nada y, en una carpeta de un solo paciente,
  no había cómo ver su ficha. Ahora se limpia (`_sin_seleccion`).
- **Fecha de la audiometría previa:** 14 días antes de la cita, salvo que la
  historia tenga algo más reciente (el otorrino que la pide): entonces va al
  día siguiente de eso, nunca el día de la cita. Mismo cálculo en la ficha
  (`dias_audiometria_previa`) y en el chat (`LlmConfig::diasAudiometriaPrevia`).
  H11, Patricia: el 17-10 el otorrino la pedía y la ficha la mostraba hecha el 15-10.

## Exámenes previos: foco por capítulo y hojas de la historia (2026-10-29)

Resumen para leer: `docs/audiometria_previa.md`.

- **Foco por capítulo** (`FOCO` en `scripts/libro/procedimientos.py`, que usan
  `sql_practica.py` y `previos.py`): en los capítulos que enseñan un examen el
  procedimiento nombra solo ese examen; los demás exámenes de la ficha del
  libro en ese capítulo, más la audiometría, llegan hechos. 30 procedimientos
  en prod (respaldo `labsim_2026-10-29_133700.sqlite`).
- **Todas las hojas, no solo la audiometría:** `resources/libro/previos/<ficha>/<examen>.svg`
  (289 hojas, ~9 MB) e `indice.json` con `trae`, `por_procedimiento` (lo que
  trae en cada carpeta: el mismo demo sale en varias) e `historia`.
- **Hojas de la historia** (`historia_examenes.json`, tabla curada a partir de
  un catálogo de las 62 líneas que cuentan un examen): tarjeta de tamizaje
  (pasa/refiere por oído), hoja actual, o estado anterior (caso aparte en el
  libro, provisorio: podman no corre en este kernel y se usó otro caso con el
  mismo cuadro; aviso en `pendientes_urgentes.md` del libro). Lo que ya está en
  la historia no se repite como algo que trae. Salen siempre, no solo en la
  práctica: son la historia del caso.
- **Chat:** la app manda `trae` (lista) en vez de `trae_audiometria`; el
  backend acepta los dos. `LlmConfig::EXAMEN_PREVIO` dice cada examen en
  palabras de paciente.

## Los informes que trae el paciente se piden en el chat (2026-10-29)

- Con cuenta y el módulo de chat, lo que el paciente trae no está en la ficha
  hasta que lo entrega: el alumno se lo pide en el chat. El prompt le dice al
  modelo que, al entregar, cierre con `[ENTREGA: Audiometría, …]` (los nombres
  que manda la app en `trae`); `LlmConfig::separarEntrega` saca la marca del
  texto y devuelve `entrega`, filtrada a lo que trae (acepta sin tildes y
  "todos"). La app pone los papeles en la conversación (un clic abre la hoja)
  y en la ficha (`core.ficha.registrar_entrega`), solo en la memoria de la
  atención: una atención nueva o retomada los olvida, como el chat.
- Sin chat (sin cuenta, o un curso sin el módulo CHAT: `entrega_por_chat`)
  salen desde el principio. "Mis pacientes" (atención cerrada) los muestra
  enteros. Las hojas de la historia no se piden: son el registro del caso.
- Hojas en `.svgz` (gzip con mtime 0): 1,7 MB en vez de 8,5.

## La ficha dice qué exámenes trae aunque no los haya entregado (2026-10-29)

- Antes de la entrega la entrada de lo que trae no salía, y sin preguntar no
  había cómo saber que se los hizo (lo notó él con la mamá de César, H13). En
  una ficha real se anota el examen aunque el informe lo tenga el paciente:
  "Impedanciometría, EOA y PEATC. Informes no adjuntos." Los enlaces aparecen
  con la entrega ("… Trae los informes.").
- Sala de César (H13, ficha 149): el niño de 4 años con TEA contestaba
  preguntas. Su persona no decía cómo se comporta y la mamá estaba como
  "callada, deja hablar al paciente". Ahora él no conversa con desconocidos (a
  lo más una palabra suelta) e interrumpe 0, y la mamá contesta por él
  (interrumpe 85). En prod (respaldo `labsim_2026-10-29_162720.sqlite`) y en
  `generados/h13_nino_tea.json` del libro.
- Lo mismo para Adrián (cap. 10 GJB2, ficha 73, 3 años, hipoacusia severa,
  frases de dos palabras): la mamá estaba como "callada, deja hablar al
  paciente". Respaldo `labsim_2026-10-29_165221.sqlite`; libro
  `generados/cap10_gjb2.json`. Los demás niños de 3 a 7 años de la práctica
  tienen acompañantes que ya contestan o el niño puede hablar.

## Build de macOS, sin firmar y a mano (2026-10-29)

- `.github/workflows/build-macos.yml`, solo con `gh workflow run` (no lo
  dispara la release): Apple Silicon (macos-14), Python 3.14, un `LabSim.app`
  sin firmar en `LabSim-macos-arm64.zip`, como artifact del run. Prueba que
  abra sin pantalla 25 s. Para quizás algún alumno con Mac: sin cuenta de
  desarrollador de Apple, la primera vez se abre con clic derecho → Abrir.
- La app escribe en `resources/` (cachés de audio, `local_cache`): dentro del
  `.app` rompería la firma. El `.app` trae `resources/` de solo lectura y el
  runtime hook `installer/hooks/rth_macos.py` lo copia, una vez por build
  (`version_build.txt`), a `~/Library/Application Support/LabSim/app`, y la
  app trabaja ahí (`chdir` + `LABSIM_RECURSOS`, que lee `core.rutas.recursos()`
  para los que ubicaban resources junto al código: layout y feriados).
- Datos del usuario en macOS: `~/Library/Application Support/LabSim`.
- Sin actualización automática: `check_for_update` no busca nada en macOS
  (si no, bajaría el paquete de Linux).
- No se probó en un Mac: solo lo que corra el runner.

## Entrar sin cuenta (2026-10-29)

- "Practicar sin cuenta" en la ventana de ingreso entra como invitado
  (`core/invitado.py`): los pacientes del libro del catálogo de la app
  (`resources/libro/catalogo.json.gz`), sin red ni API.
- **Nada de API ni de la sesión del equipo:** `backend.client.sin_api` corta
  todo `get`/`post` de cualquier `BackendClient` (también los que crea cada
  módulo) y no lee `session.json`, que puede tener el token del último alumno
  (nunca se borra al cerrar sesión). Probado en la app: cero pedidos a la API.
- **Sin registro:** la cola de acciones no encola (sus eventos quedarían sin
  dueño y el próximo alumno los subiría a su nombre), no hay sync, informes ni
  intentos. La config del curso anterior se descarta (`app_config_store.reset`).
- **Atiende como la prueba del docente** (`Agenda._en_prueba`): "Practicar"
  abre el caso sin crear intento, "Cerrar/Evolucionar" cierra sin escribir.
  Entra directo a la práctica libre, sin "Mi agenda", sin avance (sería cero),
  sin ficha de estudio, sin chat ni bandeja ni "Mis pacientes".
- **La ficha cuenta lo que diría el paciente** (relato, medicamentos,
  cirugías) y muestra los informes que trae desde el principio.
- **Otoscopías empaquetadas** (`resources/libro/otoscopias`, 600 px, 7 MB):
  sin ellas el módulo quedaba vacío.
- Pendiente: la ficha de estudio al cerrar (F5, sin redactor IA), y un layout
  de fábrica para un equipo que nunca se conectó (hoy el layout se baja sin
  cuenta y queda en caché).

## Nariz: todo en LabSim, como demo interna (2026-10-29)

Él: "todo en labsim, vamos a hacer todo pero solo demos internas que no
podrán ver los estudiantes por ahora". Revierte lo del 2026-10-16 (los
gráficos nasales solo en RinoSim, LabSim sin nariz): ahora los ocho exámenes
de H25 a H32 entran como equipos de LabSim.

- **Ocultos sin código nuevo:** dos boxes con `activo = false` (Box_4
  Rinología, Box_5 Laboratorio de sueño) y sus módulos en `'development'`.
  Es el mismo mecanismo del Box Otoneurología: el admin los ve por
  `_apply_admin_overrides_if_any`; el alumno no ve la pestaña. Los códigos
  están en `GATED_MODULE_CODES` y **no** en `Courses::MODULES`, así que
  tampoco un docente los puede prender en su curso.
  `tests/test_layout_nasal_oculto.php` falla si alguno se suelta.
- **Hasta que llegue cada equipo, un cartel** (`ModulePlaceholder`), sin el
  cual el botón del admin revienta con KeyError.
- **El modelo es RinoSim portado a Python** con los mismos números (misma
  semilla, misma curva que las figuras del libro), probado contra números
  sacados del JS. RinoSim sigue siendo la fuente de las figuras del libro.
- Fases y módulos en `docs/roadmap_nasal.md` (TODO 73).

## Rinoscopía dibujada en 3D desde la nariz del caso (2026-10-29)

Las fotos libres no sirven para la rinoscopía anterior: lo que hay con
licencia (Commons, PMC CC BY, UAAL) es casi todo endoscopía y no cubre
tabique desviado de frente, espolón, cornete hipertrófico ni pus en el
meato. Y aunque las hubiera, él lo dijo: "la rinoscopía tiene niveles: de
frente, se ve algo hacia atrás y muy atrás el techo; eso no lo logramos con
las imágenes que existen". Retocar fotos tampoco lo resuelve.

Se dibuja la fosa en 3D desde `cases.data['NASAL']` (la misma nariz de la RM
y la RA), trazando rayos con numpy: el examinador mira desde ~25 cm por el
espéculo y la extensión de la cabeza sube la mirada (recta: piso, cornete
inferior y tabique; 30°: cornete y meato medios; 60°: techo). Sin IA
generativa y sin módulos de Qt nuevos. Prototipo mirado y aprobado por él
antes de armar el módulo. Las formas son órdenes de magnitud para que se
lea como una rinoscopía, no una anatomía medida.


## Rinomanometría: en vivo, grabación por tiempo y vasoconstrictor con espera (2026-10-29)

Pedido de él: los equipos muestran primero presión y flujo en el tiempo; al
poner el adaptador o la máscara se ve respirar al paciente, se le dan
indicaciones hasta que respire parejo y recién ahí se graba, por tiempo.

- **Lo que se ve sin grabar no se guarda.** Grabar descarta lo anterior y
  usa un `Registro` nuevo con su semilla: la receta del informe solo trae
  los ciclos grabados, aunque el alumno haya mirado diez minutos antes.
- **Se promedian todos los ciclos completos del tiempo elegido**, no los
  últimos N: lo que se elige es el tiempo (10-60 s). Con menos de 3 ciclos
  no se guarda (Vogt y cols., 2016, piden 3-5); 10 s alcanza justo para 3 a
  ~19 respiraciones por minuto (3,2 s por ciclo, del simulador).
- **Sin adaptador, la red deja la otra narina abierta** (área grande,
  `AREA_NARINA_LIBRE`): con la máscara sola se ve el flujo de las dos fosas,
  como pasaría. La presión sin adaptador y el flujo sin máscara son el
  ruido del transductor.
- **Las indicaciones tardan 1 o 2 respiraciones**: se ve al paciente
  regularse. Mientras se calcula la red de lo nuevo, solo lo que cambia la
  red (boca, adaptador) espera; la fuga y la respiración irregular cambian
  en el ciclo.
- **Vasoconstrictor por fosa y con 15 minutos de reloj** (H26: "tras 15
  minutos"), compartido por los tres equipos. Lo medido antes del tiempo se
  rotula "con VC" pero la mucosa no cambió: es el error de no esperar. El
  modelo de RinoSim es todo o nada (no hay efecto parcial ni diferencia
  entre fármacos); la fosa ocluida usa el mismo estado que la medida (solo
  pesa con perforación). El docente puede saltar la espera.
- **Temperatura y humedad**: una sala de consulta sorteada por atención
  (20-24 °C, 35-60 %) con deriva lenta. Se muestran y se anotan; no mueven
  el modelo.

## Equipos nasales: cada acción y todas las variables a action_logs (2026-10-29)

Pedido de él: "como en cualquier aplicación que tenemos, así podemos hacer
medidas, saber cómo avanzan los estudiantes, tener todas las variables".
Como el audiómetro (`audio_`) y el impedanciómetro (`z_`), los equipos de la
nariz registran acción por acción con prefijo `rm_`, `ra_` y `rs_`
(`nasal/sesion.registrar`, rótulos en `Metrics::ACTION_LABELS`, uso de
equipo en `AlumnoIndicadores::EQUIPOS`).

- **La verdad viaja en el log**, no se recalcula: el modelo de RinoSim solo
  existe en la app. `rm_grabacion` lleva la resistencia medida y la
  verdadera a 75 y 150 Pa, el error, la congestión, el minuto del ciclo, si
  el vasoconstrictor ya actuaba, los ciclos con cada error, el ambiente y la
  lectura de H26; `ra_registro` las medidas del registro, el promedio y
  las verdaderas.
- **Lo que mide la técnica**: `rm_indicacion` dice si hacía falta (lo que
  hacía el paciente cuando se la dieron), `rm_grabar` cuánto lo miró en vivo
  y cómo respiraba al apretar Grabar, los rechazos (cambiar adaptador con la
  máscara puesta, VC con la máscara) van con `rechazado`. Los errores
  marcados a mano son `*_error_simulado` (solo `clicked`: lo que corrige una
  indicación no cuenta como simular).
- El alumno no ve los payloads: `my_attendances` solo resume nombres y
  tiempos. Los indicadores con estos datos quedan para cuando se decida qué
  medir.

## Rinometría acústica: en vivo, Iniciar y Detener (2026-10-29)

Pedido de él: en el rinómetro las curvas aparecen pulso a pulso al apretar
Iniciar y es el operador quien aprieta Detener. Y cómo se ve el equipo: "es
una onda lenta, se construye de izquierda a derecha y se va moviendo
principalmente, y mucho, a la derecha, donde es menos sensible; las líneas
suelen caer más al principio, centradas; se dibujan tres curvas: el
promedio, el límite superior y el inferior; los límites se mueven en base
al registro; hay indicadores y baremos para ver si las desviaciones son
correctas". Son equipos viejos con poco publicado: los tamaños son del
modelo, no medidos.

- **Cada pulso cruza la pantalla en 0,8 s** (20 tics de 40 ms) y después
  sale el siguiente, con el estado de la nariz y los errores marcados en
  ese momento.
- **La variación entre pulsos crece con la distancia**
  (`rinometria.dispersion`): DE relativa ~0,3 % adelante, ~4 % a 5 cm,
  ~20 % al fondo. Es multiplicativa (en exponente): nunca da áreas
  negativas. Fuga la duplica; respirar o tragar la triplica y además mueve
  lo de atrás de un pulso a otro (el paladar).
- **Tres curvas sobre los últimos 8 pulsos**: el promedio y los límites
  promedio · e^(±2 DE) con la DE del log del área (la variación es
  proporcional y la escala es log: con promedio ± 2 DE lineal el límite
  inferior se iba a cero). La banda entre ellos va sombreada.
- **Baremos verde/ámbar/rojo** del semiancho de la banda, en % del
  promedio: en MCA1, en MCA2 y el medio de 0 a 5 cm. Verde hasta 4 % (con
  2 DE, un CV del 2 %: Hilberg y cols., 1989), ámbar hasta 8 %. En % y no
  en cm²: el 0,03 cm² del libro es entre registros, y en cm² una fosa ancha
  salía siempre fuera.
- **Detener guarda el promedio de la ventana como registro** (el pulso a
  medio cruzar no cuenta). Tres registros por fosa (H27); con menos, la
  tabla dice "n de 3" y no se da por repetible. **Con un cuarto quedan los
  tres últimos.** La variación entre registros es la de RinoSim (posición
  y sello de cada toma): promediar pulsos no la borra.
- **La receta es por registro**: semilla de la toma y, por pulso, número,
  estado y errores. `rinometria.rehace_fosa` los rehace iguales al retomar
  la atención; las mediciones guardadas antes (tres registros de una vez)
  se rehacen con `mide_fosa`. `ra_registro` lleva los baremos (`calidad`).
- Cambiar de atención con la toma en vivo la corta sin guardar
  (`ra_cancelar`).

## Rinometría acústica: MCA1 y MCA2 con cursores, y todos los parámetros (2026-10-29)

Pedido de él: "los MCA 1 y 2 no se mueven ni marcan por el evaluador como en
un equipo normal; además faltan un montón de parámetros". No hay manual de
los equipos a mano (Eccovision, RhinoScan, GM A1): el conjunto sale de lo
que repite la literatura (MCA1 válvula, MCA2 cabeza del cornete inferior;
V0-5 y V2-5; el volumen de la cavidad a 0-6 o 0-7 cm; la suma de las dos
fosas).

- **MCA1 y MCA2 son cursores** (líneas verticales que se arrastran con el
  mouse, con el área y la distancia en el rótulo mientras se mueven). El
  equipo **lee el área donde queda el cursor**; no busca el valle. Un
  cursor en la pendiente da un MCA más grande y registros que se parecen
  menos: es el error del evaluador y se ve.
- **Aparecen al azar** (semilla de la toma), no en el valle: ponerlos es
  del evaluador (como los controles que el alumno aprende a ajustar, sin un
  valor "correcto" de partida).
- **Una curva a la vez lleva los cursores**: el combo "Cursores MCA1 y
  MCA2 en" de Pantalla (FND/FNI, reposo/con VC). Las demás muestran sus
  marcas como puntos. Las marcas son por fosa y estado, valen para sus tres
  registros y siguen ahí al tomar uno nuevo; van en la receta
  (`opciones.marcas`) y vuelven al retomar la atención.
- **El valle que habría marcado el equipo solo** (`medidas()`, el de
  RinoSim) se guarda como `auto`: lo ve el docente en "Lo que el equipo no
  sabe" junto a la verdad y a lo marcado, y va en `ra_marcar`.
- **Parámetros** (`rinometria.PARAMETROS`): D1, MCA1, D2, MCA2, V1 (narina
  a MCA2, el del libro), V0-2 (vestíbulo y válvula), V0-5 («Vol 2» del
  libro), V2-5 (cambios de la mucosa), V0-7 (la fosa entera, ya en la zona
  poco fiable); en el promedio, el CV de MCA1 y MCA2 entre registros y el
  criterio de 0,03 cm²; una fila **Nariz (D + I)** con la suma de las dos
  fosas por estado; el cambio con VC suma V0-7. Cabeceras cortas porque el
  PDF reparte el ancho por igual; las unidades van en el pie.
- No se agregó MCA3 (cornete medio, ~5-6 cm, ya en la zona poco fiable) ni
  áreas a distancias fijas: se suman si él los echa de menos.


## Espirometría: en vivo, conducida por el alumno, con los criterios del manual SER 2024 (2026-10-29)

El espirómetro de la demo nasal (Box Rinología, código `ESP`, H30 del libro)
se hace como en la sala, no como un botón "medir":

- **El paciente sale del modelo de H30** (el de las figuras del libro,
  `hacer_h30.py`: el flujo máximo depende solo del volumen ya espirado),
  con la p que da el FEV1 del caso. **El bloque `ESPIRO` del caso trae lo
  que mide una maniobra bien hecha** (FVC, FEV1, PEF antes y con el
  broncodilatador pleno), no la capacidad vital del modelo: con
  obstrucción la cola de la curva no termina, el paciente deja de soplar
  cuando en un segundo sale menos de 20 mL, y la capacidad vital del pulmón
  se ajusta para que lo medido sea lo del caso (`espirometria.ajustar`). Así
  el docente escribe números de informe y los casos del cap. 37 miden lo de
  sus figuras.
- **El esfuerzo es un factor que se apaga con el volumen**, no un tope: el
  tope aplanaba el pico y la curva normal parecía una obstrucción fija. Lo
  que depende del esfuerzo es el pico; el final es el mismo (H30). El inicio
  lento sí es un tope en el tiempo (agranda el BEV).
- **El alumno conduce cada maniobra** con cinco indicaciones (teclas 1 a 5):
  respire tranquilo, tome todo el aire, ¡sople!, ¡siga, siga!, ¡tome aire
  rápido! El paciente reacciona con 0,15-0,5 s de demora. **Sin «siga» deja
  de soplar antes** (según su colaboración, 2-8 s): sin meseta, la FVC queda
  utilizable salvo que repita otra. Sin «tome aire rápido» inspira solo y
  despacio: no hay CVIF. «¡Sople!» antes de llegar a TLC: la CVIF supera a la
  FVC. Una pausa de más de 2 s en TLC baja el pico y algo el FEV1; aguanta
  5-8 s y suelta.
- **El equipo solo ve el flujo en la boquilla** (`analizar`): tiempo cero por
  retroextrapolación en la pendiente máxima de 80 ms, BEV, FEV1, FVC, PEF,
  TEF, meseta (< 25 mL en 1 s), CVIF, PIF, FEF50, FIF50, respiraciones
  tranquilas previas y deriva de la línea de base. **Lo que el equipo no ve
  lo marca el alumno** en la tabla ("Lo que viste": tos en el primer
  segundo, cierre de glotis, fuga, boquilla obstruida, descartar) y se
  aplica la tabla de H30 "Qué aprovecha cada hallazgo". La tos no se
  detecta sola a propósito: verla en la curva es lo que se enseña.
- **Grados A-F por separado para FEV1 y FVC, pre y post**; se informa la
  mayor FVC y el mayor FEV1 de las aceptables aunque vengan de maniobras
  distintas; la curva que se dibuja e informa es la de mayor FEV1 + FVC.
  Hasta 8 maniobras por fase. El criterio de fin "FVC repetida" compara con
  las demás maniobras de la fase, no solo con las anteriores.
- **Valores teóricos GLI-2012** (los coeficientes del libro, validados con
  los dos ejemplos del manual), grupo caucásico por defecto y "otros" a
  elección; LIN en z = −1,645; cambio post-pre en litros y en % del teórico.
  **El equipo usa la talla que escribe el alumno**: "Medir talla y peso" la
  trae del caso, pero si escribe otra, el teórico se mueve (el error de H30).
- **Broncodilatador desde el paciente**, con el protocolo nacional
  (salbutamol 400 µg, 15 min; ipratropio 80 µg, 30 min), solo después de la
  basal. El efecto crece como 1 − e^(−3t/espera): 95 % al cumplir la espera;
  lo medido antes es "post" con efecto parcial y el informe avisa a qué
  minuto fue la primera maniobra. "Saltar la espera" solo para el docente.
- **Jeringa de 3 L y calibración**: tres descargas a 0,5, 1,5 y 6 L/s, cada
  una dentro de ±3 %. "Equipo descalibrado" (simulado) mueve todo un 6 %;
  "Corriente de aire al poner el cero" corre el flujo 30-60 mL/s: la base de
  las respiraciones tranquilas se va y no hay meseta. Calibrar y "Cero de
  flujo" los corrigen.
- **Sin interpretación automática**: la tabla trae números, LIN y z (en rojo
  bajo el LIN) y el cambio; el patrón y la gravedad los escribe el alumno
  (H30: el informe dice el patrón funcional, no un diagnóstico).
- **Una receta por maniobra** (semilla, efecto del broncodilatador,
  errores, pinza, cero, calibración e indicaciones con su muestra): al
  retomar la atención se rehace idéntica. Acciones con prefijo `esp_`.

## Los tipos de informe de nariz y sueño, todos de una vez (2026-10-29)

Con `ESPIROMETRIA` entraron también al CHECK de `reports.tipo`
`OLFATOMETRIA`, `PRICK`, `POLISOMNOGRAFIA` y `CPAP`, aunque esos equipos
todavía no existen. Cada tipo nuevo obliga a reconstruir la tabla `reports`
en producción (SQLite no cambia un CHECK con ALTER TABLE), y esa migración
ya tumbó informes una vez; mejor una sola vez para todo lo que falta del
roadmap nasal. Si un equipo termina necesitando otro nombre, se usa el que
ya está. La migración mira `'CPAP'`.

## Espirometría en el caso: tarjeta Pulmón en la ficha Nariz (2026-10-29)

El bloque `ESPIRO` se edita en la ficha Nariz (solo admin), en una tarjeta
aparte, y viaja en el hidden `espiro_json` para todos (un docente que edita
un caso con espirometría no la pierde), igual que `NASAL`. Los cuadros de
partida son fracciones de los previstos GLI-2012 del sexo y la edad de la
ficha Paciente y de la talla de la tarjeta; el PEF, que GLI no trae, es el
doble del FEV1 previsto (orden de magnitud del modelo, editable). Los
rangos son los mismos que valida la app (`CaseForm::ESPIRO_RANGOS` =
`espirometria.normaliza`).

## El práctico cuando el hosting se cae (2026-10-30)

HostArmada cayó entero el 2026-10-30 (servidores de nombres y panel): sin
backend no hay login, agenda, atención ni chat, así que no hay práctico.
Queda como plan futuro, sin implementar: sacar el DNS del proveedor, un plan
B escrito en modo invitado y, a diseñar con calma, un práctico sin servidor
(casos bajados antes, llave del docente, todo sube al volver). Se descarta
por ahora un servidor espejo en el laboratorio: reconciliar dos SQLite es
más riesgo que la caída. Detalle en `docs/roadmap_sin_servidor.md`.

## Olfatometría: la batería completa con un paciente de elección forzada (2026-10-30)

La olfatometría de la demo nasal es la batería completa de bolígrafos de
H28 (umbral, discriminación, identificación), porque es la que cuantifica y
la que enseña el libro. Lo que se aprende es la técnica, así que el equipo
no la hace por el alumno:

- **El alumno elige el paso de cada trío del umbral.** La hoja anota y
  dibuja la escalera, pero no dice qué paso sigue ni cuenta inversiones; el
  T lo calcula él y lo escribe. "Lo que el equipo no sabe" muestra el T que
  da la regla con sus mismos tríos y cuántos se salieron de ella. D e I sí
  se cuentan solos (es sumar aciertos) y solo valen con los 16.
- **El paciente responde como una persona en elección forzada**: detecta
  con la logística de las figuras de H28 y, si no detecta, adivina (un
  anósmico saca ~5 en D y 4 en I). El T del caso es el centro de la
  logística corrido −0,3 pasos, calibrado simulando la regla: una escalera
  bien hecha da el T del caso ±0,6 entre 6 y 15; bajo 5 da más (3-4 en un
  anósmico), como en la sala.
- **Los errores de H28 cambian la respuesta, no se marcan a mano**: sin
  venda en T o D ve el bolígrafo (90 %); con menos de 20 s desde el trío
  anterior se adapta (hasta 2 pasos o 40 %); si fumó, comió o se perfumó
  huele menos hasta que pase una hora (se pregunta y se espera; el docente
  puede saltar la espera). Si dice «no huelo nada», el alumno le pide que
  elija igual o lo anota como error (y el puntaje baja).
- **Conductas del caso**: colabora, se distrae (15 % al azar) o exagera
  (elige mal adrede lo que huele: queda bajo el azar, el "Ojo clínico" de
  H28).
- **La categoría la elige el alumno**; la pantalla da los cortes del TDI y
  el percentil 10 de su grupo de edad (Oleszkiewicz y cols., 2019), como H28
  pide informar las dos cosas.
- **La lista de identificación es del simulador** (16 olores comunes con
  tres distractores), no la de un producto: H28 dice que una lista debe
  adaptarse y validarse en cada lugar.

## Prick test: la piel reacciona a lo que hace el alumno (2026-10-30)

No hay equipo: el prick de la demo es el antebrazo del paciente y una
regla. El caso dice qué pápula daría cada alérgeno a los 15-20 minutos con
una punción bien hecha (mm), la histamina, el dermografismo y el último
fármaco con las horas desde la dosis. Todo lo demás sale de cómo se hizo:

- **El tiempo es el del reloj**: la histamina llega a su máximo hacia los
  10 minutos y los alérgenos a los 17; a la hora casi no queda nada. Leer
  antes o después cambia lo medido. El docente puede saltar a los 15 min.
- **Los fármacos** achican todo según la tabla de H29 (el borde largo de
  los plazos de Heinzerling y Bernstein); un antihistamínico de ayer deja la
  histamina bajo 3 mm: prueba no válida. Los que no hace falta suspender no
  hacen nada.
- **Los errores de H29**: punciones a menos de 2 cm suman una pápula por
  reflejo axónico; la lanceta reusada lleva el alérgeno anterior; secar
  arrastrando (único error "simulado" a mano) contamina a los vecinos; el
  dermografismo da pápula en todos los sitios, también en el negativo. El
  orden (negativo primero, histamina al final) y los sitios cerca de un
  pliegue solo se registran.
- **El alumno mide y decide**: con la lupa arrastra la regla (se lee al
  medio milímetro) sobre la pápula, no el eritema, anota mayor y
  perpendicular, y elige el resultado (controles: válido/no válido;
  alérgenos: positivo/negativo con 3 mm y 3 sobre el negativo). La verdad
  de cada sitio va a "Lo que el equipo no sabe" y al log.
- **Queda fuera por ahora** la reacción sistémica y la vasovagal de H29.

## Polisomnografía: el alumno corrige la puntuación automática (2026-10-30)

La poligrafía y la polisomnografía de la demo usan la noche simulada del
libro (libro-orl, `hacer_cap38.py`), portada sin cambios a
`nasal/sueno.py`: con el perfil de un paciente del cap. 38 la noche, los
eventos y los índices son los del capítulo (un test lo compara con el
script). Lo que el alumno hace es lo que hace un técnico con el programa del
equipo:

- **Elige el estudio y monta los sensores.** La poligrafía no tiene EEG: no
  ve despertares, así que las hipopneas que solo dan despertar no existen
  para ella (el caso 38.4). Lo que no se monta no se registra y se avisa en
  el informe.
- **El programa propone y el alumno corrige.** La puntuación automática se
  equivoca como un programa: sin EEG no puntúa esas hipopneas, se le
  escapa alguna (6 %), confunde alguna obstructiva con central si el
  esfuerzo es débil, no puntúa RERA y, donde la cánula se soltó en la casa,
  ve apneas que no existen. El alumno cambia el tipo, borra, agrega con la
  selección y excluye los tramos sin señal. La estadificación del sueño
  viene hecha: corregirla es otra destreza y queda fuera por ahora.
- **Los índices salen de su puntuación**, con la regla de hipopnea que elija
  (3 % o despertar, o 4 %): IAH por hora de sueño en la polisomnografía, REI
  por hora de registro válido en la poligrafía (con aviso si quedan menos de
  4 h), por posición y por etapa, IDO, SpO2 y arquitectura. La gravedad la
  elige él. "Lo que el equipo no sabe" compara su índice con el de la noche
  de verdad y con el de la puntuación automática sin tocar.
- **Perfil personalizado** para el docente: tasa de eventos (≈ el IAH hasta
  40; sobre eso satura), cuánto pesan el REM y el supino, la mezcla de tipos,
  las caídas de SpO2 y la semilla, sobre una arquitectura normal.

## Los pacientes nasales y de sueño, en la práctica libre de todos (2026-10-30)

A pedido de él, las fichas 151-162 (caps. 35 a 38) salen de la carpeta
"Nariz (demo interna)", que solo veía el admin, y pasan a una carpeta por
capítulo como el resto del libro ("Cap. 35 · Nariz tapada" … "Cap. 38 · El
que ronca"), visibles para todos (`scripts/nasal/practica_capitulos.sql`).
La carpeta de demo queda apagada. Los equipos (RS, RM, RA, OLF, PRICK, ESP,
PSG) siguen en 'development': el alumno ve al paciente, su historia y su
ficha de estudio, pero los equipos solo los abre el admin hasta que se
suelten.

## Titulación de CPAP: la noche en el laboratorio, con la presión del alumno (2026-10-30)

La titulación de la demo es la manual en polisomnografía de H32, con las
reglas de Kushida y cols. (2008). El paciente es el de su estudio de sueño
(la misma arquitectura, posición y eventos, `nasal/sueno.py`); el caso suma
la **presión eficaz** (la que abre la vía en lateral y NREM; más en supino y
en REM), si respira por la boca y la talla de mascarilla que le calza (lo
que falta sale del perfil del libro: roncador 7, moderado 10 y con la boca
abierta, grave 13, dudosa 8 cmH2O). `nasal/cpap.py`:

- **Cada tipo de evento tiene su umbral**, como el ejemplo de H32: las
  apneas se van 2 cmH2O antes de la eficaz, las hipopneas 1 antes, los RERA
  medio antes y el ronquido en la eficaz. Muy por encima aparecen centrales.
- **La fuga baja la presión real**: crece con la presión; una talla que no
  calza o la boca abierta con mascarilla nasal o almohadillas la disparan y
  la vía recibe menos de lo que marca el equipo (cap. 38: "la boca como
  salida"). La oronasal lo resuelve.
- **El alumno decide todo**: la interfaz, la talla, la presión inicial y
  cada cambio de 1 cmH2O, mirando el período desde el último cambio. La
  noche corre acelerada (×30 a ×300, con pausa). El equipo no le dice
  cuándo subir; "Lo que el equipo no sabe" marca los cambios a menos de 5
  minutos o sin criterio.
- **El informe**: la tabla por presión (minutos, sueño, REM en supino,
  eventos, IDR, SpO2 mínima, ronquido, fuga); la presión indicada y el grado
  (óptima, buena, adecuada, inaceptable) los elige él, y la app calcula el
  que corresponde para compararlo.
- **Una misma secuencia de cambios rehace la misma noche** (un solo
  generador por segundo): así se retoma la atención, y si se cerró a mitad
  de la noche queda en pausa para seguir.

## Práctica libre: el libro es la carpeta y los capítulos, sus subcarpetas (2026-10-30)

A pedido de él. Cada carpeta de práctica tiene un `grupo` (la carpeta que la
contiene: el libro, "Evaluación y rehabilitación en otorrinolaringología");
la agenda de la app las muestra en árbol: el libro arriba, con el avance de
todo el libro y una flecha que lo abre o lo cierra (un clic en el libro no
elige nada), y adentro sus capítulos. Una carpeta sin grupo queda suelta
arriba (las que cree el docente en el panel). Es una columna y no carpetas
anidadas porque basta con un nivel y deja lugar a otro libro (el
vestibular) sin tocar el panel. El catálogo del modo invitado lleva el
mismo grupo. En el servidor: desplegar, "Aplicar schema" y correr
`scripts/libro/grupo_libro.sql`; antes de eso la API no manda grupo y la app
muestra las carpetas sueltas como siempre.

En el backend, lo mismo (`Practica::agrupar`): el panel de práctica libre
muestra cada libro como un bloque plegable con sus carpetas adentro (queda
abierto o cerrado como lo dejó el docente) y cada carpeta tiene su campo
"Libro" (vacío: suelta), también al crearla. En la agenda, "Nueva cita" suma
un filtro "Carpeta" con los libros y sus capítulos (más "fuera de la
práctica libre"): en un capítulo, los pacientes salen en el orden del libro.
Agendar uno de esos pacientes es una cita común: no cuenta como intento de
práctica.

## Audiómetro en una sola ventana, con la prueba en cada instrucción (2026-10-30)

A pedido de él: los alumnos se perdían abriendo *Comandos de voz* y *Listas de
Palabras* con botones fuera del equipo, y no sabían qué instrucción iba con qué
prueba. El audiómetro (`A`) pasa a pantalla completa, como el ABR, y adentro
(`audiometria/ventana.py`, `AudiometriaWindow`) van los tres: comandos de voz a
la izquierda, el equipo al centro y, a la derecha, las listas de palabras, que
aparecen solas al poner *Habla* (señal nueva `Audiometer.prueba_cambio`); sin
logo ese lado dice qué va ahí. Se quitaron los botones de la barra, las
subventanas `W` y `CVOICE` y el cableado de `main.connect_signals`, que ahora
vive en la ventana. `W` y `CVOICE` siguen en `Layout.php` como módulos del
curso: sin el permiso, su panel no aparece.

- **Nada se pliega.** Él pidió que no se escondan: plegables es esconderlos.
  Con menos ancho que los tres lado a lado (~1270 px), los dos paneles
  comparten la columna derecha (comandos arriba, listas abajo con la logo;
  los comandos se topan al 36 % del alto para que las palabras se vean). Las
  frases pasan de 3 a 1 columna y las palabras de 5 a 2 según el ancho.
  Revisado a 1920×970, 1366×660, 1280×610 y 1024×660 (alto útil del MDI).
  A 1024 con logo es justo: palabras y frases con scroll, y la búsqueda.
- **Por qué los paneles no llevan un mínimo de ancho grande:** el MDI no deja
  la ventana más chica que su mínimo, y entonces nunca llegaba a la columna
  compartida. El reparto se hace con un tope a los comandos
  (`ANCHO_MAXIMO_COMANDOS`) y el ancho preferido de las listas (tres columnas).
- **La prueba en cada instrucción** (`comandos_voz.PRUEBA`): la misma tabla de
  la sección 16 del manual del estudiante. La búsqueda encuentra también por
  la prueba ("sisi" → *Cambie de volumen*). Sin rótulo quedan *Solo si
  molesta* (no está en el manual ni en el motor) y las preguntas que no son de
  una sola prueba (*¿Escucha?*, *¿Molesta?*...); *¿Sonidos iguales?* y *¿En qué
  oído?* dicen Fowler.
- `Layout.php` manda `A` como `max`; el cliente lo fuerza igual
  (`APPS["A"]`) para el layout guardado sin red y un backend sin desplegar.
- **Alto aprovechado** (a pedido, mismo día): la prueba va en la misma línea
  que la frase, a la derecha (se parte en dos solo si no cabe), márgenes y
  pistas más cortos y *Silencio* chico al lado de la búsqueda. Las columnas
  de frases salen del botón más ancho y no de un ancho fijo; la barra del
  scroll se descuenta solo si hace falta (medirla siempre las dejaba
  trabadas en menos columnas). A 1366×660 entran todas las frases sin scroll.
- **Reparto 1:3:1, el audiómetro lo más grande** (a pedido, mismo día; se
  probaron antes un zoom que le daba al audiómetro lo que dejaban los
  paneles y un audiómetro de ancho fijo con laterales a medias, y no
  gustaron): cada lateral un quinto del ancho y el audiómetro tres quintos,
  en toda pantalla. El audiómetro se escala entero dentro de un
  `QGraphicsView` (`ventana._Escalado`, ×0.6 a ×2.2) hasta llenar su parte,
  centrado en las dos direcciones: ×1.57 a 1920, ×1.11 a 1366, ×1.04 a
  1280, ×0.83 a 1024. Ya no hay columna compartida: los laterales
  reacomodan sus columnas (a 1024, frases de a una y palabras de a dos). Los
  laterales llevan tope (su quinto) y no ancho fijo, para que el MDI deje
  achicar la ventana. La vista muestra y esconde el audiómetro con ella
  (`Audiometer.hideEvent` corta el sonido y suelta las teclas). Las teclas
  A/D, 5 y E pasaron del atajo del botón al filtro de teclas, como W/S/V/B:
  dentro de la escena se comprobó el filtro y el atajo del botón no.
  "Sin dictado" quedó como píldora corta con la pista debajo, y el stack de
  listas sin mínimo propio (pedía el ancho de la lista oculta más ancha).

## Talkback: las 23 instrucciones con una misma voz de edge-tts (2026-10-30)

A pedido de él (cierra el TODO 69). Faltaban *Ruido blanco contralateral* y
*Rosemberg bilateral*, y generar solo esas dos dejaba una voz distinta. Se
pensó en Azure Speech, pero no hay cuenta: van con edge-tts, como las voces
de las listas. `scripts/voces_comandos.py` tiene los 23 textos y rehace los
mp3; para cambiar una frase se edita ahí y se corre con su clave.

- **Textos:** las 21 grabaciones se transcribieron con Whisper (`small`) y se
  corrigió lo que el reconocimiento oyó mal ("por estos fonos va a
  escuchar", "igual que al comienzo del examen", las preguntas con signos).
  La de *Mano levantada en ruido* no se entendía de qué lado iba el ruido:
  quedó "por la otra orejita", como dice el manual (Carhart con ruido en el
  otro oído). STAT y Rosemberg se escribieron nuevos con la misma forma que
  *Mano levantada*; Rosemberg además pide volver a levantar la mano al
  escucharlo de nuevo (el tiempo se acumula). Para revisarlos, él.
- **Voz:** `es-CL-CatalinaNeural` a -8 %: la grabada era femenina (~240 Hz).
- **Volumen:** loudnorm a -21 LUFS y -1.5 dBTP (las grabadas iban de -16 a
  -22,5, mediana -21), mono 48 kHz 64 kbit/s como antes: el vúmetro y el
  nivel del talkback no cambian. Silencio de los bordes recortado.

## Voces del paciente completas, por edad y sexo (2026-10-30)

A pedido de él, después del talkback. El paciente contestaba la
logoaudiometría siempre con `feme1`, que tenía 50 de las 124 palabras: en las
otras no decía nada. Y las respuestas de las otras pruebas (sí/no del SISI y
del Fowler, "molesta" de la LDL, "el derecho / el izquierdo") eran siempre de
`feme2`, también fija.

- **Cuatro voces completas con edge-tts** (`scripts/voces_edge.py`): `feme1`
  (es-PE-CamilaNeural: Catalina es la del examinador y no se distinguirían),
  `male1` (es-CL-LorenzoNeural), y `nino1`/`nina1` como estaban. Cada una con
  las 124 palabras, `none1-3` (los textos de las grabadas: "No entendí", "¿Qué
  dijo?", "No sé") y las 12 frases de `paciente/<voz>/` (las de `feme2`,
  transcritas, incluidas las de cansancio que el motor todavía no usa). Las
  grabadas (`feme1`, `feme2`, `male`) se sacaron: completar una voz grabada
  con sintética dejaba el cambio a la vista. Todas a -17 LUFS, como las de niño.
- **La voz la elige el caso** (`h_audio.voz_del_paciente`): hasta los 12 años
  niño o niña, después adulto, por `gender` (0 = mujer, como el audiómetro);
  sin edad, adulto. La usan `ListWords` (palabras y "no entendí") y
  `response_A` (las demás respuestas), que la recibe en
  `ResponseAudiometry.set_case`.
- `_audio_faltante` mira la palabra en las cuatro voces.
- Pendiente (TODO 70): rehacer las palabras que suenen mal, cuando él diga
  cuáles. Las preguntas del talkback que no tienen respuesta en el motor
  (*¿Me escucha?*, *¿Molesta?*...) siguen sin contestar.

## SDT: la mano con el modelo de las dos vías de la logo (2026-10-30)

Cierra el TODO 1 (y el 5, que ya cerraron las voces completas). La mano
levantada del SDT tenía su propio modelo en `response.py` (rango de
enmascaramiento + curva sombra), distinto del "mejor de las dos vías" de
`CalculateLogo` que usan las palabras, y exigía Speech Noise: con cualquier
otro ruido la mano bajaba siempre. Ahora la decide
`CalculateLogo.detecta_sdt`: el oído estudiado la detecta desde su SDT,
corrido si el ruido del otro lado cruza (sobreenmascaramiento), o el otro
oído, al que la voz llega 45 dB más abajo y donde el ruido la tapa. Cualquier
ruido enmascara, con su CE de logo (`masking_params.CE_LOGO`).

- **No cambia ningún umbral.** Con el empate a favor del ruido (al mínimo
  justo, enmascara; `CalculateLogo._oye`) el mínimo sale idéntico al de
  antes: `int - 45 - óseo_ne + SRT_ne + (SRT_ne - SDT_ne)`. Comparado en los
  diez pacientes de práctica, de -10 a 100 dB y ruido de 0 a 100: iguales en
  todo salvo el sobreenmascaramiento.
- **Sobreenmascaramiento de a poco:** antes, con el ruido sobre 45 + óseo del
  estudiado, el paciente dejaba de responder del todo; ahora su SDT sube con
  el ruido (paciente 33: ruido 50 → responde desde 5 dB; 70 → desde 25), como
  sobreenmascaran las palabras.
- La voz con un tono en el otro canal, o con el ruido en el mismo oído, no es
  un SDT: la mano baja (como antes).
- El backend no simula el SDT (`AudiometriaPaciente` es tonal): nada que espejar.

## SRT con palabras compuestas (2026-10-30)

A pedido de él ("el SRT está totalmente pendiente"). El protocolo ORL manda,
para el SRT, partir del SDT y subir de 5 en 5 dB dictando **dos palabras
compuestas** por nivel, hasta que repita la mitad (una de dos). LabSim no
tenía palabras compuestas: el alumno solo tenía las listas de la UMD. El
protocolo no trae la lista y no estaba en ninguna parte, así que él pidió
armarlas "por ahora".

- **Una lista provisoria de 25** (`ListWords.PALABRAS`, letra `s`, grupo
  "Compuestas (SRT)"): compuestas de uso común en Chile, de 7 a 11 letras
  (*sacapuntas, cumpleaños, girasol, medianoche...*), sin repetir las de las
  otras listas. Se armaron dos y él dijo que con 25 basta: un examen usa unas
  cuatro por oído. A validar por él. Van en menos columnas (`ANCHO_COMPUESTA`).
- **El paciente repite por mitades** (pedido de él): cada compuesta tiene sus
  dos mitades (`ListWords.MITADES`, *saca / puntas*) y cada una la reconoce
  con el % de la curva, por separado (`ListWords.respuesta_srt`): las dos, la
  palabra entera; una, esa mitad; ninguna, "no entendí". Así "la mitad del
  mensaje" del protocolo se oye: dos palabras por nivel son cuatro mitades.
- **Curva propia** (`CalculateLogo.get_srt`): 50 % en el SRT de la ficha, 0 %
  a SRT − 5 y 100 % a SRT + 5 (10 %/dB, las compuestas se reconocen de golpe),
  con las mismas dos vías y el mismo enmascaramiento que los bisílabos
  (`_dos_vias`). Con el método del protocolo (2 de las 4 mitades) el alumno
  mide el SRT o, con mala suerte, 5 dB arriba (simulado en los diez pacientes de práctica,
  `tests/test_logo_srt.py`). La UMD baja no toca el SRT: una discriminación
  mala con SRT concordante es justo lo que enseña el H5.
- **Audios:** la palabra con la voz del examinador (Catalina, como el
  talkback) al nivel de los estímulos grabados (-18 LUFS, el vúmetro está
  calibrado con ellos), con `scripts/voces_comandos.py --estimulos` (solo
  las que faltan); la respuesta, entera y cada mitad, en las cuatro voces del
  paciente con `scripts/voces_edge.py`.
- El H5 del libro dice "dos palabras familiares": quedó como pendiente del
  tomo I en `libro-orl/pendientes_urgentes.md` (manda el protocolo).

## Fowler: el paciente contesta después de la pregunta (2026-10-30)

Avisaron que en el Fowler, al preguntar *¿Los escuchó iguales?*, el "sí"
salía al mismo tiempo que la pregunta. `Audiometer.talkback` reproduce la
pregunta y llama `rol_player`, que contestaba ahí mismo (`fowler_q`). Ahora
`rol_player` deja la pregunta pendiente y `Player.termino` (nuevo: el audio
de un canal terminó sin bucle, o no se pudo abrir) avisa cuándo terminó el
talkback (canal 2); `ResponseAudiometry.talkback_termino` contesta tras una
pausa de 0,4 a 0,9 s, con los niveles que estén sonando en ese momento. Una
instrucción nueva antes de que termine reemplaza la pregunta pendiente.


## Enmascaramiento con cualquier canal y preguntas que se contestan (2026-10-30)

Avisaron del laboratorio que con el ruido en el canal 0 y el tono en el
canal 1 el paciente no respondía. `response_aerea_w_msk` y
`response_osea_w_msk` sacaban el oído estudiado de `output[0]` (el canal 0
se suponía el del tono): con el ruido ahí buscaban el ruido en el oído del
tono, no lo encontraban y salían sin decidir. El panel de depuración sí lo
calculaba por el tono y decía "lo está oyendo".

- **Un solo motor de umbrales** (`response_umbral`) para las cuatro
  instrucciones de umbral: el tono es el canal con Tono o FM, el ruido el que
  llega al otro oído, la vía la del transductor del tono. El paciente
  responde a lo que suena, no a la instrucción que el alumno pensaba dar:
  "Colocar fonos" con ruido puesto también enmascara.
- **Ruido en el mismo oído del tono:** no enmascara el otro (la sombra
  sigue) y tapa el tono ahí mismo hasta su nivel efectivo (dial − CE). Antes
  la mano no se movía.
- **Simultáneo y campo libre:** el tono llega a los dos oídos y contesta el
  mejor; no hay oído estudiado. Simultáneo se guarda en `audio['sim']` (el
  `output` sigue siendo 0/1 para el resto del código). Deterioro tonal y SISI
  no se administran así: no dan resultado.
- **Las preguntas no reemplazan la instrucción** (`_instruccion` las salta;
  la lista sale de `comandos_voz.PREGUNTAS`). Antes, tras "¿Me escucha?" el
  paciente dejaba de responder a los tonos. Ahora se contestan al terminar el
  talkback, con lo que suena o con lo último que sonó:
  ¿Me escucha? (sí, o calla si no oye el talkback), ¿Le molesta / está muy
  fuerte mi voz? (contra el LDL de 500-2000 Hz del oído más sensible; "muy
  fuerte" desde 10 dB antes), ¿Lo dejó de escuchar?, ¿En qué oído? (por el
  camino con más nivel de sensación: sin enmascarar delata la sombra),
  ¿Le molestó o solo fuerte? (LDL a esa frecuencia) y ¿Escucha pero no
  entiende? (detecta pero está bajo el SRT).
- **Talkback en dB:** el dial no está calibrado; cada marca se toma como
  5 dB HL (`TALKBACK_DB_POR_MARCA`). Solo decide si oye las preguntas: las
  instrucciones se siguen igual.
- **"Solo si molesta"** levanta la mano al llegar al LDL (antes no hacía
  nada); "Pitos fuertes" lo sigue diciendo.
- **LDL hablado:** subir el tono sostenido hasta el LDL ahora lo hace decir
  "molesta" (antes solo al presionar). Lo dice una vez por nivel
  (`LDL_REPITE_S`): en pulsado lo repetía en cada pulso y el audio se cortaba
  solo; lo vuelve a decir con otro nivel, oído o frecuencia, o tras 3 s sin
  que el tono le moleste.
- **El talkback ya no corta los canales** (`players.stop(2)` en vez de
  `stop_all`): apagaba el ruido sin que el equipo ni el motor se enteraran.
- **Mover una perilla con el estímulo sonando recalcula** la mano en las
  instrucciones de umbral, SDT y "solo si molesta".
- **Logo:** al presionar el estímulo de habla los cuatro ruidos cuentan como
  enmascarante (antes solo Speech Noise) y viaja el tipo de ruido.
- `tests/test_masking_tonal.py` tenía `unittest.main()` a mitad de archivo:
  dos clases nunca corrían como script. Va al final.

## Un bebé no hace audiometría ni acumetría (2026-10-31)

Pedido del docente: los bebés no hablan; si el alumno los pasa a
audiometría hay que avisar de lo absurdo y no permitirlo.

- **Corte en 3 años** (`no_realizable.EDAD_MINIMA`): la audiometría del
  simulador pide levantar la mano o repetir palabras, y la acumetría decir
  dónde suena el diapasón. Antes de los 3 años la audición conductual se
  mide con otras técnicas que LabSim no simula. Sin edad en el caso no se
  bloquea nada.
- **El aviso va en lugar del equipo**, en el audiómetro (con sus comandos y
  listas) y en la acumetría: "El paciente tiene 8 meses. Un bebé no levanta
  la mano ni repite palabras ni dice dónde escucha un sonido: la audiometría
  no se puede realizar." La edad se dice como se dice de un bebé (horas de
  vida, días, meses), con `edad_horas` del caso. El audiómetro escondido
  suelta las teclas y no suena.
- **El intento queda registrado** (`audio_no_realizable`, una vez por caso al
  abrir el audiómetro): el docente ve que se intentó. No cuenta como falta en
  los indicadores.
- **Voces del paciente por sexo:** `voz_del_paciente` leía `gender` 0 como
  mujer; en el caso 0 es hombre y 1 mujer (formulario y demás módulos). Las
  mujeres contestaban con voz de hombre desde que las voces se eligen por
  sexo.

## Impedanciómetro en una sola ventana, con instrucciones al paciente (2026-10-31)

Pedido: el impedanciómetro no tenía instrucciones; pegarlas a la izquierda
como en el audiómetro y dejar la derecha libre (ahí irá la cabeza del
paciente para ponerle la sonda).

- **Mismo reparto 1:3:1** que el audiómetro, ahora en `core/reparto.py`
  (Reparto + Escalado), que usan los dos. `Layout.php` manda el Z a `'max'`
  y el cliente lo fuerza para el layout guardado. La columna derecha queda
  vacía a propósito.
- **Mismo panel que los comandos de voz** (`ComandosVoz` con sus frases,
  `impedanciometria/instrucciones.py`): preparar (explicar el examen,
  colocar sonda, fono contralateral), instrucciones (no hablar ni tragar,
  sonidos fuertes, sonido largo, trague tres veces / una vez) y preguntas.
  Cada una con la prueba en que se usa, incluidas las dos de la ETF
  (perforada e íntegra).
- **Sin talkback:** en la impedanciometría se le habla al paciente en el
  box, así que tocar la frase la dice (voz de edge-tts igual a la del
  talkback, `scripts/voces_comandos.py --z` → `resources/audio/comandos_z/`).
  Tocarla de nuevo la repite; Silencio corta.
- **Queda en el registro** (`z_instruccion`, con la clave y el oído): el
  docente ve si el alumno preparó al paciente antes de medir. Por ahora no
  cambia la curva: no instruir no mete artefactos.
- **Imprimir** guarda la pantalla que está a la vista con `grab()`: el
  `grabWindow(winId())` de antes sacaba el equipo de la escena escalada.

## Exámenes a pantalla completa, salvo acumetría y otoscopía (2026-10-31)

Pedido: todos los exámenes a pantalla completa menos acumetría y otoscopía.
Se suman a `'max'` en `Layout.php` el AABR y los que estaban en desarrollo
(EOAC, VNG, VHIT, POS, rinoscopía, olfatometría, prick, CPAP); el cliente los
fuerza igual para el layout guardado sin red. Acumetría y otoscopía siguen
como ventana: se usan encima de otro equipo. Las ventanas full son
excluyentes entre sí (abrir una esconde la otra), igual que antes.

## Ventana activa en la barra, como en el Mac (2026-10-31)

Pedido: con casi todo a pantalla completa, la barra propia de cada examen
(nombre y ✕) sobraba, y "Cerrar ventanas" también.

- **Los exámenes full no tienen barra propia** (`ui_helpers.create_sub_window`
  la esconde): no se mueven, así que solo ocupaba alto.
- **Nombre de la ventana activa y su ✕** en la barra de módulos, donde
  estaba "Cerrar ventanas" (que se quita): una pieza con la forma de los
  botones de la barra, la ✕ gris adentro a la derecha. Un círculo rojo
  aparte se probó y no iba con el diseño. Sigue al foco: si hay una ventana
  normal encima de un examen (acumetría, agenda, chat), manda esa; al
  cerrarla vuelve el examen. `MdiArea.ventanas_cambiaron` avisa de cada
  show/hide/foco. El ingreso no cuenta.
- **Configuración sube a la barra morada**, entre el nombre del usuario y
  Cerrar sesión: solo el engranaje, sin borde (como min/max/cerrar). Aparece con la sesión, como antes.
- Las ventanas normales conservan su barra: se arrastran desde ahí.

## ASSR en la neuropatía auditiva: no sigue al audiograma (2026-11-05)

Pedido al armar un caso de ANSD en un prematuro con hiperbilirrubinemia: el
ASSR sacaba su umbral del audiograma también en la neuropatía, así que
"predecía" la audición, que es lo contrario de lo que hay que enseñar.

- **El patrón lo decide el bloque `neural` del ABR del oído** (`assr.neural_pattern`),
  solo si `type == 'neural'`, igual que el generador del ABR. Sin campo nuevo en
  el caso: el docente arma la ANSD una vez y el ABR y el ASSR quedan coherentes.
- **Bloqueo total (ANSD):** el ASSR falta (35 %) o aparece a 80-105 dB HL,
  sorteado por oído y portadora con semilla del caso, sin relación con el
  audiograma (Rance 1999, 2005). Línea a la mitad de amplitud.
- **Desincronía alta con ondas:** falta (15 %) o 70-100 dB HL, línea al 70 %.
- **Bloqueo proximal (solo onda I):** sin ASSR: el 80 Hz es del tronco.
- **Retrococleares sin desincronía alta** (schwannoma, etc.): sin cambio.
- Nunca por debajo de lo que la cóclea oye: un oído muerto no da ASSR.
- El docente sigue viendo el audiograma real en el panel: el contraste entre
  ese audiograma y el ASSR es la lección.

## Intentos de práctica huérfanos al quitar el paciente (2026-11-05)

Laura Pérez quedó trabada: tenía abierto un intento de Benjamín Alonso
(caso 35, `practice_cases` 6) y ese paciente se había quitado de la práctica.
El intento seguía 'atendiendo', ya no salía en ninguna lista y no había cómo
evolucionarlo. Se cerró a mano por la consola (atenciones 287 y 97, con nota
"Cerrada por el docente"). Al cerrar así no corre la evaluación OIRS.
Arreglo:

- **Backend:** `Practica::cerrarIntentosSinSalida()` cierra los intentos
  'atendiendo' de pacientes que ya no salen en ninguna lista (quitados, en
  carpeta borrada, ficha archivada, o de la práctica vieja `practice_cases`,
  que ya no se lista) con la nota "Cerrada sola: …". Corre sola, sin que
  nadie lance una limpieza: al iniciar sesión, solo para ese alumno
  (`Auth::issueTokenFor`, junto a la purga de tokens vencidos; si falla, el
  login sigue), y para todos al quitar un paciente o archivar fichas. No desde
  un endpoint de lectura.
- **App:** el aviso "Tienes a X en atención" trae el botón Cerrar/Evolucionar,
  que abre la evolución de esa atención aunque su fila no esté en ninguna
  lista.
- Quedaban tres más abiertos en prod (atenciones 231, 286, 288, de la práctica
  vieja): se cierran solos cuando esos alumnos vuelvan a entrar.

## Las citas del curso no entregan los exámenes previos (2026-11-05)

Práctico de lactantes (casos 163/164): los alumnos le pidieron los exámenes
a la mamá, ella dijo "sí, tome" y en la ficha no apareció nada. La entrega por
chat (`[ENTREGA: …]`, `LlmConfig::historiaPrevia`, `ficha.examenes_que_trae`)
estaba hecha solo para la práctica libre: en una cita del curso `trae` va
vacío y las hojas solo existen para los casos del libro. El modelo igual lo
"entrega" con palabras porque la historia clínica cuenta el tamizaje. La
entrega es para todas las citas, también las del curso.

- **Solo entrega lo que marca el docente** (case_create, pestaña Paciente,
  "Exámenes que trae": días antes, nombre del examen, resultado OD/OI). Se
  guarda en `cases.data['examenes_previos']` (`ExamenesPrevios.php`). Nada se
  deriva de la historia: si no, un lactante "entregaría" la audiometría que
  viene a hacerse.
- **Lo que el paciente sabe y no está marcado, no lo trajo**: el prompt
  (`LlmConfig::historiaPrevia`) le dice que conteste eso, y sin nada marcado,
  que no trae ningún papel. Esto vale apenas se sube el backend, aunque la app
  sea la anterior.
- **La hoja** la dibuja la app (`ficha.tarjeta_previo`): el nombre y el
  resultado de cada oído, como la tarjeta de tamizaje del libro. Se escribe en
  `resources/local_cache/previos/<caso>/<n>.svg` y se abre con un enlace
  `previodoc:`. Sale en la ficha en su día, "Informe no adjunto" hasta que lo
  entrega. El backend suma los nombres a `trae` aunque la app no los mande.
- En la práctica libre siguen además las hojas del libro.

## El paciente llega despierto: hay que pedir que lo duerman (2026-11-05)

Pedido: a la mamá o al acompañante hay que decirle que haga dormir al bebé, y
al niño o adulto que se duerma, para que baje la actividad cerebral en los
potenciales.

- **Llega despierto** (`abr/vigilia.py`). Despierto, el ruido por barrido se
  multiplica y el paciente se mueve más (inquietud mínima): bebé (<3 años)
  ×3 y 0,8; niño ×2 y 0,45; desde los 13 años ×1,5 y 0,2. SIN FUENTE numérica:
  órdenes de magnitud para que se note en el monitor, el FSP y el residual.
- **Dormido queda el ruido que declara el caso**: los casos no cambian,
  cambia el punto de partida.
- **Se pide en el chat.** El prompt (`LlmConfig::sueno`) dice que llega
  despierto y que, si el alumno lo pide, quien lo tiene a cargo lo duerme
  (bebé) o el paciente se relaja y trata de dormir; la respuesta termina con
  `[DUERME]`, el backend la saca del texto y responde `duerme: true`. Sin que
  lo pidan no se duerme.
- **Lo usan** ABR, ECochG, AABR (por ABR_Curve), ASSR y el monitor de EEG. Los
  corticales no: su estado lo fija el docente en el bloque Central.
- **Sin chat** (sin cuenta o curso sin el módulo) llega dormido, como los
  informes que trae: no hay a quién pedírselo.
- Atención nueva o retomada: vuelve a llegar despierto. Queda en el registro
  (`paciente_duerme`).

## ASSR: tiempo máximo por nivel y audiograma con valores (2026-11-05)

En el práctico de lactantes (163/164) el ASSR no concluía nada: el ruido de un
lactante (15-25 nV) nunca bajaba de `NOISE_CRITERION_NV` (12), cada nivel
quedaba "en curso" y el registro entero (1500 épocas) se gastaba en el primer
escalón; los umbrales estaban a 80-115 dB. Y el audiograma estimado no tenía
números.

- **Tiempo máximo por nivel** (`MAX_RUN_EPOCHS` = 360, ~6 min): si no hubo
  respuesta y el ruido no llegó al criterio, el nivel se cierra como
  "sin respuesta (tiempo máx.)", como un equipo clínico. Tope del registro
  entero a 6000 épocas.
- **Termina** también la portadora que no responde ni al máximo (o responde
  al mínimo): un oído sin ASSR no dejaba terminar nunca el automático.
- **Ruido de fondo** `NOISE_UV` 0,30 → 0,18 µV: con 0,30 un lactante seguía en
  26 nV a los 6 minutos. Con 0,18 queda en ~8-15 nV, lo esperable en un
  registro dormido (5-10 nV a los 3-5 minutos, según Picton y John de memoria:
  falta verificarlo en la fuente).
- **Reclutamiento**: la constante de crecimiento de la amplitud se divide por
  1 + (umbral fisiológico − 25) / 40 (~11 dB con umbral 90). SIN FUENTE
  numérica; sin esto, con pérdida severa solo respondía 20-40 dB arriba.
- Con eso el 164 da OI 75-90 eHL (conductual 75-85) y OD 95-110 (100-110); el
  163 (ANSD) responde solo a 110 en el OD y nada en el OI.
- El oído sordo puede "responder" a ≥90 dB por **cruce al oído sano**: es
  fisiológico y ahora se alcanza (antes el registro no llegaba).
- **Audiograma con valores**: el número eHL al lado de cada símbolo, "NR" con
  el nivel donde no respondió, y una tabla OD/OI × frecuencia debajo.

## Historial de quién usó cada equipo (2026-11-05)

Pedido tras un robo en el laboratorio: no había forma de saber quién usó qué
PC. `app_equipos` guarda solo el último usuario de cada equipo (INSERT OR
REPLACE) y los registros de acciones dicen quién estuvo y a qué hora, pero no
en qué equipo.

- **`app_equipos_ingresos`**: una fila por cada inicio de sesión en la app,
  con el id del equipo, su nombre (copia: `app_equipos` lo olvida a los 180
  días), el usuario, la IP y la hora. La escribe `Equipos::registrar` en el
  mismo login que ya anotaba el equipo; se crea sola igual que `app_equipos`.
  Se guarda un año (`Equipos::GUARDAR_DIAS`).
- **Panel**: Versiones de la app → "Quién usó cada equipo", por día. "Hasta"
  es el siguiente ingreso en el mismo equipo; sin él, la persona pudo seguir
  hasta cerrar la app (no hay registro del cierre por equipo).
- Sin cambio en la app: ya manda el equipo al iniciar sesión. Empieza a
  contar cuando se sube el backend; lo de antes no se puede reconstruir.

## Fonos de inserción en la cabeza de electrodos (2026-11-05)

El alumno pone los fonos de inserción en la pestaña Electrodos, sobre la
misma cabeza giratoria (`core/cabeza_electrodos.py`). No se volvió a
fotografiar la cabeza en labyrinthus3d: los fonos se dibujan encima, con
puntos 3D proyectados en cada cuadro como los electrodos (espuma en el
conducto, tubo detrás del lóbulo, caja del transductor colgando). Así se
ponen y se sacan; en las fotos quedarían fijos.

- **Canal = color, oído = donde quedó.** El rojo es el canal OD del equipo
  y el azul el OI. Lo que sale por un canal llega al oído donde quedó ese
  fono: cruzados, la curva rotulada "OD" es la del oído izquierdo (con la
  referencia ipsi de ese lado). Sin fono en el canal no llega sonido: se
  trata como el tubo pinzado (queda el artefacto, no la respuesta).
- **Espuma.** Se mantiene apretado *Comprimir* (2 s para enrollarla) y se
  hace clic en el conducto antes de que se expanda (10 s suelta). Enrollada
  al menos 70 % entra al fondo; si no, queda a medio meter, se dibuja
  asomando y pierde 10 dB. Cifras de trabajo, no de una norma
  (`COMPRIMIR_S`, `EXPANDE_S`, `PROFUNDA_MIN`, `PERDIDA_*`).
- **Olivas.** Adulto o infantil. Infantil en un conducto de adulto (13 años
  o más) no sella: −10 dB. **Oliva de adulto a un bebé** (menos de 3 años,
  `vigilia.es_bebe`): no entra, sale el aviso "¡El bebé está llorando!"
  (no modal) y el bebé se despierta (`vigilia.despertar`): hay que volver a
  pedir que lo duerman.
- **Enmascaramiento.** Sale por el otro canal: sin ese fono puesto no llega
  (también anula el offset relativo de Parámetros avanzados). Con vibrador o
  supraaural el estímulo no pasa por los fonos, pero el ruido sí.
- Se aplica en `AbrMainWindow._por_los_fonos` a ABR, ECochG y corticales; el
  setting de la ventana no se toca, así que la curva se rotula con lo que el
  alumno pidió. Viaja en `montaje_estado` (retomar) y en el informe
  (`fonos`); los errores van a `preparacion_errores`.
- Registro: `abr_fono_comprimir/poner/sacar/oliva/llanto` en action_logs,
  con rótulos en `Metrics::ACTION_LABELS` y el prefijo `abr_` en
  `AlumnoIndicadores::EQUIPOS`.
- Queda fuera por ahora: el ASSR no mira los fonos (estimula los dos oídos
  a la vez y su registro arma los canales por su cuenta); la profundidad no
  cambia la atenuación interaural.

## Paciente del chat: lo que no le toca al tecnólogo y calmar al difícil (2026-11-05)

El paciente simulado exigía su diagnóstico y no aceptaba que el alumno, por
ser tecnólogo y no médico, no se lo puede dar, por bien que se lo
explicara. Uno molesto seguía molesto hiciera lo que hiciera el alumno, y la
OIRS dejaba sugerencia de mejora en los dos casos.

- `LlmConfig::rolDelEstudiante()` (paciente solo y sala) se agrega en
  `llm_chat.php` después del bloque del sueño. Si el alumno explica con
  respeto que el diagnóstico, la interpretación o el tratamiento los da el
  médico y qué viene después, el paciente lo acepta: puede insistir una vez
  o quedarse con la duda, pero no se enoja. Molesta solo si se lo niegan
  seco. Un paciente molesto o ansioso se calma de a poco si lo escuchan y le
  explican, y sigue igual o peor si lo apuran.
- `LlmConfig::OIRS_ROL` se agrega al prompt de la OIRS. Declinar con respeto
  y derivar al médico es la conducta correcta y no es motivo; bien hecho
  cuenta para felicitación. Con un paciente difícil se juzga lo que hizo el
  estudiante, no el ánimo con que llegó.
- Los dos van fuera de la plantilla, como `OIRS_TONO` e `historiaPrevia`:
  las plantillas propias de los cursos también los llevan.

## El docente no prepara la cabeza; estándar del ABR (2026-11-05)

El ASSR "no hacía nada" con el admin: sin electrodos puestos no entra
ninguna época. Preparar la piel, poner electrodos y fonos es lo que se
evalúa al alumno, no al docente que prueba un caso.

- Docente/admin (`es_docente`, 777/555): paciente nuevo abre en el equipo
  (no en Electrodos) con el montaje de rutina hecho
  (`AbrMainWindow.montaje_docente`: piel preparada, Cz-mastoides-Fpz y los
  fonos enrollados cada uno en su oído; activo en el conducto para el
  ECochG). Se rehace al cambiar de prueba. El alumno sigue igual.
- `STANDARD_SETUP['ABR']` no existía: el docente encontraba el ABR con la
  banda 3,3-1000 Hz del alumno y el rechazo descartaba el 70 %. Ahora toma
  los valores del protocolo ABR (click alternado 80 dB, 21,1/s,
  100-3000 Hz, 2000 promediaciones) y se aplica también al abrir el
  paciente, no solo al cambiar de prueba.
- Bebé despierto (sin pedir que lo duerman): registra igual, con más ruido
  (ABR ~200 nV y la mitad de los barridos rechazados, la respuesta no
  asoma). Dormido baja a ~40 nV y aparece. Ya lo hacía `abr/vigilia.py`;
  lo que lo tapaba era la banda.

## Los exámenes que trae el paciente son informes firmados (2026-11-05)

Las hojas que entrega el paciente eran solo el gráfico (las del libro) o
"Pasa/Refiere" por oído (las que marca el docente). Un informe real trae
quién lo hizo y qué concluyó.

- `core/informe_previo.py` arma el informe: título del examen, servicio,
  paciente (nombre, edad, RUT con dígito verificador y, en las del docente,
  la fecha del examen), el gráfico, la conclusión y la firma.
- **Firma:** un tecnólogo médico inventado de una lista de 12, fijo por
  paciente y examen (`stable_seed`).
- **Conclusión:** describe hallazgos, no recomienda conductas. Sale de lo
  mismo que dibuja la hoja:
  - audiometría: grado BIAP del backend (normal hasta 20, leve 21-40,
    moderada 41-70, severa 71-90, profunda 91+) en 500-1k-2k-4k; tipo por el
    gap (15 dB o más: de conducción con óseo hasta 20, si no mixta); descenso
    en agudos si el promedio es normal y algo sobre 25 dB desde 3 kHz;
    discriminación máxima (UMD);
  - impedanciometría: la curva que dibuja la hoja (con la sonda usada) y los
    reflejos ipsi y contra por sonda, 500-4000 Hz; NR si no se puede;
  - EOA: el `overall_pass` del generador de TEOAE y DPOAE;
  - PEATC: hasta qué nivel registrado se ve la onda V (el umbral del caso
    contra los niveles de la hoja) e intervalos según el patrón neural;
  - ECochG: razón PS/PA contra el límite timpánico (0,40);
  - VEMP: presencia, amplitud P-N y razón de asimetría, sin juicio (no hay
    límite en el módulo: lo decide quien informa);
  - corticales: los componentes que la hoja rotula, en el canal de lectura.
- Las tarjetas del docente aceptan una **conclusión escrita** por él
  (campo opcional en el formulario del caso, `examenes_previos[].conclusion`);
  vacía, se dice el resultado de cada oído.
- `scripts/libro/previos.py` regenera las hojas del libro con el marco.
  **Hallazgo:** las hojas de PEATC y corticales del libro salían planas desde
  el 28-10 (el motor del libro abre el ABR sin electrodos). `previos.py`
  pone el montaje de rutina envolviendo `_ventana` del motor; al libro se le
  dejó el aviso en `pendientes_urgentes.md` (punto 9).
- Las hojas del libro no llevan fecha: se dibujan una vez, sin la cita.
- Bug de `previos.py` corregido: la corrida completa cortaba después de la
  primera ficha (`if indice and not solo: break`, pensado para
  `--solo-historia`), y el índice quedaba con 5 hojas.
- **Velocidad (`previos.py`):** el PEATC tardaba ~17 s por hoja porque el
  motor promedia "en vivo" (86 pasos por registro, 688 por hoja) y solo
  usa la curva final. Las semillas del ruido son por captura: con un paso
  (`fake_averages` = 1) la curva sale idéntica (y, réplica, A/B y ondas,
  comparado en la ficha 34) en 0,8 s. Además es incremental: cada hoja
  guarda en `previos_huellas.json` la huella del caso, la figura y el
  código del que depende su examen (tocar `src/abr` rehace solo los
  potenciales); `--todo` fuerza todo.

## Volver a empezar el montaje y el ASSR que quedaba andando (2026-11-05)

- **Volver a empezar** (TODO 78 hecho): botón en la pestaña Electrodos
  (piel nueva, sin electrodos ni fonos, con confirmación) y "Reiniciar
  montaje" por alumno en el panel de la cita. El del panel suma uno a
  `attendances.montaje_reinicio` (columna nueva: "Aplicar schema", nunca
  desde un endpoint; sin ella el panel avisa). Llega con el sync
  (`SELECT *`), `helpers.reinicio_montaje` la lee y
  `AbrMainWindow.reinicio_docente` la aplica una vez por pedido (lo
  aplicado viaja con el montaje, no se repite al reabrir). Lo mal hecho
  antes no se pierde: queda en los errores de la preparación más
  `("montaje_reiniciado", origen)`, y `abr_montaje_reinicio` en action_logs.
  Al docente no le aplica (su montaje se pone solo).
- El botón del alumno se activa solo **después de intentarlo**: haber
  medido con electrodos puestos (`MontajeElectrodos.intento`, se vuelve a
  exigir tras cada reinicio). **A la tercera vez** que lo presiona
  (`INTENTOS_ASISTIDO`; el reinicio del docente no cuenta) el montaje se lo
  dejamos puesto con la piel bien preparada, la menor impedancia
  (`de_libro` sin fonos, con el activo de la prueba: `cae_der` en el
  ECochG), para que pueda seguir. Los fonos los pone él. Queda como
  `("montaje_asistido", 3)` en los errores y `abr_montaje_asistido` en
  action_logs.
- **ASSR "andando para siempre":** al retomar la atención el ASSR vuelve
  como registro guardado de solo lectura (no trae las épocas, no se puede
  continuar) e Iniciar dejaba el timer corriendo sin entrar nada; lo mismo
  con un registro que llegó al tope de épocas. Ahora Iniciar pregunta si
  empezar uno nuevo (reemplaza al anterior en el informe); con "no" queda
  detenido. La captura tampoco sigue corriendo si el registro no avanza.

## ASSR: ficha de umbrales en vez de Latencia/Intensidad (2026-11-05)

En el ASSR no hay latencias: la pestaña Latencia/Intensidad mostraba la
ficha del ABR. Con el ASSR se llama **Umbrales** y muestra
`abr/AssrResumen.py`, como la figura del libro (`fig_assr.py`): la grilla
de detección por oído, portadora y nivel (verde con su p, gris ausente,
naranja no concluyente, borde en el umbral) y el audiograma por oído con el
umbral del ASSR (dB nHL, cuadrado vacío) y el estimado (dB eHL, lleno y con
línea). **Sin la audiometría del caso**: es lo que el alumno estima. Sale
del registro del panel, vivo o guardado, y se actualiza mientras registra.

## Caídas del 2026-11-05: filtro del MDI y GC fuera del hilo de Qt (2026-11-05)

Tickets 33-43 del primer práctico con r92e21323/r8a9866e2. Cinco caídas
reales (33, 34, 35, 36, 43); 37-42 son equipos que se apagaron sin cerrar
LabSim (última línea ~11:05-12:56, siguiente arranque 14:04, sin traza).

- **`MdiArea.eventFilter` en Python (b7aabcaf) era la causa principal.**
  QMdiArea se instala como filtro de sus subventanas: al sobrescribirlo,
  todo evento de cada subventana pasaba por Python, también mientras Qt la
  destruía (ChildRemoved, Leave, Destroy). PySide armaba envolturas para
  objetos a medio borrar: el registro mostraba
  `eventFilter(QWidgetItem, QChildEvent)` y minutos después la app caía en
  `BindingManager::unregisterWrapper` desde cualquier otro lado (ASSR
  `PlotItem.clear`, que borra y crea ítems en cada tick, es donde más se
  nota). Ahora no se sobrescribe: un `_VigiaSubventanas` aparte mira
  Show/Hide y se suelta al llegar el `DeferredDelete`, que Qt entrega
  antes de destruir.
- **GC solo en el hilo de la ventana (`core/recolector.py`).** Python
  recolecta en el hilo que esté pidiendo memoria; el ticket 33 cayó con el
  GC corriendo en el hilo `tiempos` borrando objetos de PySide. Se apaga el
  automático y un QTimer recolecta cada 500 ms si pasó el umbral, y
  completo cada 5 min.
- El ticket 34 (abort en `malloc` en `AbrDetailAllCurves`) es heap ya
  corrupto: mismo origen probable, sin arreglo propio.

## MDI sin ningún filtro de eventos en Python (2026-11-05)

Auditoría de `core/h_win.py` tras los tickets 33-43. El `_VigiaSubventanas`
de ab6c94dc seguía siendo un eventFilter en Python: todo evento de cada
subventana pasaba por Python, y solo se soltaba si la subventana moría por
`deleteLater` (al salir o al borrarse el MDI quedaba puesto durante la
destrucción; las sacadas en el logout lo conservaban hasta su
`DeferredDelete`). Ahora el MDI escucha `FrameSubMdi.visibility_changed`
(su showEvent/hideEvent, que ya existía) y `removeSubWindow` avisa solo.
Sin filtro no hace falta `_soltar_filtros` ni `aboutToQuit`.

De la misma pasada:
- `MoveWin` guarda la ventana con weakref: barra → MoveWin → FrameSubMdi →
  barra era un ciclo que dejaba vivo el módulo entero hasta el GC.
- El arrastre mira el botón izquierdo de verdad (antes se comparaba con la
  constante `Qt.MouseButton.LeftButton`, siempre verdadera).
- `QTimer.singleShot` con el MDI de contexto: si muere antes, Qt no llama.
- `keep_inside` nunca deja la barra fuera (`max(…, 0)`) y devuelve tamaño y
  mínimo cuando el MDI vuelve a crecer, salvo que el usuario la haya
  redimensionado entretanto.
- La marca de agua se carga y escala una vez, no en cada pintado.

El ASSR (`AssrPanel`), donde terminaron 35 y 43, se arregló aparte: ver
la sección que sigue.

## ASSR: los gráficos se reutilizan, no se borran en cada tick (2026-11-05)

`AssrPanel` hacía `PlotItem.clear()` en sus cuatro gráficos y volvía a
crear textos, líneas, regiones y puntos en cada tick del registro. Las
caídas de los tickets 35 y 43 terminaron ahí (`unregisterWrapper` al
destruir un QGraphicsItem). No se sabe si el ASSR caía solo o era donde se
notaba el daño del eventFilter del MDI; se arregló preventivo igual.

Ahora cada gráfico tiene una `_Capas`: los ítems se piden por su papel
(`'espectro'`, `('valor', 'OD')`…), se crean la primera vez y después solo
se les cambian datos y estilo; lo que no se usó en la pasada queda
escondido. Ningún ítem se borra mientras viva el panel. El orden de dibujo
se fija con el Z (lo tomado después, encima), para que se vea igual que
antes: las cinco imágenes (panel y los cuatro JPEG del informe) salen
idénticas píxel a píxel a las del código anterior. Los gráficos que se
arman aparte al exportar usan unas `_Capas` de un solo uso.

## Teclas del audiómetro en la ventana nativa, y timers con contexto (2026-11-05)

Búsqueda de puntos débiles del mismo tipo que las caídas del MDI.

- **El filtro de teclas del audiómetro estaba en QApplication**: mientras
  el audiómetro estaba abierto (casi todo el práctico), cada evento de cada
  objeto de la app pasaba por Python, también los de objetos a medio
  destruir. Ahora va en el QWindow de la ventana principal: ahí llega cada
  tecla antes de repartirse al widget con foco (así el audiómetro sigue
  teniendo prioridad aunque otra subventana tenga el foco), pero no el
  pintado, el layout ni la destrucción de cada widget. Como va dentro de la
  escena con zoom (core/reparto.py), se sube por la vista hasta la ventana.
  Se instala en la vuelta siguiente del bucle, no dentro del showEvent: el
  primer show llega en medio de `QGraphicsScene.addWidget` y preguntarle la
  escena al proxy ahí tumbaba la app. Efecto aparte, deseado: una tecla en
  un diálogo u otra ventana ya no mueve el audiómetro.
- **`QTimer.singleShot(ms, self.metodo)` no se cancela si el objeto
  muere** (comprobado con PySide 6.12: lo llama igual y da "already
  deleted"). Los timers de módulos que se destruyen al cerrar sesión llevan
  ahora el objeto de contexto (`singleShot(ms, self, ...)`): paneles OAE
  (chequeo de sonda), respuesta del paciente al talkback (contexto: el
  audiómetro), sesiones del ABR, olfatometría y rinometría. Los de main.py
  quedan sin contexto: la ventana principal vive toda la sesión.

Queda para conversar: el mouse de zurdos (core/mouse_zurdo.py) también es
un filtro sobre toda la app. Solo se usa en kiosko; la idea es invertir los
botones en el sistema operativo del kiosko y no simularlo dentro de LabSim.

## Mouse de zurdos: filtro en cada ventana nativa, no en la app (2026-11-05)

`core/mouse_zurdo.py` era un filtro sobre QApplication (todo evento de la
app por Python, como el del audiómetro). Ahora va en cada QWindow: invierte
el evento del sistema antes de que Qt lo reparta y se lo devuelve a la
misma ventana. A las ventanas que aparecen después (diálogos, menús, la
lista de un combo) se les pone al clic, al cambiar el foco y, de respaldo,
cada 500 ms. Por ahora queda así; invertir los botones en el sistema
operativo del kiosko quedó para más adelante (mucho trabajo).

Al probarlo con clics que entran por la ventana nativa (como los reales)
salieron dos bugs que ya estaban:
- **El menú contextual nunca salía con el izquierdo físico.** El filtro
  descartaba el menú que Qt genera (ya del botón invertido) y el propio no
  se armaba, porque el evento le llegaba a la ventana nativa y no a un
  widget. Los tests de antes mandaban el clic directo al widget y no lo
  veían. Ahora el menú lo genera Qt solo, del botón ya invertido.
- **Dentro de un diálogo abierto con un clic no se invertía nada**: la
  bandera de "estoy reenviando" quedaba puesta mientras el exec() del
  diálogo corría. Ahora el evento propio se reconoce por identidad.

## Capas comunes: CPAP y rinomanometría sin clear() por tick (2026-11-05)

`_Capas` del ASSR pasó a `core/capas.py` (`Capas`) y lo usan también:
- **Monitor del CPAP**: cada tic de 200 ms hacía clear() de sus cuatro
  gráficos y recreaba 8-9 ítems. Además la curva de SpO2 se recalculaba
  entera desde la hora 0 en cada tic; ahora se van agregando los tramos de
  30 s ya cerrados (el pasado no cambia: `_desaturar` solo escribe del
  segundo actual en adelante). Medido: de 10-25 ms por tic a 2-3,5 ms.
- **Curva presión-flujo de la rinomanometría**: se redibujaba entera en
  cada ciclo respiratorio (~3 s) mientras mide.

Las imágenes salen idénticas píxel a píxel a las de antes (CPAP a 0,5, 4 y
7,9 h y vacío; rinomanometría vacía, medida, con Broms y en vivo).

## Sesión perdida: el logout espera al bucle principal (2026-11-05)

El aviso de sesión vencida o cuenta bloqueada (401) llega por
`hilos.avisar`, que reparte en cualquier bucle de eventos, también dentro
del exec() de un diálogo o menú de un módulo. El logout de ahí destruía el
módulo mientras su código seguía esperando ese diálogo: exec() volvía con
0 y la línea siguiente daba "already deleted" (reproducido en una prueba;
con código de Qt o pyqtgraph debajo puede ser segfault).

Ahora `_sesion_perdida` primero cierra los menús y diálogos abiertos y, si
todavía está dentro de un bucle anidado (`QThread.loopLevel() > 1`),
reintenta a los 100 ms; varios 401 seguidos dejan un solo reintento. El
aviso y el logout corren siempre desde el bucle principal, con el código
del módulo ya terminado. Tests: tests/test_sesion_perdida_bucle.py.

## Mouse de zurdos en el servidor X del kiosko (2026-11-05)

Los kioskos corren X11 + Openbox (repo archcraft-postinstall), así que la
inversión se hace donde corresponde: en el servidor X, con Xlib
(`XSetPointerMapping` por ctypes) intercambiando los botones 1 y 3. LabSim
ya no toca ningún evento del mouse en el kiosko.

- Se pone al entrar un alumno zurdo y se saca al cerrar su sesión
  (preferencias().limpiar() → aplicar) y al salir de LabSim (aboutToQuit).
- Si LabSim se cae con el mapeo puesto, al volver a abrir lo corrige: en el
  kiosko, sin zurdo logueado, 1 y 3 invertidos solo pueden ser nuestros. Y
  al reiniciar el equipo X arranca de nuevo.
- Fuera del kiosko no se toca el servidor X (un zurdo ya lo tiene en su
  sistema). Sin X11 (Wayland, Windows, pruebas) queda el filtro en cada
  ventana nativa.
- Si hay un botón apretado X responde "ocupado": se reintenta cada 200 ms.
- libX11 se carga del dist (va empaquetada) o por su nombre, ya cargada por
  Qt en xcb; nunca con find_library, que traería la del sistema (build
  encapsulado). No hace falta ningún paquete nuevo en el kiosko.

Probado de punta a punta en un Xvfb propio con clics "físicos" de XTest: el
izquierdo físico no aprieta el botón, el derecho sí, y al cerrar la sesión
el mapeo vuelve a 1 2 3 (tests/test_mouse_zurdo_x11.py).

## Otoscopía y diapasones: una ventana, con frases al paciente (2026-11-06)

- **Una sola ventana a pantalla completa** con dos pestañas, Otoscopía y
  Diapasones (`audiometria/ventana_ot_ac.py`), y un solo botón "OT/AC" con
  los dos íconos. Se arma en la app: `Layout.php` sigue mandando OT y AC
  por separado, así las versiones anteriores no pierden sus botones. Cada
  pestaña aparece si el curso tiene su módulo; la ventana se abre con
  cualquiera de los dos (`ui_helpers.VENTANA_DE`).
- **Frases al paciente como en el impedanciómetro** (`frases_habladas.py`,
  el panel de los comandos de voz sin talkback): se dicen al tocarlas, con
  audio de la misma voz (`scripts/voces_comandos.py --ac / --ot`), y quedan
  en el registro (`ac_instruccion`, `ac_pregunta`, `ot_instruccion`).
- **Diapasones: el paciente contesta lo que le instruyeron o preguntaron.**
  Sin instrucción, al sentir el diapasón dice "¿Y qué tengo que hacer?". Una
  instrucción vale para su prueba ("Compare dónde suena más fuerte" es del
  Rinne, "Dígame dónde lo escucha" del Weber, "Avíseme si lo escucha" de las
  dos) y queda vigente hasta otra; una pregunta se contesta y no la
  reemplaza, como en el audiómetro. El botón "Preguntar dónde lo escucha más
  fuerte" pasó a ser la pregunta del panel. El falso negativo sigue sonando
  igual que un negativo para el paciente.
- **Otoscopía sin preguntas por ahora**: el caso solo trae las fotos y un
  texto por fase; no dice si duele o molesta, y el paciente no contesta lo
  que el caso no sabe. Llegan con la otoscopía sobre la cabeza (tracción del
  pabellón, dolor si el caso lo marca).
- **Los botones de los diapasones no recibían el clic** desde el rediseño
  del 26-10 (un QWidget suelto de 640x480 encima del panel). Corregido, con
  `tests/test_controles_tapados.py`, que revisa en todas las ventanas qué
  widget recibe el clic en el centro de cada control.

### Sobre la cabeza (2026-11-06, misma tarde)

La cabeza de los electrodos al centro (`audiometria/cabeza_examen.py`,
subclase de `CabezaElectrodos`): los clics caen en la piel 3D y `zona()`
dice dónde quedó el diapasón (mastoides M1/M2, frente al pabellón cerca de
los CAE y lóbulos, línea media Nz/Fpz/Fz/Cz, a un lado de la línea media,
otro).

- **Diapasones** (`Acumetria.py` + `diapasones.py`): sin pestañas Rinne y
  Weber; la prueba la hace el alumno con dónde apoya el diapasón y lo que
  dice. Se golpea (sin golpear no suena) y se apaga solo. Cuánto lo oye
  cada vía sale del audiograma del caso (aire: ese oído; hueso: la mejor
  cóclea, así el falso negativo sale solo), ajustado al Rinne y Weber que
  marcó el docente, que mandan. "Avíseme cuando deje de escucharlo" avisa
  solo. Sin Rinne/Weber en el caso, el diapasón suena con armónicos (no se
  inventa una respuesta normal), como el otoscopio sin batería. Los
  niveles y la caída son del modelo, no de una norma.
- **Otoscopía como la rinoscopía** (`CabezaOtoscopia`), sin panel lateral:
  el mouse es el otoscopio; al llegar al conducto lo que se ve se levanta
  ahí mismo, en un disco que es la cabeza del otoscopio, con el mango hacia
  abajo y la nuca. Moverlo en un rango chico recorre todo el tímpano. El
  disco claro es entero con el espéculo de adulto y de la mitad del
  diámetro con el pediátrico (él, 2026-11-06). Arrastrar desde la oreja
  tira del pabellón (queda tirado con su flecha). Correcto: arriba y atrás;
  menores de 3 años, abajo y atrás. La tracción tiene tres niveles (ángulo
  con la dirección correcta y cuánto se tiró): buena (≤30° y ≥1 cm) se ve
  la membrana entera; regular (≤65° o débil) un anillo de pared tapa el
  borde; mala o ninguna, se ve sobre todo el contraconducto. La pared es
  siempre un anillo concéntrico, nunca una mancha en una esquina (él lo
  rechazó así). Queda en ot_traccion (calidad) y ot_otoscopio. El espéculo de adulto no entra antes de los 6
  años. No se le avisa al alumno si tiró bien: queda en ot_traccion /
  ot_otoscopio para la evaluación.

### Una sola pantalla y un informe de dos secciones (2026-11-06, noche)

- Otoscopía y diapasones comparten **una cabeza y una pantalla**
  (`ventana_ot_ac.py`): herramientas Girar / Traccionar / Otoscopio /
  Diapasón, un panel de frases con todas las instrucciones y preguntas, y
  un panel derecho con las secciones de los dos exámenes y la conversación.
  `Otoscopia` y `Acumetria` ya no arman pantalla: aportan sus secciones,
  su lógica y (Otoscopia) el informe; la ventana los conecta a la cabeza.
- **Informe**: pestaña con dos secciones, Otoscopía (por cuadrantes) y
  Diapasones (`AcumetriaInforme.py`): solo símbolos y flechas por
  diapasón, como en la ficha. Rinne: (+), (−) o FN (falso negativo, sin
  signo, como en CaseSheetPdf::rinne); Weber: flecha izquierda roja (OD),
  derecha azul (OI), las dos si no lateraliza.
- **Los diapasones van dentro del informe OTOSCOPIA** (`data.acumetria`), no
  en un tipo nuevo: la tabla reports tiene la lista de tipos en un CHECK y
  agregar uno es una migración en producción (ver la caída de informes del
  2026-10-08). El PDF del informe dibuja la sección
  (`ReportPdfBuilder::acumetriaBody`).


### El diapasón suena al golpearlo (2026-11-06)

- **Mismo apagado que la barra**: la fundamental (512 o 1024 Hz reales,
  `diapasones.HZ_REAL`) baja `CAIDA_DB_S` por segundo, lineal en dB como
  `vibracion()`, y el archivo dura `duracion_vibracion()` (46,7 s): se
  calla cuando la barra llega a 0. Se sintetiza con numpy
  (`audio_synth.diapason_file`), WAV mono cacheado en `_generated/`; el
  nombre lleva caída y duración, así que si cambia el modelo se rehace solo.
- **Tono de golpe**: un parcial a 6,25 veces la fundamental que se apaga en
  ~0,1 s, como el clang de un diapasón real; sin él sonaba a tono de
  audiómetro.
- **Lo oye el alumno**, no depende de dónde esté apoyado: lo que oye el
  paciente sigue saliendo del caso. Volver a golpear lo reinicia; tomar el
  otro diapasón o cambiar de paciente lo calla. Retirarlo de la cabeza no:
  sigue vibrando en la mano.

## Nariz y sueño: sin bloque del caso, el paciente es normal (2026-11-06)

Él: "en los pacientes que se crean y los del libro, si no tienen los datos
de nasal, prick test, polisomnografía, etc., todos son normales". Revierte la
regla del roadmap nasal ("sin datos del caso, el módulo no mide").

- **Dónde:** cada `desde_caso` (`nasal/sesion.py`, `olfatometria.py`,
  `prick.py`, `espirometria.py`, `sueno.py`) arma el bloque normal de
  `nasal/normales.py` cuando el caso no trae NASAL, OLFATO, PRICK, ESPIRO o
  SUENO, y lo pasa por el mismo `normaliza`. Cubre a la vez la rinoscopía,
  la rinomanometría, la rinometría, la olfatometría, el prick, la
  espirometría, la polisomnografía/poligrafía y el CPAP.
- **Qué es normal:** nariz = `modelo.paciente_normal()`; olfato = la media
  TDI del grupo de edad (Oleszkiewicz 2019) repartida T 24 %, D 36 %,
  I 40 %, igual en las dos narinas; prick = histamina 5 mm, ningún alérgeno,
  sin dermografismo ni fármaco; espirometría = el previsto GLI-2012 para
  edad, sexo y una talla mediana por edad (PEF = 2,4 × FEV1, sin
  broncodilatador ni tope); sueño = perfil personalizado con 1,5 eventos/h
  (IAH < 5), la misma noche para el mismo caso (`stable_seed`).
- **Bloque mal escrito = también normal.** Él: "el equipo no debe avisar
  errores de la base de datos, eso es en la base de datos". El bloque se
  valida al guardar el caso (CaseForm.php); si igual llega mal, el equipo
  mide el normal y el error queda solo en el log (`print`). Lo mismo con una
  edad que no es número (se usa 30). Sin caso (`data` None) no hay paciente:
  "Abre una atención".
- La regla de "sin datos reales no se genera nada" sigue valiendo para ABR
  y el resto: esto es solo nariz y sueño.
- Pruebas: `tests/test_nasal_normales.py`; las de cada ventana piden el
  normal sin bloque y con el bloque malo.

## Consola física: el equipo toma el foco al abrirse (2026-11-06)

Él: "los estudiantes entran al audiómetro, no se dan cuenta y no tienen por
qué saber lo del foco, y el audiómetro físico no responde" (también el
impedanciómetro). El controlador manda letras comunes (S, W, V, 1…) como un
teclado más: Qt no sabe de qué teclado vienen y las entrega al widget con
foco. Con el foco en un campo de texto, el audiómetro no las atiende y en el
Z el campo se come las letras de sus atajos.

- **El equipo toma el foco al mostrarse** (`core/reparto.Escalado.tomar_foco`):
  activa su subventana y se queda con el foco, salvo que ya lo tenga algo de
  esa misma ventana (el buscador de frases). Antes, como ventana de fondo,
  `raise_window` no la activaba si había otra encima.
- **El audiómetro solo cede las teclas a un campo que se está usando**
  (`Audiometer._escribiendo`): con foco, editable y en la subventana activa.
  Un campo que quedó con el foco en una ventana de atrás ya no las retiene.
- **El buscador de frases** (audiómetro y Z) toma el foco solo con clic y lo
  suelta al elegir con Enter.
- **El chat** ya no se lleva el foco al llegar la respuesta del paciente si
  el alumno está en otro lado (`ChatPaciente._enfocar_input`).
- Offscreen no se reprodujo el fallo de abrir el equipo, así que se hizo
  también el arreglo de fondo (él: "sí, hazlo"):

### El controlador se lee directo del dispositivo (2026-11-06)

`core/controlador_directo.py` abre los `/dev/input/event*` del controlador
(VID:PID 0483:5740, buscados con pyudev) y los toma en exclusiva
(`EVIOCGRAB`): X ya no recibe sus letras, que no se escriben en ningún
campo, y LabSim las manda al audiómetro o al Z que esté a la vista
(`_tecla_directa`), tenga el foco quien lo tenga. Siempre con el mapa del
firmware (`atajos.CONTROLADOR`). Lectura con `QSocketNotifier` en el hilo de
Qt, sin hilos. Sigue el enchufe con `keyboard_monitor` (reintenta unos
segundos: el nodo aparece después del aviso USB).

- **Permiso:** regla udev en archcraft-postinstall
  (`modules/70-kiosko.sh`, `70-labsim-controlador.rules`: `uaccess` +
  grupo `input`). Sin permiso, o fuera de Linux, no se abre y todo sigue
  por X como antes (los arreglos de foco de arriba siguen valiendo).
- Al cerrar o caerse la app el sistema suelta el dispositivo solo.
- Prueba: `tests/test_controlador_directo.py` (un pipe hace de dispositivo).
  Falta probarlo con el controlador real en un kiosko.
- Prueba: `tests/test_equipo_toma_foco.py`.

### Tinnitumetría en el audiómetro (2026-11-06)

Cierra el TODO 63. La técnica es la del libro (H06, Acufenometría), que
viene del protocolo del docente; queda como **T03** en
`Bibliografia::TECNICAS`.

- **Talkback:** cuatro instrucciones, una por parte (*Compare con su ruido*,
  *Igual de fuerte que su ruido*, *Hasta que no escuche su ruido*, *Un minuto
  de sonido*) y dos preguntas (*¿Cuál se parece más?*, *¿Cómo está su
  ruido?*). Audios con `scripts/voces_comandos.py` (examinador) y
  `scripts/voces_edge.py` (paciente: *el primero/segundo/tercero*, *no sé*,
  *igual que antes*, *ya no lo escucho*, *no escucho ningún ruido*).
- **El paciente** (`src/audiometria/acufeno.py`): en el tono compara lo que
  oyó desde la última pregunta (los tres últimos) y elige el más cercano en
  octavas; en la intensidad levanta la mano a su umbral + sonoridad; en el
  NME, cuando un ruido que cubre el acúfeno (NBN a media octava o menos, o
  banda ancha) llega al NME en cada oído donde suena; en la inhibición
  residual, tras un minuto sobre el NME en el oído del acúfeno y a una
  octava o menos, contesta según el caso y, pasado otro minuto, vuelve a
  "igual que antes" salvo que se mantenga. Sin acúfeno dice que no escucha
  ningún ruido. No confunde octavas: la verdad es la frecuencia del caso.
- **Paciente sano:** el fallo tiene que parecer el de un paciente real, no
  un equipo que no responde. Al terminar cualquiera de las cuatro
  instrucciones dice *"¿Qué ruido? Yo no tengo ningún ruido en los oídos"*
  (si se insiste, *"Yo no escucho ningún ruido"*); a *¿Cuál se parece más?*,
  *"No sé con qué compararlo..."*; la mano no sube. Va al registro como
  respuesta y el indicador lo deja como advertencia.
- **Datos del caso:** la ficha 10 suma sonoridad (dB SL), NME (dB SL),
  inhibición residual y si se mantiene. Vacío o *Auto* = la app los sortea
  fijos por caso (`stable_seed`), como el SOAE; así los casos que ya
  existían funcionan sin tocarlos. La app manda lo sorteado en
  `audio_caso_cargado` (`acufeno`) y el backend evalúa contra eso, sin
  repetir el sorteo en PHP.
- **Pulsátil y ocasional:** el paciente responde igual. El pulsátil no se
  iguala (lo marca el indicador); el ocasional se toma como presente el día
  del examen.
- **Indicador** (`AudiometriaTinnitus`, sección *Tinnitumetría* de la
  técnica, `CACHE_VERSION` 4): las cuatro partes, oído de comparación,
  tres frecuencias de partida, control de octava, intensidad desde bajo el
  umbral en pasos finos (≤ 2 dB, contando solo con el estímulo sonando) y en
  la frecuencia elegida, NME en el oído del acúfeno con NBN centrado o
  ruido blanco hasta que deja de oírlo, inhibición residual en el oído del
  acúfeno, a una octava, NME + 10 dB, bajo el LDL, un minuto, y dos
  preguntas (al apagar y al minuto). Si NME + 10 llega al LDL, la
  inhibición no se exige. Sin acúfeno, hacerla es una advertencia; con
  acúfeno no pulsátil, no hacerla es un paso sin cumplir. El T00 la
  reconoce por sus instrucciones.
- Lo que la técnica del docente hace distinto de la literatura está en
  `docs/observaciones_tecnicas.md` (T03).
- Pruebas: `tests/test_acufeno.py`,
  `labsim_backend/tests/test_audiometria_tinnitus.php`. Sin probar en la app
  real ni en el navegador.
- **Registro completo (después):** se agregaron `audio_cronometro` (iniciar,
  detener o borrar, con la marca que mostraba: mide el minuto de la
  inhibición y del deterioro tonal), `audio_paciente_dice` (toda frase del
  paciente: molesta, sí, el derecho...; antes solo quedaba la mano) y el
  volumen del talkback (en `audio_talkback_press` y en la foto del equipo).

## Asistente de procedimientos para la práctica deliberada (idea, 2026-11-09)

Idea del autor, sin diseñar. A veces el alumno no sabe cómo se hace un
procedimiento, por ejemplo un Fowler. En el práctico no es problema porque
está el docente; en la práctica deliberada el alumno atiende solo y no tiene
apoyo alguno. La idea es un asistente de procedimientos que cubra ese hueco.
Queda abierto qué muestra, cuándo aparece y si cuenta en la evaluación.

## Preparación de la piel más fácil (2026-11-12)

La limpieza de electrodos restringía demasiado los prácticos: con el cuero
cabelludo en 15-40 kΩ, el gel a ×0,78 por pasada y un algodón de 8 mm hacían
falta ~7 pasadas derechas por electrodo para bajar de 5 kΩ, y el práctico no
llegaba al registro. Ahora (`src/core/cabeza_electrodos.py`): cuero
cabelludo 10-25 kΩ, resto 6-15 (CAE 8-18), alcohol ×0,70 / ×0,55, gel ×0,60
(×0,80 sin alcohol), algodón de 12 mm. El peor cuero cabelludo queda bajo
5 kΩ con alcohol + 3 pasadas de gel; lo típico es 2. Se mantienen el sorteo
por sitio, la irritación por exceso de gel o ida y vuelta (5 pasadas, era 3) y los límites del
equipo (5 kΩ, 2 kΩ de balance).

## MC visible en la cóclea sana del ABR (2026-11-12)

La microfónica del ABR era un pulso de 0,04 µV: en una cóclea viva sin ANSD
(el schwannoma del caso 165) no se veía invertirse al cambiar de polaridad.
Ahora (`ABR_generator.py`, `CM_SANA_*`) toda cóclea que no es ANSD tiene una
MC de 0,10 µV desde 70 dB nHL, que baja a cero hacia 30 dB nHL; en la
coclear queda en un tercio y en la conductiva cuenta el nivel que llega a la
cóclea. Se invierte con la polaridad y se cancela en alternada. La de la
ANSD (amplificada) no cambia.

## Fowler: curva sin estado y preguntas separadas (2026-11-12)

El motor del Fowler recordaba la primera igualación en la zona de
reclutamiento y desde ahí decía "iguales" a ese mismo nivel del afectado
para cualquier nivel del sano; el completo nunca igualaba al mismo nivel.
Ahora (`Fowler.igual_a`, mismo cálculo en `CaseBuilder::fowlerEscalera`) cada
patrón es una curva fija: paralelas hasta 15 dB SL del sano y después la
diferencia se achica (1 dB del afectado por cada 2 del sano) hasta la mitad
(parcial), cero (completo) o 5 dB bajo el sano (sobre). Contesta lo mismo en
cualquier orden.

Preguntas, como en la clínica: *Dos pitos* explica qué va a pasar ("dos
pititos alternados, uno en cada oído"); *¿Los escucha al mismo volumen?*
(sí/no, solo sonoridad); si no, *¿En qué oído lo escuchó más fuerte?*; al
terminar, *¿Los dos sonidos eran diferentes en forma?* para la diploacusia.
Antes la diploacusia hacía que nunca dijera "sí" a "¿Los escuchó iguales?":
el Fowler no se podía igualar.

## Diploacusia por frecuencia, sugerida por el reclutamiento (2026-11-12)

La diploacusia sale de la misma lesión que el reclutamiento: las células
ciliadas externas dañadas dejan de comprimir (la sonoridad crece rápido) y
de afinar (el tono excita una zona más ancha y corrida, o fibras vecinas si
hay zona muerta, y suena con otra altura en ese oído). Por eso se guarda por
frecuencia del Fowler (`Fowler.diplacusia = {índice: bool}`, antes un bool
para el caso) y la ficha la marca sola al elegir un patrón con reclutamiento,
desmarcable. No depende del nivel: la sintonía se pierde desde el umbral,
así que *¿Diferentes en forma?* contesta "sí" en cualquier nivel en que oiga
los dos tonos de esa frecuencia, y "no sé" si oye uno solo. Retrococlear y
conductiva: sin reclutamiento ni diploacusia sugerida. Los casos viejos con
el bool se leen como diploacusia en todas sus frecuencias.

Aviso al guardar (`CaseProfile::fowlerWarnings`): el patrón del Fowler
contra el que da el perfil del oído en estudio. Reclutar con un oído
retrococlear (cce_pct < 50) deja OEA presentes; no reclutar con uno coclear
las deja reducidas. Solo el sí/no del reclutamiento (parcial contra completo
es grado). Avisa, no bloquea. La diploacusia sin reclutamiento no avisa: es
válida en retrococlear y en daño de CCI o zona muerta.

## Feedback al feedback: el alumno responde al comentario del docente (2026-11-12)

Cada comentario del docente sobre una atención (`attendance_comments`,
evolución y procedimiento) abre un hilo (`attendance_comment_replies`): el
alumno responde qué entendió, qué hará distinto o por qué no está de
acuerdo, y el docente puede contestarle en el mismo hilo. Se responde desde
la app (Mis pacientes → Resumen, `_HiloComentario`), desde el portal web
(`student/atencion.php`) y el docente desde `admin/chat_detail.php`. La
ficha del alumno en el panel marca "N respuestas nuevas" en la atención
hasta que el docente la abre (`leido`, solo para las del alumno).

Por qué hilo y no un campo "respuesta" único: la conversación sobre un
informe suele necesitar ida y vuelta (el alumno pregunta por qué, el docente
explica), y una sola respuesta obligaba a abrir otro comentario. Por qué
solo los comentarios de la atención y no los de cada turno del chat
(`chat_comments`): el feedback de un práctico va sobre el examen y el
informe, no sobre una frase del chat; si hace falta se extiende igual.

Texto libre (hasta 2000 caracteres) con la sugerencia "qué entendiste, qué
harás distinto o qué no te queda claro", sin campos obligatorios. El
alumno solo responde en comentarios de SUS atenciones
(`ComentarioRespuestas::deAlumno`). Mientras el servidor no tenga la tabla
(se crea con "Aplicar schema.sql"), los comentarios se ven igual que antes,
sin caja para responder.

## Editar y eliminar comentarios del docente (2026-11-12)

En `admin/chat_detail.php`, cada cosa que escribió un docente en la
atención (comentario de evolución o procedimiento, comentario de un turno
del chat y su respuesta en el hilo del alumno) trae un "⋯" con el texto
editable y el botón Eliminar (`ComentariosDocente`). Cada docente toca solo
lo suyo; el admin completo, todo. Lo que escribió el alumno no se edita ni
se borra. Eliminar un comentario de la atención se lleva su hilo (pide
confirmar y lo dice); queda en el registro de auditoría como
`comentario_borrar`. Editar no deja marca de "editado": el alumno ve el
texto nuevo, como cualquier corrección del docente.

## Diapasones: el paciente contesta lo que se le pregunta (2026-11-13)

Con "Compare dónde suena más fuerte" (Rinne) y "Dígame dónde lo escucha"
(Weber), el paciente ya no habla solo al apoyarle el diapasón: antes decía
"Ya." en la primera posición y soltaba la comparación al cambiar de
posición, antes de que el alumno preguntara. El flujo es el de la consulta:
instrucción → golpear y apoyar en la mastoides → "¿Lo escucha?" → frente
a la oreja → "¿Lo escucha?" → "¿Dónde lo escuchó más fuerte?". Así el
alumno tiene que preguntar (y ponerse los fonos para oír la respuesta).
Solo "Avíseme si lo escucha" y "Avíseme cuando deje de escucharlo" hacen
hablar al paciente sin pregunta (`Acumetria._al_sentirlo`).

## Fowler: una sola pregunta, "¿En qué oído?" (2026-11-13)

Se sacó el botón *¿Mismo volumen?*. En el ABLB clínico la consigna es una:
"dígame en qué oído lo escucha más fuerte, o si los escucha iguales". Con
dos preguntas el alumno igual preguntaba *¿En qué oído?* y, si estaban
iguales, el paciente callaba (`fowler_q` solo sabía decir un lado). Ahora
*¿En qué oído lo escuchó más fuerte?* con *Dos pitos* vigente contesta "El
derecho.", "El izquierdo." o "Los escucho iguales." (voz `iguales` en
resources/audio/paciente/*); si no oye ninguno, calla. La instrucción
*Dos pitos* lo anuncia ("le voy a preguntar en qué oído lo escucha más
fuerte, o si los escucha iguales"). *¿Diferentes en forma?* (diploacusia)
sigue aparte, al terminar. El backend conserva `sonidos_iguales` en sus
listas para leer las atenciones anteriores.

## Tests: pytest sale con os._exit como la app (2026-11-13)

Varios archivos (ABR, ECochG, rinoscopía, informes ABR) pasaban todos sus
tests y pytest terminaba con violación de segmento: al desarmar el
intérprete, Python destruye las ventanas que quedaron vivas en cualquier
orden y Qt les manda eventos a objetos ya liberados. `tests/conftest.py`
hace lo mismo que `main.py`: con Qt cargado, al final sale con `os._exit`
(después del resumen y con el código de salida de pytest). Se probó cerrar o
borrar las ventanas entre tests y no sirve: rompe `test_abr_montaje` (sus
tests dependen de lo que hace el cierre) y el borrado final igual se cae con
pyqtgraph. Los tests que se corren como script no pasan por el conftest.

Una de las caídas era de la app: en Mis pacientes, "Ver en el ABR" se
conectaba con una lambda que retenía la ventana; al borrarse el botón
soltaba la última referencia y Python destruía la ventana en medio del
deleteLater. Ahora va a un método. `test_invitado` leía el catálogo que la
app bajó en la carpeta de datos del equipo; ahora usa una vacía.

## Enmascaramiento: un solo aviso de ruido + talkback y cola de los audios (2026-11-13)

Acordado con el equipo: para enmascarar basta un botón, *Ruido en el otro
oído* ("Ahora le voy a poner un ruido en el otro oído. A ese ruido no le haga
caso."), clave `ruido_otro_oido`. Reemplaza a *Aérea + ruido*, *Vibrador +
ruido* y *Mano levantada en ruido*: economía. Es un **aviso**
(`comandos_voz.AVISOS`), no una instrucción: se dice además de *Colocar
fonos*, *Colocar vibrador* o *Mano levantada* y no la reemplaza, igual que
las preguntas. El motor ya respondía igual con o sin el aviso (el paciente
no sabe si el alumno pensaba enmascarar), así que no cambia ninguna
respuesta. La foto del registro (`Audiometer._estado`) y el backend
(`AudiometriaRegistro::AVISOS`) se saltan el aviso para que la técnica siga
leyendo la vía ósea o el Carhart. El backend conserva las tres claves viejas
para leer las atenciones anteriores; sus mp3 se borraron.

**Talkback con tono y ruido sonando:** no habla. Se registra
`audio_talkback_bloqueado` (no cuenta como instrucción) y el panel de frases
dice "Apaga el tono y el ruido antes de hablarle.". Solo se bloquea la
combinación: el Fowler pregunta *¿En qué oído?* con los dos tonos
alternando y la NME *¿Lo dejó de escuchar?* con el ruido solo, como está
diseñado el motor (`contestar` responde con lo que suena).

**Cola de los audios:** las instrucciones cortaban muy pronto y se comían el
último sonido. El filtro de `scripts/voces_comandos.py` recortaba el final a
-45 dB pegado a la voz; ahora recorta a -60 dB dejando 150 ms y agrega 0,5 s
de silencio (`COLA_S`), porque el reproductor corta apenas termina el
archivo. Se rehicieron todas las de comandos, comandos_z, comandos_ac y
comandos_ot. Las palabras de las listas no se tocaron.

## Frases del talkback: fuera ¿Molesta? y pa pa pa (2026-11-13)

Revisión de las frases con él, tras el aviso único de ruido:

- **¿Molesta?** ("¿Le molesta cuando le hablo?") se fusionó con **¿Muy
  fuerte?** ("¿Está muy fuerte mi voz?"): las dos preguntaban si la voz del
  talkback le incomoda y solo cambiaba el umbral (LDL de la voz contra LDL
  − 10 dB). Queda *¿Muy fuerte?*: "sí" desde 10 dB bajo el LDL de la voz,
  "no" por debajo, calla si no oye el talkback. El backend conserva
  `molesta` en PREGUNTAS para leer las atenciones anteriores.
- **Pa pa pa** salió de las frases: no se le dice al paciente, es la voz en
  vivo del SDT que suena por el canal con *Habla*. Ahora es un botón que se
  prende en el panel de las listas (fila de "Última"), que solo se ve en
  logoaudiometría y se apaga al salir de ella. `Audiometer.papa` reemplaza
  al `state_supra == 'pa_pa_pa'`; el cambio queda en el registro como
  `audio_papa` y en la foto del equipo (`papa`).
- **Se quedan:** *Ruido blanco contralateral* (STAT) — deducirlo de cómo
  está armado el equipo es difícil y los alumnos no lo notarían —; *Pitos
  fuertes*, *Solo si molesta* y *Molesto ¿o?* — en la LDL el paciente
  levanta la mano y se le pregunta "¿ese le molestó o solo sonó fuerte?":
  si molestó se marca, si solo sonó fuerte se sigue subiendo. *Rosemberg
  bilateral* queda pendiente.

## Carhart y Rosemberg: un solo botón, la prueba sale del nivel de partida (2026-11-13)

En el laboratorio el Rosemberg se instruye igual que el Carhart ("va a
escuchar un pitito, mantenga la mano levantada todo el tiempo que escuche el
pitito") y se hace a 10 dB sobre el umbral. Se sacó *Rosemberg bilateral*:
queda *Mano levantada* (rótulo "Carhart / Rosemberg", texto nuevo con
"pitito") y el motor deduce cuál hace el alumno por el primer nivel de cada
corrida (tono prendido en un oído y frecuencia), contra el umbral real del
oído (enmascarado si corresponde):

- menos de 10 dB SL (`ROSEMBERG_DESDE_SL`): Carhart — cada subida reinicia
  el minuto, valores *Carhart* del caso;
- 10 dB SL o más: Rosemberg — el minuto es total, valores *Rosemberg* del
  caso.

Subir el nivel no cambia la prueba; apagar el tono o cambiar de oído o de
frecuencia empieza otra corrida. Cada corrida deja `audio_deterioro_tonal`
(prueba, oído, frecuencia, `inicio_sl`) en el registro. El Rosemberg ahora
admite enmascaramiento como el Carhart (antes no exigía nada en el otro
oído). Se descartó deducirlo por cuándo para el alumno (minuto total vs
minuto en un nivel): el paciente tiene que responder mientras la prueba
corre, antes de saber dónde va a parar. El backend no evalúa todavía cuál
eligió; conserva `rosemberg_bilateral` para las atenciones anteriores.

## LDL: falso aviso entre 80 y 90 dB (2026-11-13)

Acordado con el equipo: un 30 % de las veces el paciente se equivoca y avisa
(mano con *Solo si molesta*, "molesta" con *Pitos fuertes*) entre 80 y 90 dB,
bajo su LDL. Para eso está *Molesto ¿o?*: en el falso aviso contesta "No me
molestó, solo sonó fuerte." (`solofuerte`, voz nueva en las cuatro voces del
paciente), baja la mano y en ese oído y frecuencia ya no se equivoca; en la
LDL real contesta "molesta". Antes la mano subía justo en la LDL y la
pregunta no aportaba nada.

- El sorteo (`LDL_FALSO_PROB`, nivel en `LDL_FALSO_DB` = 80/85/90) es por
  oído y frecuencia, la primera vez que se explora, y dura la atención.
  Distintos alumnos ven pacientes distintos: es lo realista.
- Solo bajo la LDL real: si la LDL cae entre 80 y 90, avisar ahí no es un
  error ("a menos que ese sea el LDL claramente").
- Si el alumno no pregunta, el paciente sigue avisando desde el nivel falso:
  quien no confirma anota una LDL falsa.
- Registro: `audio_ldl_falso` (oído, frecuencia, nivel, LDL real) al
  sortearse y `audio_ldl_aclarado` cuando la pregunta lo deshace.

## Tinnitumetría: el NME es "Solo escuche el mío" (2026-11-13)

Se sacó *Hasta que no escuche su ruido* (`acufeno_deje_de_escuchar`): medía
lo mismo que *Solo escuche el mío* ("Escuche mi pitido. Avíseme cuando solo
escuche el mío y no el suyo"), que tiene la mejor lógica. El nivel en que el
paciente dice "Ahora solo escucho el suyo" (el estímulo llega a su NME en el
oído del acúfeno, a una octava o menos de él) es el NME; la inhibición
residual sigue con el mismo estímulo, 15 dB más arriba, un minuto. En el
motor salieron la mano del NME (`Tinnitumetria.tapa`) y su "¿Lo dejó de
escuchar?".

El indicador T03 (`AudiometriaTinnitus`) sigue con cuatro partes: el NME
cuenta como hecho con *Solo escuche el mío* y su regla es "se sube hasta que
el paciente solo escucha el estímulo, y se informa en dB SL"; el resultado
(lo que debió anotar) sale de ese nivel. La inhibición residual cuenta como
hecha con lo que sigue (subir, *Un minuto de sonido*, *¿Cómo está su
ruido?*). Las atenciones anteriores, con la NME de la mano, se siguen
leyendo como antes.

## LDL: fuera "Solo si molesta"; su recordatorio va en "Molesto ¿o?" (2026-11-13)

Con el falso aviso de la LDL, el alumno pregunta *Molesto ¿o?* y el equipo
acordó que la pregunta lleve el recordatorio: "¿Ese sonido le molestó, o
solo lo escuchó fuerte? Recuerde: solo si le molesta, levante la mano." Con
eso sobra *Solo si molesta*. *Pitos fuertes* queda como la instrucción de la
LDL y se responde con la mano, como trabaja el equipo (antes decía
"molesta"); su texto termina en "Si alguno de esos pitos fuertes a usted le
molesta, levante la mano." Preguntado en el falso aviso, el paciente baja la
mano. El "molesta" hablado sigue para el estímulo de la inhibición residual
que llega a su LDL y para el Stat. El backend conserva `pitos_fuertes` como
supraliminar; `solo_si_molesta` nunca estuvo en sus listas.

## Voces del paciente con cola de silencio (2026-11-13)

Las 876 voces del paciente (4 voces × palabras de las listas, mitades del
SRT, "no entendí" y frases) se rehicieron con el filtro de las
instrucciones: el final se recorta suave (-60 dB, dejando 150 ms) y lleva
0,5 s de silencio (`COLA_S` en `scripts/voces_edge.py`). Con el corte a
-45 dB se perdía la última sílaba ("Sí" duraba 0,28 s; ahora 0,96 s). El
script reintenta cuando edge-tts deja el archivo vacío (al rehacerlas se
cayó a la mitad) y genera una sola vez las palabras que se repiten con
otra mayúscula ("Sol" y la mitad "sol" de Girasol).

## SISI: el paciente levanta la mano y el oído normal nota alguno (2026-11-13)

- *Cambie de volumen* pide levantar la mano y el paciente decía "sí". Ahora
  levanta la mano un momento (`SISI_MANO_MS` = 1 s) al notar el incremento;
  queda en el registro como cualquier mano (`audio_respuesta`).
- Un oído sin reclutamiento trae SISI 0 % (CaseProfile::recruitment) y con
  1 dB no respondía nunca. Un paciente normal nota alguno: si el caso trae
  0 %, se sortea entre 5 y 20 % (`SISI_NEGATIVO_PCT`) por oído y atención,
  negativo y bajo el 25 %, y queda `audio_sisi_sorteo` en el registro. Los
  otros valores del caso (10 % retrococlear, 50-90 % coclear, lo que fije el
  docente) se usan tal cual. La familiarización de 5 dB sigue notándose
  siempre.

## Weber audiométrico e IWA (2026-11-13)

Pedido del equipo: instrucción *Weber audiométrico* ("Va a escuchar un
pitito, y debe indicarme en qué oído lo escucha más fuerte.") y pregunta
*¿Dónde lo escucha ahora?* para la IWA (inversión del Weber audiométrico,
H06). Se hacen con el vibrador.

- Al prender el tono por vibrador el paciente dice dónde lo oye, una vez por
  frecuencia y nivel; en cada nivel siguiente se le pregunta. Contesta "El
  derecho.", "El izquierdo." o "Lo escucho al medio." (`almedio`, voz nueva
  en las cuatro voces del paciente). Por fono no es un Weber: dice el oído
  del fono.
- `_weber_lado`: por vibrador llega igual a las dos cócleas. Un gap de 15 dB
  o más lleva el Weber a ese oído (los dos conductivos con gaps a menos de
  10 dB: al medio). Si no, cócleas a menos de 10 dB: al medio; si no, el
  balance del Fowler con los umbrales óseos y el patrón de reclutamiento de
  esa frecuencia: sin reclutamiento sigue en el sano, completo se centra,
  sobrerreclutamiento pasa al oído con pérdida. Fowler e IWA salen de la
  misma curva del caso.
- Límite: el vibrador llega a 70 dB HL (50-60 en graves). Con la curva del
  Fowler el centrado llega 15 dB SL + el doble de la diferencia sobre el
  umbral del sano, así que con diferencias de más de ~20 dB el punto de
  reclutamiento queda sobre el máximo del vibrador y el Weber no se invierte
  dentro del rango. Es la limitación real de la IWA y por eso a veces hay
  que usar el Fowler (confirmado por el equipo): se deja así.
- Backend: `weber_audiometrico` y `donde_lo_escucha` cuentan como
  supraliminares; la pregunta no cambia la instrucción.

## Reger: balance monoaural bifrecuencial (2026-11-13)

Pedido del equipo. Va en un oído con una frecuencia conservada y otra
patológica (sobre 20 dB HL, 20 a 40 dB de diferencia) y se hace como el
Fowler: la referencia sube de 20 en 20 y la otra se iguala de 5 en 5. El
alumno **cambia la frecuencia a mano** (el audiómetro tiene una frecuencia
para los dos canales y no se automatiza): presenta una, cambia, presenta la
otra y pregunta.

- Instrucción *Reger* y pregunta *¿El primero o el segundo?* ("¿Cuál
  escuchó más fuerte, el primero o el segundo?"); el paciente contesta "El
  primero.", "El segundo.", "Los escucho iguales." (voces que ya había) o
  "No sé." con menos de dos presentaciones.
- El motor anota una presentación por oído y frecuencia (subir el nivel con
  el tono sonando la corrige; el pulsado no abre otra) y compara las dos
  últimas con la curva del Fowler: umbral de cada frecuencia, la de mejor
  umbral como referencia y el patrón de reclutamiento del caso en la
  frecuencia patológica. Queda `audio_reger_respuesta` (las dos
  presentaciones y la respuesta) en el registro.
- Los requisitos (frecuencia conservada, diferencia 20-40) no bloquean: el
  paciente compara igual; evaluarlos es del indicador.

## Logo: el paciente dice si no oye o no entiende; fuera "¿No entiende?" (2026-11-13)

La pregunta *¿No entiende?* ("¿Escucha, pero no entiende?") no la usaba
nadie: ni el equipo sabía para qué era. En la logoaudiometría el paciente lo
dice por su cuenta, así que salió el botón (el backend conserva
`no_entiende` en PREGUNTAS para las atenciones anteriores).

El problema que tapaba: cuando no repetía la palabra, el paciente elegía al
azar "No entendí", "¿Qué dijo?" o "No sé" aunque ni la hubiera oído. Ahora
(`ListWords.no_repite`), si la palabra llega bajo su SDT dice "No escucho
nada." (`noescuchonada`); si la oye y no la entiende, "No entendí.", "¿Qué
dijo?" o "Escucho, pero no entiendo." (none3, antes "No sé."). Vale para
las listas y para las compuestas del SRT. Voces nuevas en las cuatro voces
del paciente.

## Todas las voces son sintéticas: fuera las grabaciones (2026-11-13)

Decisión del equipo: no se usan grabaciones reales en ninguna parte. Lo
único que quedaba grabado eran 124 de las 149 palabras de las listas
(`resources/audio/logo/estimulos`); se rehicieron todas con edge-tts y la
voz del examinador (`es-CL-CatalinaNeural`, la del talkback), a -18 LUFS
como las grabadas (el vúmetro no cambia). El final se recorta suave (-60 dB,
150 ms) sin la cola de medio segundo de las instrucciones: el paciente
contesta al terminar el archivo. Instrucciones, voces del paciente, Z,
acumetría y otoscopio ya eran sintéticas.

El caché `_panned` (la palabra recortada a un oído) se rehace si el audio
es más nuevo que el caché: antes, en un equipo instalado habría seguido
sonando la grabación vieja tras actualizar.

## Acumetría: fuera el Rinne por tiempo (2026-11-13)

Se sacó *Avíseme cuando deje de escucharlo* (`avise_cuando_deje`, rotulada
"Rinne por tiempo"): nadie del equipo la conocía ni la usaba. Con ella el
paciente avisaba solo "Ya no lo escucho" cuando el diapasón bajaba de su
umbral (`ac_deja_de_oir`). Quedan el Rinne por comparación (*Compare dónde
suena más fuerte*) y el Weber; *¿Lo sigue escuchando?* sigue como pregunta.
El backend conserva el rótulo de `ac_deja_de_oir` en Metrics para las
atenciones anteriores.

## Impedanciómetro: el paciente a la derecha, con olivas, sonda y fono contra (2026-11-13)

La columna derecha del impedanciómetro (vacía hasta hoy) lleva la cabeza de
los electrodos (`core/cabeza_electrodos.py`) y, abajo, el set de olivas, la
sonda y el fono contralateral (`impedanciometria/montaje.py`). Las tareas
son las de la práctica: elegir la oliva, meter la sonda, poner el fono
contra, medir, y dar vuelta todo para el otro oído.

- **Olivas:** 7, 9, 11, 13, 15, 17 y 19 mm, cada una con su color (sin
  rojo ni azul, que son OD/OI). Sella la mediana (13 mm) en todos los
  pacientes por ahora (`oliva_que_sella`); cuando el caso traiga el tamaño
  del conducto sale de ahí. La oliva se cambia con la sonda fuera del
  oído; sin oliva la sonda no entra (`z_sonda_sin_oliva`). Una más grande
  se dibuja quedando afuera, en la concha.
- **Sin sellar no se mide:** sonda en la mesa = SONDA ABIERTA, oliva que no
  sella = FUGA, en la pantalla del equipo como el aviso del NR; se
  registra `z_sin_sello` (con `que`: sin_sonda / oliva). Vale para
  timpanograma, reflejos, decay y ETF.
- **La sonda define el oído medido:** al meterla el equipo pasa a ese oído
  (`z_side_change` de siempre). Apretar el otro oído en el equipo con la
  sonda puesta no cambia nada: aviso "LA SONDA ESTÁ EN ..." y
  `z_lado_sin_sonda`. Elegido así para que nunca quede un resultado de un
  oído guardado con el rótulo del otro.
- **Fono contralateral:** fono de concha (supraaural) con cintillo,
  unilateral: la concha va sobre la oreja (clic a menos de 4 cm del
  conducto) y del otro lado, el de la sonda, el cintillo apoya en la sien
  con un soporte (corrección del autor: no es de inserción). En CONTRA (reflejo
  y decay) el estímulo llega solo si el fono está en el oído opuesto a la
  sonda; si no, el reflejo sale ausente sin aviso, como en el equipo real
  (igual que el fono de inserción del ABR que no está puesto).
- **Un conducto, una cosa:** meter la sonda donde estaba el fono (o al
  revés) devuelve el otro a la mesa. Así "dar vuelta todo" es poner la
  sonda en el otro oído y el fono en el primero.
- **NR:** con la cabeza, la falta grave (`z_no_realizable`, `screen:
  'montaje'`, `que: sonda|auricular`) es al meter la sonda o el fono en el
  oído NR, no al medir. `FaltasGraves::describir` lo muestra como "Sonda /
  Fono contralateral puesto en OD". Sin la ventana (ZControl suelto, como
  en los tests viejos) sigue la regla anterior: falta al medir.
- **Paciente nuevo** (`la_super`): todo a la mesa y la sonda sin oliva. El
  montaje no se guarda por atención: las mediciones del Z tampoco.
- Registro: `z_oliva`, `z_sonda_poner/sacar`, `z_contra_poner/sacar`,
  `z_sin_sello`, `z_lado_sin_sonda` (rótulos en `Metrics.php`); los
  estímulos de reflejo y decay llevan `fono_contra`.

## ETF: arranca en membrana íntegra, sin presión no hay prueba perforada (2026-11-13)

"La ETF no funciona para nada o no la entiendo". Andaba, pero confundía:

- Abría en *Membrana perforada* con el dial en 0 daPa: "Inicio" dibujaba
  una línea plana en 0 y parecía rota. Ahora arranca en *Membrana íntegra*
  (la ETF1 de los equipos, la que corresponde en la mayoría de los oídos);
  la tecla 1 sigue cambiando de prueba.
- Perforada con el conducto en 0 daPa: el equipo no arranca y avisa
  "PRESURICE EL CONDUCTO" (queda `z_etf_sin_presion` en el registro).
- Íntegra: el corrimiento real del pico es de pocos daPa (8-18 sano, 0-2
  disfunción) y las tres curvas casi se tapan. Se agrega la línea
  "Dif. máx": la diferencia entre el pico mayor y el menor, el número que se
  informa. El equipo no la interpreta: el alumno concluye.
- La perilla de Mandos: el rótulo de al lado decía "Leak 1" en todas las
  pantallas. Ahora dice lo que la perilla mueve: *Leak* en el timpanograma,
  *dB* en reflejos y decay, *daPa* en la ETF, con su valor. Y solo el leak
  da la vuelta: en la ETF pasar de +200 daPa saltaba a -400, y en reflejos
  de la intensidad máxima a la mínima (y al revés). Ahí la perilla tiene
  tope (pista de 300°).

## Polisomnografía soltada para el práctico de ETMP172 (2026-11-16)

Él: práctico de polisomnografía con la guía del estudiante (fichas 159-162,
cap. 38) en el curso nuevo "Metd. Nasorespiratorio ETMP172" (docente Vanessa
Uribe, clave LTI 1.1 propia que matricula sola).

- **PSG pasa a 'pre'** en `Layout::APPS`, el Laboratorio de sueño (Box_5)
  queda activo y PSG entra a `Courses::MODULES`: el docente lo prende por
  curso. CPAP y el resto de nariz siguen en 'development'
  (`tests/test_layout_nasal_oculto.php` lo cuida). La app no cambia: ya
  trae PSG en `GATED_MODULE_CODES`.
- **Corregir lo que corrigió el alumno**: `scripts/nasal/revisar_psg.py`
  rehace la noche de cada informe POLISOMNOGRAFIA y compara evento por
  evento con la verdad (bien, tipo equivocado, sobra, se le pasó), su IAH
  contra el de la automática que vio (semilla `psg/<cita>`) y el de la noche
  bien puntuada con su misma regla, la gravedad elegida y lo que la guía
  prohíbe escribir. `--pauta` da la pauta de las cuatro fichas sin red.
- **Pantallas de 768 px** (auditoría antes del práctico): a 1366×768 el
  detalle medía 172 px para 9 canales y la SpO₂ y el ronquido quedaban
  cortados sin aviso (ni el divisor los recuperaba: "La noche" pedía 230 px).
  Ahora la noche pide 175 y muestra las horas una sola vez, sin rótulos
  rotados, y con N1 en el hipnograma; la casilla "Selección en la noche" pasa
  a la barra del detalle; el detalle pide 250 px, con alto propio para la
  SpO₂ y el ronquido, y el divisor no colapsa. Registrada la noche, los
  sensores se esconden: tipos, Borrar y Excluir quedan a la vista.

## LTI: un mismo Moodle, una sola clave (2026-11-16)

Al conectar ETMP172 con una clave nueva, Vanessa entró como una cuenta de
alumna nueva (id 35): LabSim reconoce a la persona por clave + id de Moodle
(`users.lti_platform_id` + `lti_sub`), así que dos claves del mismo Moodle
duplican a quien está en los dos cursos (ya pasaba: David Ávila, ids 2 y 20).

- **Arreglo de hoy (datos):** el curso Moodle 36666 usa la clave del curso 1
  y `course_lti_contexts` (2, '36666') → curso 3; el vínculo por contexto
  manda sobre el curso por defecto de la clave. La 35 quedó inactiva y fuera
  del curso 3.
- **Panel (admin/lti.php):** recuadro "Datos para la herramienta en Moodle"
  con cada campo (URL, ícono `public/img/labsim_icono.png` para "URL del
  icono" y "del icono seguro", enlaces profundos/selección de contenido sin
  usar, privacidad: nombre y correo Siempre). "Ver secreto" en cada clave
  1.1 (solo admin completo): sin el secreto no se puede reusar la clave. El
  consejo pasa de "una clave por curso" a "una clave por Moodle + Vínculos".
- Pendiente: reconocer a la persona por su id de Moodle entre claves del
  mismo Moodle (tool_consumer_instance_guid), para que una clave nueva no
  duplique.

## PSG: la noche corre y el técnico acomoda al paciente (2026-11-16)

Él, tras la auditoría del práctico: "falta cómo ir acomodando al paciente en
las diferentes posiciones en la cama"; eligió que lo haga el alumno, no solo
verlo. En la PSG real el técnico vigila la noche y, si el paciente no ha
dormido de espaldas (el índice por posición lo necesita, sobre todo en REM),
entra y lo acomoda.

- **La noche corre** en la polisomnografía: por defecto la noche entera en
  15 min reales (él; el factor sale del largo de cada noche, ≈ ×31), o ×60,
  ×120 y ×300, con Pausa/Seguir y "Hasta la mañana". Mientras corre, la
  noche y el detalle llegan solo hasta lo registrado y la puntuación está
  cerrada: la automática sale al encender la luz. La poligrafía sigue
  llegando entera (en la casa no hay técnico).
- **Sala de control**: la cámara (el paciente en la cama, de espaldas o de
  lado, ojos abiertos si está despierto) y "Entrar a acomodarlo": De
  espaldas, Lado izq., Lado der.
- **Qué hace un acomodo** (`sueno.acomodar`): la posición cambia desde ese
  segundo hasta el próximo cambio propio del paciente (su guion,
  `P['pos']`); entrar lo despierta 120 s (`VIGILIA_ACOMODO`). Lo anterior no
  cambia (el azar es secuencial); lo posterior es otra noche, con la tasa de
  eventos de la posición nueva. **Sin acomodos la noche es idéntica** a la
  de antes: la pauta de las fichas 159-162 sigue valiendo (test).
- Informe: `acomodos` [[t, posición]] y `t_actual` (si se cerró con la
  noche corriendo se retoma en pausa); el PDF los dice; `revisar_psg.py`
  rehace la noche con ellos. Log `psg_acomodar`, `psg_pausa`, `psg_manana`.
  El docente ve los minutos de sueño de espaldas (y en REM) y el IAH de
  espaldas con y sin los acomodos.
- Queda fuera: acomodar en la titulación de CPAP (allí también se pide
  supino en REM para validar la presión).

## Chat: el paciente del estudio de sueño viene a pasar la noche (2026-11-16)

Él: los pacientes vienen a hacerse el examen; la secretaria al agendar les
dijo que traigan pijama, que dura toda la noche y que suspendan lo que da
sueño; el alumno les pide que orinen antes de acostarse (con los sensores no
se pueden levantar) y hace la anamnesis de ronquido, somnolencia, sueño,
corazón, peso y alcohol o drogas.

- `LlmConfig::estudioDeSueno($procedimiento, $sala)`: con un procedimiento
  de polisomnografía o titulación, el paciente llega a las nueve de la noche
  con su bolso y pijama, sabe que se queda hasta la mañana, dejó lo que da
  sueño, hoy sin alcohol, café de tarde ni siesta, y el resto de los
  remedios como siempre (lo que diga su historia manda). Lo cuenta si se lo
  preguntan. Si le piden orinar antes de acostarse, va y vuelve; si no, no lo
  menciona. Lo que su historia no dice, no lo tiene. La poligrafía (en la
  casa) no lleva el bloque.
- Fichas 159-162 (prod): la anamnesis suma corazón, talla y peso, alcohol,
  tabaco y drogas, orina nocturna y remedios para dormir suspendidos
  (Raquel: clonazepam de una vecina; Yolanda: melatonina y zopiclona). Aviso
  al libro en `pendientes_urgentes.md`.

## PSG: la pieza por la ventanilla y la cámara del techo (2026-11-16)

Él: "pongamos a un personaje y lo miremos por una ventanilla mientras
duerme... la misma técnica de imágenes planas para simular la sensación 3d".
Decidió: ventanilla grande y cámara del techo chica (un clic las
intercambia), un paciente genérico por ahora, y primero poses y respiración
(los eventos después).

- Fotos y no 3D (el build no usa OpenGL), como la cabeza de electrodos:
  `scripts/psg_pieza` (MakeHuman + Blender) → `resources/psg_pieza` →
  `nasal/pieza_vista.py`, que reemplaza a la silueta dibujada (`Camara`).
- La ventanilla da al costado izquierdo del paciente, no a los pies: desde
  los pies la frazada tapa la cara y el tórax, que es lo que se vigila.
- Sensación de profundidad: 5 puntos de vista a lo largo del vidrio; el
  mouse elige (se funden los vecinos) y el marco se corre más que la cama;
  el reflejo del vidrio lo pone LabSim y se corre al revés.
- Respira a ritmo real aunque la noche vaya acelerada (es lo que se ve por
  el vidrio): 4 niveles fundidos, 4,4 s el ciclo dormido y 3,4 s despierto.
  Despierto = ojos abiertos y la cabeza algo girada.
- Peso: una base por vista y solo el recorte de la cama por estado, en WebP.
- Doble clic la amplía en su propia ventana (`psg_ver_pieza` al log); se
  cierra sola cuando la noche termina.
- Queda fuera: el montaje se ve completo aunque el alumno no haya puesto un
  sensor, y los eventos (paradoja, despertar, ronquido).

### Los eventos en la pieza (2026-11-16)

Él: "ahora haz los eventos de la apnea en la pieza".

- Respira lo mismo que dibujan las bandas: `sueno.respiracion_en(S, evs, t)`
  (sacada de `senales`, sin cambiar un número) da esfuerzo, paradoja y
  ronquido del segundo en curso; la pieza pone tórax = esfuerzo·sen y
  abdomen = esfuerzo·sen(+0,2)·(1 − 2·paradoja), igual que las bandas.
  Obstructiva: el abdomen sube cuando el tórax baja, cada vez más fuerte;
  central: quieto; mixta: quieto y después paradójico; hipopnea y RERA:
  algo de desfase; después del evento: respiraciones hondas y más rápidas
  con la boca abierta (ronquido), igual en los minutos que ronca.
- Fotos: dormido, la grilla tórax × abdomen (4×4, se funden los cuatro
  vecinos); despierto y roncando, solo en fase (en vigilia no hay eventos).
- Velocidad nueva "Tiempo real": a ×31 una apnea de 20 s dura menos de un
  segundo en pantalla; en pausa la pieza sigue respirando como en ese
  segundo (también sirve para mirarla).
- El despertar no mueve el cuerpo: solo las respiraciones de recuperación.

### El intercomunicador, las biocalibraciones y el ronquido (2026-11-16)

Él: los audios de instrucciones "las dos [frases de la noche y
biocalibraciones] y las posiciones en las que debe estar el paciente,
además la grabación es automática ahora las posiciones y no atiende a la
instrucción"; el ronquido, sintético.

- `nasal/intercom.py`: el panel de frases de los otros equipos
  (FrasesHabladas) en su propia ventana ("Intercomunicador…" en la sala),
  con NOCHE, BIOCALIBRACIÓN y POSICIÓN. Audios edge-tts con la voz de la
  examinadora (`scripts/voces_comandos.py --psg`, resources/audio/comandos_psg).
  Cada frase va al registro (`psg_intercom`: clave, t, etapa, lo que hizo).
- "Registrar la noche" ya no apaga la luz: parte en tiempo real, con el
  paciente despierto, para saludar y calibrar; "Apagar la luz" pasa a la
  noche en 15 min (si sigue en tiempo real; la velocidad igual se puede
  cambiar a mano).
- Biocalibraciones (`sueno.BIOCAL`, `S['bio']`): las hace solo despierto
  (dormido no oye) y se ven en el canal que se calibra: EEG sin alfa con
  ojos abiertos y con alfa cerrados, EOG al mirar a los lados (menos arriba
  y abajo: la derivación es horizontal) y al parpadear, EMG al apretar los
  dientes, la cánula casi plana respirando por la boca (el térmico no),
  flujo y bandas quietos al aguantar, ronquido al simularlo. Empiezan
  cuando termina la frase. Van al informe (`bio`) y vuelven al retomar.
- Posiciones: los botones de la sala se lo piden por el intercomunicador
  ("Pedirle que se dé vuelta"); se da vuelta al terminar la frase (4 s) y
  sigue la regla de antes (sueno.acomodar: se despierta un rato).
- Ronquido: el sintético sonaba "como un motor, muy metálico" (él); se usan
  grabaciones CC0 de Freesound ("están buenas, aplícalas, así tenemos para
  diferentes pacientes hombres o mujeres"): **excepción a "todo sintético"
  (13-11), que es para voces**. `scripts/psg_pieza/ronquidos.py` recorta
  cada inspiración roncada de 4 grabaciones de hombre y 2 de mujer
  (resources/audio/psg/<sexo>/, FUENTES.md con el origen de cada una); cada
  caso usa una grabación de su sexo (gender 1 = mujer), la misma siempre
  (id del caso). Suena al empezar cada inspiración mientras el modelo dice
  que ronca, más fuerte en la recuperación tras un evento; no en la apnea
  (no pasa aire). Solo la vista de la sala (la ampliada no, para no sonar
  doble).
- Queda fuera: el paciente no contesta por el intercomunicador; mover los
  pies (no hay canal de EMG de piernas).

### Noche acelerada = adelantar la grabación (2026-11-16)

Él: "los estudiantes lo ven rapidísimo los ronquidos y el sonido a velocidad
normal, a otra velocidad será raro... no sé cómo hacer el realismo". A ×31
respirar o roncar acelerado no tiene sentido (7 respiraciones por segundo),
y respirar a ritmo real con el hipnograma volando tampoco calza.

- Acelerada y corriendo: la pieza es una grabación adelantada
  (`VistaPieza.adelantar`): cambia solo con lo que dura (posición, despierto
  o dormido), sin respirar ni sonar, con "⏩ ×31 · sin sonido" encima.
- En tiempo real o en pausa: en vivo (respira, ronca, eventos).
- "Ver la próxima apnea" (sala): adelanta hasta 20 s antes de la próxima
  apnea (`sueno.APNEAS`) y pasa a tiempo real: se oye roncar, callarse con
  la paradoja y recuperar. Log `psg_proxima_apnea` (con el evento en
  `verdad`) y `psg_velocidad` al cambiar la velocidad.
- El técnico real vigila en tiempo real; acelerar es una licencia del
  simulador para que el práctico quepa en la clase.

### Tres columnas: sala e intercomunicador a la izquierda, puntuación a la derecha (2026-11-16)

Él: "el panel de instrucciones no nos gustó: haz un panel derecho y uno
izquierdo; a la derecha el de marcado y a la izquierda la cámara y las
instrucciones, así eliminas lo repetido".

- Izquierda (300 px): antes de la noche, el estudio y el montaje; mientras
  corre, la sala de control (cámara, velocidad, pausa, "Ver la próxima
  apnea", "Hasta la mañana") y debajo el intercomunicador a la vista (ya no
  en una ventana aparte). Al medio el registro; a la derecha (270 px) la
  puntuación.
- Fuera lo repetido: los botones de posición de la sala y el "Apagar la
  luz" suelto (están en el intercomunicador). Con la luz encendida, "Apagar
  la luz" va resaltada; la posición en que ya está, apagada.

## Sin grupos de alumnos ni módulos por curso (2026-11-30)

**Problema.** Los grupos se armaban antes del práctico y casi nunca calzaban:
los alumnos se cambiaban, los docentes los movían, y agendar por grupo era
ruidoso y difícil de organizar. La agenda relativa (citas del día a todo el
curso, horario calculado desde que entra cada alumno) ya los reemplazó,
pero el área Personas seguía siendo un tablero de grupos, la agenda ofrecía
"Grupo" y la bandeja mandaba a un grupo. Además la pestaña Módulos prendía
y apagaba 16 equipos por curso con una lista desactualizada (sin AABR,
ASSR, ECochG ni los potenciales tardíos) y los parámetros del curso solo
aparecían con su módulo encendido.

**Decisión.**
- Una cita va a todo el curso o a un alumno (continuación, rezagado).
  Fuera "Grupo" de agenda.php, appointment_upsert, sync.php,
  Appointments (choque por audiencia), AgendaAvance, CourseOverview,
  inbox_send y el área Personas.
- Personas: el roster en tarjetas y el panel de candidatos (marcar y
  matricular). Fuera el arrastre, group_move.php y board.js.
- Las citas de grupo que había pasan a una cita por alumno
  (`SinGrupos::migrar`, paso "fin de los grupos" de Aplicar schema). Le
  tocaba a quien la atendió (atenciones, chat, OIRS, bandeja) y a quien
  seguía en el grupo: los grupos 1-3 de ETMP176 ya estaban sin miembros y
  solo las atenciones decían quién estuvo. El primero se queda con la cita
  original; los demás reciben una copia y se les mueve su atención, chat,
  OIRS, mensajes, continuaciones y el appointment_id del payload de sus
  registros (mismo tipo, número o texto). Una cita sin nadie se borra. Se
  vacían las cachés que dependen de las citas.
- student_groups y group_members quedan vacías, no se borran: con
  foreign_keys=ON, SQLite rechaza todo INSERT de citas si la tabla padre de
  appointments.assigned_group_id no existe, y la columna no se puede soltar
  por el mismo FK. assigned_group_id queda siempre NULL.
- Módulos: Auth manda `modules: null` a todos (en la app ya significaba
  "sin restricción"); lo que está en beta lo esconde 'development' de
  Layout::APPS. `DROP TABLE course_modules` en schema.sql. La pestaña pasa
  a llamarse Parámetros y muestra todo el registro de CourseParams
  (`?tab=modulos` lleva ahí).
- En la app (TODO 77): el login con cuenta ya no trae `modules`. Se fueron
  `VENTANA_DE`, los `con_otoscopia/con_acumetria` de la ventana OT/AC
  (otoscopía y diapasones siempre juntos) y los interruptores de comandos y
  listas del audiómetro, y el aviso "sin módulos habilitados".
  `_module_visible` y `GATED_MODULE_CODES` se quedan solo para las sesiones
  sin cuenta con su propia lista: el invitado (sin chat, bandeja ni "Mis
  pacientes") y la estación OSCE (solo su ABR o VEMP). Los equipos nasales
  se arman solo si no están en 'development'.

**Descartado.** Dejar las citas de grupo congeladas leyendo la membresía
vieja (los grupos vacíos las dejaban sin dueño). Borrar las tablas de grupos
(rompe el alta de citas por el FK).

**Probado.** tests/test_sin_grupos.php sobre el schema real y, en el panel
local, "Aplicar schema.sql" con citas de grupo sembradas: 2 citas → 4
copias, registros movidos, sync del alumno con su cita y la del curso;
Personas, Parámetros, Agenda y la lista de cursos renderizados.

## Lo nasal sale de development (2026-11-30)

**Decidido.** "saca todo lo nasal de development, vestibular lo dejamos aún
en development". Rinoscopía, rinomanometría, rinometría, olfatometría, prick,
espirometría y CPAP pasan a 'pre' (PSG ya lo estaba desde el 2026-11-16) y el
Box Rinología queda activo. La ficha Nariz del editor de casos deja de ser
solo del admin: el docente la ve y la edita (sigue fuera de la revisión, así
no cambia los números de las otras fichas). Lo vestibular (VNG, vHIT,
posturografía, Box Otoneurología) y el EOA clínico siguen en 'development'.

**Lo que queda.** Los equipos nasales siguen sin puntaje
(docs/plan_puntaje_nasal.md): el alumno los usa, pero todavía no se
evalúan.
