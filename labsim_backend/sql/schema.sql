-- labsim_backend schema (SQLite)
-- Pensado para hosting compartido, ~14 clientes: SQLite en modo WAL soporta
-- bien varios lectores concurrentes + un escritor ocasional, y no requiere
-- crear una base MySQL aparte en el panel del hosting (solo un archivo).
-- Sync incremental via columna updated_at (no requiere websockets: los
-- clientes hacen polling a /api/sync.php?since=<updated_at>).

PRAGMA foreign_keys = ON;

-- version = '1.3' (OIDC, columnas issuer.. jwks_url) o '1.1' (OAuth1,
-- columnas consumer_key/shared_secret) -- se soportan ambas a la vez
-- porque no todas las Moodle tienen bien expuesto el LTI Advantage.
CREATE TABLE IF NOT EXISTS lti_platforms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    version TEXT NOT NULL DEFAULT '1.3',
    issuer TEXT NOT NULL DEFAULT '',
    client_id TEXT NOT NULL DEFAULT '',
    deployment_id TEXT NOT NULL DEFAULT '',
    auth_login_url TEXT NOT NULL DEFAULT '',
    auth_token_url TEXT NOT NULL DEFAULT '',
    jwks_url TEXT NOT NULL DEFAULT '',
    consumer_key TEXT NOT NULL DEFAULT '',
    shared_secret TEXT NOT NULL DEFAULT '',
    -- Curso de LabSim al que matricula ESTA clave por sí sola: cualquiera
    -- que entre por un launch con estas credenciales queda matriculado ahí
    -- en el acto, sin que nadie vincule el curso de Moodle después del
    -- primer launch (ver Lti::courseForLaunch). Es la vía de una clave por
    -- curso: el docente la crea, la pega en Moodle y el roster se llena
    -- solo. NULL = la clave no matricula por sí sola y todo depende del
    -- vínculo por contexto (course_lti_contexts), que sigue mandando cuando
    -- existe porque es más específico.
    default_course_id INTEGER REFERENCES courses(id),
    active INTEGER NOT NULL DEFAULT 1
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_lti_platforms_13
    ON lti_platforms (issuer, client_id, deployment_id) WHERE version = '1.3';
CREATE UNIQUE INDEX IF NOT EXISTS idx_lti_platforms_11
    ON lti_platforms (consumer_key) WHERE version = '1.1' AND consumer_key <> '';

-- Nonces de OAuth1 (launch LTI 1.1), anti-replay. Vida corta: migrate.php
-- limpia lo viejo de vez en cuando en cada llamada a Lti::validateLaunch11.
-- user_id/issued_code quedan null hasta que el launch termina de validarse
-- y emite un código -- si el navegador reenvía el mismo POST (F5), launch.php
-- usa esas columnas para reconocer el replay y reusar/renovar el código en
-- vez de fallar con "nonce reutilizado".
-- context_id: contexto LTI del launch que generó issued_code -- lo necesita
-- refresh_code.php para no perder el curso de la sesión al reemitir un
-- código vencido (ver comentario de pairing_codes.context_id).
CREATE TABLE IF NOT EXISTS lti_oauth_nonces (
    consumer_key TEXT NOT NULL,
    nonce TEXT NOT NULL,
    user_id INTEGER REFERENCES users(id),
    issued_code TEXT,
    context_id TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (consumer_key, nonce)
);

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role TEXT NOT NULL CHECK (role IN ('student', 'admin')),
    username TEXT NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    password_hash TEXT,                       -- login local (app de escritorio y portal); una cuenta LTI nace sin él
    -- 1 = el usuario eligió su nombre de login en admin/perfil.php, así que
    -- un launch LTI ya NO lo reescribe (ver Lti::upsertStudentBySub). Sin
    -- esto, cada entrada por Moodle le cambiaba el usuario de la app por
    -- debajo al docente que se había armado uno para tipear.
    username_locked INTEGER NOT NULL DEFAULT 0,
    lti_platform_id INTEGER REFERENCES lti_platforms(id),
    lti_sub TEXT,                             -- id del usuario en Moodle
    permission INTEGER NOT NULL DEFAULT 444,
    modules TEXT,                             -- OBSOLETA: reemplazada por course_modules, ya no se lee ni se escribe
    active INTEGER NOT NULL DEFAULT 1,
    -- Estudiante demo de un curso (ver courses.demo_user_id más abajo):
    -- role='student' normal, cuenta como matrícula real, pero se excluye de
    -- vistas agregadas por curso (dashboard.php) para no ensuciar
    -- promedios/listados de alumnos reales -- mismo criterio que ya existía
    -- para excluir role='admin' de esas vistas.
    is_demo INTEGER NOT NULL DEFAULT 0,
    -- Preferencias de la app de escritorio (atajos, mouse para zurdos):
    -- JSON, ver src/UserPrefs.php. Viajan con la cuenta, no con el equipo.
    prefs TEXT NOT NULL DEFAULT '{}',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (lti_platform_id, lti_sub)
);
-- La UNIQUE de la columna distingue mayúsculas, así que dejaba convivir a
-- "Nico" y "nico" como cuentas distintas (por los caminos que no pasan por
-- Users::usernameTaken: alta desde Usuarios y upsert de LTI). Como el login
-- compara el username tal cual, esas dos cuentas son una trampa: quien tipea
-- el caso distinto no entra aunque "su" usuario exista. Este índice las
-- prohíbe, y de paso es el que usan las búsquedas con COLLATE NOCASE.
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username_nocase ON users (username COLLATE NOCASE);

-- Códigos de emparejamiento temporales: puente entre el login LTI (navegador)
-- y la app de escritorio, que no puede recibir el redirect del LMS.
-- lti_platform_id/context_id: contexto LTI de origen de este código (NULL si
-- se emitió fuera de un launch, ej. login local). Se resuelve a course_id en
-- vivo vía Lti::findCourseForContext() al leer config -- no se cachea acá
-- porque course_lti_contexts es N:1 (varios códigos LTI pueden apuntar al
-- mismo curso, o relinkearse) y un course_id guardado en la fila se
-- desincronizaría.
CREATE TABLE IF NOT EXISTS pairing_codes (
    code TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id),
    lti_platform_id INTEGER REFERENCES lti_platforms(id),
    context_id TEXT,
    expires_at TEXT NOT NULL,
    used INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Token de un solo uso para el handoff desde el launch LTI (dentro del
-- iframe de Moodle, cookie de tercero) hacia el portal admin/docente
-- (pestaña nueva, primer partido) -- ver Auth::issuePortalSsoToken() y
-- admin/sso.php. Vida corta (60s), un solo uso.
CREATE TABLE IF NOT EXISTS portal_sso_tokens (
    token TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id),
    expires_at TEXT NOT NULL,
    used INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Tokens de sesión de la app (bearer opaco, revocable). Reemplaza JWT del
