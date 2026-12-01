/* Lotes (migração 160): selecionar todos e imprimir o relatório. */
(function () {
    'use strict';
    document.addEventListener('change', (e) => {
        const todos = e.target.closest('[data-marcar-todos]');
        if (!todos) return;
        const form = todos.closest('form');
        if (!form) return;
        // Só as linhas visíveis: com a lista pesquisada, o que está escondido não é marcado.
        form.querySelectorAll('input[type="checkbox"][name="' + todos.dataset.marcarTodos + '"]').forEach((c) => { if (!c.closest('.pq-oculto')) c.checked = todos.checked; });
    });
    document.querySelectorAll('[data-imprimir]').forEach((b) => b.addEventListener('click', () => window.print()));
})();
