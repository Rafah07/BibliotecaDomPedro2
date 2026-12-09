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

/** Foto só de dentro de assets/img/criadoras/ e só se o arquivo existir; senão, o cartão mostra a inicial. */
function criadores_foto(string $caminho): ?string
{
    $caminho = trim($caminho);
    if (!preg_match('#^assets/img/criadoras/[a-z0-9_-]+\.(jpe?g|png|webp)$#i', $caminho) || !is_file(__DIR__ . '/../' . $caminho)) {
        return null;
    }
    return asset(substr($caminho, strlen('assets/')));
}

$c = require __DIR__ . '/../includes/criadores.php';
$tiposLink = [
    'linkedin' => ['linkedin', 'LinkedIn'],
    'github' => ['github', 'GitHub'],
    'site' => ['globe', 'Site pessoal'],
];

page_start('Criadores do site', 'criadores', 'Quem criou o site da Biblioteca Dom Pedro II e como ele foi feito.');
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

<?php foreach (['pessoas' => ['titulo-criadores', 'Criadores'], 'orientacao' => ['titulo-orientacao', 'Orientação e apoio']] as $grupo => [$idTitulo, $titulo]): ?>
<?php if (!empty($c[$grupo])): ?>
<section class="spaced-panel" aria-labelledby="<?= $idTitulo ?>">
    <div class="section-topline creators-topline"><h2 id="<?= $idTitulo ?>"><?= e($titulo) ?></h2>
        <?php if (trim($c[$grupo . '_descricao'] ?? '') !== ''): ?><p><?= e($c[$grupo . '_descricao']) ?></p><?php endif; ?></div>
    <div class="creators-grid">
    <?php foreach ($c[$grupo] as $p): ?>
        <?php $links = array_filter(array_map('criadores_link_seguro', $p['links'] ?? [])); ?>
        <article class="creator-card">
            <?php $foto = criadores_foto($p['foto'] ?? ''); ?>
            <?php if ($foto): ?>
            <span class="creator-avatar creator-avatar--foto"><img src="<?= e($foto) ?>" alt="Foto de <?= e($p['nome']) ?>" width="80" height="80" loading="lazy" decoding="async"></span>
            <?php else: ?>
            <span class="creator-avatar" aria-hidden="true"><?= e(initial($p['nome'])) ?></span>
            <?php endif; ?>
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
<?php endif; ?>
<?php endforeach; ?>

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
