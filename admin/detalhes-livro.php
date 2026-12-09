<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/livros.php';

acervo_escopo_livro((int)($_GET['id'] ?? 0)); // só esta obra é lida do banco (desempenho)
$livro = acervo_livro((int)($_GET['id'] ?? 0));
// Obra arquivada: abre a tela de restauração (nada é apagado).
if (!$livro && livros_persistem() && ($arq = livros_repo()->buscar((int)($_GET['id'] ?? 0))) && $arq['arquivado_em'] !== null) {
    admin_redirecionar(admin_url('arquivar-livro') . '?id=' . (int)$arq['id']);
}

admin_page_start('acervo', $livro ? $livro['titulo'] : 'Obra não encontrada', 'Acervo', 'Obras, exemplares e códigos BDP', array_merge(ACERVO_CSS, ['assets/css/classificacao.css?v=20261115mob']));

echo acervo_breadcrumb([['Início', admin_url('dashboard')], ['Acervo', acervo_voltar_url()], ['Obra']]);

if (!$livro): ?>
    <section class="adm-card adm-wip">
        <span class="adm-icon-box adm-icon-box--lg adm-tone--amber"><?= icon('book-x') ?></span>
        <h1>Obra não encontrada</h1>
        <p>O cadastro solicitado não existe ou foi arquivado.</p>
        <div class="adm-wip__actions">
            <a class="adm-button adm-button--primary" href="<?= htmlspecialchars(admin_url('acervo')) ?>"><?= icon('arrow-left') ?> Voltar ao acervo</a>
        </div>
    </section>
    <?php
    admin_page_end();
    return;
endif;

