<?php
/**
 * Criadores do site: quem fez o sistema e como ele foi criado.
 * Conteúdo fixo em includes/criadores.php — de propósito, não há edição pelo painel
 * (nem para administradores). Campos vazios não aparecem.
 */
require_once __DIR__ . '/../includes/layout.php';

/** Só links https:// são exibidos (nada de javascript:, http: ou endereços relativos). */
function criadores_link_seguro(string $url): ?string
{
    $url = trim($url);
    return $url !== '' && str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
}

$c = require __DIR__ . '/../includes/criadores.php';
$tiposLink = [
    'linkedin' => ['linkedin', 'LinkedIn'],
    'github' => ['github', 'GitHub'],
    'site' => ['globe', 'Site pessoal'],
];

page_start('Criadores do site', 'criadores', 'Quem criou o site da Biblioteca Dom Pedro II e como foi o processo de criação.');
page_heading('Bastidores', 'Criadores do site', 'Quem fez este sistema e como ele foi construído.', 'users');
?>
<section class="about-hero creators-hero">
    <div class="about-copy">
        <p class="page-eyebrow">O projeto</p>
        <h2>Feito para a nossa biblioteca</h2>
        <div class="rich-text"><?= site_texto_html($c['apresentacao']) ?></div>
    </div>
    <?php if (!empty($c['numeros'])): ?>
    <ul class="creators-numbers" aria-label="O projeto em números">
        <?php foreach ($c['numeros'] as $n): ?>
            <li><strong><?= e($n['valor']) ?></strong><span><?= e($n['rotulo']) ?></span></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<section class="spaced-panel" aria-labelledby="titulo-criadores">
    <div class="section-topline"><h2 id="titulo-criadores">Quem criou</h2></div>
    <div class="creators-grid">
    <?php foreach ($c['pessoas'] as $p): ?>
        <?php $links = array_filter(array_map('criadores_link_seguro', $p['links'] ?? [])); ?>
        <article class="creator-card">
            <span class="creator-avatar" aria-hidden="true"><?= e(initial($p['nome'])) ?></span>
            <div class="creator-copy">
                <h3><?= e($p['nome']) ?></h3>
                <?php if (trim($p['papel'] ?? '') !== ''): ?><p class="creator-role"><?= e($p['papel']) ?></p><?php endif; ?>
                <?php if (trim($p['bio'] ?? '') !== ''): ?><div class="rich-text"><?= site_texto_html($p['bio']) ?></div><?php endif; ?>
                <?php if ($links): ?>
                <ul class="creator-links">
                    <?php foreach ($links as $tipo => $url): [$icone, $rotulo] = $tiposLink[$tipo] ?? ['link', 'Link']; ?>
                        <li><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= icon($icone) ?> <?= e($rotulo) ?><span class="visually-hidden"> de <?= e($p['nome']) ?> (abre em nova aba)</span></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</section>

<section class="info-panel spaced-panel" aria-labelledby="titulo-processo">
    <div class="info-panel-head"><span class="info-card-icon"><?= icon('history') ?></span><div><p class="page-eyebrow">Linha do tempo</p><h2 id="titulo-processo">Processo de criação</h2></div></div>
    <ol class="creators-timeline">
    <?php foreach ($c['processo'] as $etapa): ?>
        <li>
            <span class="creators-timeline-icon" aria-hidden="true"><?= icon($etapa['icone']) ?></span>
            <div>
                <p class="creators-timeline-when"><?= e($etapa['quando']) ?></p>
                <h3><?= e($etapa['titulo']) ?></h3>
                <p><?= e($etapa['texto']) ?></p>
            </div>
        </li>
    <?php endforeach; ?>
    </ol>
</section>

<section class="info-panel spaced-panel" aria-labelledby="titulo-tecnologias">
    <div class="info-panel-head"><span class="info-card-icon"><?= icon('code') ?></span><div><p class="page-eyebrow">Ferramentas</p><h2 id="titulo-tecnologias">Como foi feito</h2></div></div>
    <ul class="creators-tech">
    <?php foreach ($c['tecnologias'] as $t): ?>
        <li><strong><?= e($t['nome']) ?></strong><span><?= e($t['descricao']) ?></span></li>
    <?php endforeach; ?>
    </ul>
</section>

<?php if (trim($c['agradecimentos']) !== ''): ?>
<section class="info-panel spaced-panel" aria-labelledby="titulo-agradecimentos">
    <div class="info-panel-head"><span class="info-card-icon"><?= icon('heart') ?></span><div><p class="page-eyebrow">Obrigado</p><h2 id="titulo-agradecimentos">Agradecimentos</h2></div></div>
    <div class="rich-text"><?= site_texto_html($c['agradecimentos']) ?></div>
</section>
<?php endif; ?>
<?php page_end(); ?>
