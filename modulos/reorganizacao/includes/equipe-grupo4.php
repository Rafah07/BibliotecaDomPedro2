<?php
/**
 * Área de trabalho do Grupo 4 (organização nas estantes). A lista mostra os exemplares encaminhados do
 * lote e cada um tem “Colocado na estante”: a confirmação é direta, sem digitar o código BDP de novo
 * (os exemplares já passaram pelas etapas anteriores). Uma marcação acidental pode ser desfeita.
 * Digitar o código BDP escrito no livro continua disponível, mas é opcional.
 * Variáveis: $r, $sessao, $lote, $c, $base, $etapaPausada. Também usada pelo administrador no painel
 * (admin/etapas.php), com $sessao = Reorganizacao::atorAdministrador().
 */
use Biblioteca\Support\Texto;

$et = $r->etapas();
$prateleiras = $et->prateleiras();
$paraGuardar = $et->paraGuardar((int)$lote['id']);
$colocados = $et->colocadosNaEstante((int)$lote['id']);
$busca = trim((string)($_GET['q'] ?? ''));
if ($busca !== '') {
    // Sem diferenciar maiúsculas, minúsculas e acentos.
    $b = Texto::semAcento(mb_strtolower($busca, 'UTF-8'));
    $paraGuardar = array_values(array_filter($paraGuardar, fn ($x) => str_contains(Texto::semAcento(mb_strtolower($x['codigo_individual'] . ' ' . $x['titulo'] . ' ' . ($x['autores'] ?? '') . ' ' . ($x['editora'] ?? ''), 'UTF-8')), $b)));
}
// Prateleiras agrupadas por estante, para a escolha da marcação em lote.
$opcoesPorEstante = '';
foreach (array_reduce($prateleiras, function ($g, $p) { $g[$p['grupo']][] = $p; return $g; }, []) as $estante => $lista) {
    $opcoesPorEstante .= '<optgroup label="' . e((string)$estante) . '">' . reorg_opcoes($lista, null, 'id', 'prateleira') . '</optgroup>';
}
$colunas = 7 + ($prateleiras ? 1 : 0);
?>
<section class="adm-card reorg-g1-topo">
    <div class="reorg-g1-topo__lote">
        <h1><?= e($lote['nome']) ?> · Organização nas estantes</h1>
        <dl class="reorg-numeros reorg-numeros--linha">
            <div><dt>Para guardar</dt><dd><?= $c['aguardando_conferencia'] + $c['conferidos'] - $c['organizados'] ?></dd></div>
            <div><dt>Colocados na estante</dt><dd><?= $c['organizados'] ?></dd></div>
            <div><dt>Prevista no lote</dt><dd><?= $c['prevista'] ?></dd></div>
        </dl>
        <?= reorg_barra($c['organizados'], $c['prevista'], $c['organizados'] . ' de ' . $c['prevista'] . ' na estante') ?>
    </div>