$id = $livro['id'];
$persistir = livros_persistem();
$obra = $persistir ? (livros_repo()->buscar($id) ?? []) : [];
$exemplares = array_filter(acervo_exemplares($id), fn ($ex) => empty($ex['arquivado_em']));
$exemplaresArquivados = array_filter(acervo_exemplares($id), fn ($ex) => !empty($ex['arquivado_em']));
$movimentacoes = acervo_movimentacoes($id);
$situacoes = $livro['exemplares_por_situacao'];
$emprestados = $situacoes['emprestado'] ?? 0;
$indisponiveis = $livro['total_exemplares'] - $livro['disponiveis'] - $emprestados;
$planilha = $livro['planilha'];
// Linhas das planilhas que originaram o cadastro, com os valores exatamente como vieram (só referência).
$origem = $persistir && $planilha ? livros_repo()->origemImportacao($id) : [];
$historicoObra = [];
$editandoAgora = [];
$unificacoes = [];
$unificadoEm = null;
if ($persistir) {
    try {
        $historicoObra = obras_servico()->historico($id, 100);
        $editandoAgora = (new Biblioteca\Services\ObraEdicaoService(db()))->outros($id, (int)(auth_usuario()['id'] ?? 0));
        $unificacoes = db_query('SELECT u.*, a.nome AS administrador_nome, lm.titulo AS mantido_titulo FROM obra_unificacoes u
                                 JOIN livros lm ON lm.id = u.livro_mantido_id LEFT JOIN administradores a ON a.id = u.administrador_id
                                 WHERE u.livro_mantido_id = ? OR u.livro_unificado_id = ? ORDER BY u.id DESC', [$id, $id])->fetchAll();
        $unificadoEm = $obra['unificado_em_id'] ?? null;
    } catch (PDOException) {
    }
}
$nomeAdmin = function ($adminId): string {
    return $adminId ? (string)(db_query('SELECT nome FROM administradores WHERE id = ?', [(int)$adminId])->fetchColumn() ?: '') : '';
};

$podeEditar = $persistir && auth_pode('livros.editar');
$podeCadastrarExemplar = $persistir && auth_pode('exemplares.gerenciar');
$podeEtiquetas = $persistir && auth_pode('etiquetas.gerar') && $exemplares;
$disp = obra_disponibilidade((int)$livro['total_exemplares'], (int)$livro['disponiveis'], (int)$emprestados);
$kpis = [
    ['titulo' => 'Exemplares', 'valor' => $livro['total_exemplares'], 'icone' => 'book-copy', 'tom' => 'blue'],
    ['titulo' => 'Disponíveis', 'valor' => $livro['disponiveis'], 'icone' => 'circle-check', 'tom' => 'green'],
    ['titulo' => 'Emprestados', 'valor' => $emprestados, 'icone' => 'book-open-check', 'tom' => 'indigo'],
    ['titulo' => 'Indisponíveis', 'valor' => $indisponiveis, 'icone' => 'circle-alert', 'tom' => 'amber', 'dica' => 'Em manutenção, danificados, extraviados ou fora de circulação'],
];
$voltarObra = admin_url('detalhes-livro') . '?id=' . $id;
$formAcao = function (string $acao, string $rotulo, string $icone, string $classe = 'adm-button--ghost', string $extra = '') use ($id, $voltarObra): string {
    return '<form method="post" action="' . e(admin_url('obra-acao')) . '" class="ag-form-inline">' . csrf_campo()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="acao" value="' . e($acao) . '"><input type="hidden" name="voltar" value="' . e($voltarObra) . '">'
        . $extra . '<button type="submit" class="adm-button ' . $classe . ' adm-button--sm">' . icon($icone) . ' ' . e($rotulo) . '</button></form>';
};
$meta = [
    'Categoria' => implode(', ', $livro['categorias_nomes']),
    'ISBN' => $livro['isbn'],
    'Editora' => $livro['editora'],
    'Ano' => $livro['ano_publicacao'],
    'Edição' => $livro['edicao'],
    'Idioma' => $livro['idioma'],
    'Páginas' => $livro['numero_paginas'],
    'Origem' => ACERVO_ORIGENS[$livro['origem_cadastro']],
];
?>

<?= admin_flash_html() ?>

<section class="adm-card adm-book-hero">
    <div class="adm-book-hero__cover"><?= acervo_capa($livro, 'lg') ?></div>
    <div class="adm-book-hero__body">
        <div class="adm-book-hero__tags">
            <?= $persistir ? obra_badges($obra) : acervo_badge_status($livro['status_validacao']) ?>
            <?php if (!acervo_usa_mysql()): ?><span class="adm-demo-tag">Dados demonstrativos</span><?php endif; ?>
        </div>
        <p class="adm-eyebrow">Obra · registro bibliográfico</p>
        <h1><?= htmlspecialchars($livro['titulo']) ?></h1>
        <?php if ($livro['subtitulo']): ?><p class="adm-book-hero__subtitle"><?= htmlspecialchars($livro['subtitulo']) ?></p><?php endif; ?>
        <p class="adm-book-hero__author">por <strong><?= htmlspecialchars(implode(', ', $livro['autores_nomes']) ?: 'Autor não informado') ?></strong></p>
        <dl class="adm-meta">
            <?php foreach ($meta as $rotulo => $valor): ?>
                <div>
                    <dt><?= $rotulo ?></dt>
                    <dd<?= $rotulo === 'ISBN' ? ' class="adm-mono"' : '' ?>><?= $valor !== null && $valor !== '' ? htmlspecialchars((string)$valor) : '<span class="adm-missing">Não informado</span>' ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
        <div class="adm-book-hero__actions">
            <?php if ($podeCadastrarExemplar): ?>
                <a class="adm-button adm-button--primary" href="<?= e(admin_url('cadastrar-exemplar') . '?livro=' . $id) ?>"><?= icon('book-plus') ?> Cadastrar exemplar</a>
                <a class="adm-button adm-button--ghost" href="<?= e(admin_url('cadastrar-exemplar') . '?livro=' . $id . '&quantidade=2') ?>"><?= icon('book-copy') ?> Vários exemplares</a>
            <?php elseif (!$persistir): ?>
                <button type="button" class="adm-button adm-button--ghost" data-add-exemplares="<?= $id ?>"><?= icon('plus') ?> Adicionar exemplares</button>
            <?php endif; ?>
            <?php if (auth_pode('livros.editar')): ?>
                <a class="adm-button adm-button--ghost" href="<?= e(admin_url('editar-livro') . '?id=' . $id) ?>"><?= icon('pencil') ?> Editar dados</a>
            <?php endif; ?>
            <?php if ($persistir): ?>
                <a class="adm-button adm-button--ghost" href="<?= e(admin_url('capa-livro') . '?id=' . $id) ?>"><?= icon('image') ?> Capa</a>
                <a class="adm-button adm-button--ghost" href="<?= e(url('biblioteca_php/livro.php?id=' . $id)) ?>" target="_blank" rel="noopener"><?= icon('external-link') ?> Ver no site</a>
            <?php endif; ?>
            <?php if ($podeEtiquetas): ?>
                <a class="adm-button adm-button--ghost" href="<?= e(admin_url('etiquetas') . '?origem=filtro&livro=' . $id) ?>"><?= icon('printer') ?> Etiquetas</a>
            <?php endif; ?>
            <a class="adm-button adm-button--ghost" href="<?= e(admin_url('classificar-livro') . '?id=' . $id) ?>"><?= icon('list-tree') ?> CDD</a>
            <a class="adm-button adm-button--ghost" href="<?= e(acervo_voltar_url()) ?>"><?= icon('arrow-left') ?> Voltar</a>
        </div>
    </div>
</section>

<?php if ($podeEditar): ?>
<section class="adm-card adm-panel" aria-labelledby="titulo-situacao-obra">
    <div class="adm-panel__header"><div><h2 id="titulo-situacao-obra">Situação da obra</h2>
        <p>Conferência, localização e catálogo são independentes: mudar um não altera os outros nem os empréstimos.</p></div></div>
    <div class="ag-situacao-grid">
        <div class="ag-situacao-item">
            <h3><?= icon('clipboard-check') ?> Conferência</h3>
            <?php if (!empty($obra['dados_verificados_em'])): ?>
                <p><strong>Conferida</strong> em <?= e(admin_data_hora($obra['dados_verificados_em'])) ?><?= ($n = $nomeAdmin($obra['dados_verificados_por'] ?? null)) ? ' por ' . e($n) : '' ?>.</p>
                <div class="ag-acoes">
                    <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('conferir-obra') . '?id=' . $id) ?>"><?= icon('pencil') ?> Conferir de novo</a>
                    <?= $formAcao('retirar_conferencia', 'Voltar para não conferida', 'undo-2') ?>
                </div>
            <?php else: ?>
                <p><strong>Não conferida.</strong> Abra a obra, compare com o livro em mãos e confirme.</p>
                <div class="ag-acoes">
                    <a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('conferir-obra') . '?id=' . $id) ?>"><?= icon('clipboard-check') ?> Conferir obra</a>
                    <?= $formAcao('conferir', 'Confirmar sem alterar', 'check') ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="ag-situacao-item">
            <h3><?= icon('map-pin') ?> Localização física</h3>
            <?php if (!empty($obra['nao_localizada_em'])): ?>
                <p><strong>Não localizada</strong> desde <?= e(admin_data_hora($obra['nao_localizada_em'])) ?><?= ($n = $nomeAdmin($obra['nao_localizada_por'] ?? null)) ? ' (' . e($n) . ')' : '' ?>.<?= !empty($obra['nao_localizada_obs']) ? '<br><small>' . e($obra['nao_localizada_obs']) . '</small>' : '' ?></p>
                <div class="ag-acoes"><?= $formAcao('localizada', 'Restaurar localização', 'map-pin', 'adm-button--primary') ?></div>
            <?php else: ?>
                <p>Localizada. Se a obra não foi encontrada na biblioteca, marque abaixo: ela sai do catálogo público.</p>
                <details class="ag-detalhes">
                    <summary class="adm-button adm-button--ghost adm-button--sm"><?= icon('map-pin-off') ?> Marcar como não localizada</summary>
                    <form method="post" action="<?= e(admin_url('obra-acao')) ?>" class="ag-form" style="margin-top:8px">
                        <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="acao" value="nao_localizada"><input type="hidden" name="voltar" value="<?= e($voltarObra) ?>">
                        <label class="adm-field"><span class="adm-field__label">Observação (opcional)</span><input class="adm-input" name="observacao" maxlength="500" placeholder="Ex.: não encontrada na estante 3"></label>
                        <button type="submit" class="adm-button adm-button--ghost adm-button--sm"><?= icon('map-pin-off') ?> Confirmar</button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
        <div class="ag-situacao-item">
            <h3><?= icon('globe') ?> Catálogo público</h3>
            <?php $noCatalogo = empty($obra['oculto_catalogo']) && empty($obra['nao_localizada_em']); ?>
            <p><?= $noCatalogo ? '<strong>Aparece no catálogo</strong> como: ' . e(Biblioteca\Services\CatalogoService::rotuloDisponibilidade((int)$livro['total_exemplares'], (int)$livro['disponiveis'], (int)$emprestados)) . '.' : '<strong>Não aparece no catálogo</strong>' . (!empty($obra['oculto_catalogo']) ? ' (oculta' . (!empty($obra['oculto_motivo']) ? ': ' . e($obra['oculto_motivo']) : '') . ')' : ' (não localizada)') . '.' ?></p>
            <div class="ag-acoes">
                <?= !empty($obra['oculto_catalogo']) ? $formAcao('mostrar', 'Mostrar no catálogo', 'eye', 'adm-button--primary') : $formAcao('ocultar', 'Ocultar do catálogo', 'eye') ?>
                <?php if (auth_pode('livros.arquivar')): ?><a class="adm-button adm-button--ghost adm-button--sm adm-button--danger-text" href="<?= e(admin_url('arquivar-livro') . '?id=' . $id) ?>"><?= icon('archive') ?> Arquivar obra</a>
                    <a id="botao-excluir-de-vez" class="adm-button adm-button--ghost adm-button--sm adm-button--danger-text<?= ($_GET['novidade'] ?? '') === 'excluir-de-vez' ? ' adm-novidade-destaque' : '' ?>" href="<?= e(admin_url('excluir-obra') . '?id=' . $id) ?>" title="Para obra cadastrada por engano. Não dá para desfazer."><?= icon('trash-2') ?> Excluir de vez</a><?php endif; ?>
            </div>
            <?= novidade_balao_html('excluir-de-vez') ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($unificadoEm): ?>
    <?= admin_aviso('aviso', 'Este cadastro foi unificado em outra obra.', 'Os exemplares e as linhas da planilha passaram para a obra nº ' . (int)$unificadoEm . '. Este registro fica arquivado só como histórico.') ?>
    <p><a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$unificadoEm) ?>"><?= icon('arrow-right') ?> Abrir a obra que ficou</a></p>
