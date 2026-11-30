<?php
/**
 * Pestaña Personas: el roster del curso en tarjetas y el panel de candidatos
 * para matricular. Sin grupos (2026-11-30): las citas van a todo el curso y
 * la app arma el horario de cada alumno desde que entra (agenda relativa),
 * así que no hay que repartir a nadie antes del práctico.
 *
 * Espera: $courseId, $isFullAdmin, $students, $enrollable, $origins,
 *         $progress, $bulkResults, $teachers, $teacherOptions.
 */
/** Tarjeta de alumno: la misma para un matriculado y para un candidato del
 * panel; cambia qué controles quedan visibles. */
$renderCard = static function (array $s, bool $isCandidate) use ($courseId, $progress): void {
    $uid = (int) $s['id'];
    $p = $progress[$uid] ?? ['asignadas' => 0, 'atendidas' => 0, 'ultima' => null, 'practicas' => 0];
    $search = mb_strtolower($s['username'] . ' ' . $s['display_name'] . ' ' . (string) ($s['origin'] ?? ''));
    ?>
    <div class="alumno_card"
         data-user-id="<?= $uid ?>"
         data-origin="<?= htmlspecialchars((string) ($s['origin'] ?? '')) ?>"
         data-search="<?= htmlspecialchars($search) ?>">
        <div class="alumno_card__head">
            <label class="alumno_card__pick card-enroll-only" <?= $isCandidate ? '' : 'hidden' ?>>
                <input type="checkbox" form="enroll_form" name="user_ids[]" value="<?= $uid ?>" class="candidate_check">
            </label>
            <a href="student.php?id=<?= $uid ?>" class="alumno_card__name"><?= htmlspecialchars($s['display_name']) ?></a>
            <form method="post" class="inline card-member-only" <?= $isCandidate ? 'hidden' : '' ?>
                  onsubmit="return confirm(<?= htmlspecialchars(json_encode('¿Quitar a ' . $s['username'] . ' del curso?'), ENT_QUOTES) ?>);">
            <?= csrf_field() ?>
                <input type="hidden" name="form_action" value="remove_student">
                <input type="hidden" name="course_id" value="<?= $courseId ?>">
                <input type="hidden" name="user_id" value="<?= $uid ?>">
                <button type="submit" class="btn btn--danger btn--xs" title="Quitar del curso">&times;</button>
            </form>
        </div>
        <div class="alumno_card__meta"><?= htmlspecialchars($s['username']) ?></div>
        <div class="alumno_card__stats card-member-only" <?= $isCandidate ? 'hidden' : '' ?>>
            <span title="Citas asignadas"><?= $p['asignadas'] ?> cita<?= $p['asignadas'] === 1 ? '' : 's' ?></span>
            <span title="Atenciones cerradas"><?= $p['atendidas'] ?> cerrada<?= $p['atendidas'] === 1 ? '' : 's' ?></span>
            <?php if ($p['practicas'] > 0): ?>
            <span title="Intentos de práctica libre"><?= $p['practicas'] ?> práctica<?= $p['practicas'] === 1 ? '' : 's' ?></span>
            <?php endif; ?>
            <?php if ($p['ultima'] !== null): ?>
            <span title="Última actividad">últ. <?= htmlspecialchars(substr((string) $p['ultima'], 0, 10)) ?></span>
            <?php endif; ?>
        </div>
        <?php if (!empty($s['origin'])): ?>
        <div class="alumno_card__stats card-enroll-only" <?= $isCandidate ? '' : 'hidden' ?>>
            <span title="Curso de Moodle de donde vino"><?= htmlspecialchars((string) $s['origin']) ?></span>
        </div>
        <?php endif; ?>
    </div>
    <?php
};
?>
<div class="card">
    <div class="row row--between" style="margin:0; align-items:center;">
        <strong>Alumnos</strong>
        <span class="help help--xs"><?= count($students) ?> matriculado(s) &middot; <?= count($enrollable) ?> candidato(s)</span>
    </div>
    <p class="help help--mt">
        Cada tarjeta es un alumno del curso, con las citas que le tocan y las que cerró. Los candidatos del panel de la derecha --alumnos activos que todavía no están en este curso-- se marcan y se matriculan con el botón.
    </p>

    <div class="row people-toolbar">
        <input type="text" id="people_search" class="input grow" placeholder="Buscar por nombre, usuario u origen...">
    </div>

    <div class="course-people">
        <div class="roster-grid" id="roster">
            <?php foreach ($students as $s) {
                $renderCard($s, false);
            } ?>
            <?php if (!$students): ?>
            <p class="help help--xs">Todavía no hay alumnos matriculados.</p>
            <?php endif; ?>
        </div>

        <div class="pane course-candidates">
            <strong>Matricular (<span id="candidate_total"><?= count($enrollable) ?></span>)</strong>
            <p class="help help--xs" style="margin-top:0.3rem;">Marca los que van y matricúlalos en bloque.</p>
            <?php if ($origins): ?>
            <div style="margin:0.4rem 0;">
                <?php foreach ($origins as $label => $count): ?>
                <button type="button" class="btn btn--secondary btn--xs" style="margin:0 0.3rem 0.3rem 0;"
                        data-origin-select="<?= htmlspecialchars($label) ?>">Todos de "<?= htmlspecialchars($label) ?>" (<?= $count ?>)</button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <!-- El form queda vacío y las tarjetas afuera: cada tarjeta trae
                 su propio form (quitar del curso) y un form dentro de otro es
                 HTML inválido. Los checkbox se asocian por atributo form=. -->
            <form method="post" id="enroll_form">
            <?= csrf_field() ?>
                <input type="hidden" name="form_action" value="bulk_enroll_selected">
                <input type="hidden" name="course_id" value="<?= $courseId ?>">
            </form>
            <div class="scrollbox" id="candidate_list">
                <?php foreach ($enrollable as $u) {
                    $renderCard($u, true);
                } ?>
                <?php if (!$enrollable): ?>
                <p class="help help--xs">No quedan alumnos activos fuera de este curso.</p>
                <?php endif; ?>
            </div>
            <button type="submit" form="enroll_form" class="btn btn--secondary btn--sm" style="margin-top:0.5rem;"><span>Matricular marcados (<span id="candidate_count">0</span>)</span></button>

            <details class="section-sep">
                <summary>Alumno nuevo o sin Moodle</summary>
                <form method="post" style="margin-top:0.5rem;">
                <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="add_student">
                    <input type="hidden" name="course_id" value="<?= $courseId ?>">
                    <label>Usuario
                        <input type="text" name="username" required>
                    </label>
                    <label>Nombre completo (si es nuevo)
                        <input type="text" name="display_name" placeholder="Se usa si el usuario no existe todavía">
                    </label>
                    <button type="submit" class="btn btn--secondary btn--sm">Agregar</button>
                </form>
                <p class="help help--xs">Si el usuario no existe, se crea la cuenta con una contraseña temporal que se muestra al agregar.</p>
            </details>

            <details class="section-sep">
                <summary>Pegar una lista</summary>
                <form method="post" style="margin-top:0.5rem;">
                <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="bulk_add_students">
                    <input type="hidden" name="course_id" value="<?= $courseId ?>">
                    <label>Uno por línea: <code>usuario</code>, <code>usuario, nombre</code> o <code>usuario, nombre, clave</code>
                        <textarea name="bulk_students" rows="6" class="textarea" placeholder="jperez&#10;mgonzalez, María González&#10;asilva, Ana Silva, MiClave123"></textarea>
                    </label>
                    <p class="help help--xs">Los que ya existen se matriculan; los que no, se crean con esa clave o con una generada.</p>
                    <button type="submit" class="btn btn--secondary btn--sm">Procesar lista</button>
                </form>
            </details>
        </div>
    </div>

    <?php if ($bulkResults): ?>
    <div class="table-wrap">
    <table style="margin-top:0.8rem;">
        <tr><th>Usuario</th><th>Resultado</th><th>Contraseña</th></tr>
        <?php foreach ($bulkResults as $r): ?>
        <tr>
            <td><?= htmlspecialchars($r['username']) ?></td>
            <td style="color:<?= $r['status'] === 'error' ? 'var(--color-danger)' : 'var(--color-text)' ?>;"><?= htmlspecialchars($r['message']) ?></td>
            <td><?= !empty($r['password']) ? '<code>' . htmlspecialchars($r['password']) . '</code>' : '' ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($isFullAdmin): ?>
