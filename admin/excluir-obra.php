<?php
/**
 * Excluir DE VEZ uma obra cadastrada por engano (ex.: a mesma obra cadastrada duas vezes no painel).
 *
 * Diferente de "Arquivar obra" (reversível), aqui a obra e os exemplares dela saem do banco e não voltam.
 * A página mostra antes o que vai junto; quando não é seguro (veio da planilha importada, tem empréstimo
 * no histórico, unificação, histórico antigo...), bloqueia e explica, oferecendo o "Arquivar obra".
 * Pede motivo, que a pessoa digite EXCLUIR, marque "Tenho certeza" e confirme de novo no navegador.
 * As regras ficam em ExclusaoAcervoService (migração 300).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/livros.php';
require_once __DIR__ . '/includes/acervo.php';

use Biblioteca\Services\AcervoException;
use Biblioteca\Services\ExclusaoAcervoService;

$usuario = auth_exigir('livros.arquivar');
if (!livros_persistem()) {
    admin_pagina_erro('Disponível só com o banco de dados', 'No modo demonstrativo as obras são fictícias.', 'book');
    exit;
}
$servico = new ExclusaoAcervoService(db());
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$erro = null;
$motivo = '';
const EXCLUIR_PALAVRA = 'EXCLUIR';

try {
    $previa = $servico->previaObra($id);
} catch (AcervoException $e) {
    http_response_code(404);
    admin_pagina_erro('Obra não encontrada', 'Ela pode já ter sido excluída.', 'book-x');
    exit;
}
$obra = $previa['obra'];
$urlObra = admin_url('detalhes-livro') . '?id=' . $id;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    admin_exigir_csrf();
    $motivo = mb_substr(admin_param($_POST, 'motivo'), 0, 500);
    if (mb_strlen($motivo) < 5) {
        $erro = 'Explique o motivo (pelo menos 5 caracteres). Ele fica registrado no histórico de ações.';
    } elseif (mb_strtoupper(trim(admin_param($_POST, 'palavra_confirmacao'))) !== EXCLUIR_PALAVRA) {
        $erro = 'Digite a palavra ' . EXCLUIR_PALAVRA . ' para confirmar.';
    } elseif (admin_param($_POST, 'confirmar') !== '1') {
        $erro = 'Marque "Tenho certeza" para continuar.';
    } else {
        try {
            $r = $servico->excluirObra($id, (int)$usuario['id'], $motivo);
            $n = count($r['exemplares']);
            admin_flash('sucesso', 'Obra excluída de vez.', '"' . $r['titulo'] . '" foi apagada' . ($n ? ', com ' . $n . ' exemplar(es): ' . implode(', ', $r['exemplares']) : '') . '. A exclusão ficou registrada no histórico de ações, com seu nome e o motivo.');
            admin_redirecionar(admin_url('acervo'));
        } catch (AcervoException $e) {
            $erro = $e->getMessage();
        } catch (PDOException $e) {
            error_log('[biblioteca] excluir obra ' . $id . ': ' . $e->getMessage());
            $erro = 'Não foi possível excluir. Nada foi apagado. Tente novamente.';
        }
        $previa = $servico->previaObra($id);
    }
}

$bloqueios = $previa['bloqueios'];
$disponivel = $servico->disponivel();

admin_page_start('acervo', 'Excluir obra', 'Acervo', 'Obras, exemplares e códigos BDP', ['assets/css/acervo.css?v=20261115mob']);
?>

<?= acervo_breadcrumb([['Administração', admin_url('dashboard')], ['Acervo', admin_url('acervo')], [$obra['titulo'], $urlObra], ['Excluir de vez']]) ?>

<section class="adm-page-head">
    <div>
        <h1>Excluir obra de vez</h1>
        <p><strong><?= e($obra['titulo']) ?></strong><?= !empty($obra['isbn']) ? ' · ISBN ' . e($obra['isbn']) : '' ?> · nº <?= $id ?></p>
    </div>
    <div class="adm-page-head__actions">
        <a class="adm-button adm-button--ghost" href="<?= e($urlObra) ?>"><?= icon('arrow-left') ?> Voltar</a>
    </div>
</section>

<?php if ($erro): ?><?= admin_aviso('erro', $erro) ?><?php endif; ?>

<div class="adm-form-layout">
    <div class="adm-form-layout__main">
        <section class="adm-card adm-panel adm-form-section">
            <div class="adm-form-section__header">
                <div>
                    <h2>Excluir ou arquivar?</h2>
                    <p><strong>Excluir de vez</strong> serve para uma obra cadastrada por engano (por exemplo, a mesma obra cadastrada duas vezes). Ela some do sistema, do catálogo e da busca, e <strong>não dá para desfazer</strong>.</p>
                    <p>Se a obra é real mas não deve mais aparecer, use <strong>Arquivar obra</strong>: ela pode ser restaurada depois.</p>
                </div>
            </div>
            <h3 class="adm-subtitle">O que será apagado junto</h3>
            <div class="adm-table-wrap adm-table-wrap--inset">
                <table class="adm-table adm-table--compact">
                    <tbody>
                        <?php foreach ($previa['vai_junto'] as $rotulo => $total): ?>
                            <tr><th scope="row"><?= e($rotulo) ?></th><td class="adm-num"><strong><?= (int)$total ?></strong></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($previa['exemplares']): ?>
                <p class="adm-field__hint">Exemplares: <?= e(implode(', ', array_column($previa['exemplares'], 'codigo_individual'))) ?></p>
            <?php endif; ?>
        </section>
    </div>

    <aside class="adm-form-layout__side">
        <section class="adm-card adm-panel adm-form-section">
            <?php if ($bloqueios): ?>
                <div class="adm-notice adm-notice--red" role="alert">
                    <?= icon('ban') ?>
                    <div class="adm-notice__content">
                        <strong>Esta obra não pode ser excluída de vez.</strong>
                        <ul><?php foreach ($bloqueios as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
                        <p>Para tirá-la do acervo e do catálogo sem perder o histórico, use “Arquivar obra”.</p>
                    </div>
                </div>
                <?php if (empty($obra['arquivado_em'])): ?>
                    <p style="margin-top:12px"><a class="adm-button adm-button--primary adm-button--block" href="<?= e(admin_url('arquivar-livro') . '?id=' . $id) ?>"><?= icon('archive') ?> Arquivar obra</a></p>
                <?php endif; ?>
            <?php elseif (!$disponivel): ?>
                <?= admin_aviso('aviso', 'Falta atualizar o banco de dados', 'A exclusão definitiva precisa da migração 300 (php database/migrar.php). Enquanto isso, use “Arquivar obra”.') ?>
            <?php else: ?>
                <form method="post" class="adm-confirm-form" data-confirm="Tem certeza que quer EXCLUIR DE VEZ a obra &quot;<?= e($obra['titulo']) ?>&quot;<?= $previa['exemplares'] ? ' e ' . count($previa['exemplares']) . ' exemplar(es)' : '' ?>? Esta ação não pode ser desfeita.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <label class="adm-field">
                        <span class="adm-field__label">Motivo <span class="adm-required" aria-hidden="true">*</span></span>
                        <textarea class="adm-textarea" name="motivo" rows="3" maxlength="500" required minlength="5" placeholder="Ex.: cadastrada duas vezes; a certa é a obra nº 123"><?= e($motivo) ?></textarea>
                        <span class="adm-field__hint">Fica registrado no histórico de ações, com seu nome e a data.</span>
                    </label>
                    <label class="adm-field">
                        <span class="adm-field__label">Para confirmar, digite <strong><?= EXCLUIR_PALAVRA ?></strong></span>
                        <input class="adm-input" name="palavra_confirmacao" required autocomplete="off" placeholder="<?= EXCLUIR_PALAVRA ?>">
                    </label>
                    <label class="adm-check-confirm">
                        <input type="checkbox" name="confirmar" value="1" required>
                        <span>Tenho certeza: esta obra foi cadastrada por engano e deve ser apagada<?= $previa['exemplares'] ? ', junto com ' . count($previa['exemplares']) . ' exemplar(es)' : '' ?>. Sei que <strong>não dá para desfazer</strong>.</span>
                    </label>
                    <button type="submit" class="adm-button adm-button--danger adm-button--block"><?= icon('trash-2') ?> Excluir obra de vez</button>
                    <a class="adm-button adm-button--ghost adm-button--block" href="<?= e($urlObra) ?>">Cancelar</a>
                </form>
            <?php endif; ?>
        </section>
    </aside>
</div>

<?php
admin_page_end();
