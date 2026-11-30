<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Layout.php';

/**
 * Nariz y sueño están sueltos para el alumno: PSG desde el 2026-11-16
 * (práctico de polisomnografía) y el resto desde el 2026-11-30, con sus
 * boxes activos. Lo vestibular (Box Otoneurología) sigue en 'development'
 * con su box inactivo: si esto falla, alguien lo soltó, que sea a propósito.
 */

$nasales = ['RS', 'RM', 'RA', 'OLF', 'PRICK', 'ESP', 'PSG', 'CPAP'];
$enBoxes = array_merge(Layout::BOXS['Box_4'][1], Layout::BOXS['Box_5'][1]);
sort($enBoxes);
$esperados = $nasales;
sort($esperados);
t_eq($enBoxes, $esperados, 'Box_4 y Box_5 llevan exactamente los equipos nasales y de sueño');
t_eq(Layout::BOXS['Box_4'][0], true, 'Box Rinología activo');
t_eq(Layout::BOXS['Box_5'][0], true, 'Laboratorio de sueño activo');
foreach ($nasales as $codigo) {
    t_eq(Layout::APPS[$codigo][5] ?? null, 'pre', "$codigo en pre");
}
t_eq(Layout::BOXS['Box_3'][0], false, 'Box Otoneurología inactivo');
foreach (['VNG', 'VHIT', 'POS'] as $codigo) {
    t_eq(Layout::APPS[$codigo][5] ?? null, 'development', "$codigo sigue en development");
}
