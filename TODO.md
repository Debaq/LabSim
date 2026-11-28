# TODO

Solo lo pendiente. El porqué de cada punto, y todo lo ya hecho, está en
`docs/decisiones.md`: el "§" de cada ítem es el título de la sección allá.
Al cerrar un ítem se borra de acá; si deja una decisión, va como sección nueva
en `docs/decisiones.md`.

Cada ítem tiene un número fijo para nombrarlo. Al cerrar uno no se renumera
el resto; un ítem nuevo toma el número siguiente al más alto (hoy 88).

Revisado contra el código el 2026-09-24.

## Bugs conocidos

- [ ] 2. `Audiometer._mkg_on` exige `"Invertido"` en el canal del ruido: en
      Normal el ruido suena pero no llega al motor y no enmascara. Lo que se
      oye y lo que se simula no coinciden. § El update mentía la versión
- [ ] 3. "Sin respuesta" (130) en el cliente: `src/audiometria/` y `src/abr/`
      leen `Aerea`/`Osea` crudos y tratan el 130 como 130 dB HL (el backend
      ya lo recorta al tope). § "Sin respuesta" (130) ya no es un umbral de
      130 dB
- [ ] 4. La tonal no distingue "no se midió" de "no respondió": las dos se
      guardan 130. Hace falta una marca por frecuencia (casilla o valor
      reservado) antes de poder cargar un caso con frecuencias sin probar.
      § "Sin respuesta" (130) ya no es un umbral de 130 dB
- [ ] 6. El PDF del caso siempre dibuja ABR/VEMP con la normativa por defecto:
      no consulta la del curso (`AppConfig`, `normative_data.abr`).
      § Los trazos del PDF no son el generador
- [ ] 7. Ningún test compara `CaseWaveforms::CLICK_BASE` y
      `CaseOae::TEOAE/DPOAE/SFOAE/SOAE` contra `resources/*/normative_data.json`:
      se copiaron a mano. § Los trazos del PDF no son el generador
- [ ] 8. Un override de normativa por curso guardado con la clave vieja
      `ls_chirp` se aplica en el cliente (alias), pero `normativas.php` no lo
      muestra bajo "CE-Chirp LS". § ABR: catálogo real de estímulos y vía
      ósea que sí cambia el trazo
- [ ] 9. El informe de otoscopia no se guarda local: sin conexión, al cerrar la
      atención se pierde (el autosave de 30 s lo mitiga, pero solo sube).
      § Otoscopia: cono del espéculo e informe por cuadrantes
- [ ] 79. Revisar la suite de tests completa con pytest (incluido
      `test_aabr.py`, ~10 min): el barrido del 2026-11-13 se cortó a medias.
      Desde ese día `tests/conftest.py` sale con `os._exit`; ver qué otros
      archivos fallan o dependen del estado del equipo (como pasaba con
      `test_invitado`). § Tests: pytest sale con os._exit como la app

## Decisiones pendientes

Pedagógicas o de la docente; bloquean lo que cuelga de ellas.

- [ ] 10. **Dilema de enmascaramiento.** `_masking_calc` hace `sorted` al rango
      imposible y el paciente responde igual. Elegir: (a) dejarlo y que solo
      lo delate el panel, (b) que no responda en toda la franja, (c)
      sobreenmascaramiento gradual como en `CalculateLogo`. Con (b)/(c):
      sacar el `sorted`, revisar `_resolve_masked_threshold`,
      `response_*_w_msk` y `_decay_*`, y antes los casos armados con gap
      bilateral ≥ 40 dB. Pensar el inserto como salida (hoy la IA tonal es
      fija, sin supraaural/inserto). § Dilema de enmascaramiento
- [ ] 11. **Efecto oclusivo: fuente de la tabla** `[15,15,15,10,0…]`. Preguntarle
      a la docente (Studebaker y Yacullo crecen hacia los graves) y anotar la
      fuente en `oclusive_efect`. Los insertos casi lo anulan y no están
      modelados. § Valores por frecuencia: se dejan los de la docente
