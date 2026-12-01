/*
 * Componente de pesquisa reutilizável das listas (painel e área das equipes).
 *
 * Dois modos, com o mesmo visual (campo com lupa, botão "Limpar", contagem e "nada encontrado"):
 *
 * 1) Listas pesquisadas no servidor — <form method="get" data-pesquisa> com um campo de pesquisa.
 *    A pesquisa vai ao servidor em TODOS os registros (não só na página aberta), sem diferenciar
 *    maiúsculas, minúsculas e acentos (colunas utf8mb4_unicode_ci / Texto::semAcento) e aceitando
 *    parte da palavra. Enquanto a pessoa digita, só a área da lista é trocada (sem recarregar a
 *    página). A área é o elemento [data-pesquisa-area] em volta do formulário (ou a <section>).
 *    O formulário em si continua o mesmo: o cursor não sai do campo. A contagem vem de
 *    data-pesquisa-total="N" (qualquer elemento dentro da área). Os outros filtros do formulário
 *    (selects, abas em campos ocultos) vão juntos; o endereço da página é atualizado, então
 *    recarregar, voltar ou confirmar um registro mantém a pesquisa.
 *
 * 2) Listas que já estão inteiras na tela — <input data-pesquisa-local="#lista">.
 *    Filtra as linhas (tbody > tr), os itens [data-pesquisa-item] ou os <li> da lista.
 *    data-pesquisa-texto="..." num item acrescenta texto pesquisável que não aparece na tela
 *    (ex.: ISBN, código BDP). A pesquisa fica guardada nesta aba do navegador e volta depois de
 *    confirmar, editar ou atualizar um registro (a página recarrega).
 *
 * Em ambos: depois de enviar um formulário de ação (POST) na página, a posição da lista é guardada
 * e restaurada quando a página volta (com a mesma pesquisa).
 * Sem JavaScript, os formulários continuam funcionando com o botão "Pesquisar".
 */
