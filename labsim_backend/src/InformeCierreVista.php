<?php

declare(strict_types=1);

require_once __DIR__ . '/InformeCierre.php';

/**
 * Los gráficos del informe de cierre en SVG (se imprimen nítidos y no
 * necesitan JavaScript): pasos evaluados por paciente y conductas de la
 * audiometría por paciente. Port de indicadores_etmp176/informe.py.
 */
final class InformeCierreVista
{
    private const COL = ['audiometria' => '#257de0', 'entrevista' => '#f47230', 'impedanciometria' => '#00b894',
        'otoscopia' => '#f2a600', 'acumetria' => '#ee7fac', 'peatc' => '#6c5ce7', 'ecochg' => '#8e6c3a',
        'latencia_media' => '#00a8b5', 'latencia_tardia' => '#b33771', 'p300' => '#576574', 'mmn' => '#9c88ff',
        'cvemp' => '#2d6a4f', 'ovemp' => '#e17055', 'eoa' => '#fd79a8', 'aabr' => '#636e72', 'assr' => '#0abde3', 'psg' => '#273c75'];

    private static function e($s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    private static function f(float $x): string
    {
        return number_format($x, 1, '.', '');
    }

    /** Fecha y nombre del paciente bajo cada barra o punto. */
    private static function ejeX(array &$o, float $x, array $p, float $base): void
    {
        $nom = preg_split('/\s+/', $p['pac']) ?: [''];
        $o[] = sprintf('<text x="%s" y="%s" class="eje" text-anchor="middle">%s</text>', self::f($x), self::f($base + 12), self::e(InformeCierre::fechaTxt($p['fecha'])))
            . sprintf('<text x="%s" y="%s" class="eje" text-anchor="middle">%s</text>', self::f($x), self::f($base + 23), self::e($nom[0]))
            . sprintf('<text x="%s" y="%s" class="eje" text-anchor="middle">%s</text>', self::f($x), self::f($base + 33), self::e(end($nom)));
    }

    /** Barras apiladas: pasos evaluados por atención en cada paciente, por examen. */
    public static function graficoPasos(array $pacs): string
    {
        if (!$pacs) {
            return '';
        }
        // solo los exámenes que aparecen en algún paciente
        $orden = array_values(array_filter(array_keys(self::COL), static function ($k) use ($pacs) {
            foreach ($pacs as $p) {
                if (($p['por_ex'][$k] ?? 0) >= 0.5) {
                    return true;
                }
            }
            return false;
        }));
        [$W, $H, $izq, $abajo, $arriba] = [700, 185, 30, 40, 14];
        $max = 0.0;
        foreach ($pacs as $p) {
            $max = max($max, array_sum(array_map(static function ($k) use ($p) { return $p['por_ex'][$k] ?? 0; }, $orden)));
        }
        $tope = max(20, (int) ceil($max / 20) * 20);
        $paso = ($W - $izq - 6) / count($pacs);
        $ancho = min(38, $paso * 0.62);
        $y = static function (float $v) use ($arriba, $H, $abajo, $tope): float { return $arriba + ($H - $arriba - $abajo) * (1 - $v / $tope); };
        $o = [sprintf('<svg width="%d" height="%d" viewBox="0 0 %d %d" class="graf" role="img" aria-label="Pasos evaluados por paciente">', $W, $H, $W, $H)];
        for ($g = 0; $g <= $tope; $g += 20) {
            $o[] = sprintf('<line x1="%d" y1="%s" x2="%d" y2="%s" class="grid"/><text x="%d" y="%s" class="eje" text-anchor="end">%d</text>',
                $izq, self::f($y($g)), $W, self::f($y($g)), $izq - 4, self::f($y($g) + 3), $g);
        }
        foreach ($pacs as $i => $p) {
            $x = $izq + $paso * $i + ($paso - $ancho) / 2;
            $base = 0.0;
            foreach ($orden as $k) {
                $v = (float) ($p['por_ex'][$k] ?? 0);
                if ($v < 0.5) {
                    continue;
                }
                $o[] = sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="#fff" stroke-width="1"><title>%s: %d pasos</title></rect>',
                    self::f($x), self::f($y($base + $v)), self::f($ancho), self::f($y($base) - $y($base + $v)), self::COL[$k], self::e(InformeCierre::EX_T[$k]), round($v));
                $base += $v;
            }
            $o[] = sprintf('<text x="%s" y="%s" class="tot" text-anchor="middle">%d</text>', self::f($x + $ancho / 2), self::f($y($base) - 4), round($base));
            self::ejeX($o, $x + $ancho / 2, $p, $H - $abajo);
        }
        $o[] = '</svg>';
        $ley = '';
        foreach ($orden as $k) {
            $ley .= sprintf('<span><i style="background:%s"></i>%s</span>', self::COL[$k], self::e(InformeCierre::EX_T[$k]));
        }
        return '<div class="ley">' . $ley . '</div>' . implode('', $o);
    }