<datalist id="teachers_datalist">
    <?php foreach ($teacherOptions as $u): ?>
    <option value="<?= htmlspecialchars($u['username']) ?>"><?= htmlspecialchars($u['display_name']) ?></option>
    <?php endforeach; ?>
</datalist>
<div class="card">
    <strong>Docentes (<?= count($teachers) ?>)</strong>
    <div class="table-wrap">
    <table>
        <tr><th>Usuario</th><th>Nombre</th><th></th></tr>
        <?php foreach ($teachers as $t): ?>
        <tr>
            <td><?= htmlspecialchars($t['username']) ?></td>
            <td><?= htmlspecialchars($t['display_name']) ?></td>
            <td>
                <form method="post" class="inline">
                <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="remove_teacher">
                    <input type="hidden" name="course_id" value="<?= $courseId ?>">
                    <input type="hidden" name="user_id" value="<?= $t['id'] ?>">
                    <button type="submit" class="btn btn--danger btn--xs">Quitar</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$teachers): ?>
        <tr><td colspan="3" class="muted">Sin docentes asignados todavía.</td></tr>
        <?php endif; ?>
    </table>
    </div>
    <form method="post" class="row" style="margin-top:0.6rem;">
    <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="add_teacher">
        <input type="hidden" name="course_id" value="<?= $courseId ?>">
        <label style="flex:1; margin:0;">Agregar docente (nombre o username)
            <input type="text" name="username" list="teachers_datalist" required>
        </label>
        <button type="submit" class="btn btn--secondary btn--sm">Agregar</button>
    </form>
</div>
<?php endif; ?>