- [ ] 12. **CE del ruido enmascarante.** Confirmar `CE_TONAL` con la docente y si
      la cátedra suma un margen de seguridad fijo. Decidir si el equipo
      impide elegir un ruido que no corresponde a la prueba. § Tipo de ruido
      enmascarante y CE
- [ ] 13. **Curva sombra en logoaudiometría**: preguntarle a la docente qué
      discriminación espera en una anacusia unilateral. § Curva sombra en
      logoaudiometría
- [ ] 14. **Pediatría.** ¿Se implementan VRA y juego condicionado, o el caso
      pediátrico va solo por vía objetiva? ¿La edad la fija el docente o la
      sortea el generador? (La sonda de 1000 Hz ya está resuelta.) Después
      de decidir: las tres capas (coherencia en la ficha, paciente que no
      cierra umbral, registro del intento). § Edad del paciente
- [ ] 15. **¿Los pacientes están congelados o envejecen?** Sugerencia anotada:
      congelar todo y agregar al recién nacido "horas de vida al momento de
      la cita". § A decidir: ¿los pacientes están congelados o envejecen?
- [ ] 17. **Razón V/I del ABR** (piso normal pasó a 1.0): `v_i_factor` (default
      0.45, ayuda "1.0 = sin caída") ¿se renombra o se recalibra? ¿El límite
      normal sale de `amplitude_v_i_ratio` por población en vez de una
      constante? ¿Los `ABR_NEURAL_PRESETS` siguen dando el contraste?
      § La razón V/I normal es mayor que 1
- [ ] 18. **Efecto de oclusión en el ABR óseo** (postergado con aval del docente):
      pesa cuando haya tone burst de 500 Hz óseo con supraaural contralateral;
      hay que decidir si el panel declara el fono del ruido. § Umbral,
      polaridad y sobreenmascaramiento: los cuatro puntos
- [ ] 19. **Marcado automático del ECochG**: ¿lo ve el alumno o solo el docente?
      Hoy los dos. § Marcado automático
- [ ] 20. **Aviso de reloj desfasado en la app**: `BackendClient.clock_skew()`
      existe y está testeada, pero nadie la llama. ¿Al iniciar sesión o en el
      cartel de "sin conexión"? § El reloj: una sola zona
- [ ] 21. **F5 de cursos (ciclo de vida)**: `code`/`term`/fechas, clonar curso,
      purga por semestre, export CSV. A conversar: cómo se llama el periodo,
      qué arrastra "clonar", qué pasa con el semestre viejo. De esto depende
      que "Todos mis cursos" de la bandeja incluya cursos inactivos.
      § Rediseño de la gestión de cursos en el backend

## Funcionalidades


### Otoscopia: derivación + aprobación docente + fase por alumno
Hoy todo alumno ve la fase 1 (`FASE_FIJA = 0` en `Otoscopia.py`).
§ Otoscopia: derivación + aprobación docente + fase por alumno
- [ ] 24. Derivación del alumno al cerrar la atención (`attendance_action.php`,
      `atendido`), separada de la nota general.
- [ ] 25. Bandeja docente para aprobar/rechazar derivaciones por alumno-paciente.
- [ ] 26. Tabla de progreso alumno-paciente (fase aprobada de cada uno).
- [ ] 27. Motor de selección de fase (clamp a la última), también en la app,
      mostrando el texto libre de la fase.
- [ ] 28. Aviso al alumno al aprobar/rechazar (`inbox_messages`).
- [ ] 29. Historial de derivaciones (quién, cuándo, quién aprobó).
- [ ] 30. Reglas de reintento tras un rechazo.
- [ ] 31. Otoscopía neumática y checklist de membrana sin localización (como
      OtoReport); hoy no se simula insuflación.

