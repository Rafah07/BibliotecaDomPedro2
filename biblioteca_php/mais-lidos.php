<?php
/**
 * Mais lidos: rankings de leitura para incentivar os alunos (livros, autores, turmas e leitores).
 *
 * - Só aparece quando há empréstimos suficientes (CatalogoService::MAIS_LIDOS_MINIMO) e quando a
 *   biblioteca não desligou os rankings em Site público. Antes disso, a página mostra só um aviso.
 * - Alunos: apenas primeiro nome, inicial e turma (ex.: "Ana S. · 2ºB"), somente alunos ativos e
 *   somente se o ranking de alunos estiver ligado. Matrícula, nome completo e contato nunca saem.
 */
require_once __DIR__ . '/../includes/layout.php';

use Biblioteca\Services\CatalogoService;

$periodo = isset($_GET['periodo']) && is_string($_GET['periodo']) && isset(CatalogoService::MAIS_LIDOS_PERIODOS[$_GET['periodo']]) ? $_GET['periodo'] : '12m';
$dados = site_mais_lidos($periodo, 10);
$vezes = static fn (int $n): string => $n === 1 ? '1 empréstimo' : $n . ' empréstimos';

page_start('Mais lidos', 'mais-lidos', 'Livros mais emprestados, autores mais lidos e leitores em destaque na Biblioteca Dom Pedro II.');
page_heading('Rankings de leitura', 'Mais lidos', 'Os livros que mais saíram da estante, os autores favoritos e quem mais está lendo. Que tal entrar para a lista?', 'trophy');
?>
<?= catalogo_aviso() ?>

<?php if ($dados === null): ?>
    <section class="panel spaced-panel">
        <div class="empty-state"><?= icon('trophy') ?><h3>Os rankings ainda estão sendo preparados</h3>
            <p>Eles aparecem aqui quando a biblioteca tiver empréstimos suficientes<?= $periodo === '12m' ? ' nos últimos 12 meses' : '' ?>. Pegue um livro e ajude a começar!</p>
            <a class="inline-link" href="<?= e(url('biblioteca_php/catalogo.php')) ?>">Ir para o catálogo <?= icon('arrow-right') ?></a></div>
    </section>
<?php else: ?>
    <nav class="rank-periodos" aria-label="Período dos rankings">
        <?php foreach (CatalogoService::MAIS_LIDOS_PERIODOS as $k => $rotulo): ?>
            <a href="<?= e(url('biblioteca_php/mais-lidos.php' . ($k === '12m' ? '' : '?periodo=' . $k))) ?>"<?= $k === $periodo ? ' aria-current="page"' : '' ?>><?= e($rotulo) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($dados['livros']): ?>
    <section class="home-section" aria-labelledby="titulo-livros">
        <div class="section-topline"><div><p class="page-eyebrow">Ranking de livros</p><h2 id="titulo-livros">Livros mais emprestados</h2></div></div>
        <div class="books-grid catalog-books">
            <?php foreach ($dados['livros'] as $i => $livro): ?><?= book_card($livro + ['posicao' => $i + 1]) ?><?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($dados['autores']): ?>
    <section class="home-section" id="autores" aria-labelledby="titulo-autores">
        <div class="section-topline"><div><p class="page-eyebrow">Ranking de autores</p><h2 id="titulo-autores">Autores mais lidos</h2></div></div>
        <div class="author-grid">
            <?php foreach ($dados['autores'] as $i => $a): ?>
            <article class="author-card"><div class="author-avatar <?= e($a['cor']) ?>" aria-hidden="true"><?= $i + 1 ?>º</div><div class="author-copy"><span class="author-tag"><span class="visually-hidden"><?= $i + 1 ?>º lugar: </span><?= e($vezes($a['vezes'])) ?></span><h3><?= e($a['nome']) ?></h3><a href="<?= e(url('biblioteca_php/catalogo.php?autor=' . $a['id'])) ?>" class="inline-link">Ver livros<span class="visually-hidden"> de <?= e($a['nome']) ?></span> <?= icon('arrow-right') ?></a></div></article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($dados['leitores']): ?>
    <section class="home-section" id="leitores" aria-labelledby="titulo-leitores">
        <div class="section-topline"><div><p class="page-eyebrow">Ranking de leitores</p><h2 id="titulo-leitores">Alunos que mais leram</h2></div></div>
        <ol class="rank-list">
            <?php foreach ($dados['leitores'] as $i => $l): ?>
            <li class="rank-item<?= $i < 3 ? ' rank-item--top' : '' ?>"><span class="rank-pos" aria-hidden="true"><?= $i + 1 ?>º</span><div class="rank-copy"><strong><span class="visually-hidden"><?= $i + 1 ?>º lugar: </span><?= e($l['nome']) ?></strong><span><?= e($vezes($l['vezes'])) ?><?= $l['livros'] > 1 ? ' · ' . $l['livros'] . ' livros diferentes' : '' ?></span></div></li>
            <?php endforeach; ?>
        </ol>
        <p class="rank-nota">Aparecem só o primeiro nome, a inicial do sobrenome e a turma.</p>
    </section>
    <?php endif; ?>

    <?php if ($dados['turmas']): ?>
    <section class="home-section" id="turmas" aria-labelledby="titulo-turmas">
        <div class="section-topline"><div><p class="page-eyebrow">Ranking de turmas</p><h2 id="titulo-turmas">Turmas que mais leram</h2></div></div>
        <ol class="rank-list">
            <?php foreach ($dados['turmas'] as $i => $t): ?>
            <li class="rank-item<?= $i < 3 ? ' rank-item--top' : '' ?>"><span class="rank-pos" aria-hidden="true"><?= $i + 1 ?>º</span><div class="rank-copy"><strong><span class="visually-hidden"><?= $i + 1 ?>º lugar: </span><?= e($t['turma']) ?></strong><span><?= e($vezes($t['vezes'])) ?> · <?= $t['leitores'] === 1 ? '1 leitor' : $t['leitores'] . ' leitores' ?></span></div></li>
            <?php endforeach; ?>
        </ol>
    </section>
    <?php endif; ?>

    <p class="rank-nota">Contamos cada empréstimo uma vez, mesmo quando é renovado. <?= $periodo === '12m' ? 'Período: últimos 12 meses.' : 'Período: desde o início dos registros.' ?></p>
<?php endif; ?>
<?php page_end(); ?>
