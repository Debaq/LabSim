<?php

declare(strict_types=1);

/**
 * Dónde se va el tiempo de una página lenta: marcas por etapa desde que
 * llegó la petición (REQUEST_TIME_FLOAT, así entra también cargar PHP y los
 * require). Solo escribe si la página pasó del umbral: una línea JSON en
 * data/tiempos_lentos.log, que se lee con la consola (consola.py leer).
 * Se agregó por el dashboard que tardaba 11 s al entrar después de un rato
 * sin uso y 0,5 s después (2026-11-30).
 */
final class Tiempos
{
    /** @var array<int,array{0:string,1:float}> */
    private static array $marcas = [];

    public static function marca(string $etapa): void
    {
        self::$marcas[] = [$etapa, microtime(true)];
    }

    public static function registrarSiLento(string $pagina, float $umbralS = 2.0): void
    {
        $inicio = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        $fin = microtime(true);
        if ($fin - $inicio < $umbralS) {
            return;
        }
        $etapas = [];
        $antes = $inicio;
        foreach (self::$marcas as [$etapa, $t]) {
            $etapas[$etapa] = round($t - $antes, 3);
            $antes = $t;
        }
        $etapas['resto'] = round($fin - $antes, 3);
        $op = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $linea = [
            'fecha' => gmdate('Y-m-d H:i:s'),
            'pagina' => $pagina,
            'total' => round($fin - $inicio, 3),
            'etapas' => $etapas,
            'memoria_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            'opcache' => is_array($op) ? [
                'activo' => $op['opcache_enabled'] ?? null,
                'scripts' => $op['opcache_statistics']['num_cached_scripts'] ?? null,
                'aciertos' => $op['opcache_statistics']['hits'] ?? null,
                'inicio' => isset($op['opcache_statistics']['start_time']) ? gmdate('H:i:s', (int) $op['opcache_statistics']['start_time']) : null,
            ] : 'sin opcache',
            'pid' => getmypid(),
        ];
        @file_put_contents(__DIR__ . '/../data/tiempos_lentos.log', json_encode($linea, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }
}
