<?php
/**
 * CADASTRAR EXEMPLAR (migração 270) — parte da rotina de atendimento, sem inventário, lote ou etapa extra.
 *
 *  1. Pesquisar a obra (título, autor, ISBN). Não encontrou? "Criar obra" e volta direto para cá.
 *  2. Preencher só o que é do exemplar: quantidade, código (gerar novo ou usar o código BDP que o livro já
 *     tem), conservação, situação, estante (opcional) e observação. Se a obra ainda não foi conferida, os
 *     dados principais podem ser corrigidos e a conferência confirmada aqui mesmo (opcional: não impede nada).
 *  3. Resultado: os códigos gerados em destaque, para escrever no carimbo. Copiar, imprimir, marcar como
 *     carimbado, guardar na estante (opcional) e "Realizar empréstimo" com o exemplar já escolhido.
 *
 * Parâmetros que atravessam o fluxo: livro (obra escolhida), aluno (veio do empréstimo: o aluno continua
 * escolhido ao voltar), q (pesquisa). Códigos: gerados pela sequência BDP com a linha bloqueada (cadastros
 * simultâneos nunca repetem) e índice único no banco; código digitado é validado, conferido contra
 * duplicidade e avança a sequência quando é maior que o último gerado (gatilho exemplares_codigo_novo).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/acervo-fisico.php';
require_once __DIR__ . '/includes/livros.php';

use Biblioteca\Services\AcervoException;
use Biblioteca\Services\ExemplarService;
use Biblioteca\Services\OperacaoJaConcluidaException;
use Biblioteca\Support\CodigoBdp;

$usuario = fisico_iniciar('exemplares.gerenciar');
$base = admin_url('cadastrar-exemplar');
$livroId = (int)($_POST['livro_id'] ?? $_GET['livro'] ?? 0);
$alunoId = (int)($_POST['aluno'] ?? $_GET['aluno'] ?? 0) ?: null;
$q = mb_substr(trim(admin_param($_GET, 'q')), 0, 100);
// Código BDP digitado no empréstimo que ainda não existe: segue até o formulário em "Utilizar código existente".
$codigoPre = CodigoBdp::normalizar((string)($_POST['codigo'] ?? $_GET['codigo'] ?? '')) ?? '';
$extra = array_filter(['aluno' => $alunoId, 'codigo' => $codigoPre]);
$urlCom = fn (array $p) => admin_url_filtros($base, $extra + $p);
$erro = null;
$avisoCodigo = null;
$fx = ['quantidade' => (string)max(1, min(50, (int)($_GET['quantidade'] ?? 1))), 'modo_codigo' => 'gerar', 'codigo_existente' => '', 'estado_conservacao' => 'nao_avaliado', 'situacao' => 'disponivel', 'localizacao_id' => '', 'observacoes' => '', 'carimbado' => ''];
if ($codigoPre !== '') {
    $fx['modo_codigo'] = 'existente';
    $fx['codigo_existente'] = $codigoPre;
}
$chave = preg_match('/^[a-f0-9]{32}$/', (string)($_POST['chave'] ?? '')) ? (string)$_POST['chave'] : bin2hex(random_bytes(16));

$livro = $livroId > 0 ? livros_repo()->buscar($livroId) : null;
if ($livro && $livro['arquivado_em'] !== null) {
    $erro = 'Esta obra está arquivada. Restaure a obra antes de cadastrar exemplares.';
}

// ---------------------------------------------------------------
// Gravação
// ---------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $livro && $livro['arquivado_em'] === null) {
    admin_exigir_csrf();
    foreach (array_keys($fx) as $k) {
        $fx[$k] = mb_substr(trim(admin_param($_POST, $k)), 0, $k === 'observacoes' ? 500 : 40);
    }
    $quantidade = max(1, min(ExemplarService::LIMITE_EM_QUANTIDADE, (int)$fx['quantidade']));
    $existente = $fx['modo_codigo'] === 'existente';
    try {
        // Conferência da obra durante o cadastro (opcional).
        if (admin_param($_POST, 'conferir_obra') === '1' || admin_param($_POST, 'corrigir_obra') === '1') {
            $dadosObra = $livro + ['categoria' => $livro['categorias'][0] ?? null];
            foreach (['titulo', 'editora', 'edicao', 'ano_publicacao', 'isbn'] as $c) {
                if (array_key_exists('obra_' . $c, $_POST)) {
                    $dadosObra[$c] = trim((string)$_POST['obra_' . $c]);
                }
            }
            if (array_key_exists('obra_autores', $_POST)) {
                $dadosObra['autores'] = array_values(array_filter(array_map('trim', explode(';', (string)$_POST['obra_autores']))));
            }
            [$dadosValidos, $errosObra] = livros_validar(array_merge($dadosObra, ['categoria' => (string)($dadosObra['categoria'] ?? ''), 'status_validacao' => $livro['status_validacao']]), false);
            if ($errosObra) {
                throw new AcervoException('Corrija os dados da obra: ' . implode(' ', $errosObra));
            }
            if (admin_param($_POST, 'conferir_obra') === '1') {
                obras_servico()->conferir($livroId, $dadosValidos, (int)$usuario['id'], null, 'cadastro_exemplar');
            } else {
                livros_repo()->atualizar($livroId, $dadosValidos, null, (int)$usuario['id'], false, 'cadastro_exemplar');
            }
        }
        $comuns = [
            'estado_conservacao' => in_array($fx['estado_conservacao'], ExemplarService::CONSERVACAO, true) ? $fx['estado_conservacao'] : 'nao_avaliado',
            'situacao' => in_array($fx['situacao'], ExemplarService::SITUACOES_MANUAIS, true) ? $fx['situacao'] : 'disponivel',
            'localizacao_id' => (int)$fx['localizacao_id'] ?: null,
            'observacoes' => $fx['observacoes'],
        ];
        if ($existente) {
            if ($quantidade > 1) {
                throw new AcervoException('Um código BDP existente vale para um exemplar por vez. Cadastre 1 exemplar ou escolha "Gerar novo código".');
            }
            $normal = CodigoBdp::normalizar($fx['codigo_existente']);
            if ($normal === null) {
                throw new AcervoException(CodigoBdp::mensagemInvalido($fx['codigo_existente'] !== '' ? $fx['codigo_existente'] : '(vazio)'));
            }
            $ja = exemplares_repo()->porCodigo($normal);
            if ($ja) {
                $avisoCodigo = $ja;
                throw new AcervoException('O código ' . $normal . ' já está cadastrado no exemplar de "' . ($ja['titulo'] ?? 'obra sem título') . '". Nenhum código novo foi criado.');
            }
            $criado = exemplares_servico()->cadastrarComCodigo($livroId, $normal, $comuns + ['carimbo' => 'carimbado'], (int)$usuario['id']);
            $ids = [(int)$criado['id']];
        } else {
            $copias = array_fill(0, $quantidade, []);
            $criados = exemplares_servico()->cadastrarEmQuantidade($livroId, $comuns, $copias, (int)$usuario['id'], $chave);
            $ids = array_map(fn ($c) => (int)$c['id'], $criados);
        }
        admin_flash('sucesso', count($ids) === 1 ? 'Exemplar cadastrado.' : count($ids) . ' exemplares cadastrados.',
            $existente ? 'O código existente foi conferido e preservado.' : 'Escreva o código no carimbo do livro. Os códigos não se repetem e não são reaproveitados.');
        admin_redirecionar(admin_url_filtros($base, ['aluno' => $alunoId, 'livro' => $livroId, 'criados' => implode(',', $ids)]));
    } catch (OperacaoJaConcluidaException $e) {
        // Mesmo formulário enviado de novo (clique duplo, página recarregada): mostra o que já foi criado.
        $ids = array_map(fn ($c) => (int)$c['id'], $e->resultado ?? []);
        admin_flash('aviso', 'Este cadastro já tinha sido concluído.', 'Nenhum exemplar novo foi criado: estes são os códigos da primeira vez.');
        admin_redirecionar(admin_url_filtros($base, ['aluno' => $alunoId, 'livro' => $livroId, 'criados' => implode(',', $ids)]));
    } catch (AcervoException | RuntimeException $e) {
        $erro = $e instanceof PDOException ? fisico_erro_tecnico($e, 'cadastro de exemplar') : $e->getMessage();
        $livro = livros_repo()->buscar($livroId);
    }
}

// ---------------------------------------------------------------
// Resultado do cadastro
// ---------------------------------------------------------------
$criados = [];
if ($livro && preg_match('/^\d+(,\d+)*$/', admin_param($_GET, 'criados'))) {
    $idsCriados = array_slice(array_map('intval', explode(',', admin_param($_GET, 'criados'))), 0, 60);
    $criados = array_values(array_filter(exemplares_repo()->listar(['ids' => $idsCriados, 'livro' => $livroId], 1, 0)['itens'], fn ($e) => (int)$e['livro_id'] === $livroId));
}

// Pesquisa de obras (passo 1).
$resultados = null;
$codigoEncontrado = null;
if (!$livro && $q !== '') {
    $codigo = CodigoBdp::normalizar($q);
    if ($codigo) {
        $codigoEncontrado = exemplares_repo()->porCodigo($codigo);
    }
    $resultados = livros_repo()->listar(['q' => $q, 'ordem' => 'titulo', 'dir' => 'asc'], 1, 15);
}

$locais = localizacoes_servico()->ativas();
$tituloPagina = $criados ? (count($criados) === 1 ? 'Exemplar cadastrado' : 'Exemplares cadastrados') : 'Cadastrar exemplar';
admin_page_start('cadastrar-exemplar', $tituloPagina, 'Acervo', 'Obras, exemplares e pendências', ACERVO_CSS);
?>

<?= acervo_breadcrumb([['Início', admin_url('dashboard')], ['Acervo', acervo_voltar_url()], [$tituloPagina]]) ?>

<section class="adm-page-head">
    <div>
        <h1><?= e($tituloPagina) ?></h1>
        <p><?= $criados ? 'Escreva o código no carimbo do livro. Você pode emprestar agora mesmo.' : 'Cadastre o livro que está em suas mãos. O código BDP é gerado automaticamente.' ?></p>
    </div>
    <div class="adm-page-head__actions">
        <?php if ($alunoId): ?>
            <a class="adm-button adm-button--ghost" href="<?= e(admin_url('novo-emprestimo') . '?aluno=' . $alunoId) ?>"><?= icon('arrow-left') ?> Voltar ao empréstimo</a>
        <?php elseif ($livro): ?>
            <a class="adm-button adm-button--ghost" href="<?= e(admin_url('detalhes-livro') . '?id=' . $livroId) ?>"><?= icon('book-open') ?> Abrir a obra</a>
        <?php endif; ?>
    </div>
</section>

<?= admin_flash_html() ?>
<?php if ($alunoId && !$criados): ?>
    <div class="adm-notice adm-notice--blue adm-notice--compact" role="note"><?= icon('graduation-cap') ?><p>Você veio do empréstimo: o aluno continua escolhido. Depois de cadastrar, clique em <strong>Realizar empréstimo</strong>.</p></div>
<?php endif; ?>
<?php if ($erro): ?><?= admin_aviso('erro', 'O exemplar não foi cadastrado.', $erro) ?><?php endif; ?>
<?php if ($avisoCodigo): ?>
    <div class="adm-notice adm-notice--amber" role="status"><?= icon('book-copy') ?>
        <div><strong>Exemplar já cadastrado com este código</strong>
            <p><span class="adm-mono"><?= e($avisoCodigo['codigo_individual']) ?></span> · <?= e($avisoCodigo['titulo'] ?? '') ?> · <?= e(ExemplarService::rotuloSituacao($avisoCodigo['situacao'])) ?></p>
            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('detalhes-exemplar') . '?id=' . (int)$avisoCodigo['id']) ?>"><?= icon('eye') ?> Abrir o exemplar</a>
            <?php if ($alunoId && $avisoCodigo['situacao'] === 'disponivel'): ?>
                <a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('novo-emprestimo') . '?aluno=' . $alunoId . '&exemplar=' . (int)$avisoCodigo['id']) ?>"><?= icon('book-open-check') ?> Emprestar este exemplar</a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($criados): ?>
    <?php
    // ---------------- Resultado ----------------
    $um = count($criados) === 1 ? $criados[0] : null;
    $voltarAqui = $_SERVER['REQUEST_URI'] ?? $base;
    ?>
    <section class="adm-card adm-panel ag-largura" aria-labelledby="titulo-codigos">
        <div class="adm-panel__header">
            <div>
                <h2 id="titulo-codigos"><?= e($livro['titulo']) ?></h2>
                <p><?= e(implode(', ', $livro['autores']) ?: 'Autor não informado') ?></p>
            </div>
        </div>
        <?php if ($um): ?>
            <div class="ag-codigo-destaque">
                <span class="ag-codigo-destaque__codigo" data-codigo="<?= e($um['codigo_individual']) ?>"><?= e($um['codigo_individual']) ?></span>
                <button type="button" class="adm-button adm-button--ghost adm-button--sm" data-copiar="<?= e($um['codigo_individual']) ?>"><?= icon('copy') ?> Copiar código</button>
                <?= fisico_badge_carimbo($um['carimbo_status']) ?>
                <?= acervo_badge_situacao($um['situacao']) ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(admin_url('exemplares-acao')) ?>" data-selecao-obras data-singular="exemplar selecionado" data-plural="exemplares selecionados" class="ag-form" style="margin-top:16px">
            <?= csrf_campo() ?>
            <input type="hidden" name="voltar" value="<?= e($voltarAqui) ?>">
            <?php if (!$um): ?>
                <div class="ag-selecao ag-nao-imprimir">
                    <label><input type="checkbox" data-selecao-todos> Selecionar todos</label>
                    <span class="ag-selecao__total" data-selecao-total>Nenhum selecionado</span>
                    <button type="button" class="adm-button adm-button--ghost adm-button--sm" data-copiar-lista="#lista-codigos"><?= icon('copy') ?> Copiar lista</button>
                    <button type="button" class="adm-button adm-button--ghost adm-button--sm" data-imprimir><?= icon('printer') ?> Imprimir lista</button>
                </div>
                <?= admin_pesquisa_local('#lista-codigos', 'Pesquisar código...', 'Pesquisar na lista de códigos', 'ag-nao-imprimir') ?>
                <ul class="ag-codigos" id="lista-codigos">
                    <?php foreach ($criados as $ex): ?>
                        <li class="<?= $ex['carimbo_status'] === 'carimbado' ? 'is-carimbado' : '' ?>">
                            <input type="checkbox" name="ids[]" value="<?= (int)$ex['id'] ?>" data-selecao-item aria-label="Selecionar <?= e($ex['codigo_individual']) ?>">
                            <div>
                                <span class="adm-mono" data-codigo="<?= e($ex['codigo_individual']) ?>"><?= e($ex['codigo_individual']) ?></span>
                                <small><?= $ex['carimbo_status'] === 'carimbado' ? 'Carimbado' : 'A carimbar' ?><?= $ex['localizacao_id'] ? ' · ' . e(fisico_local($ex)) : '' ?></small>
                            </div>
                            <?php if ($alunoId && $ex['situacao'] === 'disponivel'): ?>
                                <a class="adm-button adm-button--ghost adm-button--sm ag-nao-imprimir" href="<?= e(admin_url('novo-emprestimo') . '?aluno=' . $alunoId . '&exemplar=' . (int)$ex['id']) ?>">Emprestar</a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <input type="hidden" name="ids[]" value="<?= (int)$um['id'] ?>">
            <?php endif; ?>

            <div class="ag-form__acoes ag-nao-imprimir">
                <?php if ($um): ?>
                    <?php if ($um['carimbo_status'] !== 'carimbado'): ?>
                        <button type="submit" name="acao" value="carimbar" class="adm-button adm-button--ghost adm-button--sm"><?= icon('stamp') ?> Já carimbei</button>
                    <?php endif; ?>
                <?php else: ?>
                    <button type="submit" name="acao" value="carimbar" class="adm-button adm-button--ghost adm-button--sm" data-selecao-enviar><?= icon('stamp') ?> Marcar selecionados como carimbados</button>
                    <button type="submit" name="acao" value="carimbar_todos" class="adm-button adm-button--ghost adm-button--sm"><?= icon('check-check') ?> Marcar todos como carimbados</button>
                    <?php foreach ($criados as $ex): ?><input type="hidden" name="todos[]" value="<?= (int)$ex['id'] ?>"><?php endforeach; ?>
                <?php endif; ?>
                <?php if ($locais): ?>
                    <span class="ag-espaco"></span>
                    <label class="adm-field" style="margin:0;min-width:220px"><span class="adm-visually-hidden">Estante</span><?= fisico_select_local('localizacao_id', null, 'Guardar na estante... (opcional)', 'estante-resultado', $locais) ?></label>
                    <button type="submit" name="acao" value="<?= $um ? 'estante_todos' : 'estante' ?>" class="adm-button adm-button--ghost adm-button--sm"<?= $um ? '' : ' data-selecao-enviar' ?>><?= icon('map-pin') ?> <?= $um ? 'Colocado na estante' : 'Colocados na estante' ?></button>
                <?php endif; ?>
            </div>
            <p class="ag-ajuda">O carimbo e a estante são só acompanhamento: o exemplar já pode ser emprestado.</p>
        </form>
    </section>

    <section class="adm-card adm-panel ag-largura ag-nao-imprimir" aria-labelledby="titulo-proximos">
        <div class="adm-panel__header"><div><h2 id="titulo-proximos">O que deseja fazer agora?</h2></div></div>
        <div class="ag-proximos">
            <?php if (auth_pode('emprestimos.registrar') && $um && $um['situacao'] === 'disponivel'): ?>
                <a class="ag-proximo ag-proximo--principal" href="<?= e(admin_url('novo-emprestimo') . '?exemplar=' . (int)$um['id'] . ($alunoId ? '&aluno=' . $alunoId : '')) ?>">
                    <?= icon('book-open-check') ?><div><strong>Realizar empréstimo</strong><small><?= $alunoId ? 'O aluno e o exemplar já estão escolhidos.' : 'O exemplar já vem escolhido.' ?></small></div></a>
            <?php elseif (auth_pode('emprestimos.registrar') && !$um): ?>
                <a class="ag-proximo ag-proximo--principal" href="<?= e(admin_url('novo-emprestimo') . '?exemplar=' . (int)$criados[0]['id'] . ($alunoId ? '&aluno=' . $alunoId : '')) ?>">
                    <?= icon('book-open-check') ?><div><strong>Realizar empréstimo</strong><small>Com o exemplar <?= e($criados[0]['codigo_individual']) ?>.</small></div></a>
            <?php endif; ?>
            <a class="ag-proximo" href="<?= e($urlCom(['livro' => $livroId])) ?>">
                <?= icon('book-plus') ?><div><strong>Cadastrar outro exemplar</strong><small>Da mesma obra.</small></div></a>
            <?php if ($um): ?>
                <button type="button" class="ag-proximo" data-copiar="<?= e($um['codigo_individual']) ?>">
                    <?= icon('copy') ?><div><strong>Copiar código BDP</strong><small><?= e($um['codigo_individual']) ?></small></div></button>
            <?php endif; ?>
            <a class="ag-proximo" href="<?= e(admin_url('detalhes-livro') . '?id=' . $livroId) ?>">
                <?= icon('check') ?><div><strong>Concluir</strong><small>Abrir a página da obra.</small></div></a>
        </div>
    </section>

<?php elseif (!$livro): ?>
    <?php // ---------------- Passo 1: escolher a obra ---------------- ?>
    <section class="adm-card adm-panel ag-largura" aria-labelledby="titulo-busca" data-pesquisa-area<?= admin_pesquisa_total($resultados === null ? -1 : $resultados['total']) ?>>
        <div class="adm-panel__header">
            <div>
                <h2 id="titulo-busca">De qual obra é o exemplar?</h2>
                <p>Pesquise pelo título, autor ou ISBN. Se o livro já tem um código BDP, digite o código para conferir se ele está cadastrado.</p>
            </div>
        </div>
        <form class="adm-toolbar adm-toolbar--search" method="get" action="<?= e($base) ?>" data-pesquisa>
            <?php if ($alunoId): ?><input type="hidden" name="aluno" value="<?= (int)$alunoId ?>"><?php endif; ?>
            <?php if ($codigoPre !== ''): ?><input type="hidden" name="codigo" value="<?= e($codigoPre) ?>"><?php endif; ?>
            <label class="adm-field-search adm-toolbar__q"><?= icon('search') ?><span class="adm-visually-hidden">Pesquisar obra</span>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Título, autor, ISBN ou código BDP..." autocomplete="off" autofocus></label>
            <button type="submit" class="adm-button adm-button--primary adm-button--sm"><?= icon('search') ?> Pesquisar</button>
        </form>
        <?php if ($codigoPre !== ''): ?><p class="ag-ajuda"><?= icon('info') ?> O exemplar será cadastrado com o código <strong class="adm-mono"><?= e($codigoPre) ?></strong>, que já está escrito no livro. Pesquise a obra pelo título.</p><?php endif; ?>
        <?php if ($codigoEncontrado): ?>
            <div class="adm-notice adm-notice--blue" role="status"><?= icon('book-copy') ?>
                <div><strong>O código <?= e($codigoEncontrado['codigo_individual']) ?> já está cadastrado.</strong>
                    <p><?= e($codigoEncontrado['titulo']) ?> · <?= e(ExemplarService::rotuloSituacao($codigoEncontrado['situacao'])) ?>. Não é preciso cadastrar de novo.</p>
                    <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('detalhes-exemplar') . '?id=' . (int)$codigoEncontrado['id']) ?>"><?= icon('eye') ?> Abrir o exemplar</a>
                    <?php if ($alunoId && $codigoEncontrado['situacao'] === 'disponivel'): ?>
                        <a class="adm-button adm-button--primary adm-button--sm" href="<?= e(admin_url('novo-emprestimo') . '?aluno=' . $alunoId . '&exemplar=' . (int)$codigoEncontrado['id']) ?>"><?= icon('book-open-check') ?> Emprestar</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($resultados !== null): ?>
            <?php if ($resultados['itens']): ?>
                <ul class="adm-resultados">
                    <?php foreach ($resultados['itens'] as $l): ?>
                        <li>
                            <div>
                                <strong><?= e($l['titulo']) ?></strong>
                                <small><?= e(str_replace('; ', ', ', (string)$l['autores']) ?: 'Autor não informado') ?><?= $l['editora'] ? ' · ' . e($l['editora']) : '' ?><?= $l['ano_publicacao'] ? ' · ' . (int)$l['ano_publicacao'] : '' ?><?= $l['edicao'] ? ' · ' . e($l['edicao']) : '' ?><?= $l['isbn'] ? ' · ISBN ' . e($l['isbn']) : '' ?></small>
                                <small><?= (int)$l['exemplares'] ?> exemplar(es) cadastrado(s)</small>
                                <?= obra_badges($l) ?>
                            </div>
                            <a class="adm-button adm-button--primary adm-button--sm" href="<?= e($urlCom(['livro' => $l['id']])) ?>"><?= icon('book-plus') ?> Cadastrar exemplar</a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($resultados['total'] > count($resultados['itens'])): ?><p class="adm-field__hint">Há mais resultados. Refine a pesquisa (inclua o autor, por exemplo).</p><?php endif; ?>
            <?php else: ?>
                <div class="adm-notice adm-notice--amber" role="status"><?= icon('book-x') ?>
                    <div><strong>Nenhuma obra encontrada para "<?= e($q) ?>".</strong><p>Confira a grafia. Se a obra ainda não existe no sistema, crie agora: depois você volta direto para o cadastro do exemplar.</p></div>
                </div>
            <?php endif; ?>
            <?php if (auth_pode('livros.editar')): ?>
                <p style="margin-top:12px"><a class="adm-button adm-button--<?= $resultados['itens'] ? 'ghost' : 'primary' ?>" href="<?= e(admin_url_filtros(admin_url('cadastrar-livro'), $extra + ['titulo' => $q, 'destino' => 'exemplar'])) ?>"><?= icon('plus') ?> Criar obra<?= $resultados['itens'] ? ' (não é nenhuma destas)' : '' ?></a></p>
            <?php endif; ?>
        <?php endif; ?>
    </section>

<?php else: ?>
    <?php // ---------------- Passo 2: dados do exemplar ---------------- ?>
    <?php $conferida = $livro['dados_verificados_em'] !== null; ?>
    <form method="post" action="<?= e($urlCom(['livro' => $livroId])) ?>" class="ag-form ag-largura" data-aviso-alteracoes>
        <?= csrf_campo() ?>
        <input type="hidden" name="livro_id" value="<?= (int)$livroId ?>">
        <input type="hidden" name="chave" value="<?= e($chave) ?>">
        <?php if ($alunoId): ?><input type="hidden" name="aluno" value="<?= (int)$alunoId ?>"><?php endif; ?>

        <section class="adm-card adm-panel" aria-labelledby="titulo-obra">
            <div class="adm-panel__header">
                <div>
                    <h2 id="titulo-obra"><?= e($livro['titulo']) ?></h2>
                    <p><?= e(implode(', ', $livro['autores']) ?: 'Autor não informado') ?><?= $livro['editora'] ? ' · ' . e($livro['editora']) : '' ?><?= $livro['ano_publicacao'] ? ' · ' . (int)$livro['ano_publicacao'] : '' ?><?= $livro['edicao'] ? ' · ' . e($livro['edicao']) : '' ?></p>
                    <?= obra_badges($livro) ?>
                </div>
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e($urlCom([])) ?>"><?= icon('undo-2') ?> Trocar obra</a>
            </div>
            <?php if (!$conferida && auth_pode('livros.editar')): ?>
                <details class="adm-details">
                    <summary><?= icon('check-check') ?> Esta obra ainda não foi conferida. Conferir agora? <span class="adm-optional">(opcional)</span></summary>
                    <div class="ag-form__grid" style="margin-top:12px">
                        <label class="adm-field ag-form__full"><span class="adm-field__label">Título</span><input class="adm-input" name="obra_titulo" maxlength="255" value="<?= e($livro['titulo']) ?>"></label>
                        <label class="adm-field ag-form__full"><span class="adm-field__label">Autor(es)</span><input class="adm-input" name="obra_autores" maxlength="600" value="<?= e(implode('; ', $livro['autores'])) ?>"><span class="adm-field__hint">Separe vários autores com ponto e vírgula.</span></label>
                        <label class="adm-field"><span class="adm-field__label">Editora</span><input class="adm-input" name="obra_editora" maxlength="150" value="<?= e((string)$livro['editora']) ?>"></label>
                        <label class="adm-field"><span class="adm-field__label">Ano</span><input class="adm-input" type="number" name="obra_ano_publicacao" min="1450" max="<?= (int)date('Y') + 1 ?>" value="<?= e((string)$livro['ano_publicacao']) ?>"></label>
                        <label class="adm-field"><span class="adm-field__label">Edição</span><input class="adm-input" name="obra_edicao" maxlength="60" value="<?= e((string)$livro['edicao']) ?>"></label>
                        <label class="adm-field"><span class="adm-field__label">ISBN</span><input class="adm-input adm-mono" name="obra_isbn" maxlength="20" value="<?= e((string)$livro['isbn']) ?>"></label>
                        <input type="hidden" name="corrigir_obra" value="1">
                        <label class="adm-check-confirm ag-form__full"><input type="checkbox" name="conferir_obra" value="1"> <span>Conferi as informações desta obra (confirmar conferência).</span></label>
                        <p class="ag-ajuda ag-form__full">Sem marcar, as correções são salvas e a obra continua "Não conferida". Outros campos: <a class="adm-link" href="<?= e(admin_url('conferir-obra') . '?id=' . $livroId) ?>">conferência completa</a>.</p>
                    </div>
                </details>
            <?php endif; ?>
        </section>

        <section class="adm-card adm-panel adm-form-section" aria-labelledby="titulo-exemplar">
            <div class="adm-form-section__header"><div><h2 id="titulo-exemplar">Exemplar</h2><p>Só as informações deste livro físico. Os dados da obra não precisam ser digitados de novo.</p></div></div>
            <div class="ag-form__grid">
                <fieldset class="adm-field ag-form__full" data-modo-codigo>
                    <legend class="adm-field__label">Código BDP</legend>
                    <div class="adm-radio-cards">
                        <label class="adm-radio-card"><input type="radio" name="modo_codigo" value="gerar"<?= $fx['modo_codigo'] !== 'existente' ? ' checked' : '' ?>>
                            <span><strong>Gerar novo código automaticamente</strong><small>O livro ainda não tem código. O sistema gera o próximo número (ex.: <?= e(CodigoBdp::EXEMPLO) ?>).</small></span></label>
                        <label class="adm-radio-card"><input type="radio" name="modo_codigo" value="existente"<?= $fx['modo_codigo'] === 'existente' ? ' checked' : '' ?>>
                            <span><strong>Utilizar código BDP existente</strong><small>O livro já tem um código no carimbo que não está no sistema.</small></span></label>
                    </div>
                </fieldset>
                <label class="adm-field" data-so-gerar>
                    <span class="adm-field__label">Quantidade de exemplares</span>
                    <input class="adm-input" type="number" name="quantidade" min="1" max="<?= ExemplarService::LIMITE_EM_QUANTIDADE ?>" value="<?= e($fx['quantidade']) ?>" inputmode="numeric">
                    <span class="adm-field__hint">Quantos livros iguais desta obra você tem agora (até <?= ExemplarService::LIMITE_EM_QUANTIDADE ?>). Cada um recebe o seu código.</span>
                </label>
                <label class="adm-field" data-so-existente hidden>
                    <span class="adm-field__label">Código escrito no livro</span>
                    <input class="adm-input adm-mono" type="text" name="codigo_existente" value="<?= e($fx['codigo_existente']) ?>" placeholder="<?= e(CodigoBdp::EXEMPLO) ?>" autocapitalize="characters" spellcheck="false" autocomplete="off">
                    <span class="adm-field__hint">Formato <?= e(CodigoBdp::EXEMPLO) ?> (ou só o número: 12 vira BDP-000012). O sistema confere se o código já existe e não gera outro.</span>
                </label>
                <label class="adm-field">
                    <span class="adm-field__label">Estado de conservação</span>
                    <?= fisico_select_conservacao('estado_conservacao', $fx['estado_conservacao']) ?>
                </label>
                <label class="adm-field">
                    <span class="adm-field__label">Situação</span>
                    <?= fisico_select_situacao('situacao', $fx['situacao']) ?>
                </label>
                <?php if ($locais): ?>
                    <label class="adm-field">
                        <span class="adm-field__label">Estante <span class="adm-optional">opcional</span></span>
                        <?= fisico_select_local('localizacao_id', (int)$fx['localizacao_id'] ?: null, 'Não informar agora', 'estante-exemplar', $locais) ?>
                    </label>
                <?php endif; ?>
                <label class="adm-field ag-form__full">
                    <span class="adm-field__label">Observação <span class="adm-optional">opcional</span></span>
                    <input class="adm-input" type="text" name="observacoes" maxlength="500" value="<?= e($fx['observacoes']) ?>" placeholder="Ex.: capa com fita adesiva">
                </label>
            </div>
            <div class="ag-form__acoes">
                <a class="adm-button adm-button--ghost" href="<?= e($alunoId ? admin_url('novo-emprestimo') . '?aluno=' . $alunoId : acervo_voltar_url()) ?>">Cancelar</a>
                <span class="ag-espaco"></span>
                <button type="submit" class="adm-button adm-button--primary"><?= icon('book-plus') ?> Cadastrar exemplar</button>
            </div>
        </section>
    </form>
<?php endif; ?>

<?php
admin_page_end(ACERVO_JS);
