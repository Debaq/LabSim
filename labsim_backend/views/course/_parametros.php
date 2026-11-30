<?php
/**
 * Pestaña Parámetros: los números y frases que el curso puede correr
 * respecto del default de la app (normativa VEMP, frases de Karime, lo que
 * sume el registro CourseParams). Todos los cursos ven todos los equipos
 * (2026-11-30: se quitó el bloqueo de módulos por curso), así que aparecen
 * todos los parámetros.
 *
 * Espera: $courseId.
 */
?>
<p class="help">
    Cada curso parte con los valores por defecto de la app. Lo que se guarde acá vale solo para los alumnos de este curso.
</p>
<?php
foreach (CourseParams::all() as $paramKey => $def) {
    $override = AppConfig::courseOverride($paramKey, $courseId);
    include __DIR__ . '/_params.php';
}
