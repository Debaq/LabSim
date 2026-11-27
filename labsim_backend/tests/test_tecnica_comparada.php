<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/TecnicaComparada.php';

/** La técnica frente al curso en el mismo paciente (TecnicaComparada). */

$t = static function (int $pct, int $pasos, array $ex): array {
    return ['puntaje' => ['pct' => $pct, 'total' => $pasos],
            'examenes' => array_map(static function ($p) { return ['pct' => $p]; }, $ex)];
};
// Caso fácil (A): el alumno 1 saca 70 y el curso 80. Caso difícil (B): 60 contra 50.
$at = [
    ['caso' => '1|A', 'uid' => 1, 'tecnica' => $t(70, 40, ['audiometria' => 70])],
    ['caso' => '1|A', 'uid' => 2, 'tecnica' => $t(80, 40, ['audiometria' => 80])],
    ['caso' => '1|A', 'uid' => 3, 'tecnica' => $t(80, 40, ['audiometria' => 80])],
    ['caso' => '1|B', 'uid' => 1, 'tecnica' => $t(60, 70, ['audiometria' => 55, 'otoscopia' => 90])],
    ['caso' => '1|B', 'uid' => 2, 'tecnica' => $t(50, 70, ['audiometria' => 45, 'otoscopia' => 60])],
    ['caso' => '1|B', 'uid' => 3, 'tecnica' => $t(50, 70, ['audiometria' => 45, 'otoscopia' => 60])],
];
$s = TecnicaComparada::sumas($at);
$f = TecnicaComparada::frente($at[0], $s);
t_eq([$f['otros'], $f['curso'], $f['dif']], [2, 80, -10], 'Comparada: 10 bajo los demás en el caso fácil');
$f = TecnicaComparada::frente($at[3], $s);
t_eq([$f['curso'], $f['dif'], $f['ex']], [50, 10, ['audiometria' => 10, 'otoscopia' => 30]], 'Comparada: 10 sobre los demás en el difícil, y por examen');
$serie = TecnicaComparada::series([$at[0], $at[3]], $s);
t_eq($serie['total'], [-10, 10], 'Comparada: el crudo baja (70 → 60) pero frente al curso sube (-10 → +10)');
t_eq(TecnicaComparada::casos($s)['1|B'], ['n' => 3, 'pct' => 53, 'pasos' => 70, 'examenes' => ['audiometria' => 3, 'otoscopia' => 3]],
    'Comparada: cada caso con su dificultad (pasos y exámenes)');
$solo = TecnicaComparada::sumas([$at[0], $at[1]]);
t_eq(TecnicaComparada::frente($at[0], $solo), null, 'Comparada: con un solo compañero no se compara');

// Un alumno que repitió el paciente no se compara consigo mismo.
$rep = [
    ['caso' => '1|A', 'uid' => 1, 'tecnica' => $t(40, 40, [])],
    ['caso' => '1|A', 'uid' => 1, 'tecnica' => $t(60, 40, [])],
    ['caso' => '1|A', 'uid' => 2, 'tecnica' => $t(80, 40, [])],
];
t_eq(TecnicaComparada::frente($rep[0], TecnicaComparada::sumas($rep)), null, 'Comparada: su otra atención no es un compañero');
$rep[] = ['caso' => '1|A', 'uid' => 3, 'tecnica' => $t(70, 40, [])];
t_eq(TecnicaComparada::frente($rep[0], TecnicaComparada::sumas($rep))['curso'], 75, 'Comparada: el curso son solo los demás (80 y 70)');