### Parámetros de audiometría configurables por curso
Candidatos: efecto oclusivo, IA aérea/ósea/habla, CE, PTA, `GAP_MAX_DB`,
gap significativo. § Parámetros de audiometría configurables por curso
- [ ] 32. Definir la key (`audiometry_params`, un solo blob).
- [ ] 33. Juntar los literales en un `audiometria/params.py` que consulte
      `app_config_store` con el valor actual como default.
- [ ] 34. Entrada en `src/CourseParams.php`, con límites que impidan valores
      imposibles y ayuda mecánica.
- [ ] 35. Confirmar qué pasa con los casos armados cuando un curso cambia un
      parámetro.
- [ ] 36. Unificar `GAP_MAX_DB` (hoy en cliente y backend).
- [ ] 37. CE dependiente de la frecuencia. § Tipo de ruido enmascarante y CE
- [ ] 38. Atenuación interaural del habla por bandas en vez del escalar 45.
      § Curva sombra en logoaudiometría

### Catálogo de cuadros: lo que el motor no puede armar
§ Catálogo de cuadros: lo que el motor todavía no puede armar
- [ ] 39. Reflejo presente con gap (dehiscencia de canal superior, acueducto
      vestibular dilatado).
- [ ] 40. Ósea supranormal (tercera ventana, Pendred, Mondini).
- [ ] 41. Eje temporal / fluctuación (Ménière, CMV, NIHL, salicilatos, tuba
      abierta). El cambio más grande.
- [ ] 42. Asimetría declarada por el cuadro (autoinmune, CMV).
- [ ] 43. Otoscopia ligada al cuadro (OMA, colesteatoma, perforación, glomus,
      atresia).
- [ ] 45. Eje no orgánico (inconsistencias, SRT vs PTA). El Stenger ya
      responde con la casilla del caso, pero el umbral verdadero del oído
      fingido se supone igual al del otro: falta poder cargarlo. § Stat y
      Stenger contra la clínica
- [ ] 46. Procesamiento auditivo central (pruebas dicóticas).
- [ ] 47. Hiperacusia / misofonía como eje del perfil.

### ABR
- [ ] 48. Conectar al modelo los 17 parámetros de `UNCONNECTED_SETTINGS`
      (envolvente del burst, ventana, notch, suavizado…): leerlo, testearlo y
      sacarlo de la lista. § Parámetros avanzados del ABR
- [ ] 49. Normativa: el tramo de 1 a 3 años cae en `child` (valores de adulto);
      burst de 1-4 kHz sigue derivado. § ABR: normativa anclada en bibliografía
- [ ] 50. Ficha PDF: tabla de umbrales por vía ósea (`umbral_por_estimulo_oseo`
      ya se calcula). § ABR: catálogo real de estímulos
- [ ] 51. Ficha de estudio: mostrar el ECochG. § Electrococleografía: el motor
- [ ] 67. Ficha de estudio y vista previa del editor para MLR/CAEP/P300/MMN
      (hoy solo el bloque numérico en la ficha ABR). § Latencia media y tardía
- [ ] 68. Estímulos de habla (/ba/, /da/) y complejo de cambio acústico (ACC)
      para los tardíos: hoy solo click y burst. § Latencia media y tardía

### EOA
- [ ] 52. Parámetros propios del TEOAE en la ficha (reproducibilidad,
      estabilidad, nivel del click, barridos, jitter; y supresor SFOAE,
      L1/L2 DP) por oído en `cases.data['EOAS'][lado]`, leídos por el
      cliente y mostrados en el PDF. § La ficha de OEA no configura las
      transientes

### VEMP
- [ ] 53. Umbral y sintonía editables en la ficha (`_vemp.php`,
      `CaseForm::parseVemp`) para armar un hidrops a mano. § VEMP v2
- [ ] 54. Impedancia de electrodos (un campo más de `Ajustes`). § VEMP v2

### Impedanciometría
- [ ] 55. Compliance y presión exactas en la ficha: sortearlas en el backend al
      crear el caso y que la app las lea. § La compliance y la presión del
      timpanograma no se pueden anticipar

