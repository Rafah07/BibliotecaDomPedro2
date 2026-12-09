<?php
/**
 * Barra de navegação inferior do celular (até 900 px de largura; no computador fica oculta).
 *
 * Atalhos para a rotina de atendimento: Início, Acervo, Empréstimo rápido e Cadastrar exemplar.
 * O último botão abre o menu completo (as demais páginas continuam lá, com as mesmas permissões).
 * Os itens só aparecem para quem pode abrir a página (mesmas regras do menu lateral).
 */
$paginaNav = $GLOBALS['admin_pagina_atual'] ?? '';
$pode = static function (string $id): bool {
    $item = admin_menu_item($id);
    return $item !== null && (!isset($item['permissao']) || auth_pode($item['permissao']));
};
$paiNav = admin_menu_item($paginaNav)['pai'] ?? '';
$itensNav = [];
$itensNav[] = ['Início', 'house', admin_url('dashboard'), $paginaNav === 'dashboard'];
$itensNav[] = ['Acervo', 'library-big', admin_url('acervo'), $paginaNav === 'acervo' || ($paiNav === 'acervo' && $paginaNav !== 'cadastrar-exemplar')];
if ($pode('emprestimo-rapido')) {
    // Empréstimo rápido (matrícula + código BDP); a devolução rápida fica a um toque, na aba da mesma tela.
    $itensNav[] = ['Empréstimo', 'zap', admin_url('emprestimo-rapido'), $paginaNav === 'emprestimos' || $paiNav === 'emprestimos'];
}
if ($pode('cadastrar-exemplar')) {
    $itensNav[] = ['Exemplar', 'book-plus', admin_url('cadastrar-exemplar'), $paginaNav === 'cadastrar-exemplar'];
}
?>
<nav class="adm-nav-movel" aria-label="Atalhos do celular">
    <ul>
        <?php foreach ($itensNav as [$rotulo, $icone, $href, $ativo]): ?>
            <li><a class="adm-nav-movel__item<?= $ativo ? ' is-active' : '' ?>" href="<?= e($href) ?>"<?= $ativo ? ' aria-current="page"' : '' ?>>
                <?= icon($icone) ?><span><?= e($rotulo) ?></span></a></li>
        <?php endforeach; ?>
        <li><button class="adm-nav-movel__item" type="button" data-mobile-open aria-controls="adm-sidebar" aria-expanded="false" aria-label="Abrir menu">
            <?= icon('menu') ?><span>Menu</span></button></li>
    </ul>
</nav>