-- lado app<->backend: más simple de invalidar desde el panel admin.
-- lti_platform_id/context_id: mismo criterio que pairing_codes (arriba) --
-- contexto LTI de origen de esta sesión, NULL si no vino de un launch LTI
-- (login local admin). El curso se resuelve en vivo, nunca se cachea acá.
CREATE TABLE IF NOT EXISTS tokens (
    token TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id),
    lti_platform_id INTEGER REFERENCES lti_platforms(id),
    context_id TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Nonces/state de OIDC (LTI login flow), de vida corta. user_id/issued_code
-- (ver comentario de lti_oauth_nonces arriba) cumplen el mismo rol acá para
-- el flujo LTI 1.3: reconocer el replay del mismo state/id_token y renovar
-- expires_at en vez de fallar con "state inválido o expirado".
-- context_id: mismo motivo que lti_oauth_nonces.context_id (arriba).
CREATE TABLE IF NOT EXISTS lti_states (
    state TEXT PRIMARY KEY,
    nonce TEXT NOT NULL,
    lti_platform_id INTEGER NOT NULL REFERENCES lti_platforms(id),
    user_id INTEGER REFERENCES users(id),
    issued_code TEXT,
    context_id TEXT,
    expires_at TEXT NOT NULL
);

-- Primer diseño (agenda con 1 alumno por fila) resultó no calzar con el
-- modelo real: la agenda es una cola compartida, cualquier alumno puede
-- atender cualquier cita, y cada uno lleva su propio progreso. Se reemplazó
-- por cases/appointments/attendances más abajo, y patients se reintrodujo
-- con diseño distinto (paciente como entidad propia, reusada entre citas y
-- casos -- antes rut/nombre/apellido/fecha_nac vivían embebidos y
-- duplicados en cada fila de appointments). Este archivo se re-ejecuta en
-- cada "aplicar schema" (ver public/api/migrate.php) -- por eso el DROP TABLE
-- de `agenda`/`patients` que hizo ese cambio la primera vez YA NO va acá:
-- dejarlo habría vuelto a intentar dropear `patients` en cada corrida
-- posterior, y una vez que tiene filas reales con cases/appointments
-- apuntándole por FK, ese DROP truena con "FOREIGN KEY constraint failed"
-- (o, peor, si foreign_keys llegara a estar OFF, borraría todo sin avisar).
-- Ver Db::migratePatientsIfNeeded() para instalaciones que ya tenían
-- appointments/cases sin patient_id.
CREATE TABLE IF NOT EXISTS patients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rut TEXT NOT NULL DEFAULT '',
    nombre TEXT NOT NULL DEFAULT '',
    apellido TEXT NOT NULL DEFAULT '',
    fecha_nac TEXT NOT NULL DEFAULT '',
    -- Historia clínica base del paciente: texto libre editado por el admin
    -- en case_create.php (Patients::updateHistoriaClinica). Distinto de
    -- attendances.nota, que es la nota individual de cada alumno por
    -- atención -- esa no se toca desde acá.
    historia_clinica TEXT NOT NULL DEFAULT '',
    -- Nota privada del docente (ej. la patología real que representa el
    -- caso). Solo se edita/lee desde el panel admin (case_create.php) --
    -- nunca se cascadea a cases.data ni se sincroniza al cliente de
    -- escritorio, para que jamás llegue a la ficha que ve el alumno.
    comentario_docente TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
-- rut='' no es identificador real (citas legado sin rut) -- no debe forzar
-- unicidad entre esas filas.
CREATE UNIQUE INDEX IF NOT EXISTS idx_patients_rut ON patients(rut) WHERE rut <> '';

-- Casos clínicos (antes cases.json). id = mismo case_id que ya usa la app.
CREATE TABLE IF NOT EXISTS cases (
    id TEXT PRIMARY KEY,
    data TEXT NOT NULL,               -- JSON: Anamnesis, audiometría, etc. (definición del caso)
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    patient_id INTEGER REFERENCES patients(id),
    -- Autoría de la ficha, para la tabla de patients.php: quién armó el caso
    -- y quién lo tocó por última vez. Solo el id (los usuarios nunca se
    -- borran, se desactivan con active=0), el nombre se resuelve con JOIN a
    -- users para que un cambio de display_name se refleje en fichas viejas.
    -- NULL = fila anterior a estas columnas que el backfill no pudo resolver
    -- desde admin_audit_log (ver Db::migrateCaseAuthorshipIfNeeded).
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER REFERENCES users(id),
    updated_by INTEGER REFERENCES users(id),
    -- Carpeta de la biblioteca de fichas (admin/patients.php). NULL = suelta,
    -- "Sin carpeta". Es UNA carpeta por ficha a propósito: una ficha vive en
    -- un lugar, como un archivo, y así "mover" es una operación que se
    -- entiende sin explicar. Si alguna vez hace falta que una ficha esté en
    -- dos lados, eso son etiquetas y es otra tabla, no este campo.
    folder_id INTEGER REFERENCES case_folders(id),
    -- Archivada: fuera de la vista por defecto y fuera del selector de
    -- "agendar caso nuevo", pero NO borrada -- sus citas, atenciones e
    -- historial siguen intactos, y una ficha archivada que todavía tiene
    -- citas vivas se sigue atendiendo. Es el lugar donde van a parar los
    -- casos de semestres pasados sin tener que decidir si se borran.
    archived_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_cases_patient_id ON cases(patient_id);
CREATE INDEX IF NOT EXISTS idx_cases_folder_id ON cases(folder_id);
-- la fecha del caso sin leer el caso (ver idx_reports_fechas): la clave de la caché de la técnica
CREATE INDEX IF NOT EXISTS idx_cases_fecha ON cases(id, updated_at);

-- Carpetas de la biblioteca de fichas clínicas (admin/patients.php). Son
-- planas a propósito: sin carpetas dentro de carpetas, que en una biblioteca
-- de doscientos casos no ordena nada y obliga a navegar en vez de filtrar.
-- Borrar una carpeta NO borra sus fichas: quedan sueltas (folder_id = NULL).
CREATE TABLE IF NOT EXISTS case_folders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER REFERENCES users(id)
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_case_folders_name ON case_folders (name COLLATE NOCASE);

-- Citas de la agenda (antes cada fila de schedule.json["agenda_1"]).
-- Compartidas: cualquier alumno puede atenderlas (ver attendances abajo).
CREATE TABLE IF NOT EXISTS appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    fecha TEXT NOT NULL DEFAULT '',   -- 'dd-MM-yy', vacío = paciente sin agendar aún
    hora TEXT NOT NULL DEFAULT '',    -- 'HH:mm'
    -- rut/nombre/apellido/fecha_nac: caché desnormalizada, NO fuente de
    -- verdad -- la identidad real vive en patients (patient_id abajo) y se
    -- escribe siempre a través de Patients::upsertByRut()/update(), que
    -- cascadea el cambio a todas las citas del mismo paciente. Se dejan acá
    -- (en vez de sacarlas y hacer JOIN en cada lectura) para no tocar
    -- sync.php/admin_dump.php/dashboard.php/student.php ni el cliente
    -- Python, que asumen estos 4 nombres de columna tal cual en el JSON.
    rut TEXT NOT NULL DEFAULT '',
    nombre TEXT NOT NULL DEFAULT '',
    apellido TEXT NOT NULL DEFAULT '',
    fecha_nac TEXT NOT NULL DEFAULT '',
    procedimiento TEXT NOT NULL DEFAULT '',
    case_id TEXT REFERENCES cases(id),
    nota_admin TEXT NOT NULL DEFAULT '',
    cancelada INTEGER NOT NULL DEFAULT 0, -- columna sin uso, se dejó de leer/escribir; siempre 0
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- NULL en las 3 = cola compartida de siempre (comportamiento sin curso).
    -- Ver Db::migrateCoursesIfNeeded() para instalaciones que ya tenían esta
    -- tabla sin estas columnas -- acá van inline para que una instalación
    -- NUEVA (install.php, que solo aplica este schema una vez) las tenga
    -- de entrada sin depender de esa migración.
    course_id INTEGER REFERENCES courses(id),
    assigned_student_id INTEGER REFERENCES users(id),
    assigned_group_id INTEGER REFERENCES student_groups(id),
    patient_id INTEGER REFERENCES patients(id),
    -- Intento de práctica deliberada (ver practice_cases): NULL = cita de
    -- práctico, la de siempre. Cada vez que el alumno abre un paciente de la
    -- lista de práctica se crea una cita propia, asignada a él, con este id;
    -- así atención, informes, chat y técnica funcionan sin cambios. Toda
    -- vista de la agenda o estadística de prácticos filtra
    -- `practice_id IS NULL` (ver Practica::sinPractica).
    practice_id INTEGER REFERENCES practice_cases(id),
    -- Intento de un paciente de la práctica libre por carpetas (ver
    -- practice_items). Los de practice_id quedan como historia. Hacia la app
    -- los dos salen como practice_id (Db::castAppointment): para ella solo
    -- dice "es un intento".
    practice_item_id INTEGER REFERENCES practice_items(id),
    -- Agenda relativa (Db::migrateAgendaRelativaIfNeeded): minutos de
    -- atención de este paciente. NULL = cita de hora fija. Con duración, la
    -- hora solo ordena el día: la app arma el horario del alumno desde que
    -- ingresa, sumando las duraciones en ese orden.
    duracion_min INTEGER,
    -- Continuación de una atención incompleta (Continuaciones.php): la cita
    -- original. Solo del alumno que la pidió (assigned_student_id).
    continua_de INTEGER REFERENCES appointments(id)
);
CREATE INDEX IF NOT EXISTS idx_appointments_updated ON appointments (updated_at);
CREATE INDEX IF NOT EXISTS idx_appointments_practice ON appointments (practice_id);
CREATE INDEX IF NOT EXISTS idx_appointments_practice_item ON appointments (practice_item_id);
CREATE INDEX IF NOT EXISTS idx_appointments_fecha ON appointments (fecha);
CREATE INDEX IF NOT EXISTS idx_appointments_rut ON appointments (rut);
CREATE INDEX IF NOT EXISTS idx_appointments_patient_id ON appointments (patient_id);

