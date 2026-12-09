<?php
/** Layout compartilhado do painel administrativo. */
require_once __DIR__ . '/icones.php';
require_once __DIR__ . '/menu.php';
require_once __DIR__ . '/dashboard-dados.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/componentes.php';
require_once __DIR__ . '/ajuda.php';
require_once __DIR__ . '/vencimentos.php';
require_once __DIR__ . '/novidades.php';
require_once __DIR__ . '/lembretes.php';

// Todas as páginas do painel exigem login. Quem não entrou é levado ao login.php
// antes de qualquer dado ser carregado.
if (PHP_SAPI !== 'cli') {
    // O painel não pode ser embutido em outros sites (clickjacking) nem guardado em cache compartilhado.
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, private');
    auth_exigir('painel.ver');
}

/** @param string[] $estilos folhas de estilo extras (relativas a admin/), carregadas após admin.css */
function admin_page_start(string $paginaAtual, string $tituloPagina, string $tituloHeader, string $subtituloHeader, array $estilos = []): void
{
    auth_sessao(); // a sessão precisa começar antes de qualquer saída HTML
    $GLOBALS['admin_pagina_atual'] = $paginaAtual; // usada pela navegação do celular (admin_page_end)
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#123d73">
    <meta name="robots" content="noindex">
    <title><?= htmlspecialchars($tituloPagina) ?> | Painel — Biblioteca Dom Pedro II</title>
    <?= favicon_tags() ?>
    <?= tema_script() ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/admin.css?v=20261209bdp')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/pesquisa.css?v=20261201')) ?>">
    <?php foreach ($estilos as $estilo): ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset($estilo)) ?>">
    <?php endforeach; ?>
    <?php // Camada responsiva central (celular, tablet, notebook, impressão): carregada por último em todas as páginas. ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/responsivo.css?v=20261115mob')) ?>">
    <script>
        // Aplica o estado salvo do menu antes da pintura para evitar "pulo" visual.
        try { if (localStorage.getItem('adm-sidebar') === 'expanded') document.documentElement.classList.add('adm-sidebar-expanded'); } catch (e) {}
    </script>
</head>
<body class="adm-body">
<a class="adm-skip-link" href="#conteudo">Pular para o conteúdo</a>
<div class="adm-shell">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="adm-main">
        <?php include __DIR__ . '/header.php'; ?>
        <main class="adm-content" id="conteudo">
            <?= vencimentos_aviso_html() ?>
    <?php
}

/** @param string[] $scripts scripts extras (relativos a admin/), carregados após admin.js */
function admin_page_end(array $scripts = []): void
{
    ?>
        </main>
        <footer class="adm-footer">
            Biblioteca Dom Pedro II · Painel administrativo<?= db_modo() === 'demo' ? ' (modo demonstrativo — dados fictícios)' : '' ?>
        </footer>
    </div>
    <?php include __DIR__ . '/navegacao-movel.php'; ?>
</div>
<?= novidade_popup_html() ?>
<?= lembrete_popup_html() ?>
<div class="adm-toasts" aria-live="polite" aria-atomic="false"></div>
<div class="adm-tooltip" role="tooltip" hidden></div>
<script src="<?= htmlspecialchars(admin_asset('assets/js/admin.js?v=20261201pq')) ?>"></script>
<script src="<?= htmlspecialchars(admin_asset('assets/js/pesquisa.js?v=20261201')) ?>"></script>
<script src="<?= htmlspecialchars(admin_asset('assets/js/sugestoes.js?v=20261209bdp')) ?>"></script>
<?php foreach ($scripts as $script): ?>
<script src="<?= htmlspecialchars(admin_asset($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
    <?php
}
