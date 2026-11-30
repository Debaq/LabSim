<?php

final class Courses
{
    /** Cursos donde $userId es docente (course_teachers). */
    public static function teacherCourseIds(int $userId): array
    {
        $stmt = Db::get()->prepare('SELECT course_id FROM course_teachers WHERE user_id = ?');
        $stmt->execute([$userId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'course_id'));
    }

    /** Alumnos matriculados (course_students) en cualquiera de $courseIds. */
    public static function rosterUserIds(array $courseIds): array
    {
        if (!$courseIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($courseIds), '?'));
        $stmt = Db::get()->prepare("SELECT DISTINCT user_id FROM course_students WHERE course_id IN ({$placeholders})");
        $stmt->execute($courseIds);
        return array_map('intval', array_column($stmt->fetchAll(), 'user_id'));
    }

    /** true si $userId está matriculado (course_students) en $courseId. */
    public static function isStudentOf(int $userId, int $courseId): bool
    {
        $stmt = Db::get()->prepare('SELECT 1 FROM course_students WHERE course_id = ? AND user_id = ?');
        $stmt->execute([$courseId, $userId]);
        return (bool) $stmt->fetchColumn();
    }

    /** true si $userId es docente (course_teachers) de $courseId. */
    public static function isTeacherOf(int $userId, int $courseId): bool
    {
        $stmt = Db::get()->prepare('SELECT 1 FROM course_teachers WHERE course_id = ? AND user_id = ?');
        $stmt->execute([$courseId, $userId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * true si $me (la fila de users que devuelve Auth::requireAdminSession())
     * puede administrar $courseId: el admin completo cualquiera, el docente
     * solo los suyos. Única copia de la regla -- antes estaba repetida en
     * courses.php, inbox_send.php y agenda.php, cada una con
     * su propia forma de fallar.
     */
    public static function canAdminister(int $courseId, array $me): bool
    {
        if ((int) $me['permission'] === Auth::PERMISSION_ADMIN) {
            return true;
        }
        return $courseId > 0 && self::isTeacherOf((int) $me['id'], $courseId);
    }

    /** Corta la request con 403 si $me no puede administrar $courseId (páginas HTML;
     * los endpoints que responden JSON usan canAdminister() y arman su propio cuerpo). */
    public static function assertAdministers(int $courseId, array $me): void
    {
        if (!self::canAdminister($courseId, $me)) {
            http_response_code(403);
            exit('No tienes acceso a este curso.');
        }
    }

    /**
     * Fragmento WHERE + params que limitan una consulta a LOS ALUMNOS DE
     * ESTE DOCENTE: los matriculados (course_students) en los cursos que
     * administra, nunca los de un curso ajeno. Lo usa la bandeja de entrada
     * (admin/inbox_send.php) para listar de corrido lo que han recibido sus
     * alumnos; vive acá, y no en la página, para poder probar la regla sin
     * base de datos (ver tests/test_inbox_scope.php).
     *
     * Va como subconsulta y no como IN de ids sueltos por dos razones: un
     * curso grande pasaría el tope de variables de SQLite, y filtrar por
     * course_students deja fuera de una a los docentes, que comparten tabla
     * de mensajes (inbox_messages.student_id acepta cualquier user_id).
     *
     * $alcance: 'todos' (todos sus cursos) o cualquier otra cosa = solo
     * $courseId. $myCourseIds: null solo para el admin completo, que ve
     * todos los cursos; para un docente es la lista de teacherCourseIds()
     * y el curso pedido se intersecta contra ella, así que un course_id o
     * un alumno_id editados en la URL no le abren nada.
     *
     * Devuelve ['0', []] -- WHERE falso, cero filas -- si no queda ningún
     * curso en pie (docente sin cursos, o curso ajeno).
     */
    public static function studentScopeSql(string $alcance, int $courseId, ?array $myCourseIds, string $columna = 'm.student_id'): array
    {
        $esAdminCompleto = $myCourseIds === null;
        if ($alcance === 'todos' && $esAdminCompleto) {
            return ["{$columna} IN (SELECT user_id FROM course_students)", []];
        }
        if ($alcance === 'todos') {
            $courseIds = array_values($myCourseIds);
        } else {
            $courseIds = $courseId > 0 ? [$courseId] : [];
            if (!$esAdminCompleto) {
                $courseIds = array_values(array_intersect($courseIds, $myCourseIds));
            }
        }
        if (!$courseIds) {
            return ['0', []];
        }
        $ph = implode(',', array_fill(0, count($courseIds), '?'));
        return ["{$columna} IN (SELECT user_id FROM course_students WHERE course_id IN ({$ph}))", $courseIds];
    }

    public static function listActive(): array
    {
        return Db::get()->query('SELECT * FROM courses WHERE active = 1 ORDER BY name')->fetchAll();
    }

    /**
     * Cursos con la cuenta de docentes, alumnos reales (sin el demo) y los
     * nombres de los docentes, resuelto en la misma
     * consulta (lo pinta la tarjeta de cada curso en la lista). La lista de courses.php llamaba a
     * teachers() y students() dentro del foreach: dos queries por fila y el
     * roster entero traído a memoria para contarlo.
     * $courseIds null = todos (admin completo); array = solo esos (docente).
     */
    public static function listWithCounts(?array $courseIds): array
    {
        $sql = 'SELECT c.*,
                       (SELECT COUNT(*) FROM course_teachers ct WHERE ct.course_id = c.id) AS n_teachers,
                       (SELECT COUNT(*) FROM course_students cs
                          JOIN users u ON u.id = cs.user_id
                         WHERE cs.course_id = c.id AND u.is_demo = 0) AS n_students,
                       (SELECT group_concat(u.display_name, \', \') FROM course_teachers ct
                          JOIN users u ON u.id = ct.user_id WHERE ct.course_id = c.id) AS teacher_names
                FROM courses c';
        $args = [];
        if ($courseIds !== null) {
            if (!$courseIds) {
                return [];
            }
            $args = array_map('intval', $courseIds);
            $sql .= ' WHERE c.id IN (' . implode(',', array_fill(0, count($args), '?')) . ')';
        }
        $sql .= ' ORDER BY c.active DESC, c.name';
        $stmt = Db::get()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchAll();
    }

    /**
     * Contadores del curso en una sola query, para la barra de pestañas
     * (alumnos sin contar el demo y docentes).
     * Pedir las listas enteras solo para contarlas en cada pestaña era
     * cuatro consultas y cuatro rosters traídos a memoria por página.
     */
    public static function counts(int $courseId): array
    {
        $stmt = Db::get()->prepare(
            'SELECT (SELECT COUNT(*) FROM course_students cs JOIN users u ON u.id = cs.user_id
                      WHERE cs.course_id = ? AND u.is_demo = 0) AS alumnos,
                    (SELECT COUNT(*) FROM course_teachers WHERE course_id = ?) AS docentes'
        );
        $stmt->execute([$courseId, $courseId]);
        $row = $stmt->fetch() ?: [];
        return [
            'alumnos' => (int) ($row['alumnos'] ?? 0),
            'docentes' => (int) ($row['docentes'] ?? 0),
        ];
    }

    /**
     * Avance de cada alumno matriculado, para los badges de su tarjeta en el
     * roster: cuántas citas del curso le tocan (a todo el curso o a él), cuántas cerró como 'atendido' y cuándo tocó una atención
     * por última vez. Todo el roster en una query -- pintar esto por alumno
     * serían tres consultas por tarjeta.
     * [user_id => ['asignadas' => int, 'atendidas' => int, 'ultima' => ?string, 'practicas' => int]]
     */
    public static function rosterProgress(int $courseId): array
    {
        // Los intentos de práctica deliberada se cuentan aparte
        // ('practicas'): no son citas asignadas ni cuentan como actividad
        // de prácticos (ver Practica).
        $sinP = Practica::sinPractica('a');
        $sinP2 = Practica::sinPractica('a2');
        $sinP3 = Practica::sinPractica('a3');
        $soloP = Practica::soloPractica('a4');
        $stmt = Db::get()->prepare(
            "SELECT u.id AS user_id,
                    (SELECT COUNT(*) FROM appointments a
                      WHERE a.course_id = ? AND {$sinP}
                        AND (a.assigned_student_id = u.id OR a.assigned_student_id IS NULL)) AS asignadas,
                    (SELECT COUNT(*) FROM attendances att
                       JOIN appointments a2 ON a2.id = att.appointment_id
                      WHERE att.student_id = u.id AND att.estado = 'atendido' AND a2.course_id = ? AND {$sinP2}) AS atendidas,
                    (SELECT MAX(att2.updated_at) FROM attendances att2
                       JOIN appointments a3 ON a3.id = att2.appointment_id
                      WHERE att2.student_id = u.id AND a3.course_id = ? AND {$sinP3}) AS ultima,
                    (SELECT COUNT(*) FROM attendances att4
                       JOIN appointments a4 ON a4.id = att4.appointment_id
                      WHERE att4.student_id = u.id AND att4.estado = 'atendido' AND a4.course_id = ? AND {$soloP}) AS practicas
             FROM course_students cs JOIN users u ON u.id = cs.user_id
             WHERE cs.course_id = ?"
        );
        $stmt->execute([$courseId, $courseId, $courseId, $courseId, $courseId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['user_id']] = [
                'asignadas' => (int) $row['asignadas'],
                'atendidas' => (int) $row['atendidas'],
                'ultima' => $row['ultima'] !== null ? (string) $row['ultima'] : null,
                'practicas' => (int) $row['practicas'],
            ];
        }
        return $out;
    }

    public static function find(int $courseId): ?array
    {
        $stmt = Db::get()->prepare('SELECT * FROM courses WHERE id = ?');
        $stmt->execute([$courseId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(string $name): int
    {
        Db::get()->prepare('INSERT INTO courses (name) VALUES (?)')->execute([$name]);
        return (int) Db::get()->lastInsertId();
    }

    public static function rename(int $courseId, string $name): void
    {
        Db::get()->prepare('UPDATE courses SET name = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$name, $courseId]);
    }

    public static function setActive(int $courseId, bool $active): void
    {
        Db::get()->prepare('UPDATE courses SET active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$active ? 1 : 0, $courseId]);
    }

    public static function teachers(int $courseId): array
    {
        $stmt = Db::get()->prepare(
            'SELECT u.id, u.username, u.display_name FROM course_teachers ct
             JOIN users u ON u.id = ct.user_id WHERE ct.course_id = ? ORDER BY u.display_name'
        );
        $stmt->execute([$courseId]);
        return $stmt->fetchAll();
    }

    /** Incluye al estudiante demo si el curso tiene uno (ver is_demo) -- quien
     * llama filtra según lo necesite: admin/courses.php lo separa en su
     * propia card "Área de pruebas", agenda.php lo deja para poder
     * asignarle citas igual que a cualquier alumno real. */
    public static function students(int $courseId): array
    {
        $stmt = Db::get()->prepare(
            'SELECT u.id, u.username, u.display_name, u.is_demo FROM course_students cs
             JOIN users u ON u.id = cs.user_id WHERE cs.course_id = ? ORDER BY u.display_name'
        );
        $stmt->execute([$courseId]);
        return $stmt->fetchAll();
    }

    /** Agrega un usuario existente (buscado por username) como docente o alumno del curso. */
    public static function addMemberByUsername(int $courseId, string $username, string $kind): ?string
    {
        $stmt = Db::get()->prepare("SELECT id, role FROM users WHERE username = ? COLLATE NOCASE");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user) {
            return "Usuario '{$username}' no encontrado.";
        }
        $table = $kind === 'teacher' ? 'course_teachers' : 'course_students';
        Db::get()->prepare("INSERT OR IGNORE INTO {$table} (course_id, user_id) VALUES (?, ?)")
            ->execute([$courseId, (int) $user['id']]);
        if ($kind === 'teacher') {
            // Nadie es docente y alumno del mismo curso: si quedaba
            // matriculado (cuenta creada por LTI como alumno y ascendida
            // después), sale del roster para no contarlo entre los alumnos
            // (ver rosterUserIds()).
            Db::get()->prepare('DELETE FROM course_students WHERE course_id = ? AND user_id = ?')
                ->execute([$courseId, (int) $user['id']]);
        }
        return null;
    }

    /**
     * Alumnos activos que NO están matriculados en $courseId todavía, con el
     * nombre del curso Moodle de donde vinieron la última vez si LTI lo
     * informó (ver user_lti_contexts) -- para buscar/filtrar/agrupar en la
     * UI de matrícula en bloque en vez de tipear username por username.
     */
    public static function enrollableStudents(int $courseId): array
    {
        $stmt = Db::get()->prepare(
            "SELECT u.id, u.username, u.display_name,
                    (SELECT context_label FROM user_lti_contexts WHERE user_id = u.id ORDER BY last_seen_at DESC LIMIT 1) AS origin
             FROM users u
             WHERE u.role = 'student' AND u.active = 1 AND u.is_demo = 0
               AND u.id NOT IN (SELECT user_id FROM course_students WHERE course_id = ?)
             ORDER BY u.display_name"
        );
        $stmt->execute([$courseId]);
        return $stmt->fetchAll();
    }

    /**
     * Matricula a UN alumno ya existente validando la cuenta. Al arrastrar
     * un candidato al tablero el user_id lo manda el navegador, no un
     * <select> armado en el servidor: acá se confirma que sea una cuenta de
     * alumno activa (y no el demo del curso, que se matricula solo) antes de
     * meterlo al roster. Devuelve el error o null.
     */
    public static function enrollStudent(int $courseId, int $userId): ?string
    {
        $stmt = Db::get()->prepare('SELECT role, active, is_demo FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return 'El alumno no existe.';
        }
        if ((string) $user['role'] !== 'student' || (int) $user['active'] !== 1 || (int) $user['is_demo'] === 1) {
            return 'Esa cuenta no se puede matricular como alumno.';
        }
        Db::get()->prepare('INSERT OR IGNORE INTO course_students (course_id, user_id) VALUES (?, ?)')
            ->execute([$courseId, $userId]);
        return null;
    }

    /** Matricula varios alumnos ya existentes de una vez (por id). Devuelve cuántos quedaron matriculados. */
    public static function enrollExistingUsers(int $courseId, array $userIds): int
    {
        $stmt = Db::get()->prepare('INSERT OR IGNORE INTO course_students (course_id, user_id) VALUES (?, ?)');
        $count = 0;
        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            if ($userId <= 0) {
                continue;
            }
            $stmt->execute([$courseId, $userId]);
            $count += $stmt->rowCount();
        }
        return $count;
    }

    /**
     * Agrega un alumno al curso por username. Si no existe todavía como
     * usuario, lo crea como cuenta local (role=student, permission 444) --
     * con $password si se dio, o con una generada al azar que se devuelve
     * en el resultado para que el docente se la entregue al alumno.
     */
    public static function addOrCreateStudentByUsername(int $courseId, string $username, string $displayName = '', ?string $password = null): array
    {
        $username = trim($username);
        if ($username === '') {
            return ['status' => 'error', 'username' => $username, 'message' => 'Falta el username.'];
        }

        $stmt = Db::get()->prepare('SELECT id FROM users WHERE username = ? COLLATE NOCASE');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user) {
            $userId = (int) $user['id'];
            Db::get()->prepare('INSERT OR IGNORE INTO course_students (course_id, user_id) VALUES (?, ?)')
                ->execute([$courseId, $userId]);
            return ['status' => 'enrolled', 'username' => $username, 'message' => 'Ya existía -- matriculado.'];
        }

        $generated = null;
        if ($password === null || $password === '') {
            $generated = bin2hex(random_bytes(6));
            $password = $generated;
        } elseif (strlen($password) < 8) {
            return ['status' => 'error', 'username' => $username, 'message' => 'No existía y la contraseña indicada tiene menos de 8 caracteres.'];
        }

        require_once __DIR__ . '/Users.php';
        $userId = Users::createOrUpdateLocal('student', $username, $displayName !== '' ? $displayName : $username, $password, 444);
        Db::get()->prepare('INSERT OR IGNORE INTO course_students (course_id, user_id) VALUES (?, ?)')
            ->execute([$courseId, $userId]);

        return [
            'status' => 'created',
            'username' => $username,
            'message' => 'Cuenta creada y matriculada.',
            'password' => $generated,
        ];
    }

    /**
     * Garantiza que el curso tenga un estudiante demo y devuelve su
     * user_id. Cuenta local (role=student, is_demo=1) SIN password_hash --
     * entra por código de 6 dígitos igual que un alumno LTI, nunca por
     * usuario/contraseña (ver generateDemoAccessCode()). Idempotente: si ya
     * existe, no crea nada nuevo. Es "un alumno más" para todo efecto
     * operativo (se le pueden asignar citas igual que a cualquier real),
     * salvo que queda excluido de las vistas agregadas por curso (ver
     * dashboard.php).
     */
    private static function ensureDemoStudent(int $courseId): int
    {
        $course = self::find($courseId);
        if ($course && $course['demo_user_id']) {
            return (int) $course['demo_user_id'];
        }

        $username = 'demo_curso_' . $courseId;
        $pdo = Db::get();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? COLLATE NOCASE');
        $stmt->execute([$username]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            $userId = (int) $existing;
        } else {
            $pdo->prepare(
                "INSERT INTO users (role, username, display_name, permission, is_demo) VALUES ('student', ?, 'Estudiante demo', 444, 1)"
            )->execute([$username]);
            $userId = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT OR IGNORE INTO course_students (course_id, user_id) VALUES (?, ?)')
            ->execute([$courseId, $userId]);
        $pdo->prepare('UPDATE courses SET demo_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$userId, $courseId]);

        return $userId;
    }

    /**
     * Código de 6 dígitos para entrar como el demo del curso -- mismo
     * mecanismo que un launch LTI (pairing_codes/Auth::createPairingCode),
     * se tipea en el mismo campo "código" de la app de escritorio que usa
     * cualquier alumno real. Se puede pedir uno nuevo las veces que haga
     * falta (vence en pairing_code_ttl_seconds, ver config.php) -- no hay
     * contraseña que gestionar ni mostrar una sola vez. Crea el demo del
     * curso si todavía no existe.
     */
    public static function generateDemoAccessCode(int $courseId): array
    {
        require_once __DIR__ . '/Auth.php';
        $userId = self::ensureDemoStudent($courseId);
        $code = Auth::createPairingCode($userId);
        return [
            'username' => 'demo_curso_' . $courseId,
            'code' => $code,
            'expires_at' => Auth::pairingCodeExpiry($code),
        ];
    }

    /**
     * Borra todo lo que el demo del curso acumuló probando la app (sus
     * propias citas, atenciones, chats con paciente, comentarios, logs de
     * acción, bandeja) -- deja la cuenta y su contraseña intactas, para
     * volver a probar desde cero. No toca patients/cases: son el pool
     * compartido, no son datos del demo. No-op si el curso no tiene demo.
     */
    public static function cleanDemoData(int $courseId): void
    {
        $course = self::find($courseId);
        $userId = $course['demo_user_id'] ?? null;
        if (!$userId) {
            return;
        }
        $userId = (int) $userId;
        $pdo = Db::get();

        $stmt = $pdo->prepare('SELECT id FROM appointments WHERE assigned_student_id = ?');
        $stmt->execute([$userId]);
        $apptIds = array_map('intval', array_column($stmt->fetchAll(), 'id'));

        $stmt = $pdo->prepare('SELECT id FROM attendances WHERE student_id = ?');
        $stmt->execute([$userId]);
        $attIds = array_map('intval', array_column($stmt->fetchAll(), 'id'));

        $stmt = $pdo->prepare('SELECT id FROM llm_chat_logs WHERE student_id = ?');
        $stmt->execute([$userId]);
        $chatLogIds = array_map('intval', array_column($stmt->fetchAll(), 'id'));

        $pdo->beginTransaction();
        try {
            // Orden por FK (PRAGMA foreign_keys=ON, ver Db::get()): hijos
            // antes que padres -- chat_comments/attendance_comments antes de
            // llm_chat_logs/attendances, y esas dos e inbox_messages antes
            // de appointments.
            if ($chatLogIds) {
                $ph = implode(',', array_fill(0, count($chatLogIds), '?'));
                $pdo->prepare("DELETE FROM chat_comments WHERE chat_log_id IN ({$ph})")->execute($chatLogIds);
            }
            if ($attIds) {
                $ph = implode(',', array_fill(0, count($attIds), '?'));
                ComentarioRespuestas::borrarDeAtenciones($pdo, $attIds);
                $pdo->prepare("DELETE FROM attendance_comments WHERE attendance_id IN ({$ph})")->execute($attIds);
            }
            $pdo->prepare('DELETE FROM llm_chat_logs WHERE student_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM attendances WHERE student_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM inbox_messages WHERE student_id = ?')->execute([$userId]);
            $pdo->prepare('DELETE FROM action_logs WHERE user_id = ?')->execute([$userId]);
            if ($apptIds) {
                $ph = implode(',', array_fill(0, count($apptIds), '?'));
                $pdo->prepare("DELETE FROM appointments WHERE id IN ({$ph})")->execute($apptIds);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Procesa varias líneas "username[, nombre completo][, password]" -- una
     * por alumno. Cada línea se procesa independiente (no aborta en bloque
     * si una falla) y se devuelve el resultado de todas para mostrar en la UI.
     */
    public static function bulkAddStudents(int $courseId, string $rawText): array
    {
        $results = [];
        foreach (preg_split('/\r\n|\r|\n/', $rawText) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode(',', $line));
            $username = $parts[0] ?? '';
            $displayName = $parts[1] ?? '';
            $password = isset($parts[2]) && $parts[2] !== '' ? $parts[2] : null;
            $results[] = self::addOrCreateStudentByUsername($courseId, $username, $displayName, $password);
        }
        return $results;
    }

    public static function removeTeacher(int $courseId, int $userId): void
    {
        Db::get()->prepare('DELETE FROM course_teachers WHERE course_id = ? AND user_id = ?')
            ->execute([$courseId, $userId]);
    }

    /** Quita al alumno del curso. */
    public static function removeStudent(int $courseId, int $userId): void
    {
        Db::get()->prepare('DELETE FROM course_students WHERE course_id = ? AND user_id = ?')
            ->execute([$courseId, $userId]);
    }
}