(() => {
    'use strict';

    const normalizar = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
    const fmt = (n) => Number(n).toLocaleString('pt-BR');
    const plural = (n, um, varios) => `${fmt(n)} ${n === 1 ? um : varios}`;
    const guardar = (chave, valor) => { try { sessionStorage.setItem(chave, JSON.stringify(valor)); } catch (e) { /* sem armazenamento */ } };
    const ler = (chave) => { try { return JSON.parse(sessionStorage.getItem(chave) || 'null'); } catch (e) { return null; } };
    const apagar = (chave) => { try { sessionStorage.removeItem(chave); } catch (e) { /* ignora */ } };

    const ICONE_X = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

    /** Botão "×" dentro do campo e a linha de situação (contagem / nada encontrado / limpar). */
    function montarCampo(campo, aoLimpar) {
        const caixa = campo.closest('.adm-field-search, .pq-campo, label') || campo.parentElement;
        caixa.classList.add('pq-caixa');
        let limpar = caixa.querySelector('.pq-limpar');
        if (!limpar) {
            limpar = document.createElement('button');
            limpar.type = 'button';
            limpar.className = 'pq-limpar';
            limpar.setAttribute('aria-label', 'Limpar pesquisa');
            limpar.title = 'Limpar pesquisa';
            limpar.innerHTML = ICONE_X;
            campo.insertAdjacentElement('afterend', limpar);
        }
        const mostrarLimpar = () => { limpar.hidden = campo.value === ''; };
        limpar.addEventListener('click', () => { campo.value = ''; mostrarLimpar(); aoLimpar(); campo.focus(); });
        campo.addEventListener('input', mostrarLimpar);
        mostrarLimpar();

        let status = campo.id ? document.querySelector(`[data-pesquisa-status="${campo.id}"]`) : null;
        if (!status) {
            status = document.createElement('p');
            status.className = 'pq-status';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            const ancora = campo.form && campo.form.matches('[data-pesquisa]') ? campo.form : caixa;
            ancora.insertAdjacentElement('afterend', status);
        }
        return { limpar, status, mostrarLimpar };
    }

    function escreverStatus(status, termo, total, totalGeral, aoLimpar) {
        status.textContent = '';
        status.classList.toggle('is-vazio', termo !== '' && total === 0);
        if (total === null) { status.hidden = true; return; }
        status.hidden = false;
        const texto = document.createElement('span');
        if (termo === '') {
            texto.textContent = totalGeral !== null && totalGeral !== total
                ? `${plural(total, 'registro', 'registros')} de ${fmt(totalGeral)}`
                : plural(total, 'registro', 'registros');
        } else if (total === 0) {
            texto.textContent = `Nenhum registro encontrado para “${termo}”. Confira a grafia ou pesquise só parte da palavra.`;
        } else {
            texto.textContent = `${plural(total, 'registro encontrado', 'registros encontrados')} para “${termo}”`
                + (totalGeral !== null && totalGeral !== total ? ` (de ${fmt(totalGeral)})` : '');
        }
        status.append(texto);
        if (termo !== '') {
            const botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'pq-status__limpar';
            botao.textContent = 'Limpar pesquisa';
            botao.addEventListener('click', aoLimpar);
            status.append(' ', botao);
        }
    }

    // ------------------------------------------------------------------ posição da lista
    // Ao enviar um formulário de ação (POST), guarda a pesquisa e a rolagem desta página;
    // quando a mesma página volta a abrir (redirecionamento depois de salvar), restaura.
    const CHAVE_POS = 'pq-posicao';
    const temPesquisa = () => document.querySelector('form[data-pesquisa][method="get"], [data-pesquisa-local]');
    document.addEventListener('submit', (ev) => {
        const form = ev.target;
        if (!(form instanceof HTMLFormElement) || (form.method || '').toLowerCase() !== 'post' || form.target) return;
        if (!temPesquisa()) return;
        guardar(CHAVE_POS, { caminho: location.pathname, busca: location.search, y: window.scrollY, t: Date.now() });
    }, true);
    const posicao = (() => {
        const p = ler(CHAVE_POS);
        if (!p || p.caminho !== location.pathname || Date.now() - p.t > 10 * 60 * 1000) return null;
        apagar(CHAVE_POS);
        return p;
    })();
    const rolarPara = (y) => { if (y > 0) window.requestAnimationFrame(() => window.scrollTo(0, y)); };

    // ------------------------------------------------------------------ modo servidor
    // Só formulários GET: a conferência do inventário usa data-pesquisa no formulário (POST) de leitura,
    // que tem comportamento próprio (conferencia.js).
    const formulariosGet = (raiz) => Array.from(raiz.querySelectorAll('form[data-pesquisa]'))
        .filter((f) => (f.getAttribute('method') || 'get').toLowerCase() === 'get');
    const formularios = formulariosGet(document);
    // Área trocada: data-pesquisa-alvo="#id" (lista fora do formulário) ou o [data-pesquisa-area] em volta.
    const areaDe = (form, raiz = document) => (form.dataset.pesquisaAlvo && raiz.querySelector(form.dataset.pesquisaAlvo))
        || form.closest('[data-pesquisa-area]') || form.closest('section') || form.parentElement;

    formularios.forEach((form, indice) => {
        const campo = form.querySelector('input[type="search"], input[data-pesquisa-campo]');
        if (!campo || !window.fetch || !window.DOMParser) return;
        campo.setAttribute('autocomplete', 'off');
        let area = areaDe(form);
        let espera = null;
        let controle = null;
        let ultimaUrl = '';
        const pagina = form.dataset.pesquisaPagina || 'pagina'; // parâmetro da página (volta à 1ª ao pesquisar)

        const urlDoFormulario = () => {
            const url = new URL(form.getAttribute('action') || location.href, location.href);
            url.search = '';
            new FormData(form).forEach((valor, nome) => { if (typeof valor === 'string' && valor !== '') url.searchParams.append(nome, valor); });
            url.searchParams.delete(pagina);
            url.hash = '';
            return url;
        };

        const totalDa = (raiz) => {
            const el = raiz.matches('[data-pesquisa-total]') ? raiz : raiz.querySelector('[data-pesquisa-total]');
            if (!el) return null;
            const n = parseInt(el.getAttribute('data-pesquisa-total'), 10);
            return Number.isNaN(n) || n < 0 ? null : n;
        };

        const limparTudo = () => { campo.value = ''; ui.mostrarLimpar(); carregar(urlDoFormulario()); };
        const ui = montarCampo(campo, limparTudo);
        const atualizarStatus = () => escreverStatus(ui.status, campo.value.trim(), totalDa(area), null, limparTudo);

        const carregar = (url, opcoes = {}) => {
            const destino = url.toString();
            if (destino === ultimaUrl && !opcoes.forcar) return Promise.resolve();
            ultimaUrl = destino;
            if (controle) controle.abort();
            controle = new AbortController();
            area.classList.add('is-loading', 'pq-carregando');
            area.setAttribute('aria-busy', 'true');
            return fetch(destino, { signal: controle.signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'pesquisa' } })
                .then((r) => {
                    if (!r.ok || r.redirected && new URL(r.url).pathname !== new URL(destino).pathname) throw new Error('resposta ' + r.status);
                    return r.text();
                })
                .then((html) => {
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    // Páginas com mais de uma lista: data-pesquisa="nome" identifica cada uma.
                    const nome = form.getAttribute('data-pesquisa');
                    const novoForm = nome
                        ? formulariosGet(doc).find((f) => f.getAttribute('data-pesquisa') === nome)
                        : formulariosGet(doc)[indice];
                    if (!novoForm) throw new Error('formulário não encontrado');
                    const novaArea = areaDe(novoForm, doc);
                    // Mover o formulário tira o foco do campo: guarda e devolve o cursor no mesmo lugar.
                    const ativo = form.contains(document.activeElement) ? document.activeElement : null;
                    let selecao = null;
                    try { if (ativo) selecao = [ativo.selectionStart, ativo.selectionEnd]; } catch (e) { selecao = null; }
                    if (novaArea.contains(novoForm)) novoForm.replaceWith(form); // mantém o formulário (e o cursor) atual
                    const statusAtual = ui.status;
                    const statusNovo = novaArea.querySelector('.pq-status');
                    if (statusNovo) statusNovo.replaceWith(statusAtual);
                    area.replaceWith(novaArea);
                    area = novaArea;
                    if (ativo && document.activeElement !== ativo && document.contains(ativo)) {
                        ativo.focus({ preventScroll: true });
                        try { if (selecao && selecao[0] !== null) ativo.setSelectionRange(selecao[0], selecao[1]); } catch (e) { /* campo sem seleção */ }
                    }
                    if (!area.contains(statusAtual)) form.insertAdjacentElement('afterend', statusAtual);
                    form.removeAttribute('aria-busy');
                    // Os outros filtros podem ter mudado (ex.: opções que dependem da pesquisa).
                    if (!opcoes.manterHistorico) history.replaceState(history.state, '', destino + location.hash);
                    atualizarStatus();
                    ligarLinks();
                    document.dispatchEvent(new CustomEvent('pesquisa:atualizada', { detail: { area } }));
                    if (window.admIniciar) window.admIniciar(area);
                })
                .catch((erro) => {
                    if (erro && erro.name === 'AbortError') return;
                    // Algo deu errado (sessão expirou, servidor fora): faz a pesquisa do jeito normal.
                    window.location.href = destino;
                })
                .finally(() => {
                    area.classList.remove('is-loading', 'pq-carregando');
                    area.removeAttribute('aria-busy');
                });
        };

        // Paginação e ordenação dentro da área também sem recarregar a página.
        const ligarLinks = () => {
            area.querySelectorAll('.adm-pagination a[href], a.adm-th-sort[href], a[data-pesquisa-link]').forEach((link) => {
                if (link.dataset.pqLigado) return;
                link.dataset.pqLigado = '1';
                link.addEventListener('click', (ev) => {
                    if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) return;
                    const url = new URL(link.href, location.href);
                    if (url.pathname !== location.pathname) return;
                    ev.preventDefault();
                    ev.stopImmediatePropagation();
                    carregar(url).then(() => form.scrollIntoView({ block: 'nearest' }));
                });
            });
        };

        campo.addEventListener('input', () => {
            window.clearTimeout(espera);
            espera = window.setTimeout(() => carregar(urlDoFormulario()), parseInt(form.dataset.pesquisaEspera || '350', 10));
        });
        campo.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && campo.value !== '') { ev.preventDefault(); limparTudo(); } });
        form.addEventListener('change', (ev) => {
            if (ev.target === campo || ev.target.closest('[data-pesquisa-ignorar]')) return;
            if (ev.target.matches('select, input[type="checkbox"], input[type="radio"], input[type="date"], input[type="number"]')) carregar(urlDoFormulario());
        });
        form.addEventListener('submit', (ev) => {
            if (ev.submitter && ev.submitter.formAction && ev.submitter.hasAttribute('formaction')) return; // exportações etc.
            ev.preventDefault();
            window.clearTimeout(espera);
            carregar(urlDoFormulario(), { forcar: true });
        });

        ligarLinks();
        atualizarStatus();

        // Voltou depois de salvar um registro: recupera a pesquisa (se o endereço a perdeu) e a posição.
        if (posicao && indice === 0) {
            const atual = new URLSearchParams(location.search);
            const antes = new URLSearchParams(posicao.busca);
            const nome = campo.name;
            if (nome && antes.get(nome) && !atual.get(nome)) {
                const url = new URL(location.href);
                antes.forEach((v, k) => { if (!url.searchParams.has(k)) url.searchParams.set(k, v); });
                campo.value = antes.get(nome);
                ui.mostrarLimpar();
                carregar(url, { forcar: true }).then(() => rolarPara(posicao.y));
            } else {
                rolarPara(posicao.y);
            }
        }
    });

    // ------------------------------------------------------------------ modo local
    // O seletor pode indicar mais de uma lista (ex.: as tabelas de cada grupo de pessoas):
    // um campo só pesquisa todas, com uma contagem só.
    const itensDa = (lista) => {
        if (lista.tBodies) return Array.from(lista.tBodies).flatMap((tb) => Array.from(tb.rows)).filter((tr) => !tr.matches('[data-pesquisa-fixo], .pq-vazio'));
        const marcados = lista.querySelectorAll('[data-pesquisa-item]');
        if (marcados.length) return Array.from(marcados);
        return Array.from(lista.children).filter((el) => !el.matches('[data-pesquisa-fixo], .pq-vazio, .pq-local'));
    };
    // Linhas "nenhum registro" do próprio servidor (uma célula só, ocupando a tabela toda) não contam.
    const ehVazioDoServidor = (el) => el.tagName === 'TR' && el.cells.length === 1 && el.cells[0].colSpan > 1;
    const mensagemVazia = (lista, mostrar, termo) => {
        let vazio = lista.querySelector(':scope > .pq-vazio, :scope > tbody > .pq-vazio');
        if (!mostrar) { if (vazio) vazio.hidden = true; return; }
        if (!vazio) {
            if (lista.tBodies && lista.tBodies[0]) {
                vazio = document.createElement('tr');
                vazio.className = 'pq-vazio';
                const td = document.createElement('td');
                td.colSpan = (lista.tHead && lista.tHead.rows[0] ? lista.tHead.rows[0].cells.length : 1) || 1;
                vazio.append(td);
                lista.tBodies[0].append(vazio);
            } else {
                vazio = document.createElement(lista.tagName === 'UL' || lista.tagName === 'OL' ? 'li' : 'div');
                vazio.className = 'pq-vazio';
                lista.append(vazio);
            }
        }
        (vazio.tagName === 'TR' ? vazio.cells[0] : vazio).textContent = `Nenhum registro encontrado para “${termo}”.`;
        vazio.hidden = false;
    };

    const iniciarLocais = () => document.querySelectorAll('[data-pesquisa-local]').forEach((campo) => {
        if (campo.dataset.pqLigado) return;
        const listas = Array.from(document.querySelectorAll(campo.dataset.pesquisaLocal));
        if (!listas.length) return;
        campo.dataset.pqLigado = '1';
        campo.setAttribute('autocomplete', 'off');
        const chave = 'pq-local:' + location.pathname + location.search + ':' + campo.dataset.pesquisaLocal;

        let aplicando = false;
        const aplicar = () => {
            aplicando = true;
            const termo = campo.value.trim();
            const partes = normalizar(termo).split(' ').filter(Boolean);
            let total = 0;
            let visiveis = 0;
            const comItens = [];
            listas.forEach((lista) => {
                let daLista = 0;
                itensDa(lista).forEach((el) => {
                    if (ehVazioDoServidor(el)) { el.hidden = partes.length > 0; return; }
                    daLista++;
                    const texto = normalizar(el.textContent + ' ' + (el.getAttribute('data-pesquisa-texto') || '')
                        + ' ' + Array.from(el.querySelectorAll('[data-pesquisa-texto]')).map((x) => x.getAttribute('data-pesquisa-texto')).join(' '));
                    const ok = partes.every((p) => texto.includes(p));
                    el.classList.toggle('pq-oculto', !ok);
                    if (ok) visiveis++;
                });
                total += daLista;
                if (daLista) comItens.push(lista);
            });
            // "Nenhum registro encontrado" uma vez só, na primeira lista que tinha itens.
            listas.forEach((lista) => mensagemVazia(lista, partes.length > 0 && visiveis === 0 && lista === comItens[0], termo));
            escreverStatus(ui.status, termo, partes.length ? visiveis : total, partes.length ? total : null, limparTudo);
            if (termo) guardar(chave, termo); else apagar(chave);
            window.setTimeout(() => { aplicando = false; }, 0);
        };
        const limparTudo = () => { campo.value = ''; ui.mostrarLimpar(); aplicar(); };
        const ui = montarCampo(campo, limparTudo);

        const salvo = ler(chave);
        if (campo.value === '' && typeof salvo === 'string') { campo.value = salvo; ui.mostrarLimpar(); }
        let espera = null;
        campo.addEventListener('input', () => { window.clearTimeout(espera); espera = window.setTimeout(aplicar, 120); });
        campo.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape' && campo.value !== '') { ev.preventDefault(); limparTudo(); }
            if (ev.key === 'Enter') ev.preventDefault(); // não envia o formulário em volta
        });
        // Listas que o JavaScript da página redesenha (ex.: resultados de uma janela) continuam filtradas.
        const observador = new MutationObserver(() => { if (!aplicando) aplicar(); });
        listas.forEach((lista) => observador.observe(lista, { childList: true, subtree: !!lista.tBodies }));
        aplicar();
        if (posicao) rolarPara(posicao.y);
    });
    iniciarLocais();
    // Partes da página trocadas sem recarregar (pesquisa ao vivo, conferência do inventário).
    document.addEventListener('pesquisa:atualizada', iniciarLocais);
    document.addEventListener('conferencia:atualizada', iniciarLocais);

    // ------------------------------------------------------------------ conferência do inventário
    // Lá, os formulários GET dentro das regiões já são enviados em segundo plano (conferencia.js), e a
    // região inteira é trocada. form[data-pesquisa-ao-digitar] envia sozinho enquanto a pessoa digita;
    // depois da troca, o cursor volta ao campo com o texto que ela continuou digitando.
    let digitado = null; // { nome, valor, inicio, fim }
    let ultimoEnviado = null;
    let esperaDigitar = null;
    const formAoDigitar = (el) => el && el.form && el.form.matches('form[data-pesquisa-ao-digitar]') && el.matches('input[type="search"]') ? el.form : null;
    document.addEventListener('input', (ev) => {
        const form = formAoDigitar(ev.target);
        if (!form) return;
        const campo = ev.target;
        digitado = { nome: campo.name, valor: campo.value, inicio: campo.selectionStart, fim: campo.selectionEnd };
        window.clearTimeout(esperaDigitar);
        esperaDigitar = window.setTimeout(() => {
            if (!document.contains(campo)) return;
            ultimoEnviado = campo.value;
            if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }, 450);
    });
    const iniciarAoDigitar = () => document.querySelectorAll('form[data-pesquisa-ao-digitar]').forEach((form) => {
        const campo = form.querySelector('input[type="search"]');
        if (!campo || campo.dataset.pqLigado) return;
        campo.dataset.pqLigado = '1';
        campo.setAttribute('autocomplete', 'off');
        const area = form.closest('[data-pesquisa-area]') || form.parentElement;
        const enviar = () => { if (form.requestSubmit) form.requestSubmit(); else form.submit(); };
        const ui = montarCampo(campo, enviar);
        const total = area.getAttribute('data-pesquisa-total');
        escreverStatus(ui.status, campo.value.trim(), total === null ? null : parseInt(total, 10), null, () => { campo.value = ''; enviar(); });
        // Volta o cursor (e o que foi digitado durante o envio) depois que a região foi trocada.
        // (depois do foco que a conferência coloca na região: por isso o setTimeout)
        if (digitado && digitado.nome === campo.name) {
            const d = digitado;
            digitado = null;
            window.setTimeout(() => {
                campo.value = d.valor;
                ui.mostrarLimpar();
                campo.focus();
                try { campo.setSelectionRange(d.inicio, d.fim); } catch (e) { /* campo sem seleção */ }
                if (ultimoEnviado !== null && d.valor !== ultimoEnviado) {
                    // A pessoa continuou digitando enquanto a lista carregava: pesquisa de novo.
                    window.clearTimeout(esperaDigitar);
                    esperaDigitar = window.setTimeout(() => { ultimoEnviado = campo.value; enviar(); }, 450);
                }
            }, 0);
        }
    });
    iniciarAoDigitar();
    document.addEventListener('conferencia:atualizada', iniciarAoDigitar);

    // Pesquisas próprias de algumas páginas (input[data-search], ex.: Classificação CDD) ganham o
    // mesmo botão "Limpar" do componente; a filtragem continua com o script da página.
    document.querySelectorAll('input[data-search]').forEach((campo) => {
        const caixa = campo.closest('.adm-field-search');
        if (!caixa || caixa.querySelector('.pq-limpar')) return;
        caixa.classList.add('pq-caixa');
        const limpar = document.createElement('button');
        limpar.type = 'button';
        limpar.className = 'pq-limpar';
        limpar.setAttribute('aria-label', 'Limpar pesquisa');
        limpar.title = 'Limpar pesquisa';
        limpar.innerHTML = ICONE_X;
        campo.insertAdjacentElement('afterend', limpar);
        const mostrar = () => { limpar.hidden = campo.value === ''; };
        campo.addEventListener('input', mostrar);
        limpar.addEventListener('click', () => { campo.value = ''; mostrar(); campo.dispatchEvent(new Event('input', { bubbles: true })); campo.focus(); });
        mostrar();
    });
})();
