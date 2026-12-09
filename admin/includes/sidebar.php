<?php
/** Menu lateral administrativo. Espera $paginaAtual (id do menu) definido pelo layout. */
$paginaAtual = $paginaAtual ?? 'dashboard';
// Módulo-pai da página atual (ex.: Acervo quando a página é Classificação CDD), destacado no menu recolhido.
$paiAtual = admin_menu_item($paginaAtual)['pai'] ?? null;
?>
<aside class="adm-sidebar" id="adm-sidebar" aria-label="Menu administrativo">
    <div class="adm-sidebar__top">
        <a class="adm-brand" href="<?= htmlspecialchars(admin_url('dashboard')) ?>" aria-label="Biblioteca Dom Pedro II — Início">
            <span class="adm-brand__logo"><?= icon('library-big') ?></span>
            <span class="adm-brand__text">
                <strong>Biblioteca</strong>
                <small>Dom Pedro II</small>
            </span>
        </a>
        <button class="adm-sidebar__toggle" type="button" data-sidebar-toggle aria-controls="adm-sidebar" aria-expanded="false" aria-label="Expandir menu" data-tooltip="Expandir menu">
            <?= icon('panel-left-open', 'adm-sidebar__toggle-open') ?>
            <?= icon('panel-left-close', 'adm-sidebar__toggle-close') ?>
        </button>
        <button class="adm-sidebar__close" type="button" data-mobile-close aria-label="Fechar menu">
            <?= icon('x') ?>
        </button>
    </div>

    <nav class="adm-nav" aria-label="Navegação administrativa">
        <?php
        // Celular: atalhos em blocos no topo do menu (o restante da lista continua logo abaixo).
        // Início, Acervo, Empréstimos e Cadastrar exemplar também ficam na barra inferior (navegacao-movel.php).
        $rapidos = array_filter(['emprestimo-rapido', 'devolucao-rapida', 'acervo', 'cadastrar-exemplar', 'alunos'], static function (string $id): bool {
            $it = admin_menu_item($id);
            return $it !== null && (!isset($it['permissao']) || auth_pode($it['permissao']));
        });
        ?>
        <?php if ($rapidos): ?>
            <div class="adm-nav__group adm-nav__rapido">
                <p class="adm-nav__title"><span>Mais usados</span></p>
                <ul>
                    <?php foreach ($rapidos as $id): $item = admin_menu_item($id); $ativo = $paginaAtual === $id || $paiAtual === $id; ?>
                        <li><a href="<?= htmlspecialchars(admin_url($id)) ?>" class="adm-nav__rapido-link<?= $ativo ? ' is-active' : '' ?>">
                            <?= icon($item['icon'], 'adm-nav__icon') ?><span><?= htmlspecialchars($item['label']) ?></span></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php foreach (ADMIN_MENU as $grupo => $itens):
            // Grupo sem nenhum item visível (permissão, módulo desligado ou removido) não aparece.
            $visiveis = array_filter($itens, fn ($item) => empty($item['oculto']) && (!isset($item['permissao']) || auth_pode($item['permissao'])) && (!isset($item['modulo']) || admin_modulo_ativo($item['modulo'])));
            if (!$visiveis) {
                continue;
            } ?>
            <div class="adm-nav__group">
                <p class="adm-nav__title"><span><?= htmlspecialchars($grupo) ?></span></p>
                <ul>
                    <?php foreach ($itens as $id => $item): ?>
                        <?php if (!empty($item['oculto']) || (isset($item['permissao']) && !auth_pode($item['permissao'])) || (isset($item['modulo']) && !admin_modulo_ativo($item['modulo']))) continue; ?>
                        <?php $ativo = $paginaAtual === $id; $paiAtivo = !$ativo && $paiAtual === $id; ?>
                        <li<?= isset($item['pai']) ? ' class="adm-nav__sub"' : '' ?>>
                            <?php if (($item['acao'] ?? '') === 'logout'): ?>
                                <form method="post" action="<?= htmlspecialchars(admin_base() . 'logout.php') ?>">
                                    <?= csrf_campo() ?>
                                    <button type="submit" class="adm-nav__link" data-tooltip="<?= htmlspecialchars($item['label']) ?>">
                                        <?= icon($item['icon'], 'adm-nav__icon') ?>
                                        <span class="adm-nav__label"><?= htmlspecialchars($item['label']) ?></span>
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars(admin_url($id)) ?>"
                                   class="adm-nav__link<?= $ativo ? ' is-active' : ($paiAtivo ? ' is-parent-active' : '') ?>"
                                   data-tooltip="<?= htmlspecialchars($item['label']) ?>"
                                   <?= $ativo ? 'aria-current="page"' : '' ?>>
                                    <?= icon($item['icon'], 'adm-nav__icon') ?>
                                    <span class="adm-nav__label"><?= htmlspecialchars($item['label']) ?></span>
                                    <?php if (empty($item['pronta'])): ?>
                                        <span class="adm-nav__soon" title="Em desenvolvimento">Em breve</span>
                                    <?php endif; ?>
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="adm-backdrop" data-mobile-close hidden></div>
