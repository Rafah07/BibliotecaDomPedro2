<?php
/**
 * ACERVO — área principal de gerenciamento das obras (migração 270).
 *
 * Abas (acervo_abas): Obras (pesquisa, filtros, seleção e conferência sequencial), Exemplares (exemplares.php),
 * Conferir exemplares (conferir-exemplares.php),
 * Pendências (Central de qualidade) e Arquivadas. Pesquisa, filtros, ordenação e paginação no servidor;
 * a pesquisa ignora maiúsculas e acentos ("pequeno principe" encontra "O PEQUENO PRÍNCIPE").
 * As quantidades das planilhas antigas não aparecem nem entram em nenhum número.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/livros.php';

auth_exigir('painel.ver');
$aba = in_array(admin_param($_GET, 'aba'), ['pendencias'], true) ? 'pendencias' : 'obras';
$filtros = livros_filtros($_GET);
$arquivados = $filtros['arquivados'] === '1';
$paginaAtual = max(1, (int)admin_param($_GET, 'pagina', '1'));
try {
    $resultado = $aba === 'obras' ? livros_listar($filtros, $paginaAtual) : ['itens' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1];
    $resumo = livros_resumo();
    $categorias = livros_categorias_ativas();
    $qualidade = $aba === 'pendencias' ? acervo_qualidade() : [];
} catch (DbIndisponivel $e) {
    http_response_code(503);
    admin_pagina_erro('Banco de dados indisponível', $e->getMessage());
    exit;
} catch (PDOException $e) {
    error_log('[biblioteca] Erro na página Acervo: ' . $e->getMessage());
    http_response_code(500);
    admin_pagina_erro('Não foi possível carregar o acervo', 'Tente novamente em instantes. Se continuar, peça ao responsável técnico para conferir se a atualização do banco de dados foi aplicada.');
    exit;
}
// Pesquisa por código BDP (ex.: pela pesquisa do topo): oferece "Ver exemplar" e "Ver obra".
$exemplarDoCodigo = null;
if ($filtros['q'] !== '' && livros_persistem() && ($codigoBdp = Biblioteca\Repositories\EmprestimoRepository::codigoExemplar($filtros['q']))) {
    $exemplarDoCodigo = db_query('SELECT e.id, e.livro_id, e.codigo_individual, l.titulo FROM exemplares e JOIN livros l ON l.id = e.livro_id WHERE e.codigo_individual = ?', [$codigoBdp])->fetch() ?: null;
}
// Volta para a lista com os mesmos filtros depois de editar, conferir ou cadastrar.
$_SESSION['acervo_voltar'] = $_SERVER['REQUEST_URI'] ?? admin_url('acervo');
$livros = $resultado['itens'];
$base = admin_url('acervo');
$podeEditar = auth_pode('livros.editar');
$podeExemplar = auth_pode('exemplares.gerenciar');
$fmt = fn (int $n): string => number_format($n, 0, ',', '.');
$filtrosLista = array_filter(array_intersect_key($filtros, array_flip(['q', 'categoria', 'cdd', 'situacao', 'origem', 'exemplares', 'conferencia', 'local', 'pendencia', 'arquivados'])), fn ($v) => $v !== '');

$cards = [
    ['titulo' => 'Obras ativas', 'valor' => $resumo['titulos'], 'descricao' => 'Registros bibliográficos', 'icone' => 'library-big', 'tom' => 'blue', 'href' => $base],
    ['titulo' => 'Exemplares', 'valor' => $resumo['exemplares'], 'descricao' => $fmt($resumo['disponiveis']) . ' disponíveis · ' . $fmt($resumo['emprestados']) . ' emprestados', 'icone' => 'book-copy', 'tom' => 'indigo', 'href' => admin_url('exemplares')],
    ['titulo' => 'Não conferidas', 'valor' => $resumo['nao_conferidas'], 'descricao' => $fmt($resumo['conferidas']) . ' já conferidas', 'icone' => 'hourglass', 'tom' => 'amber', 'href' => admin_url_filtros($base, ['conferencia' => 'nao_conferidas'])],
    ['titulo' => 'Não localizadas', 'valor' => $resumo['nao_localizadas'], 'descricao' => 'Fora do catálogo público', 'icone' => 'map-pin-off', 'tom' => 'red', 'href' => admin_url_filtros($base, ['local' => 'nao_localizadas'])],
];

admin_page_start('acervo', 'Acervo', 'Acervo', 'Obras, exemplares e pendências', ACERVO_CSS);
?>

<?= acervo_breadcrumb([['Início', admin_url('dashboard')], ['Acervo']]) ?>

<section class="adm-page-head">
    <div>
        <h1>Acervo</h1>
        <p>Pesquise, cadastre, confira e organize as obras e os exemplares da biblioteca.</p>
    </div>
    <div class="adm-page-head__actions">
        <?php if ($podeExemplar): ?>
            <a class="adm-button adm-button--ghost" href="<?= e(admin_url('cadastrar-exemplar')) ?>"><?= icon('book-plus') ?> Cadastrar exemplar</a>
        <?php endif; ?>
        <?php if ($podeEditar): ?>
            <a class="adm-button adm-button--primary" href="<?= e(admin_url('cadastrar-livro')) ?>"><?= icon('plus') ?> Cadastrar obra</a>
        <?php endif; ?>
    </div>
</section>

<?= admin_flash_html() ?>

<?php if (!livros_persistem()): ?>
<div class="adm-demo-banner" role="note">
    <?= icon('info') ?>
    <span><strong>Dados demonstrativos.</strong> O banco MySQL não está configurado: as obras abaixo são fictícias e as gravações são apenas simuladas.</span>
</div>
<?php endif; ?>

<?php if ($exemplarDoCodigo): ?>
    <section class="adm-card adm-panel ag-codigo-escolha" aria-label="Código BDP encontrado">
        <div>
            <p class="adm-eyebrow">Código BDP encontrado</p>
            <strong class="adm-mono"><?= e($exemplarDoCodigo['codigo_individual']) ?></strong> é um exemplar da obra <strong><?= e($exemplarDoCodigo['titulo']) ?></strong>. O que você quer abrir?
        </div>
        <div class="ag-acoes">
            <a class="adm-button adm-button--primary" href="<?= e(admin_url('detalhes-exemplar') . '?id=' . (int)$exemplarDoCodigo['id']) ?>"><?= icon('book-copy') ?> Ver exemplar</a>
            <a class="adm-button adm-button--ghost" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$exemplarDoCodigo['livro_id']) ?>"><?= icon('library-big') ?> Ver obra</a>
        </div>
    </section>
<?php endif; ?>

<?= acervo_abas($aba === 'pendencias' ? 'pendencias' : ($arquivados ? 'arquivadas' : 'obras'), ['arquivadas' => $resumo['arquivadas']]) ?>

<?php if ($aba === 'pendencias'): ?>
    <section class="adm-card adm-panel" aria-labelledby="titulo-qualidade">
        <div class="adm-panel__header">
            <div>
                <h2 id="titulo-qualidade">Central de qualidade do acervo</h2>
                <p>Situações que vale corrigir aos poucos. Nenhuma delas impede empréstimos ou o uso do sistema. Clique para abrir a lista.</p>
            </div>
            <?php if (auth_pode('qualidade.ver')): ?>
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('qualidade')) ?>"><?= icon('list-checks') ?> Análise detalhada</a>
            <?php endif; ?>
        </div>
        <div class="ag-qualidade">
            <?php foreach ($qualidade as $q): ?>
                <a class="ag-qualidade__item<?= $q['total'] === 0 ? ' is-zero' : '' ?>" href="<?= e($q['url']) ?>">
                    <span class="adm-icon-box adm-icon-box--sm adm-tone--<?= $q['total'] === 0 ? 'green' : 'amber' ?>"><?= icon($q['icone']) ?></span>
                    <div><strong><?= $fmt($q['total']) ?></strong><b><?= e($q['titulo']) ?></b><br><span><?= e($q['descricao']) ?></span></div>
                </a>
            <?php endforeach; ?>
            <?php if (!$qualidade): ?><p class="adm-table__muted">Disponível com o banco de dados configurado.</p><?php endif; ?>
        </div>
    </section>
<?php else: ?>

<?php if (!$arquivados): ?>
<section class="adm-stats" aria-label="Resumo do acervo">
    <?php foreach ($cards as $card): ?>
        <a class="adm-card adm-stat adm-stat--compact adm-stat--action" href="<?= e($card['href']) ?>">
            <div class="adm-stat__top">
                <p class="adm-stat__title"><?= e($card['titulo']) ?></p>
                <span class="adm-icon-box adm-icon-box--sm adm-tone--<?= $card['tom'] ?>"><?= icon($card['icone']) ?></span>
            </div>
            <p class="adm-stat__value"><?= $fmt($card['valor']) ?></p>
            <p class="adm-stat__desc"><?= e($card['descricao']) ?></p>
        </a>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="adm-card adm-panel" aria-labelledby="titulo-lista-livros" data-pesquisa-area<?= admin_pesquisa_total($resultado['total']) ?>>
    <div class="adm-panel__header">
        <div>
            <h2 id="titulo-lista-livros"><?= $arquivados ? 'Obras arquivadas' : 'Obras' ?></h2>
            <p aria-live="polite"><?= $fmt($resultado['total']) ?> <?= $resultado['total'] === 1 ? 'obra encontrada' : 'obras encontradas' ?><?= livros_tem_filtros($filtros) ? ' com os filtros aplicados' : '' ?><?= $arquivados ? '. Elas continuam guardadas com todo o histórico e podem ser restauradas.' : '' ?></p>
        </div>
    </div>

    <form class="adm-toolbar adm-toolbar--search" method="get" action="<?= e($base) ?>" data-loading-form data-pesquisa>
        <?php if ($arquivados): ?><input type="hidden" name="arquivados" value="1"><?php endif; ?>
        <label class="adm-field-search adm-toolbar__q">
            <?= icon('search') ?>
            <span class="adm-visually-hidden">Pesquisar obras</span>
            <input type="search" name="q" placeholder="Título, autor, editora, ISBN ou código BDP..." value="<?= e($filtros['q']) ?>" autocomplete="off">
        </label>
        <div class="adm-filters adm-filters--4">
            <label class="adm-filter">
                <span>Conferência</span>
                <select class="adm-select<?= $filtros['conferencia'] !== '' ? ' has-value' : '' ?>" name="conferencia">
                    <option value="">Todas</option>
                    <option value="nao_conferidas"<?= $filtros['conferencia'] === 'nao_conferidas' ? ' selected' : '' ?>>Não conferidas</option>
                    <option value="conferidas"<?= $filtros['conferencia'] === 'conferidas' ? ' selected' : '' ?>>Conferidas</option>
                </select>
            </label>
            <label class="adm-filter">
                <span>Localização e catálogo</span>
                <select class="adm-select<?= $filtros['local'] !== '' ? ' has-value' : '' ?>" name="local">
                    <option value="">Todas</option>
                    <option value="visiveis"<?= $filtros['local'] === 'visiveis' ? ' selected' : '' ?>>Visíveis no catálogo</option>
                    <option value="nao_localizadas"<?= $filtros['local'] === 'nao_localizadas' ? ' selected' : '' ?>>Não localizadas</option>
                    <option value="ocultas"<?= $filtros['local'] === 'ocultas' ? ' selected' : '' ?>>Ocultas do catálogo</option>
                </select>
            </label>
            <label class="adm-filter">
                <span>Exemplares</span>
                <select class="adm-select<?= $filtros['exemplares'] !== '' ? ' has-value' : '' ?>" name="exemplares">
                    <option value="">Todas as obras</option>
                    <option value="sem"<?= $filtros['exemplares'] === 'sem' ? ' selected' : '' ?>>Sem exemplar cadastrado</option>
                    <option value="com"<?= $filtros['exemplares'] === 'com' ? ' selected' : '' ?>>Com exemplar cadastrado</option>
                    <option value="disponiveis"<?= $filtros['exemplares'] === 'disponiveis' ? ' selected' : '' ?>>Com exemplar disponível</option>
                </select>
            </label>
            <label class="adm-filter">
                <span>Gênero / categoria</span>
                <select class="adm-select<?= $filtros['categoria'] !== '' ? ' has-value' : '' ?>" name="categoria">
                    <option value="">Todas</option>
                    <option value="sem"<?= $filtros['categoria'] === 'sem' ? ' selected' : '' ?>>Sem categoria</option>
                    <?php foreach ($categorias as $cid => $nome): ?>
                        <option value="<?= (int)$cid ?>"<?= $filtros['categoria'] === (string)$cid ? ' selected' : '' ?>><?= e($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="adm-filter">
                <span>Pendência</span>
                <select class="adm-select<?= $filtros['pendencia'] !== '' ? ' has-value' : '' ?>" name="pendencia">
                    <option value="">Nenhuma em especial</option>
                    <option value="sem_autor"<?= $filtros['pendencia'] === 'sem_autor' ? ' selected' : '' ?>>Sem autor</option>
                    <option value="sem_editora"<?= $filtros['pendencia'] === 'sem_editora' ? ' selected' : '' ?>>Sem editora</option>
                    <option value="incompletas"<?= $filtros['pendencia'] === 'incompletas' ? ' selected' : '' ?>>Informações incompletas</option>
                    <option value="duplicadas"<?= $filtros['pendencia'] === 'duplicadas' ? ' selected' : '' ?>>Possíveis duplicidades</option>
                </select>
            </label>
            <label class="adm-filter">
                <span>Classificação CDD</span>
                <select class="adm-select<?= $filtros['cdd'] !== '' ? ' has-value' : '' ?>" name="cdd">
                    <option value="">Todas</option>
                    <option value="aguardando"<?= $filtros['cdd'] === 'aguardando' ? ' selected' : '' ?>>Sem CDD aprovada</option>
                    <option value="aprovada"<?= $filtros['cdd'] === 'aprovada' ? ' selected' : '' ?>>CDD aprovada</option>
                </select>
            </label>
            <label class="adm-filter">
                <span>Origem</span>
                <select class="adm-select<?= $filtros['origem'] !== '' ? ' has-value' : '' ?>" name="origem">
                    <option value="">Todas</option>
                    <option value="planilha"<?= $filtros['origem'] === 'planilha' ? ' selected' : '' ?>>Planilhas antigas</option>
                    <option value="manual"<?= $filtros['origem'] === 'manual' ? ' selected' : '' ?>>Cadastro no painel</option>
                    <option value="inventario"<?= $filtros['origem'] === 'inventario' ? ' selected' : '' ?>>Reorganização do acervo</option>
                </select>
            </label>
            <label class="adm-filter">
                <span>Ordenar por</span>
                <select class="adm-select" name="ordenacao">
                    <?php
                    $opcoesOrdem = ['titulo:asc' => 'Título (A–Z)', 'titulo:desc' => 'Título (Z–A)', 'autor:asc' => 'Autor (A–Z)', 'cadastro:desc' => 'Cadastradas recentemente', 'cadastro:asc' => 'Cadastradas há mais tempo'];
                    $ordemAtual = $filtros['ordem'] . ':' . $filtros['dir'];
                    foreach ($opcoesOrdem as $valor => $rotulo): ?>
                        <option value="<?= $valor ?>"<?= $ordemAtual === $valor ? ' selected' : '' ?>><?= $rotulo ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <input type="hidden" name="por_pagina" value="<?= e($filtros['por_pagina']) ?>">
        <button type="submit" class="adm-button adm-button--primary adm-button--sm"><?= icon('search') ?> <span>Pesquisar</span></button>
        <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros($base, ['arquivados' => $filtros['arquivados']])) ?>"><?= icon('filter-x') ?> Limpar filtros</a>
    </form>

    <form method="post" action="<?= e(admin_url('conferir-obra')) ?>" data-selecao-obras data-singular="obra selecionada" data-plural="obras selecionadas">
        <?= csrf_campo() ?>
        <input type="hidden" name="iniciar_sequencia" value="1">
        <?php if (!$arquivados && $podeEditar && $livros): ?>
            <div class="ag-selecao">
                <span class="ag-selecao__total" data-selecao-total aria-live="polite">Nenhuma selecionada</span>
                <button type="submit" class="adm-button adm-button--primary adm-button--sm" data-selecao-enviar><?= icon('list-checks') ?> Conferir obras selecionadas</button>
                <?php if ($resultado['total'] > 1): ?>
                    <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros(admin_url('conferir-obra'), $filtrosLista, ['todas' => '1'])) ?>"
                       title="Abre uma obra de cada vez, na ordem da lista"><?= icon('check-check') ?> Conferir todas as <?= $fmt(min($resultado['total'], 2000)) ?> filtradas</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="adm-table-wrap adm-table-wrap--flush" data-loading-area>
            <table class="adm-table adm-table--cards adm-table--livros">
                <thead>
                    <tr>
                        <?php if (!$arquivados && $podeEditar): ?><th scope="col" class="ag-check-col"><input type="checkbox" data-selecao-todos aria-label="Selecionar todas as obras desta página"></th><?php endif; ?>
                        <?= admin_th_ordenar('Obra', 'titulo', $base, $filtros) ?>
                        <th scope="col">Editora / ano</th>
                        <th scope="col" class="adm-num">Exemplares</th>
                        <th scope="col" class="adm-actions-col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($livros as $l): ?>
                        <?php
                        $urlObra = admin_url('detalhes-livro') . '?id=' . $l['id'];
                        $disp = obra_disponibilidade((int)$l['exemplares'], (int)$l['disponiveis'], (int)($l['emprestados'] ?? 0));
                        $conferida = !empty($l['dados_verificados_em']);
                        ?>
                        <tr>
                            <?php if (!$arquivados && $podeEditar): ?>
                                <td class="ag-check-col"><input type="checkbox" name="ids[]" value="<?= (int)$l['id'] ?>" data-selecao-item aria-label="Selecionar <?= e($l['titulo']) ?>"></td>
                            <?php endif; ?>
                            <td class="adm-td-title">
                                <a class="adm-book-link" href="<?= e($urlObra) ?>"><?= e($l['titulo']) ?></a>
                                <?php if ($l['subtitulo']): ?><small><?= e($l['subtitulo']) ?></small><?php endif; ?>
                                <small><?= $l['autores'] ? e(str_replace('; ', ', ', $l['autores'])) : '<span class="adm-missing">Autor não informado</span>' ?><?= $l['categorias'] ? ' · ' . e($l['categorias']) : '' ?></small>
                                <?= obra_badges($l) ?>
                            </td>
                            <td data-label="Editora / ano"><?= $l['editora'] ? e($l['editora']) : '<span class="adm-missing">Editora não informada</span>' ?>
                                <small><?= $l['ano_publicacao'] ? (int)$l['ano_publicacao'] : 'Ano não informado' ?><?= $l['edicao'] ? ' · ' . e($l['edicao']) : '' ?><?= $l['isbn'] ? ' · ISBN ' . e($l['isbn']) : '' ?></small></td>
                            <td data-label="Exemplares" class="adm-num ag-num">
                                <strong><?= (int)$l['exemplares'] ?></strong>
                                <small><span class="ag-badge ag-badge--<?= $disp['tom'] ?>"><?= e($disp['rotulo']) ?></span></small>
                            </td>
                            <td class="adm-actions-col">
                                <div class="ag-acoes">
                                    <?php if ($arquivados): ?>
                                        <?php if (auth_pode('livros.arquivar')): ?>
                                            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('arquivar-livro') . '?id=' . $l['id'] . '&acao=restaurar') ?>"><?= icon('archive-restore') ?> Restaurar</a>
                                        <?php endif; ?>
                                        <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e($urlObra) ?>"><?= icon('eye') ?> Ver</a>
                                    <?php else: ?>
                                        <?php if (!$conferida && $podeEditar): ?>
                                            <a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('conferir-obra') . '?id=' . $l['id']) ?>"><?= icon('check') ?> Conferir obra</a>
                                        <?php endif; ?>
                                        <?php if ($podeExemplar): ?>
                                            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('cadastrar-exemplar') . '?livro=' . $l['id']) ?>" title="Cadastrar exemplar desta obra"><?= icon('book-plus') ?> Exemplar</a>
                                        <?php endif; ?>
                                        <a class="adm-icon-button adm-icon-button--sm" href="<?= e($urlObra) ?>" aria-label="Abrir <?= e($l['titulo']) ?>" title="Abrir a obra"><?= icon('eye') ?></a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$livros): ?>
                        <tr>
                            <td colspan="5">
                                <div class="adm-empty">
                                    <?= icon($arquivados ? 'archive' : 'book-x') ?>
                                    <?php if (livros_tem_filtros($filtros)): ?>
                                        <strong>Nenhuma obra encontrada</strong>
                                        <span>Nenhuma obra corresponde à pesquisa<?= $filtros['q'] !== '' ? ' "' . e($filtros['q']) . '"' : '' ?> e aos filtros escolhidos. Confira a grafia ou remova algum filtro.</span>
                                        <div class="ag-acoes">
                                            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros($base, ['arquivados' => $filtros['arquivados']])) ?>"><?= icon('filter-x') ?> Limpar filtros</a>
                                            <?php if ($podeEditar && !$arquivados && $filtros['q'] !== ''): ?>
                                                <a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('cadastrar-livro') . '?titulo=' . rawurlencode($filtros['q'])) ?>"><?= icon('plus') ?> Criar obra "<?= e(mb_strimwidth($filtros['q'], 0, 40, '…')) ?>"</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($arquivados): ?>
                                        <strong>Nenhuma obra arquivada</strong>
                                        <span>As obras arquivadas aparecerão aqui.</span>
                                    <?php else: ?>
                                        <strong>O acervo ainda está vazio</strong>
                                        <span>Cadastre a primeira obra.</span>
                                        <?php if ($podeEditar): ?><a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('cadastrar-livro')) ?>"><?= icon('plus') ?> Cadastrar obra</a><?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>

    <?= admin_paginacao($resultado['total'], $resultado['pagina'], (int)$filtros['por_pagina'], $base, $filtros, LIVROS_POR_PAGINA) ?>
</section>
<?php endif; ?>

<?php
admin_page_end(ACERVO_JS);
