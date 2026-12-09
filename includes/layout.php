<?php
/**
 * Layout compartilhado do site público (menu lateral, barra superior, rodapé e componentes).
 * Os endereços são gerados por url()/asset() (config/app.php), então as páginas
 * funcionam na raiz do domínio ou em uma subpasta, em qualquer nível de pasta.
 *
 * O site público não carrega nada de servidores externos: os ícones são SVG embutidos
 * (admin/includes/icones.php) e as fontes são as do próprio sistema.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../admin/includes/icones.php';
require_once __DIR__ . '/catalogo.php';

/** Cabeçalhos de segurança das páginas públicas. */
function site_cabecalhos(): void
{
    if (headers_sent()) {
        return;
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    // Só recursos do próprio site; nenhum script ou imagem de terceiros.
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

/**
 * Abre a página: <head>, menu lateral e barra superior com a pesquisa.
 * @param string $titulo    título da aba ('' na página inicial)
 * @param string $ativo     id do item do menu lateral (ver includes/sidebar.php)
 * @param string $descricao resumo da página para buscadores e compartilhamento
 */
function page_start(string $titulo, string $ativo, string $descricao = ''): void
{
    site_cabecalhos();
    $currentPage = $ativo;
    $searchValue = $ativo === 'catalogo' && isset($_GET['q']) && is_string($_GET['q']) ? mb_substr($_GET['q'], 0, 120) : '';
    $classeMain = $ativo === 'inicio' ? 'main-content home-content' : 'main-content page-content';
    $descricao = $descricao !== '' ? $descricao : 'Catálogo on-line e informações da Biblioteca Dom Pedro II.';
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#123D73">
    <meta name="description" content="<?= e($descricao) ?>">
    <title><?= $titulo !== '' ? e($titulo) . ' | ' : '' ?>Biblioteca Dom Pedro II</title>
    <?= favicon_tags() ?>
    <?= tema_script() ?>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<div class="app-shell sidebar-collapsed">
    <div class="sidebar-backdrop" hidden></div>
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="<?= $classeMain ?>">
        <header class="topbar<?= $ativo === 'inicio' ? ' topbar--home' : '' ?>">
            <button class="mobile-menu-button" type="button" aria-label="Abrir menu" aria-expanded="false" aria-controls="menu-lateral">
                <?= icon('menu') ?><span class="mobile-menu-text" aria-hidden="true">Menu</span>
            </button>
            <a class="topbar-brand" href="<?= e(url()) ?>"><strong>Biblioteca</strong> <span>Dom Pedro II</span></a>
            <?php if ($ativo !== 'inicio'): ?>
            <form class="search-bar" action="<?= e(url('biblioteca_php/catalogo.php')) ?>" method="get" role="search">
                <?= icon('search') ?>
                <label class="visually-hidden" for="busca-topo">Pesquisar no catálogo</label>
                <input id="busca-topo" type="search" name="q" value="<?= e($searchValue) ?>" placeholder="Pesquisar livros, autores ou assuntos" maxlength="120" autocomplete="off">
                <button class="search-submit" type="submit"><span class="search-submit-text">Buscar</span><span class="visually-hidden"> no catálogo</span></button>
            </form>
            <?php endif; ?>
            <?= tema_botao('topbar-tema') ?>
            <a class="sidebar-logo" href="<?= e(url()) ?>" aria-label="Biblioteca Dom Pedro II — página inicial"><img src="<?= e(asset('img/emblema-pequeno.png')) ?>" alt="Emblema da escola" width="90" height="60"></a>
        </header>
        <main id="conteudo" tabindex="-1">
    <?php
}

function page_end(): void
{
    $site = site_conteudo();
    $escola = $site->valor('escola_nome');
    $creditos = $site->valor('creditos');
    ?>
        </main>
        <footer class="site-footer">
            <div class="footer-inner">
                <div class="footer-brand">
                    <span class="footer-emblem"><img src="<?= e(asset('img/emblema-pequeno.png')) ?>" alt="" width="72" height="48" loading="lazy"></span>
                    <div>
                        <strong>Biblioteca Dom Pedro II</strong>
                        <?php if ($escola !== ''): ?><span><?= e($escola) ?></span><?php endif; ?>
                    </div>
                </div>
                <nav class="footer-links" aria-label="Links úteis">
                    <h2 class="footer-title">Navegação</h2>
                    <a href="<?= e(url()) ?>">Início</a>
                    <a href="<?= e(url('biblioteca_php/catalogo.php')) ?>">Catálogo</a>
                    <a href="<?= e(url('biblioteca_php/sobre.php')) ?>">Sobre a biblioteca</a>
                    <a href="<?= e(url('biblioteca_php/regras.php')) ?>">Regras e funcionamento</a>
                    <a href="<?= e(url('biblioteca_php/criadores.php')) ?>">Criadoras do site</a>
                </nav>
                <?php if ($site->preenchido('email') || $site->preenchido('telefone') || $site->preenchido('endereco')): ?>
                <div class="footer-info">
                    <h2 class="footer-title">Contato</h2>
                    <?php if ($site->preenchido('email')): ?><p><?= icon('mail') ?> <a href="mailto:<?= e($site->valor('email')) ?>"><?= e($site->valor('email')) ?></a></p><?php endif; ?>
                    <?php if ($site->preenchido('telefone')): ?><p><?= icon('phone') ?> <span><?= e($site->valor('telefone')) ?></span></p><?php endif; ?>
                    <?php if ($site->preenchido('endereco')): ?><p><?= icon('map-pin') ?> <span><?= e($site->valor('endereco')) ?></span></p><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="footer-bottom">
                <?php if ($creditos !== ''): ?><p class="footer-credits"><?= e($creditos) ?></p><?php endif; ?>
                <p class="footer-staff"><a href="<?= e(url('admin/login.php')) ?>" rel="nofollow"><?= icon('lock') ?> Acesso da equipe</a></p>
            </div>
        </footer>
    </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
    <?php
}

function page_heading(string $eyebrow, string $title, string $subtitle, string $icon = 'book-open'): void
{
    ?>
    <section class="page-heading">
        <div class="page-heading-icon"><?= icon($icon) ?></div>
        <div class="page-heading-copy">
            <p class="page-eyebrow"><?= e($eyebrow) ?></p>
            <h1><?= e($title) ?></h1>
            <?php if ($subtitle !== ''): ?><p class="page-subtitle"><?= e($subtitle) ?></p><?php endif; ?>
        </div>
    </section>
    <?php
}

/** Endereço da página de um livro. */
function livro_url(int $id): string
{
    return url('biblioteca_php/livro.php?id=' . $id);
}

/**
 * Capa do livro: a imagem cadastrada ou uma capa padrão neutra com o título (nunca uma imagem aleatória).
 * A capa padrão mantém a classe cover-N só por compatibilidade; o visual é o mesmo para todos.
 */
function book_cover(array $livro, string $extra = ''): string
{
    $classe = trim('book-cover ' . $extra);
    if (!empty($livro['capa'])) {
        return '<div class="' . e($classe) . ' has-image"><img src="' . e(url($livro['capa'])) . '" alt="Capa de ' . e($livro['titulo']) . '" loading="lazy" decoding="async"></div>';
    }
    return '<div class="' . e($classe . ' book-cover--placeholder ' . $livro['classe']) . '" aria-hidden="true">'
        . '<span class="cover-mark">' . icon('book-open') . '</span>'
        . '<span class="cover-title">' . e($livro['titulo']) . '</span>'
        . ($livro['autor'] !== '' ? '<span class="cover-author">' . e($livro['autor']) . '</span>' : '') . '</div>';
}

/**
 * Selo de disponibilidade: ícone + texto (não depende só da cor). O cálculo vem de
 * CatalogoService::disponibilidade() e continua usando só os exemplares físicos.
 */
function availability_badge(array $disponibilidade): string
{
    $estado = $disponibilidade['estado'] ?? '';
    [$icone, $texto] = match ($estado) {
        'disponivel' => ['circle-check', $disponibilidade['rotulo']],
        'emprestado' => ['book-open', 'Emprestado'],
        'indisponivel' => ['hourglass', 'Indisponível'],
        default => ['info', 'Consultar biblioteca'],
    };
    return '<span class="availability availability--' . e($disponibilidade['tom']) . '"' . (!empty($disponibilidade['mensagem']) ? ' title="' . e($disponibilidade['mensagem']) . '"' : '') . '>' . icon($icone) . ' <span>' . e($texto) . '</span></span>';
}

/**
 * Cartão de livro usado na página inicial, no catálogo e nos relacionados.
 */
function book_card(array $livro): string
{
    $meta = array_filter([$livro['editora'] ?? '', $livro['ano'] ? (string)$livro['ano'] : '']);
    ob_start();
    ?>
    <article class="book-card catalog-book">
        <a class="book-card-link" href="<?= e(livro_url($livro['id'])) ?>" tabindex="-1" aria-hidden="true"><?= book_cover($livro) ?></a>
        <div class="book-card-body">
            <?php if ($livro['categoria'] !== ''): ?><span class="book-tag"><?= e($livro['categoria']) ?></span><?php endif; ?>
            <h3 class="book-title"><a href="<?= e(livro_url($livro['id'])) ?>" title="<?= e($livro['titulo']) ?>"><?= e($livro['titulo']) ?></a></h3>
            <p class="book-author" title="<?= e($livro['autor']) ?>"><?= $livro['autor'] !== '' ? e($livro['autor']) : 'Autor não informado' ?></p>
            <?php if ($meta): ?><p class="book-meta"><?= e(implode(' · ', $meta)) ?></p><?php endif; ?>
            <div class="book-card-footer">
                <?= availability_badge($livro['disponibilidade']) ?>
                <a class="details-link" href="<?= e(livro_url($livro['id'])) ?>">Ver detalhes<span class="visually-hidden"> de <?= e($livro['titulo']) ?></span> <?= icon('arrow-right') ?></a>
            </div>
        </div>
    </article>
    <?php
    return (string)ob_get_clean();
}

/**
 * Ranking em pódio (Mais lidos): os três primeiros em degraus (2º à esquerda, 1º no meio e mais alto,
 * 3º à direita) e o 4º e o 5º em lista logo abaixo. No HTML a ordem é 1º, 2º, 3º (leitores de tela);
 * o CSS é que monta os degraus.
 * Cada item: nome, detalhe, href (opcional), livro (array do catálogo, mostra a capa) ou avatar (texto curto).
 */
function ranking_podio(array $itens, string $rotulo): string
{
    $itens = array_slice(array_values($itens), 0, 5);
    if (!$itens) {
        return '';
    }
    $nome = static fn (array $i): string => !empty($i['href'])
        ? '<a href="' . e($i['href']) . '">' . e($i['nome']) . '</a>' : e($i['nome']);
    $html = '<div class="podio" role="group" aria-label="' . e($rotulo) . '"><ol class="podio-degraus">';
    foreach (array_slice($itens, 0, 3) as $n => $i) {
        $pos = $n + 1;
        $visual = isset($i['livro'])
            ? '<a class="podio-capa" href="' . e($i['href'] ?? '#') . '" tabindex="-1" aria-hidden="true">' . book_cover($i['livro']) . '</a>'
            : '<span class="podio-avatar" aria-hidden="true">' . e($i['avatar'] ?? initial($i['nome'])) . '</span>';
        $html .= '<li class="podio-item podio-item--' . $pos . '">'
            . '<div class="podio-topo">' . ($pos === 1 ? '<span class="podio-coroa" aria-hidden="true">' . icon('trophy') . '</span>' : '') . $visual
            . '<strong class="podio-nome"><span class="visually-hidden">' . $pos . 'º lugar: </span>' . $nome($i) . '</strong>'
            . '<span class="podio-detalhe">' . e($i['detalhe']) . '</span></div>'
            . '<div class="podio-degrau" aria-hidden="true">' . $pos . 'º</div></li>';
    }
    $html .= '</ol>';
    if (count($itens) > 3) {
        $html .= '<ol class="rank-list podio-resto" start="4">';
        foreach (array_slice($itens, 3) as $n => $i) {
            $pos = $n + 4;
            $html .= '<li class="rank-item"><span class="rank-pos" aria-hidden="true">' . $pos . 'º</span><div class="rank-copy"><strong><span class="visually-hidden">' . $pos . 'º lugar: </span>'
                . $nome($i) . '</strong><span>' . e($i['detalhe']) . '</span></div></li>';
        }
        $html .= '</ol>';
    }
    return $html . '</div>';
}

/** "1 empréstimo" / "N empréstimos". */
function texto_emprestimos(int $n): string
{
    return $n === 1 ? '1 empréstimo' : $n . ' empréstimos';
}

/** Primeira letra de um nome (com acentos), para os avatares. */
function initial(string $nome): string
{
    return mb_strtoupper(mb_substr(trim($nome), 0, 1));
}

/**
 * Site em manutenção (Sistema → Configurações, só o administrador liga): os visitantes veem só a
 * mensagem, com o código HTTP 503 (buscadores entendem que é temporário). O painel não é afetado.
 */
function site_manutencao_pagina(string $mensagem): never
{
    if (!headers_sent()) {
        http_response_code(503);
        header('Retry-After: 1800');
        header('Cache-Control: no-store');
    }
    site_cabecalhos();
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#123D73">
    <title>Em manutenção | Biblioteca Dom Pedro II</title>
    <?= favicon_tags() ?>
    <?= tema_script() ?>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<?= tema_botao('topbar-tema tema-botao--canto') ?>
<main class="maintenance-page" id="conteudo">
    <img src="<?= e(asset('img/emblema-pequeno.png')) ?>" alt="Emblema da escola" width="110" height="73">
    <h1>Biblioteca Dom Pedro II</h1>
    <p class="maintenance-title"><?= icon('wrench') ?> Site em manutenção</p>
    <div class="maintenance-text"><?= site_texto_html($mensagem) ?></div>
    <p class="maintenance-staff"><a href="<?= e(url('admin/login.php')) ?>" rel="nofollow"><?= icon('lock') ?> Acesso da equipe</a></p>
</main>
</body>
</html>
    <?php
    exit;
}

if (PHP_SAPI !== 'cli' && config_bool('SITE_MANUTENCAO', false)) {
    site_manutencao_pagina(trim((string)config_valor('SITE_MANUTENCAO_MENSAGEM', '')) ?: Biblioteca\Support\ConfiguracaoSistema::MENSAGEM_MANUTENCAO_PADRAO);
}