<?php endif; ?>
<?php if ($editandoAgora): ?>
    <div class="adm-notice adm-notice--amber adm-notice--compact" role="status"><?= icon('users') ?>
        <p><?= e(Biblioteca\Services\ObraEdicaoService::aviso($editandoAgora, auth_pode('livros.editar'))) ?> A consulta e o registro de exemplares continuam normais.</p></div>
<?php endif; ?>

<section class="adm-kpis" aria-label="Exemplares desta obra">
    <?php foreach ($kpis as $kpi): ?>
        <article class="adm-card adm-kpi"<?= isset($kpi['dica']) ? ' title="' . htmlspecialchars($kpi['dica']) . '"' : '' ?>>
            <span class="adm-icon-box adm-icon-box--sm adm-tone--<?= $kpi['tom'] ?>"><?= icon($kpi['icone']) ?></span>
            <span>
                <strong class="adm-kpi__value" data-kpi="<?= htmlspecialchars($kpi['titulo']) ?>"><?= $kpi['valor'] ?></strong>
                <span class="adm-kpi__title"><?= htmlspecialchars($kpi['titulo']) ?></span>
            </span>
        </article>
    <?php endforeach; ?>
</section>

<?php include __DIR__ . '/includes/secao-classificacao.php'; ?>

<section class="adm-card adm-panel" data-tabs>
    <div class="adm-tabs" role="tablist" aria-label="Informações do livro">
        <button type="button" role="tab" id="aba-informacoes" aria-controls="painel-informacoes" aria-selected="true" data-tab="informacoes"><?= icon('file-text') ?> Informações</button>
        <button type="button" role="tab" id="aba-exemplares" aria-controls="painel-exemplares" aria-selected="false" tabindex="-1" data-tab="exemplares"><?= icon('book-copy') ?> Exemplares e códigos BDP <span class="adm-tabs__count" data-exemplares-count><?= count($exemplares) ?></span></button>
        <button type="button" role="tab" id="aba-movimentacoes" aria-controls="painel-movimentacoes" aria-selected="false" tabindex="-1" data-tab="movimentacoes"><?= icon('arrow-right-left') ?> Movimentações dos exemplares</button>
        <?php if ($persistir): ?><button type="button" role="tab" id="aba-historico" aria-controls="painel-historico" aria-selected="false" tabindex="-1" data-tab="historico"><?= icon('history') ?> Histórico da obra</button><?php endif; ?>
        <?php if ($origem): ?>
            <button type="button" role="tab" id="aba-origem" aria-controls="painel-origem" aria-selected="false" tabindex="-1" data-tab="origem"><?= icon('file-spreadsheet') ?> Origem da importação <span class="adm-tabs__count"><?= count($origem) ?></span></button>
        <?php endif; ?>
    </div>

    <div class="adm-tabpanel" role="tabpanel" id="painel-informacoes" aria-labelledby="aba-informacoes">
        <div class="adm-info-grid">
            <div>
                <h3 class="adm-subtitle">Sinopse</h3>
                <?php if ($livro['sinopse']): ?>
                    <p class="adm-prose"><?= nl2br(htmlspecialchars($livro['sinopse'])) ?></p>
                <?php else: ?>
                    <p class="adm-missing">Sinopse não cadastrada.</p>
                <?php endif; ?>

                <h3 class="adm-subtitle">Palavras-chave</h3>
                <?php $palavras = array_filter(array_map('trim', explode(',', $livro['palavras_chave']))); ?>
                <?php if ($palavras): ?>
                    <ul class="adm-chips"><?php foreach ($palavras as $p): ?><li class="adm-chip"><?= htmlspecialchars($p) ?></li><?php endforeach; ?></ul>
                <?php else: ?>
                    <p class="adm-missing">Nenhuma palavra-chave.</p>
                <?php endif; ?>
            </div>
            <div>
                <div class="adm-internal-note">
                    <h3 class="adm-subtitle"><?= icon('shield-alert') ?> Observações internas</h3>
                    <p><?= $livro['observacoes_internas'] ? htmlspecialchars($livro['observacoes_internas']) : '<span class="adm-missing">Sem observações.</span>' ?></p>
                    <small>Visível apenas para administradores.</small>
                </div>
                <dl class="adm-meta adm-meta--stack">
                    <div><dt>Cadastrado em</dt><dd><?= acervo_data($livro['criado_em']) ?></dd></div>
                    <div><dt>Todas as categorias</dt><dd><?= $livro['categorias_nomes'] ? htmlspecialchars(implode(', ', $livro['categorias_nomes'])) : '<span class="adm-missing">Nenhuma</span>' ?></dd></div>
                    <div><dt>Código interno</dt><dd class="adm-mono">LIV-<?= sprintf('%05d', $id) ?></dd></div>
                </dl>
            </div>
        </div>
    </div>

    <div class="adm-tabpanel" role="tabpanel" id="painel-exemplares" aria-labelledby="aba-exemplares" hidden>
        <div class="adm-tabpanel__header">
            <p>Cada linha é um livro físico com o seu código BDP.<?php if ($exemplares): ?> <button type="button" class="adm-link" data-copiar-lista="#exemplares-obra"><?= icon('copy') ?> Copiar todos os códigos</button><?php endif; ?></p>
            <?php if (!$persistir): ?>
                <button type="button" class="adm-button adm-button--primary adm-button--sm" data-add-exemplares="<?= $id ?>"><?= icon('plus') ?> Adicionar exemplares</button>
            <?php elseif ($podeCadastrarExemplar): ?>
                <a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('cadastrar-exemplar') . '?livro=' . $id) ?>"><?= icon('plus') ?> Cadastrar exemplar</a>
            <?php endif; ?>
        </div>
        <?= admin_pesquisa_local('#exemplares-obra', 'Código BDP, localização ou situação...', 'Pesquisar exemplares desta obra') ?>
        <div class="adm-table-wrap adm-table-wrap--inset">
            <table class="adm-table adm-table--cards" id="exemplares-obra">
                <thead>
                    <tr>
                        <th scope="col">Código</th>
                        <th scope="col">Localização</th>
                        <th scope="col">Conservação</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Carimbo</th>
                        <th scope="col" class="adm-actions-col">Ações</th>
                    </tr>
                </thead>
                <tbody data-exemplares-rows data-livro-id="<?= $id ?>">
                    <?php foreach ($exemplares as $ex): ?>
                        <?php $url = admin_url('detalhes-exemplar') . '?codigo=' . rawurlencode($ex['codigo_individual']); ?>
                        <tr>
                            <td class="adm-td-title"><a class="adm-code" data-codigo="<?= e($ex['codigo_individual']) ?>" href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars($ex['codigo_individual']) ?></a></td>
                            <td data-label="Localização"><?= htmlspecialchars(acervo_local_texto($ex['localizacao'])) ?></td>
                            <td data-label="Conservação"><?= acervo_badge_conservacao($ex['estado_conservacao']) ?></td>
                            <td data-label="Situação"><?= acervo_badge_situacao($ex['situacao']) ?></td>
                            <td data-label="Carimbo" class="adm-table__muted"><?= ($ex['carimbo_status'] ?? '') === 'aguardando' ? 'Ainda não carimbado' : (($ex['carimbo_status'] ?? '') === 'carimbado' ? 'Carimbado' : '—') ?></td>
                            <td class="adm-actions-col"><a class="adm-button adm-button--ghost adm-button--sm" href="<?= htmlspecialchars($url) ?>"><?= icon('eye') ?> Ver</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr data-empty<?= $exemplares ? ' hidden' : '' ?>>
                        <td colspan="6">
                            <div class="adm-empty">
                                <?= icon('book-copy') ?>
                                <strong>Nenhum exemplar cadastrado</strong>
                                <span>Cadastre os livros físicos desta obra para que possam ser emprestados. No catálogo público ela aparece como "Consultar biblioteca".</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php if ($exemplaresArquivados): ?>
            <details class="ag-detalhes" style="margin-top:12px">
                <summary><?= icon('archive') ?> Exemplares arquivados (<?= count($exemplaresArquivados) ?>)</summary>
                <ul class="ag-lista-simples">
                    <?php foreach ($exemplaresArquivados as $ex): ?>
                        <li><a class="adm-code" href="<?= e(admin_url('detalhes-exemplar') . '?codigo=' . rawurlencode($ex['codigo_individual'])) ?>"><?= e($ex['codigo_individual']) ?></a>
                            <?php if ($podeCadastrarExemplar): ?>
                                <form method="post" action="<?= e(admin_url('exemplares-acao')) ?>" class="ag-form-inline"><?= csrf_campo() ?><input type="hidden" name="acao" value="restaurar"><input type="hidden" name="ids[]" value="<?= (int)$ex['id'] ?>"><input type="hidden" name="voltar" value="<?= e($voltarObra) ?>"><button type="submit" class="adm-button adm-button--ghost adm-button--sm"><?= icon('archive-restore') ?> Restaurar</button></form>
                            <?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </div>

    <div class="adm-tabpanel" role="tabpanel" id="painel-movimentacoes" aria-labelledby="aba-movimentacoes" hidden>
        <?php if (!$movimentacoes): ?>
            <div class="adm-empty">
                <?= icon('history') ?>
                <strong>Sem movimentações</strong>
                <span>Empréstimos, devoluções e mudanças dos exemplares aparecerão aqui.</span>
            </div>
        <?php else: ?>
            <ol class="adm-timeline">
                <?php foreach ($movimentacoes as $mov): ?>
                    <?php $tipo = ACERVO_MOVIMENTOS[$mov['tipo']]; ?>
                    <li>
                        <span class="adm-icon-box adm-icon-box--xs adm-tone--<?= $tipo['tom'] ?>"><?= icon($tipo['icone']) ?></span>
                        <div>
                            <p><strong><?= $tipo['label'] ?></strong> · <a class="adm-code" href="<?= htmlspecialchars(admin_url('detalhes-exemplar') . '?codigo=' . $mov['codigo']) ?>"><?= $mov['codigo'] ?></a></p>
                            <p class="adm-timeline__desc"><?= htmlspecialchars($mov['descricao']) ?></p>
                            <small><?= acervo_data($mov['data']) ?> · <?= htmlspecialchars($mov['responsavel']) ?></small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div>

    <?php if ($persistir): ?>
    <div class="adm-tabpanel" role="tabpanel" id="painel-historico" aria-labelledby="aba-historico" hidden>
        <p class="adm-side-note"><?= icon('shield-check') ?> Tudo o que aconteceu com a obra: cadastro, correções (valor anterior e novo), conferência, localização, catálogo e arquivamento. Uma correção pode ser desfeita com "Restaurar dados anteriores": a restauração também fica registrada.</p>
        <?php if (!$historicoObra): ?>
            <p class="adm-field__hint">Nenhum registro ainda.</p>
        <?php else: ?>
            <?= admin_pesquisa_local('#historico-obra-lista', 'Campo, valor, responsável ou data...', 'Pesquisar no histórico da obra') ?>
            <ol class="ag-historico" id="historico-obra-lista">
                <?php foreach ($historicoObra as $h): ?>
                    <li data-pesquisa-item>
                        <div class="ag-historico__topo"><strong><?= e($h['descricao']) ?></strong><small><?= e(admin_data_hora($h['quando'])) ?> · <?= e((string)($h['quem'] ?? 'Sistema')) ?></small></div>
                        <?php if ($h['alteracoes']): ?>
                            <table class="adm-table adm-table--compact">
                                <thead><tr><th scope="col">Campo</th><th scope="col">Antes</th><th scope="col">Depois</th></tr></thead>
                                <tbody>
                                <?php foreach ($h['alteracoes'] as $campo => $par): ?>
                                    <tr><td data-label="Campo"><?= e(Biblioteca\Services\ObraVerificacaoService::ROTULOS[$campo] ?? (string)$campo) ?></td>
                                        <td data-label="Antes"><?= is_array($par) && ($par['antes'] ?? '') !== '' && $par['antes'] !== null ? e(mb_strimwidth((string)$par['antes'], 0, 160, '…')) : '<span class="adm-missing">vazio</span>' ?></td>
                                        <td data-label="Depois"><?= is_array($par) && ($par['depois'] ?? '') !== '' && $par['depois'] !== null ? e(mb_strimwidth((string)$par['depois'], 0, 160, '…')) : '<span class="adm-missing">vazio</span>' ?></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php if ($h['restauravel'] && $podeEditar): ?>
                                <?= $formAcao('restaurar_dados', 'Restaurar dados anteriores', 'undo-2', 'adm-button--ghost', '<input type="hidden" name="historico_id" value="' . (int)$h['verificacao_id'] . '">') ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
        <?php if ($unificacoes): ?>
            <h3 class="adm-subtitle">Unificações</h3>
            <ul class="adm-versao-diff">
                <?php foreach ($unificacoes as $u): $ux = json_decode((string)$u['exemplares'], true) ?: []; ?>
                    <li><?= e(admin_data_hora($u['criado_em'])) ?> · <?= e((string)($u['administrador_nome'] ?? '')) ?>: obra nº <?= (int)$u['livro_unificado_id'] ?> unificada na nº <?= (int)$u['livro_mantido_id'] ?> (<?= count($ux) ?> exemplar(es)<?= $ux ? ': ' . e(implode(', ', array_column($ux, 'codigo'))) : '' ?>). Motivo: <?= e($u['motivo']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($origem): ?>
    <div class="adm-tabpanel" role="tabpanel" id="painel-origem" aria-labelledby="aba-origem" hidden>
        <p class="adm-side-note"><?= icon('shield-check') ?> Valores exatamente como vieram da planilha antiga, só como referência (a quantidade da planilha não é usada pelo sistema). Eles são guardados à parte, não podem ser alterados e não mudam quando o cadastro do livro é editado.</p>
        <?php foreach ($origem as $r): ?>
            <details class="adm-origem"<?= count($origem) === 1 ? ' open' : '' ?>>
                <summary>
                    <strong><?= e($r['arquivo']) ?></strong> · linha <?= (int)$r['linha'] ?>
                    <small>importado em <?= admin_data_hora($r['importado_em']) ?><?= $r['representa_exemplar'] ? ' · outra unidade do mesmo livro' : '' ?></small>
                </summary>
                <div class="adm-table-wrap adm-table-wrap--inset">
                    <table class="adm-table adm-table--compact">
                        <thead><tr><th scope="col">Coluna da planilha</th><th scope="col">Valor original</th></tr></thead>
                        <tbody>
                            <?php foreach ($r['dados_originais'] as $coluna => $valor): ?>
                                <tr><th scope="row"><?= e($coluna) ?></th><td><?= ($valor === null || $valor === '') ? '<span class="adm-missing">vazio</span>' : e(is_scalar($valor) ? (string)$valor : json_encode($valor, JSON_UNESCAPED_UNICODE)) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!empty($r['importacao_id'])): ?>
                    <a class="adm-link" href="<?= e(admin_url('detalhes-importacao') . '?id=' . (int)$r['importacao_id']) ?>"><?= icon('external-link') ?> Abrir a importação nº <?= (int)$r['importacao_id'] ?></a>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<?php
$livroModal = $livro;
if (!$persistir) {
    include __DIR__ . '/includes/modal-exemplares.php';
}
echo acervo_json_script();
admin_page_end(array_merge(['assets/js/acervo.js?v=20261205'], ACERVO_JS));
