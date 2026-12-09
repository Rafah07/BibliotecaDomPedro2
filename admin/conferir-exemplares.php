<?php
/**
 * CONFERIR EXEMPLARES — conferência de cada livro físico, um por vez (aba do Acervo).
 *
 * A obra (registro bibliográfico) é conferida em conferir-obra.php; aqui se confere o EXEMPLAR: o código BDP
 * da etiqueta, se o livro é mesmo daquela obra, o estado de conservação, a estante e o carimbo. Ao clicar em
 * "Confere", o que foi ajustado é salvo, a data fica em exemplares.conferido_em (quem conferiu vai para o
 * histórico do exemplar) e a página já mostra o próximo não conferido, em ordem de código.
 *
 * GET: id (abre um exemplar), codigo (digitado ou lido do livro), localizacao (id ou "sem"), livro, depois (Pular).
 * Sem migração: usa a coluna conferido_em que já existia (as conferências dos inventários antigos continuam valendo).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/acervo-fisico.php';

use Biblioteca\Services\AcervoException;
use Biblioteca\Support\CodigoBdp;

if (!acervo_usa_mysql()) {
    admin_pagina_erro('Disponível só com o banco de dados', 'A conferência dos exemplares usa os dados reais do MySQL.', 'clipboard-check');
    exit;
}
$usuario = fisico_iniciar();
$podeConferir = auth_pode('exemplares.gerenciar');
$base = admin_url('conferir-exemplares');
$filtros = [
    'localizacao' => admin_param($_GET, 'localizacao') === 'sem' ? 'sem' : ((int)admin_param($_GET, 'localizacao') > 0 ? (string)(int)admin_param($_GET, 'localizacao') : ''),
    'livro' => (int)admin_param($_GET, 'livro') > 0 ? (string)(int)admin_param($_GET, 'livro') : '',
];
$filtrosUrl = array_filter($filtros, fn ($v) => $v !== '');
$erro = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    auth_exigir('exemplares.gerenciar');
    admin_exigir_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $servico = exemplares_servico();
    $uid = (int)$usuario['id'];
    try {
        $ex = exemplares_repo()->buscar($id);
        if (!$ex) {
            throw new AcervoException('Exemplar não encontrado.');
        }
        $mudou = [];
        $estado = admin_param($_POST, 'estado_conservacao');
        if ($estado !== '' && $estado !== $ex['estado_conservacao'] && isset(ACERVO_CONSERVACAO[$estado])) {
            $servico->alterarConservacao($id, $estado, $uid);
            $mudou[] = 'conservação';
        }
        $local = admin_param($_POST, 'localizacao_id');
        $novoLocal = $local === '' ? null : (int)$local;
        if ($novoLocal !== ($ex['localizacao_id'] !== null ? (int)$ex['localizacao_id'] : null)) {
            $servico->transferir($id, $novoLocal, $uid, 'Ajustado na conferência do exemplar');
            $mudou[] = 'estante';
        }
        if (admin_param($_POST, 'carimbado') === '1' && $ex['carimbo_status'] !== 'carimbado') {
            $servico->marcarCarimbado([$id], $uid);
            $mudou[] = 'carimbo';
        }
        $servico->conferir($id, $uid, mb_substr(admin_param($_POST, 'observacao'), 0, 500));
        admin_flash('sucesso', 'Exemplar ' . $ex['codigo_individual'] . ' conferido.', $mudou ? 'Também foi ajustado: ' . implode(', ', $mudou) . '.' : 'Tudo conferia com o cadastro.');
        admin_redirecionar(admin_url_filtros($base, $filtrosUrl + ['depois' => $ex['codigo_individual']]));
    } catch (AcervoException $e) {
        $erro = $e->getMessage();
    } catch (PDOException $e) {
        error_log('[biblioteca] conferir exemplar ' . $id . ': ' . $e->getMessage());
        $erro = 'Não foi possível salvar a conferência. Tente novamente.';
    }
}

// Qual exemplar mostrar: o pedido (id ou código) ou o próximo da fila.
$codigoPedido = mb_substr(admin_param($_GET, 'codigo'), 0, 30);
$aviso = null;
$ex = null;
if ($codigoPedido !== '') {
    $ex = exemplares_repo()->porCodigo($codigoPedido);
    if (!$ex) {
        $aviso = CodigoBdp::pareceCodigo($codigoPedido) && !CodigoBdp::normalizar($codigoPedido)
            ? CodigoBdp::mensagemInvalido($codigoPedido)
            : 'Nenhum exemplar com o código "' . $codigoPedido . '". Confira a etiqueta: se o livro não tem cadastro, use "Cadastrar exemplar".';
    }
} elseif ((int)($_POST['id'] ?? $_GET['id'] ?? 0) > 0) {
    $ex = exemplares_repo()->buscar((int)($_POST['id'] ?? $_GET['id']));
}
$fila = exemplares_repo()->filaConferencia($filtros, admin_param($_GET, 'depois') ?: null);
if (!$ex && $codigoPedido === '' && $fila['proximo']) {
    $ex = exemplares_repo()->buscar($fila['proximo']);
}
$locais = localizacoes_servico()->ativas();
$total = $fila['restantes'] + $fila['conferidos'];
$pct = $total ? (int)floor($fila['conferidos'] * 100 / $total) : 0;
$resumoAbas = exemplares_repo()->resumo();

admin_page_start('conferir-exemplares', 'Conferir exemplares', 'Acervo', 'Obras, exemplares e códigos BDP', array_merge(FISICO_CSS, ['assets/css/acervo-gestao.css?v=20261209mv']));
?>

<?= acervo_breadcrumb([['Início', admin_url('dashboard')], ['Acervo', admin_url('acervo')], ['Conferir exemplares']]) ?>

<section class="adm-page-head">
    <div>
        <p class="adm-eyebrow">Exemplares físicos</p>
        <h1>Conferir exemplares</h1>
        <p>Pegue o livro na mão e confira, um por um: o código BDP da etiqueta, se é da obra certa, a conservação, a estante e o carimbo. A obra (título, autor, ISBN) é conferida na aba <a class="adm-link" href="<?= e(admin_url('acervo')) ?>">Obras</a>.</p>
    </div>
</section>

<?= acervo_abas('conferir', ['nao_conferidos' => $fila['restantes']]) ?>

<?= admin_flash_html() ?>
<?php if ($erro): ?><?= admin_aviso('erro', $erro) ?><?php endif; ?>
<?php if ($aviso): ?><?= admin_aviso('aviso', 'Código não encontrado', $aviso) ?><?php endif; ?>

<section class="adm-card adm-panel ce-topo" aria-label="Andamento e filtros da conferência">
    <div class="ce-progresso">
        <strong><?= fisico_numero($fila['conferidos']) ?> de <?= fisico_numero($total) ?> exemplares conferidos</strong>
        <span class="ce-barra" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>"><span style="width: <?= $pct ?>%"></span></span>
        <small class="adm-table__muted"><?= fisico_numero($fila['restantes']) ?> ainda não conferido(s)<?= $filtrosUrl ? ' com o filtro escolhido' : '' ?>.</small>
    </div>
    <form class="ce-filtros" method="get" action="<?= e($base) ?>">
        <label class="adm-field-search<?= ($_GET['novidade'] ?? '') === 'conferir-exemplares' ? ' adm-novidade-destaque' : '' ?>" id="campo-conferir-codigo">
            <?= icon('search') ?>
            <span class="adm-visually-hidden">Ir para o código BDP</span>
            <input type="search" name="codigo" placeholder="Digite o código do livro em mãos (ex.: BDP-000123 ou só 123)" autocomplete="off" spellcheck="false" value="<?= e($codigoPedido) ?>" data-campo-codigo>
        </label>
        <label class="adm-filter"><span>Só da estante</span>
            <select class="adm-select" name="localizacao">
                <option value="">Todas</option>
                <option value="sem"<?= $filtros['localizacao'] === 'sem' ? ' selected' : '' ?>>Sem estante</option>
                <?php foreach ($locais as $l): ?>
                    <option value="<?= (int)$l['id'] ?>"<?= $filtros['localizacao'] === (string)$l['id'] ? ' selected' : '' ?>><?= e(fisico_local($l)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($filtros['livro'] !== ''): ?><input type="hidden" name="livro" value="<?= e($filtros['livro']) ?>"><?php endif; ?>
        <button class="adm-button adm-button--primary adm-button--sm" type="submit"><?= icon('arrow-right') ?> Abrir</button>
    </form>
    <?= novidade_balao_html('conferir-exemplares') ?>
</section>

<?php if (!$ex): ?>
    <section class="adm-card adm-panel">
        <div class="adm-empty">
            <?= icon('circle-check') ?>
            <strong><?= $total ? 'Todos os exemplares' . ($filtrosUrl ? ' deste filtro' : '') . ' já foram conferidos' : 'Nenhum exemplar para conferir' ?></strong>
            <span>Para conferir de novo um exemplar, digite o código dele acima. A lista completa fica na aba <a class="adm-link" href="<?= e(admin_url_filtros(admin_url('exemplares'), ['conferencia' => 'conferido'])) ?>">Exemplares</a>.</span>
        </div>
    </section>
<?php else: ?>
    <?php
    $id = (int)$ex['id'];
    $baixado = $ex['situacao'] === 'baixado';
    $urlExemplar = admin_url('detalhes-exemplar') . '?id=' . $id;
    $urlObra = admin_url('detalhes-livro') . '?id=' . (int)$ex['livro_id'];
    ?>
    <div class="ce-grade">
        <section class="adm-card adm-panel ce-ficha" aria-labelledby="ce-codigo">
            <p class="adm-eyebrow">Exemplar</p>
            <h2 id="ce-codigo" class="adm-mono ce-codigo"><?= e($ex['codigo_individual']) ?></h2>
            <p class="ce-estado">
                <?= acervo_badge_situacao($ex['situacao']) ?>
                <?= $ex['conferido_em'] ? '<span class="ag-badge ag-badge--ok">' . icon('check') . ' Conferido em ' . e(admin_data_hora($ex['conferido_em'])) . '</span>' : '<span class="ag-badge ag-badge--pendente">' . icon('hourglass') . ' Ainda não conferido</span>' ?>
                <?= $ex['arquivado_em'] ? '<span class="ag-badge ag-badge--neutro">' . icon('archive') . ' Arquivado</span>' : '' ?>
            </p>
            <dl class="ce-dados">
                <div><dt>Obra</dt><dd><strong><?= e($ex['titulo']) ?></strong><?= $ex['subtitulo'] ? '<br><small>' . e($ex['subtitulo']) . '</small>' : '' ?></dd></div>
                <div><dt>Autor</dt><dd><?= e($ex['autores'] ?: 'Não informado') ?></dd></div>
                <?php if ($ex['isbn']): ?><div><dt>ISBN</dt><dd class="adm-mono"><?= e($ex['isbn']) ?></dd></div><?php endif; ?>
                <div><dt>Estante</dt><dd><?= $ex['localizacao_id'] ? e(fisico_local($ex)) : '<span class="adm-missing">Sem estante</span>' ?></dd></div>
                <div><dt>Conservação</dt><dd><?= acervo_badge_conservacao($ex['estado_conservacao']) ?></dd></div>
                <div><dt>Carimbo</dt><dd><?= $ex['carimbo_status'] === 'carimbado' ? 'Carimbado' : 'Ainda não carimbado' ?></dd></div>
            </dl>
            <div class="ag-acoes">
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e($urlExemplar) ?>"><?= icon('book-copy') ?> Ver exemplar</a>
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e($urlObra) ?>"><?= icon('library-big') ?> Ver obra</a>
            </div>
        </section>

        <section class="adm-card adm-panel ce-form" aria-labelledby="ce-titulo-form">
            <h2 id="ce-titulo-form">Confira com o livro em mãos</h2>
            <ol class="ce-passos">
                <li>O código na etiqueta do livro é <strong class="adm-mono"><?= e($ex['codigo_individual']) ?></strong>?</li>
                <li>O livro é <strong><?= e($ex['titulo']) ?></strong>? Se for de outra obra, abra o exemplar e use “Corrigir a obra deste exemplar”.</li>
                <li>Ajuste abaixo a conservação, a estante e o carimbo, se algo estiver diferente.</li>
            </ol>
            <?php if ($baixado): ?>
                <?= admin_aviso('aviso', 'Este exemplar recebeu baixa.', 'Exemplares baixados não entram na conferência.') ?>
            <?php elseif (!$podeConferir): ?>
                <?= admin_aviso('aviso', 'Só consulta.', 'Seu perfil não pode marcar exemplares como conferidos.') ?>
            <?php else: ?>
                <form method="post" action="<?= e(admin_url_filtros($base, $filtrosUrl)) ?>" class="ag-form">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <div class="ce-campos">
                        <label class="adm-field"><span class="adm-field__label">Conservação</span>
                            <select class="adm-select" name="estado_conservacao">
                                <?php foreach (ACERVO_CONSERVACAO as $valor => $rotulo): ?>
                                    <option value="<?= e($valor) ?>"<?= $ex['estado_conservacao'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="adm-field"><span class="adm-field__label">Estante</span>
                            <select class="adm-select" name="localizacao_id">
                                <option value="">Sem estante</option>
                                <?php foreach ($locais as $l): ?>
                                    <option value="<?= (int)$l['id'] ?>"<?= (int)$ex['localizacao_id'] === (int)$l['id'] ? ' selected' : '' ?>><?= e(fisico_local($l)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <?php if ($ex['carimbo_status'] !== 'carimbado'): ?>
                        <label class="adm-check-confirm"><input type="checkbox" name="carimbado" value="1"><span>O livro já está carimbado</span></label>
                    <?php endif; ?>
                    <label class="adm-field"><span class="adm-field__label">Observação <span class="adm-optional">(opcional)</span></span>
                        <input class="adm-input" name="observacao" maxlength="500" placeholder="Ex.: etiqueta descolando, trocar"></label>
                    <div class="ag-acoes ce-botoes">
                        <button type="submit" class="adm-button adm-button--primary"><?= icon('check') ?> Confere — salvar e ir para o próximo</button>
                        <a class="adm-button adm-button--ghost" href="<?= e(admin_url_filtros($base, $filtrosUrl + ['depois' => $ex['codigo_individual']])) ?>"><?= icon('skip-forward') ?> Pular</a>
                        <a class="adm-button adm-button--ghost" href="<?= e($urlExemplar) ?>"><?= icon('pencil') ?> Algo errado: abrir o exemplar</a>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<?php
admin_page_end(FISICO_JS);
