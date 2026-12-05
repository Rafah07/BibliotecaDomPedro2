/*
 * Gestão do acervo (migração 270): atalhos de uso das telas Acervo, Conferir obra e Cadastrar exemplar.
 * Tudo funciona sem JavaScript; aqui ficam só as comodidades:
 *   form[data-selecao-obras]   seleção de obras (contagem e botões habilitados só com seleção)
 *   [data-copiar="texto"]      copia o texto para a área de transferência
 *   [data-copiar-lista="#id"]  copia o texto de todos os [data-codigo] dentro do elemento
 *   form[data-aviso-alteracoes] avisa ao sair da página com alterações não salvas
 *   [data-imprimir]            abre a impressão do navegador
 *   [data-modo-codigo]         alterna "gerar código" / "usar código existente" no cadastro de exemplar
 */
(() => {
    'use strict';

    const avisar = (texto) => {
        const area = document.querySelector('.adm-toasts');
        if (!area) return;
        const t = document.createElement('div');
        t.className = 'adm-toast';
        t.textContent = texto;
        area.appendChild(t);
        window.setTimeout(() => t.remove(), 3500);
    };

    const copiar = (texto) => {
        const ok = () => avisar('Copiado: ' + (texto.length > 60 ? texto.slice(0, 60) + '…' : texto));
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(texto).then(ok, () => fallback(texto, ok));
        } else {
            fallback(texto, ok);
        }
    };
    const fallback = (texto, ok) => {
        const campo = document.createElement('textarea');
        campo.value = texto;
        campo.setAttribute('readonly', '');
        campo.style.position = 'fixed';
        campo.style.opacity = '0';
        document.body.appendChild(campo);
        campo.select();
        try { document.execCommand('copy'); ok(); } catch (e) { avisar('Não foi possível copiar. Selecione o texto e use Ctrl+C.'); }
        campo.remove();
    };

    document.addEventListener('click', (e) => {
        const botao = e.target.closest('[data-copiar], [data-copiar-lista], [data-imprimir]');
        if (!botao) return;
        if (botao.hasAttribute('data-imprimir')) { e.preventDefault(); window.print(); return; }
        e.preventDefault();
        if (botao.dataset.copiar) { copiar(botao.dataset.copiar); return; }
        const lista = document.querySelector(botao.dataset.copiarLista);
        if (!lista) return;
        const codigos = Array.from(lista.querySelectorAll('[data-codigo]'))
            .filter((el) => !el.closest('[hidden]') && el.offsetParent !== null)
            .map((el) => el.dataset.codigo);
        if (codigos.length) copiar(codigos.join('\n'));
    });

    // ---------- Seleção de obras ----------
    const iniciarSelecao = (raiz) => raiz.querySelectorAll('form[data-selecao-obras]').forEach((form) => {
        if (form.dataset.selecaoLigada) return;
        form.dataset.selecaoLigada = '1';
        const itens = () => Array.from(form.querySelectorAll('[data-selecao-item]'));
        const todos = form.querySelector('[data-selecao-todos]');
        const total = form.querySelector('[data-selecao-total]');
        const botoes = Array.from(form.querySelectorAll('[data-selecao-enviar]'));
        const singular = form.dataset.singular || 'obra selecionada';
        const plural = form.dataset.plural || 'obras selecionadas';
        const atualizar = () => {
            const marcados = itens().filter((i) => i.checked).length;
            if (total) total.textContent = marcados === 0 ? 'Nenhuma selecionada' : `${marcados} ${marcados === 1 ? singular : plural}`;
            botoes.forEach((b) => { b.disabled = marcados === 0; });
            if (todos) {
                todos.checked = marcados > 0 && marcados === itens().length;
                todos.indeterminate = marcados > 0 && marcados < itens().length;
            }
        };
        if (todos) todos.addEventListener('change', () => { itens().forEach((i) => { i.checked = todos.checked; }); atualizar(); });
        form.addEventListener('change', (e) => { if (e.target.matches('[data-selecao-item]')) atualizar(); });
        atualizar();
    });
    iniciarSelecao(document);
    document.addEventListener('pesquisa:atualizada', (e) => iniciarSelecao(e.detail.area));

    // ---------- Alterações não salvas ----------
    document.querySelectorAll('form[data-aviso-alteracoes]').forEach((form) => {
        let alterado = false;
        let enviando = false;
        form.addEventListener('input', () => { alterado = true; });
        form.addEventListener('change', () => { alterado = true; });
        form.addEventListener('submit', () => { enviando = true; });
        window.addEventListener('beforeunload', (e) => {
            if (alterado && !enviando) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    });

    // ---------- Gerar código / usar código existente ----------
    document.querySelectorAll('[data-modo-codigo]').forEach((grupo) => {
        const form = grupo.closest('form');
        const atualizar = () => {
            const modo = (form.querySelector('[name="modo_codigo"]:checked') || {}).value || 'gerar';
            const quantidade = form.querySelector('[name="quantidade"]');
            form.querySelectorAll('[data-so-existente]').forEach((el) => { el.hidden = modo !== 'existente'; });
            form.querySelectorAll('[data-so-gerar]').forEach((el) => { el.hidden = modo === 'existente'; });
            const campo = form.querySelector('[name="codigo_existente"]');
            if (campo) campo.required = modo === 'existente';
            if (quantidade && modo === 'existente') quantidade.value = '1';
        };
        grupo.addEventListener('change', atualizar);
        atualizar();
    });
})();
