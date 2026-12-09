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
$dados = site_mais_lidos($periodo, 5); // top 5 de cada ranking: 3 no pódio + 4º e 5º
$livros = $autores = $leitores = $turmas = [];
if ($dados) {
    $livros = array_map(fn ($l) => ['nome' => $l['titulo'], 'detalhe' => texto_emprestimos($l['vezes']), 'href' => livro_url($l['id']), 'livro' => $l], $dados['livros']);
    $autores = array_map(fn ($a) => ['nome' => $a['nome'], 'detalhe' => texto_emprestimos($a['vezes']), 'href' => url('biblioteca_php/catalogo.php?autor=' . $a['id'])], $dados['autores']);
    $leitores = array_map(fn ($l) => ['nome' => $l['nome'], 'detalhe' => texto_emprestimos($l['vezes']) . ($l['livros'] > 1 ? ' · ' . $l['livros'] . ' livros' : '')], $dados['leitores']);
    $turmas = array_map(fn ($t) => ['nome' => $t['turma'], 'detalhe' => texto_emprestimos($t['vezes']) . ' · ' . ($t['leitores'] === 1 ? '1 leitor' : $t['leitores'] . ' leitores'), 'avatar' => mb_substr($t['turma'], 0, 3)], $dados['turmas']);
}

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

    <?php foreach ([
        ['livros', $livros, 'Ranking de livros', 'Livros mais emprestados', ''],
        ['autores', $autores, 'Ranking de autores', 'Autores mais lidos', ''],
        ['leitores', $leitores, 'Ranking de leitores', 'Alunos que mais leram', 'Aparecem só o primeiro nome, a inicial do sobrenome e a turma.'],
        ['turmas', $turmas, 'Ranking de turmas', 'Turmas que mais leram', ''],
    ] as [$id, $itens, $olho, $titulo, $nota]): if (!$itens) continue; ?>
    <section class="home-section" id="<?= $id ?>" aria-labelledby="titulo-<?= $id ?>">
        <div class="section-topline"><div><p class="page-eyebrow"><?= e($olho) ?></p><h2 id="titulo-<?= $id ?>"><?= e($titulo) ?></h2></div></div>
        <?= ranking_podio($itens, $titulo) ?>
        <?php if ($nota !== ''): ?><p class="rank-nota"><?= e($nota) ?></p><?php endif; ?>
    </section>
    <?php endforeach; ?>

    <p class="rank-nota">Contamos cada empréstimo uma vez, mesmo quando é renovado. <?= $periodo === '12m' ? 'Período: últimos 12 meses.' : 'Período: desde o início dos registros.' ?></p>
<?php endif; ?>
<?php page_end(); ?>