    /**
     * Tres porcentajes por paciente en el mismo eje 0-100: llegar al umbral,
     * la técnica en los pasos comunes y confirmar el umbral.
     */
    public static function graficoConductas(array $pacs): string
    {
        if (count($pacs) < 2) {
            return '';
        }
        $series = [['ok5', 'Umbral a ±5 dB del real', '#257de0'], ['mismos', 'Técnica en los pasos comunes', '#f47230'],
            ['verif', 'Umbral confirmado (2 de 3)', '#00b894']];
        [$W, $H, $izq, $der, $abajo, $arriba] = [700, 205, 30, 165, 40, 10];
        $x = static function (int $i) use ($izq, $W, $der, $pacs): float { return $izq + 14 + $i * ($W - $izq - $der - 14) / (count($pacs) - 1); };
        $y = static function (float $v) use ($arriba, $H, $abajo): float { return $arriba + ($H - $arriba - $abajo) * (1 - $v / 100); };
        $o = [sprintf('<svg width="%d" height="%d" viewBox="0 0 %d %d" class="graf" role="img" aria-label="Conductas por paciente">', $W, $H, $W, $H)];
        for ($g = 0; $g <= 100; $g += 25) {
            $o[] = sprintf('<line x1="%d" y1="%s" x2="%d" y2="%s" class="grid"/><text x="%d" y="%s" class="eje" text-anchor="end">%d %%</text>',
                $izq, self::f($y($g)), $W - $der + 6, self::f($y($g)), $izq - 4, self::f($y($g) + 3), $g);
        }
        foreach ($pacs as $i => $p) {
            self::ejeX($o, $x($i), $p, $H - $abajo);
        }
        $etiquetas = [];
        $conPuntos = [];
        foreach ($series as [$k, $nombre, $c]) {
            $pts = [];
            foreach ($pacs as $i => $p) {
                if ($p[$k] !== null) {
                    $pts[] = [$x($i), $y((float) $p[$k]), $p[$k]];
                }
            }
            if (!$pts) {
                continue;
            }
            $conPuntos[] = [$k, $nombre, $c];
            $o[] = sprintf('<polyline points="%s" fill="none" stroke="%s" stroke-width="2"/>',
                implode(' ', array_map(function ($q) { return self::f($q[0]) . ',' . self::f($q[1]); }, $pts)), $c);
            foreach ($pts as $q) {
                $o[] = sprintf('<circle cx="%s" cy="%s" r="3.2" fill="%s" stroke="#fff" stroke-width="1.5"><title>%s: %d %%</title></circle>',
                    self::f($q[0]), self::f($q[1]), $c, self::e($nombre), $q[2]);
            }
            $ult = end($pts);
            $etiquetas[] = [$ult[1] + 3, $ult[0] + 9, sprintf('%s (%d %%)', $nombre, $ult[2])];
        }
        // las etiquetas del final, separadas al menos 11 px para que no se pisen
        sort($etiquetas);
        for ($i = 1; $i < count($etiquetas); $i++) {
            $etiquetas[$i][0] = max($etiquetas[$i][0], $etiquetas[$i - 1][0] + 11);
        }
        foreach ($etiquetas as [$ey, $ex, $t]) {
            $o[] = sprintf('<text x="%s" y="%s" class="lab">%s</text>', self::f($ex), self::f($ey), self::e($t));
        }
        $o[] = '</svg>';
        $ley = '';
        foreach ($conPuntos as [, $n, $c]) {
            $ley .= sprintf('<span><i style="background:%s"></i>%s</span>', $c, self::e($n));
        }
        return '<div class="ley">' . $ley . '</div>' . implode('', $o);
    }
}
