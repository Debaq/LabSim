<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Appointments.php';

/**
 * Choque de horario por audiencia (Appointments::audienciasSePisan). Solo la
 * parte pura -- buscarChoque() necesita base y acá no hay pdo_sqlite.
 */

$cursos = [
    1 => [1, 2, 3, 4, 5],
    2 => [6, 7],
];

$alumno1 = ['course_id' => 1, 'assigned_student_id' => 1];
$alumno4 = ['course_id' => 1, 'assigned_student_id' => 4];
$alumno6 = ['course_id' => 2, 'assigned_student_id' => 6];
$todoElCurso = ['course_id' => 1, 'assigned_student_id' => null];
$otroCurso = ['course_id' => 2, 'assigned_student_id' => null];
$legado = ['course_id' => null, 'assigned_student_id' => null];

t_true(
    Appointments::audienciasSePisan($alumno1, $alumno1, $cursos),
    'dos citas del mismo alumno a la misma hora chocan'
);
t_true(
    !Appointments::audienciasSePisan($alumno1, $alumno4, $cursos),
    'dos alumnos distintos del mismo curso pueden atender a la misma hora'
);
t_true(
    !Appointments::audienciasSePisan($todoElCurso, $otroCurso, $cursos),
    'cursos distintos no se pisan'
);
t_true(
    Appointments::audienciasSePisan($alumno1, $todoElCurso, $cursos),
    'un alumno choca con una cita "todo el curso" de su curso'
);
t_true(
    !Appointments::audienciasSePisan($alumno6, $todoElCurso, $cursos),
    'un alumno de otro curso no choca'
);
t_true(
    !Appointments::audienciasSePisan($legado, $todoElCurso, $cursos),
    'una fila legado sin curso no bloquea el horario de un curso'
);
t_true(
    Appointments::audienciasSePisan($legado, $legado, $cursos),
    'dos filas legado sin curso sí chocan entre sí'
);
t_eq(
    Appointments::audiencia($todoElCurso, $cursos),
    [1, 2, 3, 4, 5],
    'la audiencia de una cita "todo el curso" son sus matriculados'
);
t_eq(
    Appointments::audiencia($alumno4, $cursos),
    [4],
    'la audiencia de una cita de alumno es él'
);