-- Lista de práctica deliberada de un curso: pacientes que el alumno puede
-- abrir cuando quiera (en su casa, por ejemplo), cuantas veces quiera. No
-- tienen fecha ni hora: cada intento es una cita propia en appointments
-- (practice_id). Quitar un paciente de la lista lo desactiva (active = 0) y
-- no lo borra: los intentos ya hechos siguen apuntando acá.
-- show_study_sheet: al cerrar un intento, el alumno puede bajar la ficha de
-- estudio del caso para comparar con lo que obtuvo. Lo decide el docente
-- por paciente, y vale lo que diga ahora (también para intentos viejos).
CREATE TABLE IF NOT EXISTS practice_cases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id INTEGER NOT NULL REFERENCES courses(id),
    case_id TEXT NOT NULL REFERENCES cases(id),
    procedimiento TEXT NOT NULL DEFAULT '',
    show_study_sheet INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER REFERENCES users(id),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (course_id, case_id)
);

-- Práctica libre (2026-10-28): los pacientes del libro, en carpetas (una por
-- capítulo) con el orden que se les dé. Es la misma para todos, con o sin
-- curso; reemplaza a la lista por curso de practice_cases. Un paciente puede
-- estar en más de una carpeta (los del libro aparecen en varios capítulos).
-- Quitar uno o borrar una carpeta los desactiva: los intentos siguen
-- apuntando acá. Ver Practica.php.
CREATE TABLE IF NOT EXISTS practice_folders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    orden INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1,
    -- 1 = solo la ve el admin (permission 777): demo interna, ver Practica::lista.
    solo_admin INTEGER NOT NULL DEFAULT 0,
    -- La carpeta que la contiene en la app (el libro): sus carpetas son los
    -- capítulos. NULL = suelta, arriba. Ver Practica::lista.
    grupo TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER REFERENCES users(id),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS practice_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    folder_id INTEGER NOT NULL REFERENCES practice_folders(id),
    case_id TEXT NOT NULL REFERENCES cases(id),
    procedimiento TEXT NOT NULL DEFAULT '',
    show_study_sheet INTEGER NOT NULL DEFAULT 0,
    orden INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by INTEGER REFERENCES users(id),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (folder_id, case_id)
);
CREATE INDEX IF NOT EXISTS idx_practice_items_folder ON practice_items (folder_id, orden);

-- Progreso de CADA alumno sobre una cita (antes entry[8], el dict por
-- username). Varios alumnos pueden tener fila propia para la misma cita.
CREATE TABLE IF NOT EXISTS attendances (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    appointment_id INTEGER NOT NULL REFERENCES appointments(id),
    student_id INTEGER NOT NULL REFERENCES users(id),
    estado TEXT NOT NULL CHECK (estado IN ('atendiendo', 'atendido', 'no_show')),
    nota TEXT NOT NULL DEFAULT '',
    hora_real TEXT NOT NULL DEFAULT '',
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Veces que el docente pidió desde el panel reiniciar el montaje de
    -- electrodos (piel nueva): la app lo aplica al sincronizar.
    montaje_reinicio INTEGER NOT NULL DEFAULT 0,
    UNIQUE (appointment_id, student_id)
);
CREATE INDEX IF NOT EXISTS idx_attendances_updated ON attendances (updated_at);
CREATE INDEX IF NOT EXISTS idx_attendances_student ON attendances (student_id);