</section>
<section class="adm-card adm-panel">
    <div class="reorg-filtros-linha">
        <h2>Livros para colocar na estante <span class="adm-tabs__count"><?= count($paraGuardar) ?></span></h2>
        <?= admin_pesquisa_local('#para-estante', 'Código BDP, título, autor ou editora...', 'Procurar na lista', 'reorg-busca') ?>
    </div>
    <p class="adm-field__hint">Guarde o livro na estante e clique em “Colocado na estante”. Não é preciso digitar o código BDP. Vários livros na mesma estante? Marque as caixinhas e use “Colocar selecionados na estante”. Marcou o livro errado? Use “Desfazer” na lista de colocados.</p>
    <?php if ($paraGuardar): ?>
    <div class="reorg-g4-lote" data-reorg-estante-lote hidden>
        <strong><span data-reorg-sel-total>0</span> selecionado(s)</strong>
        <?php if ($prateleiras): ?>
        <label class="adm-field reorg-g4-lote__campo"><span class="adm-field__label">Estante / prateleira</span>
            <select class="adm-select adm-select--sm" data-reorg-lote-prateleira><option value="">— sem prateleira —</option><?= $opcoesPorEstante ?></select></label>
        <?php endif; ?>
        <button type="button" class="adm-button adm-button--sm adm-button--primary" data-reorg-estante-varios <?= $etapaPausada ? 'disabled' : '' ?>><?= icon('check') ?> Colocar selecionados na estante</button>
        <button type="button" class="adm-button adm-button--sm" data-reorg-sel-limpar>Limpar seleção</button>
    </div>
    <?php endif; ?>
    <div class="adm-table-wrap adm-table-wrap--flush"><table class="adm-table reorg-planilha" data-reorg-lista id="para-estante">
        <thead><tr><th class="reorg-sel"><?php if ($paraGuardar): ?><input type="checkbox" class="adm-checkbox" data-reorg-sel-todos aria-label="Selecionar todos os livros da lista (respeita a pesquisa)" title="Selecionar todos"><?php endif; ?></th><th>Código BDP</th><th>Título</th><th>Autor</th><th>Editora</th><th>Edição</th><?php if ($prateleiras): ?><th>Prateleira (opcional)</th><?php endif; ?><th>Ações</th></tr></thead>
        <tbody>
        <?php if (!$paraGuardar): ?><tr><td colspan="<?= $colunas ?>" class="adm-table__muted"><?= $busca !== '' ? 'Nada encontrado nesta pesquisa.' : 'Nenhum livro aguardando a estante — aguardando novos exemplares do Grupo 3.' ?></td></tr><?php endif; ?>
        <?php foreach ($paraGuardar as $x): ?>
            <tr data-reorg-item data-id="<?= (int)$x['id'] ?>">
                <td class="reorg-sel"><input type="checkbox" class="adm-checkbox" data-reorg-sel value="<?= (int)$x['id'] ?>" aria-label="Selecionar <?= e($x['codigo_individual']) ?>"></td>
                <td class="reorg-codigo"><?= e($x['codigo_individual']) ?></td>
                <td><?= e($x['titulo']) ?><?= (int)$x['problema_aberto'] ? '<br><span class="adm-status adm-tone--red">com problema</span>' : '' ?></td>
                <td><?= e((string)$x['autores']) ?></td>
                <td><?= e((string)$x['editora']) ?></td>
                <td><?= e((string)$x['edicao']) ?></td>
                <?php if ($prateleiras): ?><td><select class="adm-select adm-select--sm" data-reorg-prateleira="<?= (int)$x['id'] ?>" aria-label="Prateleira de <?= e($x['codigo_individual']) ?>"><option value="">— sem prateleira —</option><?= reorg_opcoes($prateleiras, null, 'id', 'rotulo') ?></select></td><?php endif; ?>
                <td class="reorg-acoes">
                    <button type="button" class="adm-button adm-button--sm adm-button--primary" data-reorg-estante="<?= (int)$x['id'] ?>" <?= $etapaPausada ? 'disabled' : '' ?>><?= icon('check') ?> Colocado na estante</button>
                    <button type="button" class="adm-button adm-button--sm" data-reorg-problema data-exemplar="<?= (int)$x['id'] ?>" title="Informar problema" aria-label="Informar problema com <?= e($x['codigo_individual']) ?>"><?= icon('flag') ?></button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<div class="reorg-g4">
    <section class="adm-card adm-panel">
        <h2>Colocados na estante <span class="adm-tabs__count"><?= $c['organizados'] ?></span></h2>
        <?php if (!$colocados): ?><p class="adm-table__muted">Nenhum ainda.</p><?php else: ?><?= admin_pesquisa_local('#colocados-estante', 'Código BDP, título ou quem colocou...', 'Pesquisar livros colocados na estante') ?><?php endif; ?>
        <ul class="reorg-registros" id="colocados-estante">
            <?php foreach ($colocados as $x): ?>
                <li><div><strong class="reorg-codigo"><?= e($x['codigo_individual']) ?></strong> · <?= e($x['titulo']) ?><br><small>Por <?= e((string)$x['organizado_nome']) ?> em <?= e(date('d/m/Y H:i', strtotime((string)$x['organizado_em']))) ?><?= $x['local_rotulo'] ? ' · ' . e($x['local_rotulo']) : '' ?></small></div>
                    <div class="reorg-acoes"><button type="button" class="adm-button adm-button--sm" data-reorg-desfazer-estante="<?= (int)$x['id'] ?>" data-codigo="<?= e($x['codigo_individual']) ?>" <?= $etapaPausada ? 'disabled' : '' ?>><?= icon('rotate-ccw') ?> Desfazer</button></div></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($c['organizados'] > count($colocados)): ?><p class="adm-field__hint">Mostrando os <?= count($colocados) ?> mais recentes.</p><?php endif; ?>
    </section>
    <details class="adm-card adm-panel reorg-g4__conferir">
        <summary><strong>Conferir pelo código BDP (opcional)</strong></summary>
        <form class="reorg-g4__form" data-reorg-conferir novalidate>
            <label class="adm-field reorg-codigo-campo"><span class="adm-sr-only">Código BDP</span>
                <input class="adm-input reorg-input-codigo adm-mono" name="codigo" placeholder="BDP-000123" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" inputmode="text" <?= $etapaPausada ? 'disabled' : '' ?>></label>
            <button class="adm-button adm-button--primary reorg-g4__botao" type="submit" <?= $etapaPausada ? 'disabled' : '' ?>><?= icon('search') ?> Verificar</button>
        </form>
        <p class="adm-field__hint">Use quando quiser confirmar um livro pelo código escrito nele (por exemplo, se houver dúvida). O sistema confere se o código existe, se é deste lote e se já foi carimbado.</p>
        <div class="reorg-resultado" data-reorg-resultado hidden aria-live="polite"></div>
        <template data-reorg-tpl="confirmar">
            <div class="reorg-checks">
                <label class="adm-check"><input type="checkbox" name="codigo_ok" value="1"> O código escrito no livro é este</label>
                <label class="adm-check"><input type="checkbox" name="info_ok" value="1"> Título, autor, editora e edição conferem com o livro</label>
                <label class="adm-check"><input type="checkbox" name="organizado" value="1"> Já guardei o exemplar na estante</label>
                <?php if ($prateleiras): ?>
                <label class="adm-field"><span class="adm-field__label">Prateleira (opcional)</span>
                    <select class="adm-select" name="localizacao_id"><option value="">— sem prateleira cadastrada —</option><?= reorg_opcoes($prateleiras, null, 'id', 'rotulo') ?></select></label>
                <?php endif; ?>
            </div>
        </template>
    </details>
</div>
