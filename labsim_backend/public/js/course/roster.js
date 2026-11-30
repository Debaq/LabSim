/**
 * Personas del curso (admin/courses.php): buscador sobre las tarjetas,
 * contador de candidatos marcados y "todos los de este curso de Moodle".
 * Matricular es el form #enroll_form (bulk_enroll_selected), sin JS.
 */
(function () {
    var candidateList = document.getElementById('candidate_list');

    function updateChecked() {
        var out = document.getElementById('candidate_count');
        if (!out) return;
        out.textContent = document.querySelectorAll('#candidate_list .candidate_check:checked').length;
    }

    var search = document.getElementById('people_search');
    if (search) {
        search.addEventListener('input', function () {
            var q = search.value.toLowerCase();
            document.querySelectorAll('.alumno_card').forEach(function (card) {
                card.hidden = q !== '' && card.dataset.search.indexOf(q) === -1;
            });
        });
    }

    document.querySelectorAll('[data-origin-select]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var label = btn.dataset.originSelect;
            document.querySelectorAll('#candidate_list .alumno_card').forEach(function (card) {
                if (card.dataset.origin !== label) return;
                card.hidden = false;
                var check = card.querySelector('.candidate_check');
                if (check) check.checked = true;
            });
            updateChecked();
        });
    });

    if (candidateList) {
        candidateList.addEventListener('change', function (e) {
            if (e.target.classList.contains('candidate_check')) updateChecked();
        });
    }

    updateChecked();
})();