-- Informes de módulos "de examen" (ABR, EOA, VEMP, electrococleografía...):
-- a diferencia de audiometría/impedanciometría (que hoy no guardan un
-- resultado consolidado, solo action_logs), estos módulos SÍ producen un
-- documento final que hay que persistir y poder descargar como PDF. Un
-- informe por atención y tipo -- UNIQUE(attendance_id, tipo): el alumno
-- puede rehacerlo (upsert) mientras la atención sigue 'atendiendo'; una vez
-- 'atendido' (attendances.estado) queda fijo, lo aplica el endpoint que
-- escribe acá (report_upload.php), no una constraint de la tabla. La
-- próxima atención al mismo paciente es un attendance_id nuevo -> informe
-- nuevo; el historial es simplemente todas las filas de este alumno.
CREATE TABLE IF NOT EXISTS reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    attendance_id INTEGER NOT NULL REFERENCES attendances(id),
    tipo TEXT NOT NULL CHECK (tipo IN ('ABR', 'AABR', 'EOA', 'VEMP', 'ELECTROCOCLEO', 'PEALM', 'CAEP', 'P300', 'MMN', 'ASSR', 'OTOSCOPIA', 'RINOMANOMETRIA', 'RINOMETRIA', 'RINOSCOPIA', 'ESPIROMETRIA', 'OLFATOMETRIA', 'PRICK', 'POLISOMNOGRAFIA', 'CPAP')),
    data TEXT NOT NULL,                -- JSON: latencias/amplitudes marcadas, conclusión escrita
    -- Sube en cada guardado. La app manda la versión sobre la que armó el
    -- informe: si no coincide (otro equipo, un retomar sin red) la que se
    -- pisa va a report_versions en vez de perderse.
    version INTEGER NOT NULL DEFAULT 1,
    -- Sin columna para el nombre del PDF: es determinista a partir de id
    -- (ver ReportFile::pdfPath()), igual que las imágenes.
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (attendance_id, tipo)
);
-- Con updated_at: la fecha de un informe sale del índice. En la fila va
-- después de data, y leerla obliga a recorrer el informe entero (los 26 MB
-- de informes, con la base fría, hacían tardar 10 s al dashboard, 2026-11-30).
CREATE INDEX IF NOT EXISTS idx_reports_fechas ON reports (attendance_id, tipo, updated_at);

-- Informes pisados por una subida que no partía de ellos (ver
-- reports.version y report_upload.php): el alumno siguió en otro equipo,
-- o retomó sin red y el módulo arrancó vacío. Solo los datos (marcas,
-- conclusión); las imágenes se rehacen con ellos. Se ven y se restauran
-- desde la ficha del alumno en el admin.
CREATE TABLE IF NOT EXISTS report_versions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id INTEGER NOT NULL REFERENCES reports(id),
    version INTEGER NOT NULL,
    data TEXT NOT NULL,
    guardado_at TEXT NOT NULL,         -- updated_at que tenía esa versión
    reemplazado_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_report_versions_report ON report_versions (report_id);

-- Registro de acciones del estudiante (reemplaza el print a consola).
-- El cliente junta eventos localmente y los sube en lotes -> nunca streaming.
CREATE TABLE IF NOT EXISTS action_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    client_ts TEXT NOT NULL,          -- hora en el cliente cuando ocurrió
    action TEXT NOT NULL,
    payload TEXT,                     -- JSON
    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_logs_user_ts ON action_logs (user_id, client_ts);
-- Los registros de un alumno desde uno dado (SesionesAlumno) y el último
-- (Db::rastroAtencion) salen de acá sin recorrer los suyos uno por uno.
CREATE INDEX IF NOT EXISTS idx_logs_user_id ON action_logs (user_id, id);