### Respaldos
- [ ] 87. Mejorar los respaldos (él, 2026-11-27: "debemos mejorar mucho el
      sistema de respaldo", para después). Hoy: manuales, solo la base (no
      informes ni fotos de data/), sin comprimir, sin retención (13 copias,
      1,8 GB) y todos en el mismo hosting. Idea conversada: diario por el
      Cron de cPanel (sí hay), comprimido y verificado, retención 7/4/6 más
      los marcados a mano, y una copia fuera del servidor.

### Seguimiento del estudiante
- [ ] 86. Roadmap en `docs/roadmap_seguimiento.md`: estado de cada examen,
      revisar contra el registro real lo que ya se mide (fase 1: otoscopía
      explicada por el chat, preguntas de los diapasones), lo que falta del
      audiómetro (62, 64, 80, 81), electrofisiología con las reglas del
      OSCE (82),
      seguimiento en el tiempo por alumno y lo que escribe el alumno (83).
      § Panel reordenado: una sola técnica por atención
- [ ] 88. La conversación como canal (él, 2026-11-27: "muchas cosas se
      explican en el chat y eso está bueno, de hecho es mucho mejor"; para
      otras tandas): lo que el alumno explica o pide por el chat cuenta en
      los indicadores y, cuando corresponde, activa la simulación, como hoy
      "duérmase". Hoy solo cuenta la explicación de la otoscopía, los
      diapasones y la Z (EquiposTecnica::EXPLICA_CHAT).
- [ ] 89. Informe de cierre del curso desde el panel (versión interna y para
      presentar), con la IA redactando el resumen desde cifras ya
      calculadas. Plan en docs/plan_informe_cierre.md (F1-F4).

### Audiometría: leer el examen desde el registro
§ Audiometría: leer el examen del alumno desde el registro
- [ ] 62. Enmascaramiento: nivel inicial del ruido y búsqueda de la meseta
      paso a paso. Cuándo enmascarar y si el ruido quedó en la meseta ya
      están (T04). § Pruebas que correspondían y enmascaramiento en el indicador
- [ ] 64. Técnica de la logoaudiometría y de cada supraliminar (cómo se
      hacen). Cuáles correspondían ya está (T05). § Pruebas que
      correspondían y enmascaramiento en el indicador
- [ ] 83. Otoscopía: comparar con un LLM la descripción libre del alumno
      contra la del docente ("Lo que muestra la foto"), guardando el
      resultado; y describir las fases 2 en adelante. § Lo que muestra la
      foto de otoscopía, en la ficha del caso
- [ ] 82. Otoscopía, diapasones e impedanciometría ya se evalúan por
      atención (T06-T08) y entran a la técnica del dashboard, la ficha del
      alumno, Avance y el PDF del curso (`~/Escritorio/indicadores_etmp176`).
      Falta: registrar acción por acción EOA, potenciales y VEMP en la app
      (hoy solo queda el informe final) y, con eso, sus indicadores. § Técnica de otoscopía, diapasones
      e impedanciometría en la atención · § Panel reordenado: una sola
      técnica por atención
- [ ] 80. Indicador del deterioro tonal: con `audio_deterioro_tonal` (qué
      prueba dedujo el motor, oído, frecuencia, `inicio_sl`) decir "hizo
      Carhart en OD 1000 Hz partiendo en el umbral" y revisar el cronómetro
      según la prueba elegida: Carhart reinicia en cada subida y termina con
      un minuto entero en un nivel; Rosemberg no reinicia y corta a los 60 s
      totales. Hoy los dos cuentan juntos como "supraliminar".
      § Carhart y Rosemberg: un solo botón, la prueba sale del nivel de partida
- [ ] 81. Indicador del Reger: con `audio_reger_respuesta` (las dos
      presentaciones comparadas y la respuesta) revisar los requisitos
      (mismo oído; una frecuencia conservada como referencia y otra
      patológica sobre 20 dB HL; diferencia entre 20 y 40 dB), que la
      referencia suba de 20 en 20 y la patológica se iguale de 5 en 5, y
      deducir lo que debió anotar (reclutamiento sí/no) contra el patrón del
      caso. Hoy cuenta solo como "supraliminar".
      § Reger: balance monoaural bifrecuencial

