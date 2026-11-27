<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/AtencionTecnica.php';
require_once __DIR__ . '/../src/AlumnoIndicadores.php';

/** Técnica de la atención completa: audiometría + equipos en un puntaje. */

$regla = static fn(string $t, ?bool $c, int $peso = 1): array => ['texto' => $t, 'cumple' => $c, 'peso' => $peso,
    'logro' => $c === null ? null : ($c ? 1.0 : 0.0)];
$seccion = static function (array $reglas): array {
    return ['reglas' => $reglas, 'puntaje' => AudiometriaTecnica::sumar([['reglas' => $reglas]]), 'observaciones' => []];
};

$aereos = $seccion([$regla('Familiarización', true), $regla('Bajar 10 subir 5', false), $regla('Verifica 2 de 3', false)]);
$audio = ['aereos' => $aereos, 'orden' => null, 'puntaje' => AudiometriaTecnica::sumar([$aereos])];
$oto = $seccion([$regla('Tracciona el pabellón', true), $regla('Espéculo del tamaño', true)]);
$equipos = EquiposTecnica::vacio();
$equipos['otoscopia'] = $oto;

$t = AtencionTecnica::combinar($audio, $equipos);
t_eq(array_keys($t['examenes']), ['otoscopia', 'audiometria'], 'Solo los exámenes hechos, en el orden de la atención');
t_eq($t['puntaje']['pct'], 60, 'Un solo puntaje sobre todos los pasos: 3 de 5');
t_eq([$t['puntaje']['cumple'], $t['puntaje']['total']], [3, 5], 'Cuenta los pasos de los dos exámenes');
t_eq($t['examenes']['audiometria']['pct'], 33, 'El puntaje de la audiometría queda aparte');
t_eq($t['examenes']['otoscopia']['pct'], 100, 'El de la otoscopía también');
t_eq($t['audiometria'], $audio, 'El resultado completo de la audiometría viaja entero');
t_eq(isset($t['aereos'], $t['otoscopia']), true, 'Las secciones quedan en el primer nivel');
t_eq(AtencionTecnica::desglose($t), 'Otoscopía 100 % · Audiometría 33 %', 'Desglose para el title');

t_eq(AtencionTecnica::combinar(null, EquiposTecnica::vacio()), null, 'Sin nada evaluable no hay técnica');
$sinPasos = $seccion([$regla('No evaluable', null)]);
t_eq(AtencionTecnica::combinar(null, ['otoscopia' => $sinPasos] + EquiposTecnica::vacio()), null,
    'Un examen sin pasos evaluables no cuenta');
$solo = AtencionTecnica::combinar(null, $equipos);
t_eq([array_keys($solo['examenes']), $solo['audiometria'], $solo['puntaje']['pct']], [['otoscopia'], null, 100],
    'Sin audiometría: la técnica es la de los equipos');

$pasos = AlumnoIndicadores::pasosDificiles([$t]);
t_eq(array_column($pasos, 'seccion'), ['Aéreos', 'Aéreos'], 'Los pasos que cuestan salen de la técnica completa');
$oto2 = $seccion([$regla('Tracciona el pabellón', false)]);
$pasos = AlumnoIndicadores::pasosDificiles([AtencionTecnica::combinar(null, ['otoscopia' => $oto2] + EquiposTecnica::vacio())]);
t_eq([$pasos[0]['seccion'], $pasos[0]['texto']], ['Otoscopía', 'Tracciona el pabellón'], 'Incluye los pasos de los equipos');