-- Configuración compartida (equivalente a preferences.json / config_*.json,
-- pero editable por el admin y sincronizada a todos). course_id NULL =
-- default global; una fila con course_id resuelto override-ea ese default
-- solo para ese curso (ej. tabla normativa de un examen -- ABR primero,
-- P300/electrococleografía después -- que un docente puede querer distinta
-- a la que trae la app por defecto, sin recompilar). El curso se resuelve
-- en vivo desde el contexto LTI de la sesión (ver Lti::findCourseForContext,
-- mismo criterio que course_modules), nunca se cachea acá.
CREATE TABLE IF NOT EXISTS app_config (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    k TEXT NOT NULL,
    course_id INTEGER REFERENCES courses(id),
    v TEXT NOT NULL,                  -- JSON
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
-- A lo más una fila global por key y una override por (key, curso). No es
-- una PK compuesta porque SQLite trata cada NULL como distinto en un índice
-- UNIQUE normal -- (k, course_id) con course_id nullable dejaría crear más
-- de una fila global por key sin avisar. Mismo patrón que idx_patients_rut
-- (arriba): índices parciales, uno por lado de la nulidad.
CREATE UNIQUE INDEX IF NOT EXISTS idx_app_config_global ON app_config(k) WHERE course_id IS NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_app_config_course ON app_config(k, course_id) WHERE course_id IS NOT NULL;

-- Config del LLM que hace de "paciente conversacional" (chat de texto en la
-- app). Fila única (id=1) -- APARTE de app_config a propósito: app_config
-- se manda entero a todos los alumnos por sync.php/admin_dump.php, y acá
-- vive el api_key del proveedor, que no puede llegar al cliente. Solo un
-- endpoint del backend (que hace el llamado al LLM por el estudiante) debe
-- leer esta tabla.
CREATE TABLE IF NOT EXISTS llm_config (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    provider TEXT NOT NULL DEFAULT 'deepseek',
    api_key TEXT NOT NULL DEFAULT '',
    api_base_url TEXT NOT NULL DEFAULT 'https://api.deepseek.com',
    model TEXT NOT NULL DEFAULT 'deepseek-chat',
    temperature REAL NOT NULL DEFAULT 0.7,
    max_tokens INTEGER NOT NULL DEFAULT 400,
    -- Presupuesto propio del borrador de anamnesis (ver AnamnesisDraft). No
    -- puede compartir max_tokens con el chat: ahí 400 alcanza y sobra para
    -- una respuesta hablada, mientras que acá el JSON completo ya ocupa
    -- varios cientos y un modelo de razonamiento gasta el presupuesto
    -- ANTES de escribir -- con 400 devuelve el razonamiento cortado y el
    -- content vacío.
    anamnesis_max_tokens INTEGER NOT NULL DEFAULT 6000,
    -- Modelo propio del borrador de anamnesis. Vacío = usa `model`, el
    -- general. Existe porque las dos tareas piden cosas opuestas: el chat
    -- con el paciente se beneficia de un modelo que razona, y el borrador
    -- solo tiene que devolver un JSON de seis campos -- ahí razonar es
    -- tiempo, plata y fallas por presupuesto, sin mejorar el resultado.
    anamnesis_model TEXT NOT NULL DEFAULT '',
    -- Vacío = usa LlmConfig::DEFAULT_PROMPT (ver ese archivo) -- así un
    -- "restablecer" no requiere guardar el texto largo acá también.
    system_prompt_template TEXT NOT NULL DEFAULT '',
    -- Vacío = usa LlmConfig::DEFAULT_OIRS_PROMPT -- prompt del evaluador que
    -- OirsEvaluator llama al cerrar una atención para redactar (o no) un
    -- aviso (ver inbox_messages abajo). Mismo criterio "vacío = default"
    -- que system_prompt_template, editable desde Admin -> IA Paciente.
    oirs_prompt_template TEXT NOT NULL DEFAULT '',
    -- Vacío = usa LlmConfig::DEFAULT_SALA_PROMPT -- prompt de las consultas
    -- en que el paciente viene acompañado (ver Sala.php): el modelo
    -- interpreta a todos los presentes y decide en cada turno quién
    -- contesta. Un paciente que viene solo no lo usa: sigue con
    -- system_prompt_template.
    sala_prompt_template TEXT NOT NULL DEFAULT '',
    -- Tarifas del proveedor en USD por millón de tokens, para poder
    -- traducir a plata lo que se anota en llm_usage. Van acá y no
    -- hardcodeadas porque cambian seguido, y separadas en tres porque un
    -- token de prompt que pegó en la cache cuesta unas 50 veces menos que
    -- uno que no -- con un solo precio de entrada el número no se parece a
    -- la factura. Son las tarifas de PRECIO PLENO: en la franja rebajada
    -- se les aplica LlmUsage::OFFPEAK_FACTOR al calcular.
    price_cache_hit REAL NOT NULL DEFAULT 0,
    price_cache_miss REAL NOT NULL DEFAULT 0,
    price_output REAL NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 0,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Consumo de la API del LLM, una fila por llamada (ver LlmUsage.php).
--
-- Existe porque DeepSeek no expone ningún endpoint de consumo: su API solo
-- dice cuánto saldo queda, y el desglose por día o por modelo vive
-- únicamente en su panel web. Sin esta tabla no hay forma de saber qué
-- parte del gasto se va en el chat con el paciente y qué parte en los
-- borradores de anamnesis.
--
-- Se guardan tokens y no plata: el precio cambia, así que el costo se
-- calcula al mostrar con las tarifas de llm_config -- corregir una tarifa
-- mal escrita arregla el histórico entero.
CREATE TABLE IF NOT EXISTS llm_usage (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    -- chat_paciente | sala | anamnesis | oirs | prueba (ver LlmUsage::TAREAS)
    tarea TEXT NOT NULL DEFAULT '',
    model TEXT NOT NULL DEFAULT '',
    provider TEXT NOT NULL DEFAULT '',
    -- Sin REFERENCES a propósito: es contabilidad, no datos del curso. Con
    -- la FK puesta, borrar un curso o un alumno quedaría bloqueado por
    -- filas de estadística, que es exactamente al revés de lo que importa.
    course_id INTEGER,
    user_id INTEGER,
    -- Desglose del prompt: lo que pegó en cache y lo que no. Si el
    -- proveedor no reporta el corte, todo entra como miss (de más, nunca de
    -- menos). completion YA incluye razonamiento; ese se guarda aparte solo
    -- para poder mostrar cuánto del gasto se fue en pensar.
    cache_hit INTEGER NOT NULL DEFAULT 0,
    cache_miss INTEGER NOT NULL DEFAULT 0,
    completion INTEGER NOT NULL DEFAULT 0,
    razonamiento INTEGER NOT NULL DEFAULT 0,
    total INTEGER NOT NULL DEFAULT 0,
    -- peak | offpeak. Se estampa al momento de la llamada porque el precio
    -- depende de CUÁNDO se hizo: calcularlo después, con la franja en que
    -- uno mira el panel, daría cualquier cosa.
    ventana TEXT NOT NULL DEFAULT 'peak',
    -- 0 = el proveedor cobró pero no devolvió texto usable (típico del
    -- modelo de razonamiento que se queda sin presupuesto pensando). Se
    -- anota igual: es gasto real, y verlo subir es la señal de que hay que
    -- tocar el máximo de tokens.
    ok INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_llm_usage_created ON llm_usage(created_at);
CREATE INDEX IF NOT EXISTS idx_llm_usage_course ON llm_usage(course_id, created_at);

-- Historial de los chats "hablar con el paciente" (LlmChat) -- cada turno
-- (mensaje del alumno + respuesta del LLM) queda como dos filas, para poder
-- reconstruir/estudiar la conversación completa por atención más adelante.
-- Solo se guarda cuando el chat corre dentro de una atención real (ver
-- llm_chat.php): el "Atender (prueba)" del admin no manda appointment_id
-- justamente para no dejar rastro de sus pruebas acá.
CREATE TABLE IF NOT EXISTS llm_chat_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    appointment_id INTEGER NOT NULL REFERENCES appointments(id),
    student_id INTEGER NOT NULL REFERENCES users(id),
    case_id TEXT NOT NULL REFERENCES cases(id),
    role TEXT NOT NULL CHECK (role IN ('user', 'assistant')),
    content TEXT NOT NULL,
    -- Quién habló, ahora que el paciente puede venir acompañado (ver
    -- Sala.php): id de la persona dentro del caso + su etiqueta ya armada
    -- ("Rosa (Madre)"). Se guarda la etiqueta y no solo el id porque la
    -- sala del caso puede editarse después y la conversación tiene que
    -- seguir leyéndose como ocurrió. Vacío en las filas anteriores a esto
    -- y en los turnos del alumno (role='user').
    speaker_id TEXT NOT NULL DEFAULT '',
    speaker_label TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_llm_chat_logs_appt ON llm_chat_logs (appointment_id, student_id);

-- Retroalimentación del docente sobre un turno puntual de la conversación
-- (Admin -> Ficha del alumno -> Ver atención, chat_detail.php): un comentario
-- queda amarrado a la fila exacta de llm_chat_logs a la que responde, para
-- poder pintarlo a esa misma altura en la vista de la conversación.
CREATE TABLE IF NOT EXISTS chat_comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    chat_log_id INTEGER NOT NULL REFERENCES llm_chat_logs(id),
    teacher_id INTEGER NOT NULL REFERENCES users(id),
    comment TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_chat_comments_log ON chat_comments (chat_log_id);

-- Retroalimentación del docente sobre la evolución (attendances.nota) o el
-- procedimiento de una atención completa (a diferencia de chat_comments,
-- que amarra a un turno puntual del chat, acá el comentario es sobre la
-- atención entera -- por eso cuelga de attendance_id, no de una fila más
-- fina). `section` distingue en qué pestaña de la revisión va cada uno,
-- sin necesidad de tablas separadas por sección.
CREATE TABLE IF NOT EXISTS attendance_comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    attendance_id INTEGER NOT NULL REFERENCES attendances(id),
    section TEXT NOT NULL CHECK (section IN ('evolucion', 'procedimiento')),
    teacher_id INTEGER NOT NULL REFERENCES users(id),
    comment TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_attendance_comments_attendance ON attendance_comments (attendance_id, section);

-- Feedback al feedback: el hilo que cuelga de cada comentario del docente.
-- El alumno responde (qué entendió, qué hará distinto, o lo discute) y el
-- docente puede contestarle en el mismo hilo (ver ComentarioRespuestas.php).
-- `autor` dice de qué lado vino; `leido` es si el OTRO lado ya lo vio (hoy
-- solo se usa para avisarle al docente que hay respuestas nuevas).
CREATE TABLE IF NOT EXISTS attendance_comment_replies (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    comment_id INTEGER NOT NULL REFERENCES attendance_comments(id),
    author_id INTEGER NOT NULL REFERENCES users(id),
    autor TEXT NOT NULL CHECK (autor IN ('alumno', 'docente')),
    texto TEXT NOT NULL,
    leido INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_attendance_comment_replies_comment ON attendance_comment_replies (comment_id);

-- Bandeja de entrada del alumno: mensajes de dos orígenes distintos en una
-- sola tabla genérica (no es exclusiva de OIRS).
--  1) OirsEvaluator::evaluate() -- al cerrar una atención (ver
--     attendance_action.php, action 'atendido') relee el chat con el
--     paciente simulado y, si corresponde, deja un aviso tipo 'reclamo' o
--     'merito' (un veredicto 'neutro' no genera fila). appointment_id y
--     patient_id identifican de qué atención vino.
--  2) El docente/admin, a mano, desde Admin -> Bandeja de entrada
--     (inbox_send.php) -- tipo 'mensaje', a un alumno puntual o a todo un
--     curso de una vez (una fila por destinatario). appointment_id/patient_id
--     quedan NULL (no vienen de ninguna atención) y sender_admin_id guarda
--     quién lo mandó.
-- `tipo` es TEXT libre (sin CHECK): agregar un tipo nuevo no debe requerir
-- tocar el schema, solo el código que lo genera y lo muestra.
CREATE TABLE IF NOT EXISTS inbox_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL REFERENCES users(id),
    tipo TEXT NOT NULL DEFAULT 'mensaje',
    remitente TEXT NOT NULL DEFAULT '',
    asunto TEXT NOT NULL DEFAULT '',
    cuerpo TEXT NOT NULL DEFAULT '',
    appointment_id INTEGER REFERENCES appointments(id),
    patient_id INTEGER REFERENCES patients(id),
    sender_admin_id INTEGER REFERENCES users(id),
    leido INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Evita duplicar el aviso automático si el alumno reabre y vuelve a
    -- cerrar la misma atención -- no aplica a mensajes del docente
    -- (appointment_id NULL en SQLite nunca choca con otro NULL).
    UNIQUE (appointment_id, student_id)
);
CREATE INDEX IF NOT EXISTS idx_inbox_messages_student ON inbox_messages (student_id, created_at);

-- Cursos: dos cursos con docentes y casos distintos corriendo en paralelo
-- sobre la misma instalación no eran posibles antes de esto (todo iba a un
-- fondo común). appointments.course_id/assigned_* (ver Db::migrateCoursesIfNeeded)
-- son nullable -- NULL sigue siendo la cola compartida de siempre, esto es
-- opt-in por cita.
CREATE TABLE IF NOT EXISTS courses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1,
    -- Estudiante demo de este curso (ver users.is_demo) -- NULL hasta que el
    -- docente/admin lo genera desde admin/courses.php. A lo más uno por
    -- curso (ver Courses::generateDemoStudent()).
    demo_user_id INTEGER REFERENCES users(id),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS course_teachers (
    course_id INTEGER NOT NULL REFERENCES courses(id),
    user_id INTEGER NOT NULL REFERENCES users(id),
    PRIMARY KEY (course_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_course_teachers_user ON course_teachers(user_id);

CREATE TABLE IF NOT EXISTS course_students (
    course_id INTEGER NOT NULL REFERENCES courses(id),
    user_id INTEGER NOT NULL REFERENCES users(id),
    PRIMARY KEY (course_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_course_students_user ON course_students(user_id);

-- Módulos de la app de escritorio habilitados para un curso (código = clave
-- de resources/json/apps.json en el cliente, ej. "A", "Z", "ABR"). La
-- presencia de una fila es lo que habilita ese módulo -- un curso sin filas
-- acá no tiene ningún módulo habilitado todavía (el docente debe
-- configurarlo explícitamente, ver Courses::setEnabledModules()). Reemplaza
-- a users.modules (columna vieja, ya no se lee ni se escribe: la
-- visibilidad de módulos es por curso, no por usuario -- un alumno puede
-- estar en varios cursos con reglas distintas).
CREATE TABLE IF NOT EXISTS course_modules (
    course_id INTEGER NOT NULL REFERENCES courses(id),
    module_code TEXT NOT NULL,
    PRIMARY KEY (course_id, module_code)
);

-- Vincula el "context" de un curso de Moodle (su course_id de Moodle, no el
-- nuestro) a un curso de LabSim -- una vez vinculado, cada alumno que entra
-- por el launch LTI de ESE curso de Moodle se matricula solo (ver
-- Lti::autoEnrollIfMapped, llamado desde lti/launch.php), sin que el
-- docente tenga que agregarlos uno por uno ni conocer sus usernames. Se
-- vincula desde admin/courses.php la primera vez que el docente entra por
-- LTI a un curso de Moodle todavía no mapeado (botón "Ir a plataforma" de
-- lti/launch.php).
CREATE TABLE IF NOT EXISTS course_lti_contexts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    lti_platform_id INTEGER NOT NULL REFERENCES lti_platforms(id),
    context_id TEXT NOT NULL,
    course_id INTEGER NOT NULL REFERENCES courses(id),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_course_lti_contexts_ctx ON course_lti_contexts (lti_platform_id, context_id);

-- Última vez que este alumno entró por LTI desde tal contexto de Moodle,
-- con su nombre humano (context_label) si Moodle lo informó -- permite
-- agruparlos en admin/courses.php ("todos los que vinieron del curso Moodle
-- X") aunque ese contexto todavía no esté vinculado a un curso LabSim (ver
-- course_lti_contexts arriba), y sirve de respaldo si algún deployment de
-- Moodle no manda context_id: la UI de matrícula también permite buscar y
-- seleccionar a mano sin depender de esto.
CREATE TABLE IF NOT EXISTS user_lti_contexts (
    user_id INTEGER NOT NULL REFERENCES users(id),
    lti_platform_id INTEGER NOT NULL REFERENCES lti_platforms(id),
    context_id TEXT NOT NULL,
    context_label TEXT NOT NULL DEFAULT '',
    last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, lti_platform_id, context_id)
);
CREATE INDEX IF NOT EXISTS idx_user_lti_contexts_ctx ON user_lti_contexts (lti_platform_id, context_id);

-- Grupos dentro de un curso (p. ej. "5 alumnos citados el mismo día") --
-- para asignar un mismo paciente/cita a varios alumnos a la vez sin
-- asignarlos uno por uno.
CREATE TABLE IF NOT EXISTS student_groups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id INTEGER NOT NULL REFERENCES courses(id),
    name TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_student_groups_course ON student_groups(course_id);

CREATE TABLE IF NOT EXISTS group_members (
    group_id INTEGER NOT NULL REFERENCES student_groups(id),
    user_id INTEGER NOT NULL REFERENCES users(id),
    PRIMARY KEY (group_id, user_id)
);
CREATE INDEX IF NOT EXISTS idx_group_members_user ON group_members(user_id);

-- Auditoría de acciones admin/docente (crear/eliminar usuario, restaurar
-- backup, eliminar caso, etc). Separada de action_logs -- esa tabla es el
-- timeline de comportamiento del alumno dentro de una atención (dashboard.php
-- la pinta como línea de tiempo) y mezclar ahí acciones de administración
-- ensuciaría esa vista. admin_user_id nullable a propósito: si el usuario que
-- hizo la acción se borra después, el registro de auditoría no debe
-- desaparecer con él.
CREATE TABLE IF NOT EXISTS admin_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_user_id INTEGER REFERENCES users(id),
    admin_username TEXT NOT NULL,     -- copia al momento de la acción, sobrevive si se borra el usuario
    action TEXT NOT NULL,
    details TEXT,                     -- JSON
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_admin_audit_log_created ON admin_audit_log(created_at);

-- Rate limit de login.php: sin esto, fuerza bruta contra el password de un
-- admin era trivial (sin límite de intentos). Se cuentan fallos recientes
-- por IP (protege contra un atacante probando muchos usuarios) y por
-- username (protege una cuenta puntual de un atacante con varias IPs).
CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL,
    ip TEXT NOT NULL,
    success INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts(ip, created_at);
CREATE INDEX IF NOT EXISTS idx_login_attempts_username ON login_attempts(username, created_at);

-- Rate limit de pair_exchange.php: el código de emparejamiento son 6 dígitos
-- (1M combos) con TTL de 300s -- sin límite de intentos, un atacante puede
-- automatizar requests durante esos 5 min y robar la sesión de quien esté
-- emparejando dispositivo. Solo por IP (el código no identifica usuario).
CREATE TABLE IF NOT EXISTS pair_exchange_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ip TEXT NOT NULL,
    success INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_pair_exchange_attempts_ip ON pair_exchange_attempts(ip, created_at);

-- Limpieza de módulos eliminados de Layout::MODULES. Idempotente: si la fila
-- ya no existe (caso normal en una instalación fresca), no afecta nada.
-- Correr manualmente después de deploy si la tabla course_modules tenía
-- asignaciones previas para módulos que ya no existen.
DELETE FROM course_modules WHERE module_code = 'CVC';

-- Equipos donde se usa la app y su versión (ver Equipos.php y
-- admin/versiones.php). Se llena al iniciar sesión en la app.
CREATE TABLE IF NOT EXISTS app_equipos (
    -- hash del machine-id / MachineGuid (ver core/equipo.py del cliente)
    id TEXT PRIMARY KEY,
    nombre TEXT NOT NULL DEFAULT '',
    so TEXT NOT NULL DEFAULT '',
    version TEXT NOT NULL DEFAULT '',
    -- 0 = corriendo desde el código (desarrollo), no un build publicado
    empaquetada INTEGER NOT NULL DEFAULT 1,
    -- último usuario que entró; sin REFERENCES, como llm_usage
    user_id INTEGER,
    last_seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Historial: una fila por cada inicio de sesión en la app, con el equipo
-- (app_equipos guarda solo el último usuario). Para saber quién usó qué
-- equipo y cuándo (pedido 2026-11-05). Se guarda un año (Equipos::GUARDAR_DIAS).
CREATE TABLE IF NOT EXISTS app_equipos_ingresos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    equipo_id TEXT NOT NULL,
    -- copia del nombre: app_equipos olvida el equipo a los 180 días
    nombre TEXT NOT NULL DEFAULT '',
    user_id INTEGER,
    ip TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_equipos_ingresos_fecha ON app_equipos_ingresos (created_at);
CREATE INDEX IF NOT EXISTS idx_equipos_ingresos_equipo ON app_equipos_ingresos (equipo_id, created_at);

-- Problemas reportados desde la app (Configuración → Reportar un problema;
-- ver Tickets.php). El registro de la app va en data/tickets/, no acá. Se
-- crea sola también (Tickets::migrar): la escribe la app. Mismo SQL.
CREATE TABLE IF NOT EXISTS app_tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    -- sin REFERENCES, como app_equipos: el ticket sobrevive al usuario
    user_id INTEGER,
    descripcion TEXT NOT NULL DEFAULT '',
    equipo_id TEXT NOT NULL DEFAULT '',
    equipo_nombre TEXT NOT NULL DEFAULT '',
    so TEXT NOT NULL DEFAULT '',
    version TEXT NOT NULL DEFAULT '',
    empaquetada INTEGER NOT NULL DEFAULT 1,
    detalle TEXT NOT NULL DEFAULT '{}',   -- JSON: versión del SO, Python, Qt...
    log_bytes INTEGER NOT NULL DEFAULT 0, -- tamaño del gzip guardado; 0 = sin registro
    estado TEXT NOT NULL DEFAULT 'abierto',
    nota TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_app_tickets_created ON app_tickets(created_at);

-- Consola remota (admin/consola.php, api/consola.php): SQL libre contra la
-- base viva con un token temporal que el admin genera desde el panel y pasa
-- a quien diagnostica (Claude en una sesión de trabajo). Se guarda solo el
-- hash; el token en claro se muestra una vez. Vence solo (expires_at) y se
-- puede revocar antes. Cada consulta queda en consola_consultas.
CREATE TABLE IF NOT EXISTS consola_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    token_hash TEXT NOT NULL UNIQUE,  -- sha256 del token en claro
    etiqueta TEXT NOT NULL DEFAULT '',
    created_by INTEGER,               -- sin REFERENCES, como app_tickets
    created_by_username TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TEXT NOT NULL,
    revoked_at TEXT,
    last_used_at TEXT,
    usos INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS consola_consultas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    token_id INTEGER NOT NULL,
    tipo TEXT NOT NULL,               -- sql | script | esquema | backup | archivos | leer | ping
    texto TEXT NOT NULL DEFAULT '',   -- el SQL o la ruta, recortado
    filas INTEGER,
    cambios INTEGER,
    ms INTEGER,
    error TEXT,
    ip TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_consola_consultas_token ON consola_consultas(token_id, id);

-- Objetivos de aprendizaje del curso (pestaña Avance, ver CourseAvance.php).
-- El texto lo escribe el docente; opcionalmente se ata a un indicador que el
-- sistema ya mide (CourseAvance::indicadores) con una meta, y entonces la
-- pestaña cuenta cuántos alumnos lo cumplen. indicador '' = sin medición
-- automática (solo se lista).
CREATE TABLE IF NOT EXISTS course_objectives (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id INTEGER NOT NULL REFERENCES courses(id),
    texto TEXT NOT NULL,
    indicador TEXT NOT NULL DEFAULT '',
    meta REAL,
    orden INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER,               -- sin REFERENCES, como app_tickets
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_course_objectives_course ON course_objectives(course_id, orden);

-- Programa de la asignatura del curso (ver src/ProgramaCurso.php): sus
-- competencias y resultados de aprendizaje, con el texto del programa
-- oficial. evidencia: JSON con los ámbitos de lo que LabSim mide que lo
-- respaldan (ProgramaCurso::AMBITOS); [] = sin medición en LabSim. El
-- informe de cierre cruza cada ítem con lo medido en el periodo.
CREATE TABLE IF NOT EXISTS course_programa (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    course_id INTEGER NOT NULL REFERENCES courses(id),
    tipo TEXT NOT NULL CHECK (tipo IN ('competencia', 'resultado')),
    codigo TEXT NOT NULL DEFAULT '',
    unidad TEXT NOT NULL DEFAULT '',
    texto TEXT NOT NULL,
    evidencia TEXT NOT NULL DEFAULT '[]',
    orden INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_course_programa_course ON course_programa(course_id, orden);

-- Evaluación de la técnica de audiometría de cada atención cerrada (ver
-- AudiometriaTecnica::deAtenciones): calcularla relee todos los registros
-- del audiómetro del alumno, y un curso ya tenía ~70 mil. Se guarda una vez;
-- 'clave' resume lo que mueve el resultado (versión del cálculo, parámetros
-- del curso, ficha y atención) y si no calza se recalcula sola. Se puede
-- vaciar entera sin perder nada: se vuelve a llenar.
-- La pestaña Avance de cada curso ya calculada (CourseAvanceCache): se rehace
-- sola cuando cambia algo del curso (la clave lo junta). Con la base fría
-- calcularla eran 4 s al abrir la pestaña (2026-11-30).
CREATE TABLE IF NOT EXISTS curso_avance_cache (
    course_id INTEGER PRIMARY KEY,
    clave TEXT NOT NULL,
    datos TEXT NOT NULL,              -- JSON de CourseAvanceCache::calcular()
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Las sesiones de cada alumno llevadas al día de a poco (SesionesAlumno):
-- hasta qué registro se recorrió, la sesión abierta y los totales por cita.
-- El login desde Moodle y "Mis pacientes" releían todo action_logs del
-- alumno en cada visita (prueba de carga, 2026-11-30).
CREATE TABLE IF NOT EXISTS alumno_sesiones (
    user_id INTEGER PRIMARY KEY,
    version INTEGER NOT NULL,
    estado TEXT NOT NULL,             -- JSON de SesionesAlumno (ultimo_id, n_logs, actual, grupos, atenciones, ultima)
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- El resumen de la técnica de cada atención (AtencionTecnica::resumenes):
-- puntaje y exámenes, lo que muestran las listas. Clave: las de las dos
-- cachés de abajo. Sin esto el dashboard decodificaba la técnica completa de
-- cada atención (4 s con la base fría, 2026-11-30).
CREATE TABLE IF NOT EXISTS atencion_resumen_cache (
    appointment_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    clave TEXT NOT NULL,
    resumen TEXT NOT NULL,            -- JSON {puntaje, examenes}, o null
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (appointment_id, student_id)
);

CREATE TABLE IF NOT EXISTS audiometria_tecnica_cache (
    appointment_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    clave TEXT NOT NULL,
    resultado TEXT NOT NULL,          -- JSON de AudiometriaTecnica::evaluar(), o null
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (appointment_id, student_id)
);

-- Texto del resumen y los hallazgos del informe de cierre de un curso (ver
-- src/InformeRedactor.php), por curso y periodo ('' = sin límite). texto:
-- JSON {resumen, hallazgos: [{titulo, texto}]}. hash: de los hechos que vio
-- la IA; si cambian los datos, se vuelve a redactar. origen: 'ia' (pasó el
-- control de cifras), 'fijo' (la IA falló; nota dice por qué) o 'docente'
-- (lo editó a mano y se respeta). Se puede vaciar: se vuelve a redactar.
CREATE TABLE IF NOT EXISTS informe_cierre (
    course_id INTEGER NOT NULL,
    desde TEXT NOT NULL DEFAULT '',
    hasta TEXT NOT NULL DEFAULT '',
    hash TEXT NOT NULL,
    texto TEXT NOT NULL,
    origen TEXT NOT NULL CHECK (origen IN ('ia', 'fijo', 'docente')),
    nota TEXT,
    updated_by INTEGER,               -- sin REFERENCES, como app_tickets
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (course_id, desde, hasta)
);

-- Lo mismo para la ficha, la entrevista, la otoscopía, los diapasones y la
-- impedanciometría de cada atención (ver EquiposTecnica::deAtenciones). La
-- técnica de la atención que muestran el dashboard, la ficha del alumno y
-- Avance suma las dos (AtencionTecnica). También se puede vaciar entera.
-- La verdad del generador de cada curva de un informe de electrofisiología
-- (ver src/ReportVerdad.php): si había respuesta, la latencia de cada onda y
-- el umbral. Va aparte de reports.data a propósito: el alumno vuelve a abrir
-- su informe (my_report.php) y no debe ver la respuesta. 'app' = la mandó la
-- app al subir el informe; 'recalculada' = scripts/verdad_informes.py la
-- recalculó con el generador para informes de antes, con la correlación de
-- cada curva entre el trazo regenerado y el guardado.
CREATE TABLE IF NOT EXISTS report_verdad (
    report_id INTEGER PRIMARY KEY REFERENCES reports(id),
    verdad TEXT NOT NULL,             -- JSON {curva: {visible, waves: {onda: {lat, amp}}, threshold, r?}}
    origen TEXT NOT NULL CHECK (origen IN ('app', 'recalculada')),
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
-- la fecha sin leer la verdad (ver idx_reports_fechas)
CREATE INDEX IF NOT EXISTS idx_report_verdad_fecha ON report_verdad (report_id, updated_at);

CREATE TABLE IF NOT EXISTS equipos_tecnica_cache (
    appointment_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    clave TEXT NOT NULL,
    resultado TEXT NOT NULL,          -- JSON de EquiposTecnica::evaluar()
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (appointment_id, student_id)
);

-- Base de otoscopias (ver src/OtoscopiaBiblioteca.php): fotos que se cargan
-- una vez y se asignan a cualquier caso. El original vive en
-- data/otoscopia_biblioteca/<id>_original.jpg; rotacion/centro/lado dicen
-- cómo encuadrarlo (giro horario en grados, centro y lado del recuadro en
-- px del original). anterior = hacia qué lado de la imagen encuadrada queda
-- lo anterior ('izq'/'der'/'nd'); con eso se espeja sola para OD u OI.
-- anterior o tipo en NULL = todavía sin clasificar. La crea también
-- OtoscopiaBiblioteca::asegurarTablas (mismo SQL).
CREATE TABLE IF NOT EXISTS otoscopia_biblioteca (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ancho INTEGER NOT NULL,
    alto INTEGER NOT NULL,
    rotacion REAL NOT NULL DEFAULT 0,
    centro_x REAL NOT NULL,
    centro_y REAL NOT NULL,
    lado REAL NOT NULL,
    anterior TEXT CHECK (anterior IS NULL OR anterior IN ('izq', 'der', 'nd')),
    tipo TEXT,
    notas TEXT NOT NULL DEFAULT '',
    nombre_archivo TEXT NOT NULL DEFAULT '',
    created_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Qué oído/fase de qué caso usa una foto de la base. La foto del caso es
-- una copia (data/otoscopia_photos/); esto sirve para reescribirla si la
-- foto se corrige en la base. Subir, borrar o espejar a mano en la ficha
-- borra la fila. case_id puede ser un id temporal "tmp..." hasta guardar.
CREATE TABLE IF NOT EXISTS otoscopia_biblioteca_uso (
    case_id TEXT NOT NULL,
    side TEXT NOT NULL,
    fase INTEGER NOT NULL,
    biblioteca_id INTEGER NOT NULL,
    PRIMARY KEY (case_id, side, fase)
);
CREATE INDEX IF NOT EXISTS idx_otoscopia_uso_biblioteca ON otoscopia_biblioteca_uso (biblioteca_id);
