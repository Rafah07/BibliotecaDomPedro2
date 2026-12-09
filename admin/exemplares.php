<?php
/**
 * Exemplares físicos: listagem com pesquisa (código BDP, título, autor ou ISBN), filtros,
 * paginação no servidor e seleção para gerar etiquetas.
 * Sem banco configurado, mostra a versão demonstrativa (includes/demo/exemplares.php).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/acervo-fisico.php';

if (!acervo_usa_mysql()) {
    require __DIR__ . '/includes/demo/exemplares.php';
    return;
}
fisico_iniciar();

$base = admin_url('exemplares');
$opcao = fn (string $nome, array $validos) => in_array(admin_param($_GET, $nome), $validos, true) ? admin_param($_GET, $nome) : '';
$porPagina = (int)admin_param($_GET, 'por_pagina', '25');
$filtros = [
    'q' => mb_substr(admin_param($_GET, 'q'), 0, 100),
    'situacao' => $opcao('situacao', ['todas', 'ativos', 'indisponiveis', ...array_keys(ACERVO_SITUACOES)]) ?: 'ativos',
    'conservacao' => $opcao('conservacao', array_keys(ACERVO_CONSERVACAO)),
    'localizacao' => admin_param($_GET, 'localizacao') === 'sem' ? 'sem' : ((int)admin_param($_GET, 'localizacao') > 0 ? (string)(int)admin_param($_GET, 'localizacao') : ''),
    'carimbo' => $opcao('carimbo', ['aguardando', 'carimbado']),
    'arquivados' => $opcao('arquivados', ['sim', 'todos']),
    'inconsistentes' => admin_param($_GET, 'inconsistentes') === '1' ? '1' : '',
    'etiqueta' => $opcao('etiqueta', ['sem', 'gerada']),
    'conferencia' => $opcao('conferencia', ['nunca', 'conferido']),
    'cdd' => $opcao('cdd', ['aprovada', 'pendente']),
    'livro' => (int)admin_param($_GET, 'livro') > 0 ? (string)(int)admin_param($_GET, 'livro') : '',
    'ordem' => $opcao('ordem', Biblioteca\Repositories\ExemplarRepository::ORDENS),
    'dir' => $opcao('dir', ['asc', 'desc']),
    'por_pagina' => in_array($porPagina, [25, 50, 100], true) ? (string)$porPagina : '25',
];
$consulta = $filtros;
if ($consulta['situacao'] === 'todas') {
    $consulta['situacao'] = '';
}
try {
    $resultado = exemplares_repo()->listar($consulta, max(1, (int)admin_param($_GET, 'pagina', '1')), (int)$filtros['por_pagina']);
    $resumo = exemplares_repo()->resumo();
    $locais = localizacoes_servico()->ativas();
} catch (PDOException $e) {
    http_response_code(500);
    admin_pagina_erro('Não foi possível carregar os exemplares', fisico_erro_tecnico($e, 'listagem de exemplares'));
    exit;
}
$temFiltro = $filtros['q'] !== '' || $filtros['conservacao'] !== '' || $filtros['localizacao'] !== '' || $filtros['carimbo'] !== '' || $filtros['arquivados'] !== ''
    || $filtros['inconsistentes'] !== '' || $filtros['etiqueta'] !== '' || $filtros['conferencia'] !== '' || $filtros['cdd'] !== '' || $filtros['livro'] !== '' || $filtros['situacao'] !== 'ativos';
$podeGerenciar = auth_pode('exemplares.gerenciar');
$podeEtiqueta = auth_pode('etiquetas.gerar');
$filtrosEtiqueta = array_filter(array_intersect_key($filtros, array_flip(['q', 'situacao', 'conservacao', 'localizacao', 'carimbo', 'etiqueta', 'cdd', 'livro'])));

admin_page_start('exemplares', 'Exemplares e códigos BDP', 'Acervo', 'Obras, exemplares e códigos BDP', array_merge(FISICO_CSS, ['assets/css/acervo-gestao.css?v=20261209mv']));
?>

<?= acervo_breadcrumb([['Início', admin_url('dashboard')], ['Acervo', admin_url('acervo')], ['Exemplares']]) ?>

<section class="adm-page-head">
    <div>
        <p class="adm-eyebrow">Exemplares físicos</p>
        <h1>Exemplares e códigos BDP</h1>
        <p>Cada exemplar é um livro físico, com o seu código BDP (ex.: BDP-000001). Carimbo e estante são só acompanhamento: não impedem o empréstimo.</p>
    </div>
    <div class="adm-page-head__actions">
        <a class="adm-button adm-button--ghost" href="<?= e(admin_url('conferir-exemplares')) ?>"><?= icon('clipboard-check') ?> Conferir exemplares</a>
        <a class="adm-button adm-button--ghost" href="<?= e(admin_url('organizacao-fisica')) ?>"><?= icon('map-pin') ?> Estantes</a>
        <?php if ($podeEtiqueta): ?><a class="adm-button adm-button--ghost" href="<?= e(admin_url('etiquetas')) ?>"><?= icon('printer') ?> Etiquetas</a><?php endif; ?>
        <?php if (auth_pode('exemplares.gerenciar')): ?>
            <a class="adm-button adm-button--primary" href="<?= e(admin_url('cadastrar-exemplar')) ?>"><?= icon('plus') ?> Cadastrar exemplar</a>
        <?php endif; ?>
    </div>
</section>

<?= acervo_abas('exemplares', ['nao_conferidos' => (int)$resumo['nunca_conferidos']]) ?>

<?= admin_flash_html() ?>

<section class="adm-stats adm-stats--6" aria-label="Resumo dos exemplares">
    <?= fisico_stat('Exemplares', $resumo['ativos'], 'Cadastrados, não baixados nem arquivados', 'book-copy', 'blue', admin_url_filtros($base, [])) ?>
    <?= fisico_stat('Disponíveis', $resumo['disponiveis'], 'Podem ser emprestados', 'circle-check', 'green', admin_url_filtros($base, ['situacao' => 'disponivel'])) ?>
    <?= fisico_stat('Emprestados', $resumo['emprestados'], 'Com empréstimo ativo', 'book-open-check', 'indigo', admin_url_filtros($base, ['situacao' => 'emprestado'])) ?>
    <?= fisico_stat('Indisponíveis', $resumo['indisponiveis'], 'Manutenção, danificados ou fora de circulação', 'circle-alert', 'amber', admin_url_filtros($base, ['situacao' => 'indisponiveis'])) ?>
    <?= fisico_stat('Não conferidos', $resumo['nunca_conferidos'], 'Livro físico ainda não conferido', 'clipboard-check', 'teal', admin_url_filtros($base, ['conferencia' => 'nunca'])) ?>
    <?= fisico_stat('Arquivados', $resumo['arquivados'], 'Podem ser restaurados', 'archive', 'red', admin_url_filtros($base, ['arquivados' => 'sim', 'situacao' => 'todas'])) ?>
</section>

<section class="adm-card adm-panel" aria-labelledby="titulo-exemplares" data-pesquisa-area<?= admin_pesquisa_total($resultado['total']) ?>>
    <div class="adm-panel__header">
        <div>
            <h2 id="titulo-exemplares">Exemplares</h2>
            <p aria-live="polite"><?= fisico_numero($resultado['total']) ?> <?= $resultado['total'] === 1 ? 'exemplar encontrado' : 'exemplares encontrados' ?><?= $temFiltro ? ' com os filtros aplicados' : '' ?></p>
        </div>
        <?php if ($podeEtiqueta && $resultado['total'] > 0): ?>
            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros(admin_url('etiquetas'), $filtrosEtiqueta + ['origem' => 'filtro'])) ?>"><?= icon('printer') ?> Etiquetas de todos os filtrados</a>
        <?php endif; ?>
    </div>

    <?php if ($filtros['q'] !== '' && Biblioteca\Support\CodigoBdp::pareceCodigo($filtros['q']) && !Biblioteca\Support\CodigoBdp::normalizar($filtros['q'])): ?>
        <?= admin_aviso('aviso', 'Código inválido.', Biblioteca\Support\CodigoBdp::mensagemInvalido($filtros['q'])) ?>
    <?php endif; ?>
    <form class="adm-toolbar adm-toolbar--search" method="get" action="<?= e($base) ?>" data-loading-form data-pesquisa>
        <label class="adm-field-search adm-toolbar__q<?= ($_GET['novidade'] ?? '') === 'codigo-so-numero' ? ' adm-novidade-destaque' : '' ?>" id="campo-exemplares-pesquisa">
            <?= icon('search') ?>
            <span class="adm-visually-hidden">Pesquisar exemplares</span>
            <input type="search" name="q" placeholder="Código BDP (ou só o número), título, autor, ISBN, editora, CDD ou estante..." value="<?= e($filtros['q']) ?>" autocomplete="off" data-campo-codigo>
        </label>
        <div class="adm-filters adm-filters--4">
            <label class="adm-filter"><span>Situação</span>
                <select class="adm-select" name="situacao">
                    <option value="ativos"<?= $filtros['situacao'] === 'ativos' ? ' selected' : '' ?>>Todas, exceto baixados</option>
                    <option value="todas"<?= $filtros['situacao'] === 'todas' ? ' selected' : '' ?>>Todas, inclusive baixados</option>
                    <option value="indisponiveis"<?= $filtros['situacao'] === 'indisponiveis' ? ' selected' : '' ?>>Indisponíveis (manutenção, danificados...)</option>
                    <?php foreach (ACERVO_SITUACOES as $valor => $s): ?>
                        <option value="<?= $valor ?>"<?= $filtros['situacao'] === $valor ? ' selected' : '' ?>><?= e($s['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="adm-filter"><span>Localização</span>
                <select class="adm-select" name="localizacao">
                    <option value="">Todas</option>
                    <option value="sem"<?= $filtros['localizacao'] === 'sem' ? ' selected' : '' ?>>Sem localização</option>
                    <?php foreach ($locais as $l): ?>
                        <option value="<?= (int)$l['id'] ?>"<?= $filtros['localizacao'] === (string)$l['id'] ? ' selected' : '' ?>><?= e(fisico_local($l)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="adm-filter"><span>Carimbo</span>
                <select class="adm-select" name="carimbo">
                    <option value="">Todos</option>
                    <option value="aguardando"<?= $filtros['carimbo'] === 'aguardando' ? ' selected' : '' ?>>Ainda não carimbados</option>
                    <option value="carimbado"<?= $filtros['carimbo'] === 'carimbado' ? ' selected' : '' ?>>Carimbados</option>
                </select>
            </label>
            <label class="adm-filter"><span>Arquivados</span>
                <select class="adm-select" name="arquivados">
                    <option value="">Sem os arquivados</option>
                    <option value="sim"<?= $filtros['arquivados'] === 'sim' ? ' selected' : '' ?>>Só os arquivados</option>
                    <option value="todos"<?= $filtros['arquivados'] === 'todos' ? ' selected' : '' ?>>Todos</option>
                </select>
            </label>
            <label class="adm-filter"><span>Conservação</span>
                <select class="adm-select" name="conservacao">
                    <option value="">Todas</option>
                    <?php foreach (ACERVO_CONSERVACAO as $valor => $rotulo): ?>
                        <option value="<?= $valor ?>"<?= $filtros['conservacao'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="adm-filter"><span>Conferência</span>
                <select class="adm-select" name="conferencia">
                    <option value="">Todos</option>
                    <option value="nunca"<?= $filtros['conferencia'] === 'nunca' ? ' selected' : '' ?>>Ainda não conferidos</option>
                    <option value="conferido"<?= $filtros['conferencia'] === 'conferido' ? ' selected' : '' ?>>Conferidos</option>
                </select>
            </label>
            <label class="adm-filter"><span>Etiqueta</span>
                <select class="adm-select" name="etiqueta">
                    <option value="">Todas</option>
                    <option value="sem"<?= $filtros['etiqueta'] === 'sem' ? ' selected' : '' ?>>Etiqueta ainda não gerada</option>
                    <option value="gerada"<?= $filtros['etiqueta'] === 'gerada' ? ' selected' : '' ?>>Etiqueta já gerada</option>
                </select>
            </label>
            <label class="adm-filter"><span>Classificação CDD</span>
                <select class="adm-select" name="cdd">
                    <option value="">Todas</option>
                    <option value="aprovada"<?= $filtros['cdd'] === 'aprovada' ? ' selected' : '' ?>>CDD aprovada</option>
                    <option value="pendente"<?= $filtros['cdd'] === 'pendente' ? ' selected' : '' ?>>CDD pendente</option>
                </select>
            </label>
        </div>
        <?php foreach (['livro', 'inconsistentes', 'por_pagina'] as $oculto): ?>
            <?php if ($filtros[$oculto] !== ''): ?><input type="hidden" name="<?= $oculto ?>" value="<?= e($filtros[$oculto]) ?>"><?php endif; ?>
        <?php endforeach; ?>
        <button type="submit" class="adm-button adm-button--primary adm-button--sm"><?= icon('search') ?> <span>Pesquisar</span></button>
        <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e($base) ?>"><?= icon('filter-x') ?> Limpar filtros</a>
    </form>
    <?= novidade_balao_html('codigo-so-numero') ?>
    <?php if ($filtros['livro'] !== '' || $filtros['inconsistentes'] !== ''): ?>
        <p class="adm-filtro-ativo"><?= icon('info') ?> Mostrando só os exemplares <?= $filtros['livro'] !== '' ? 'da obra nº ' . (int)$filtros['livro'] : 'com situação diferente do empréstimo registrado (confira cada um)' ?>. <a href="<?= e(admin_url_filtros($base, $filtros, ['livro' => null, 'inconsistentes' => null, 'pagina' => null])) ?>">Ver todos</a></p>
    <?php endif; ?>

    <form method="post" action="<?= e(admin_url('etiquetas')) ?>" data-selecao>
        <?= csrf_campo() ?>
        <input type="hidden" name="origem" value="selecao">
        <input type="hidden" name="voltar" value="<?= e($_SERVER['REQUEST_URI'] ?? $base) ?>">
        <?php if (($podeEtiqueta || $podeGerenciar) && $resultado['itens']): ?>
            <div class="adm-selecao-barra">
                <span data-selecao-total aria-live="polite">Nenhum exemplar selecionado</span>
                <?php if ($podeGerenciar && $filtros['arquivados'] !== 'sim'): ?>
                    <button type="submit" class="adm-button adm-button--ghost adm-button--sm" formaction="<?= e(admin_url('exemplares-acao')) ?>" name="acao" value="conferir" data-selecao-enviar disabled><?= icon('clipboard-check') ?> Marcar como conferidos</button>
                    <button type="submit" class="adm-button adm-button--ghost adm-button--sm" formaction="<?= e(admin_url('exemplares-acao')) ?>" name="acao" value="carimbar" data-selecao-enviar disabled><?= icon('stamp') ?> Marcar como carimbados</button>
                    <button type="submit" class="adm-button adm-button--ghost adm-button--sm" formaction="<?= e(admin_url('movimentacao-lote')) ?>" name="acao" value="previa" data-selecao-enviar disabled><?= icon('move') ?> Mudar estante/prateleira</button>
                <?php elseif ($podeGerenciar): ?>
                    <button type="submit" class="adm-button adm-button--ghost adm-button--sm" formaction="<?= e(admin_url('exemplares-acao')) ?>" name="acao" value="restaurar" data-selecao-enviar disabled><?= icon('archive-restore') ?> Restaurar selecionados</button>
                <?php endif; ?>
                <?php if ($podeEtiqueta): ?><button type="submit" class="adm-button adm-button--primary adm-button--sm" data-selecao-enviar disabled><?= icon('printer') ?> Gerar etiquetas dos selecionados</button><?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="adm-table-wrap adm-table-wrap--flush">
            <table class="adm-table adm-table--cards adm-table--exemplares">
                <thead>
                    <tr>
                        <?php if ($podeEtiqueta || $podeGerenciar): ?><th scope="col" class="adm-check-col"><input type="checkbox" data-selecao-todos aria-label="Selecionar todos os exemplares desta página"></th><?php endif; ?>
                        <?= admin_th_ordenar('Código', 'codigo', $base, $filtros) ?>
                        <?= admin_th_ordenar('Livro', 'titulo', $base, $filtros) ?>
                        <?= admin_th_ordenar('Localização', 'local', $base, $filtros) ?>
                        <th scope="col">Conservação</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Carimbo</th>
                        <?= admin_th_ordenar('Conferência', 'conferencia', $base, $filtros) ?>
                        <th scope="col" class="adm-actions-col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($resultado['itens'] as $ex): ?>
                        <?php $url = admin_url('detalhes-exemplar') . '?id=' . (int)$ex['id']; ?>
                        <tr>
                            <?php if ($podeEtiqueta || $podeGerenciar): ?>
                                <td class="adm-check-col"><?php if ($ex['situacao'] !== 'baixado'): ?><input type="checkbox" name="ids[]" value="<?= (int)$ex['id'] ?>" data-selecao-item aria-label="Selecionar <?= e($ex['codigo_individual']) ?>"><?php endif; ?></td>
                            <?php endif; ?>
                            <td class="adm-td-title"><a class="adm-code" href="<?= e($url) ?>"><?= e($ex['codigo_individual']) ?></a>
                                <?php if ($ex['etiqueta_gerada_em'] === null && $ex['situacao'] !== 'baixado'): ?><small class="adm-table__muted">sem etiqueta</small><?php endif; ?></td>
                            <td data-label="Livro" class="adm-td-wrap">
                                <a class="adm-book-link" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$ex['livro_id']) ?>"><?= e($ex['titulo']) ?></a>
                                <small class="adm-block-muted"><?= e($ex['autores'] ?: 'Autor não informado') ?><?= $ex['cdd_aprovada'] ? ' · CDD ' . e($ex['cdd_aprovada']) : '' ?></small>
                            </td>
                            <td data-label="Localização"><?= $ex['localizacao_id'] ? e(fisico_local($ex)) : '<span class="adm-missing">Sem localização</span>' ?></td>
                            <td data-label="Conservação"><?= acervo_badge_conservacao($ex['estado_conservacao']) ?></td>
                            <td data-label="Situação"><?= acervo_badge_situacao($ex['situacao']) ?><?= $ex['arquivado_em'] ? ' <span class="ag-badge ag-badge--neutro">' . icon('archive') . ' Arquivado</span>' : '' ?></td>
                            <td data-label="Carimbo" class="adm-table__muted"><?= $ex['carimbo_status'] === 'aguardando' ? 'Não carimbado' : 'Carimbado' ?></td>
                            <td data-label="Conferência"><?= $ex['conferido_em'] ? '<span class="ag-badge ag-badge--ok">' . icon('check') . ' ' . e(admin_data_hora($ex['conferido_em'], false)) . '</span>'
                                : ($ex['situacao'] !== 'baixado' ? '<a class="ag-badge ag-badge--pendente" href="' . e(admin_url('conferir-exemplares') . '?id=' . (int)$ex['id']) . '">' . icon('hourglass') . ' Conferir</a>' : '<span class="adm-table__muted">—</span>') ?></td>
                            <td class="adm-actions-col"><a class="adm-button adm-button--ghost adm-button--sm" href="<?= e($url) ?>"><?= icon('eye') ?> Ver</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$resultado['itens']): ?>
                        <tr><td colspan="9">
                            <div class="adm-empty">
                                <?= icon('book-copy') ?>
                                <?php if ($temFiltro): ?>
                                    <strong>Nenhum exemplar encontrado</strong>
                                    <span>Revise a pesquisa ou os filtros. Para encontrar um exemplar, digite o código BDP da etiqueta (ex.: BDP-000001) ou só o número (ex.: 1).</span>
                                <?php else: ?>
                                    <strong>Nenhum exemplar físico cadastrado ainda</strong>
                                    <span>Cadastre os exemplares pela página da obra ou pelo botão "Cadastrar exemplar".</span>
                                    <?php if ($podeGerenciar): ?><a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('cadastrar-exemplar')) ?>"><?= icon('book-plus') ?> Cadastrar exemplar</a><?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>

    <?= admin_paginacao($resultado['total'], $resultado['pagina'], (int)$filtros['por_pagina'], $base, $filtros) ?>
</section>

<?php
admin_page_end(FISICO_JS);
