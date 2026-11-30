<?php
/**
 * Programa de la asignatura (pestaña Avance): competencias y resultados de
 * aprendizaje copiados del programa oficial y, en cada uno, qué de lo que
 * LabSim mide lo respalda (ProgramaCurso::AMBITOS). El cruce con lo medido
 * sale en el informe de cierre.
 *
 * Espera: $courseId, $programa (ProgramaCurso::itemsSiHay: null sin la tabla).
 */
$ambitos = ProgramaCurso::AMBITOS;
$checks = static function (array $marcados) use ($ambitos): void {
    echo '<div class="checkbox-list">';
    foreach ($ambitos as $k => [$nombre, $ayuda]) {
        echo '<label title="' . htmlspecialchars($ayuda) . '"><input type="checkbox" name="evidencia[]" value="' . $k . '"'
            . (in_array($k, $marcados, true) ? ' checked' : '') . '> ' . htmlspecialchars($nombre) . '</label>';
    }
    echo '</div>';
};
$checksExamenes = static function (array $marcados): void {
    echo '<div class="checkbox-list">';
    foreach (ProgramaCurso::examenes() as $k => $nombre) {
        echo '<label><input type="checkbox" name="examenes[]" value="' . $k . '"'
            . (in_array($k, $marcados, true) ? ' checked' : '') . '> ' . htmlspecialchars($nombre) . '</label>';
    }
    echo '</div>';
};
$campos = static function (array $it) use ($checks, $checksExamenes): void { ?>
    <div class="row">
        <label class="field-label">Tipo
            <select name="tipo" class="select input--auto">
                <?php foreach (ProgramaCurso::TIPOS as $k => $t): ?>
                <option value="<?= $k ?>"<?= ($it['tipo'] ?? 'resultado') === $k ? ' selected' : '' ?>><?= $t ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field-label">Código <input type="text" name="codigo" class="input input--narrow" maxlength="20" value="<?= htmlspecialchars((string) ($it['codigo'] ?? '')) ?>" placeholder="C4"></label>
        <label class="field-label grow">Unidad <input type="text" name="unidad" class="input" maxlength="120" value="<?= htmlspecialchars((string) ($it['unidad'] ?? '')) ?>" placeholder="Unidades 2, 3 y 4"></label>
    </div>
    <label class="field-label">Texto del programa
        <textarea name="texto" class="textarea" rows="2" required><?= htmlspecialchars((string) ($it['texto'] ?? '')) ?></textarea>
    </label>
    <div class="field-label">Lo respalda en LabSim <span class="help">(sin marcar: el informe dice que no se mide en LabSim)</span></div>
    <?php $checks($it['evidencia'] ?? []); ?>
    <div class="field-label">Solo en estos exámenes <span class="help">(sin marcar: toda la atención; la entrevista y la ficha cuentan siempre)</span></div>
    <?php $checksExamenes($it['examenes'] ?? []);
};
?>
<div class="card" id="programa">
    <strong>Programa de la asignatura</strong>
    <p class="help help--mt">
        Las competencias y los resultados de aprendizaje del programa, con su texto. En cada uno se marca qué de lo que
        LabSim mide lo respalda; el <a href="course_informe.php?id=<?= (int) $courseId ?>" target="_blank" rel="noopener">informe de cierre</a>
        muestra cuánto se logró en cada uno y dice cuáles no se miden en LabSim.
    </p>

    <?php if ($programa === null): ?>
    <p class="error">Falta la tabla del programa: un admin completo tiene que ir a Base de datos y aplicar schema.sql.</p>
    <?php else: ?>
        <?php if ($programa): ?>
        <table class="programa">
            <tr><th>Ítem</th><th>Lo respalda</th><th></th></tr>
            <?php foreach ($programa as $it): ?>
            <tr>
                <td>
                    <span class="tag<?= $it['tipo'] === 'competencia' ? ' tag--success' : '' ?>"><?= $it['tipo'] === 'competencia' ? 'Competencia' : 'Resultado' ?><?= $it['codigo'] !== '' ? ' ' . htmlspecialchars($it['codigo']) : '' ?></span>
                    <?= htmlspecialchars($it['texto']) ?>
                    <?php if ($it['unidad'] !== ''): ?><div class="help help--xs"><?= htmlspecialchars($it['unidad']) ?></div><?php endif; ?>
                </td>
                <td><?= $it['evidencia'] ? htmlspecialchars(implode(', ', array_map(static function ($k) use ($ambitos) { return $ambitos[$k][0]; }, $it['evidencia'])))
                    : '<span class="muted">No se mide en LabSim</span>' ?>
                    <?php if ($it['evidencia'] && $it['examenes']): ?><div class="help help--xs">Solo <?= htmlspecialchars(ProgramaCurso::nombreExamenes($it['examenes'])) ?></div><?php endif; ?></td>
                <td>
                    <details class="row-menu objetivo-editar">
                        <summary class="btn btn--ghost btn--xs" title="Editar">✎</summary>
                        <div class="objetivo-panel">
                            <form method="post" class="objetivo-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="course_id" value="<?= (int) $courseId ?>">
                                <input type="hidden" name="programa_id" value="<?= (int) $it['id'] ?>">
                                <?php $campos($it); ?>
                                <div class="row">
                                    <button type="submit" name="form_action" value="programa_guardar" class="btn btn--sm">Guardar</button>
                                    <button type="submit" name="form_action" value="programa_borrar" class="btn btn--danger btn--sm"
                                            onclick="return confirm('¿Eliminar este ítem del programa?');">Eliminar</button>
                                </div>
                            </form>
                        </div>
                    </details>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p class="muted">Este curso todavía no tiene cargado su programa.</p>
        <?php endif; ?>

        <details class="section-sep"<?= $programa ? '' : ' open' ?>>
            <summary><strong>+ Pegar desde el programa</strong></summary>
            <form method="post" class="objetivo-form">
                <?= csrf_field() ?>
                <input type="hidden" name="form_action" value="programa_importar">
                <input type="hidden" name="course_id" value="<?= (int) $courseId ?>">
                <div class="row">
                    <label class="field-label">Son
                        <select name="tipo" class="select input--auto">
                            <option value="resultado">Resultados de aprendizaje</option>
                            <option value="competencia">Competencias</option>
                        </select>
                    </label>
                    <label class="field-label grow">Unidad <input type="text" name="unidad" class="input" maxlength="120" placeholder="Unidad 2"></label>
                </div>
                <label class="field-label">Uno por línea ("C4: texto" guarda el código; los repetidos no se agregan)
                    <textarea name="lineas" class="textarea" rows="5" required></textarea>
                </label>
                <button type="submit" class="btn btn--sm">Agregar</button>
            </form>
        </details>

        <details class="section-sep">
            <summary><strong>+ Agregar un ítem</strong></summary>
            <form method="post" class="objetivo-form">
                <?= csrf_field() ?>
                <input type="hidden" name="form_action" value="programa_guardar">
                <input type="hidden" name="course_id" value="<?= (int) $courseId ?>">
                <?php $campos([]); ?>
                <button type="submit" class="btn btn--sm">Agregar</button>
            </form>
        </details>

        <details class="section-sep">
            <summary>Qué mide cada ámbito</summary>
            <dl class="help">
                <?php foreach ($ambitos as [$nombre, $ayuda]): ?>
                <dt><strong><?= htmlspecialchars($nombre) ?></strong></dt><dd><?= htmlspecialchars($ayuda) ?></dd>
                <?php endforeach; ?>
            </dl>
        </details>
    <?php endif; ?>
</div>