### Montaje de electrodos
§ Electrodos sobre una cabeza giratoria, sin 3D en vivo
- [ ] 71. Montaje en el AABR (hoy impedancia fija de 20 kΩ) y, en el ECochG,
      que el activo en el conducto cuente solo si está en el oído que se
      estimula. ABR, ECochG y corticales ya registran con lo puesto en la
      pestaña Electrodos.
- [ ] 72. Sitios del cuerpo (ECM, esternón, clavícula, nuca) para el VEMP:
      fotografiar la persona de pie de labyrinthus3d.
- [ ] 76. Fonos de inserción en el ASSR (hoy no los mira) y la profundidad
      de inserción en la atenuación interaural. § Fonos de inserción en la
      cabeza de electrodos

### Voces sintéticas
§ Voces sintéticas con Google: plan. Avance en `docs/roadmap_voces.md`
- [ ] 70. Voces del paciente: rehacer las palabras que suenan mal (falta que
      el autor diga cuáles). § Voces del paciente completas, por edad y sexo

### Nariz y sueño
- [ ] 73. Los ocho equipos de H25 a H32 (rinoscopía, rinomanometría,
      rinometría, olfatometría, prick, espirometría, PSG, CPAP), como demo
      interna que solo ve el admin. Fases en `docs/roadmap_nasal.md`.
      § Nariz: todo en LabSim, como demo interna
- [ ] 74. Indicadores de técnica de los equipos nasales sobre lo que ya
      registran (`rm_`, `ra_`, `rs_` en action_logs), como el T01 del
      audiómetro; qué medir lo decide él. Con eso, ver si se saca la pestaña
      "Lo que el equipo no sabe" de la app.
      § Equipos nasales: cada acción y todas las variables a action_logs

### Práctica deliberada
- [ ] 78. Asistente de procedimientos: en la práctica deliberada el alumno
      no tiene a quién preguntar cómo se hace una prueba (p. ej. un Fowler);
      en el práctico eso lo resuelve el docente. Idea sin diseñar.
      § Asistente de procedimientos para la práctica deliberada (idea)

### Sin servidor
- [ ] 75. El práctico cuando el hosting se cae: DNS fuera de HostArmada,
      plan B en modo invitado y, a diseñar, práctico sin servidor (casos
      bajados antes, llave del docente, todo sube al volver). Opciones en
      `docs/roadmap_sin_servidor.md`. § El práctico cuando el hosting se cae
- [ ] 76. App resistente a un servidor lento o intermitente (06-11: 50-83 %
      de paquetes perdidos). Hechos: reintentos, conexión compartida,
      abrir y cerrar la atención con cola local, práctica libre guardada en
      el equipo. Faltan: chat que reintenta solo, indicador de conexión,
      respuestas más livianas, y abrir con la app recién abierta sin red.
      Plan en `docs/roadmap_sin_servidor.md`. § Servidor lento o intermitente

### Módulos por curso
- [ ] 77. Quitar el bloqueo de módulos por curso (course_modules,
      GATED_MODULE_CODES, Courses::MODULES en el panel): "es una basura"
      (él, 2026-11-06). Queda solo ocultar los módulos en estado beta.
      Al quitarlo, `ui_helpers.VENTANA_DE` y los `con_otoscopia/con_acumetria`
      de la ventana OT/AC sobran.

### Manuales
- [ ] 65. Manual del docente (plan y fases en `docs/manual/ROADMAP.md`).
      § Manuales del estudiante y del docente

### Menores
- [ ] 56. Los `print()` de ABR, EOA y VEMP son de error; si algún día imprimen
      datos del caso, pasarlos a `debug_print`. § Consola: los volcados de
      depuración solo para docente
