<?php
/**
 * Excluir DE VEZ um exemplar cadastrado por engano (ex.: o mesmo livro cadastrado duas vezes).
 *
 * Diferente de "Arquivar" (reversível), aqui o registro sai do banco e não volta. Por isso:
 *   - a página mostra antes o que vai junto e, quando não é seguro (empréstimo, baixa, ocorrência,
 *     inventário, histórico antigo), bloqueia e explica o motivo, oferecendo o "Arquivar";
 *   - pede o motivo, que a pessoa digite o código BDP do exemplar, marque "Tenho certeza" e confirme
 *     de novo na janela do navegador.
 * As regras ficam em ExclusaoAcervoService (migração 300).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/acervo-fisico.php';

use Biblioteca\Services\AcervoException;
use Biblioteca\Services\ExclusaoAcervoService;

$usuario = fisico_iniciar('exemplares.gerenciar');
$servico = new ExclusaoAcervoService(db());
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$erro = null;
$motivo = '';

try {
    $previa = $servico->previaExemplar($id);
} catch (AcervoException $e) {
    http_response_code(404);
    admin_pagina_erro('Exemplar não encontrado', 'Ele pode já ter sido excluído.', 'book-x');
    exit;
}
$ex = $previa['exemplar'];
$codigo = (string)$ex['codigo_individual'];
$urlExemplar = admin_url('detalhes-exemplar') . '?id=' . $id;
$urlObra = admin_url('detalhes-livro') . '?id=' . (int)$ex['livro_id'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    admin_exigir_csrf();
    $motivo = mb_substr(admin_param($_POST, 'motivo'), 0, 500);
    $digitado = mb_strtoupper(trim(admin_param($_POST, 'codigo_confirmacao')));
    if (mb_strlen($motivo) < 5) {
        $erro = 'Explique o motivo (pelo menos 5 caracteres). Ele fica registrado no histórico da obra.';
    } elseif ($digitado !== mb_strtoupper($codigo)) {
        $erro = 'Digite o código ' . $codigo . ' exatamente como aparece, para confirmar que é este exemplar.';
    } elseif (admin_param($_POST, 'confirmar') !== '1') {
        $erro = 'Marque "Tenho certeza" para continuar.';
    } else {
        try {
            $r = $servico->excluirExemplar($id, (int)$usuario['id'], $motivo);
            admin_flash('sucesso', 'Exemplar ' . $r['codigo'] . ' excluído de vez.', 'O registro e o histórico dele foram apagados. A exclusão ficou registrada no histórico da obra, com seu nome e o motivo.');
            admin_redirecionar($urlObra . '#exemplares');
        } catch (AcervoException $e) {
            $erro = $e->getMessage();
        } catch (PDOException $e) {
            error_log('[biblioteca] excluir exemplar ' . $id . ': ' . $e->getMessage());
            $erro = 'Não foi possível excluir. Nada foi apagado. Tente novamente.';
        }
        $previa = $servico->previaExemplar($id);
    }
}

$bloqueios = $previa['bloqueios'];
$disponivel = $servico->disponivel();

admin_page_start('acervo', 'Excluir exemplar', 'Acervo', 'Obras, exemplares e códigos BDP', FISICO_CSS);
?>

<?= acervo_breadcrumb([['Administração', admin_url('dashboard')], ['Acervo', admin_url('acervo')], [$ex['titulo'], $urlObra], [$codigo, $urlExemplar], ['Excluir de vez']]) ?>

<section class="adm-page-head">
    <div>
        <h1>Excluir exemplar de vez</h1>
        <p><strong class="adm-mono"><?= e($codigo) ?></strong> · <?= e($ex['titulo']) ?></p>
    </div>
    <div class="adm-page-head__actions">
        <a class="adm-button adm-button--ghost" href="<?= e($urlExemplar) ?>"><?= icon('arrow-left') ?> Voltar</a>
    </div>
</section>

<?php if ($erro): ?><?= admin_aviso('erro', $erro) ?><?php endif; ?>

<div class="adm-form-layout">
    <div class="adm-form-layout__main">
        <section class="adm-card adm-panel adm-form-section">
            <div class="adm-form-section__header">
                <div>
                    <h2>Excluir ou arquivar?</h2>
                    <p><strong>Excluir de vez</strong> serve para um cadastro feito por engano (por exemplo, o mesmo livro cadastrado duas vezes). O exemplar some do sistema e <strong>não dá para desfazer</strong>.</p>
                    <p>Se o livro existe mas não deve mais circular (estragou, sumiu, foi doado), use <strong>Arquivar</strong> ou <strong>Dar baixa</strong>: o histórico continua guardado.</p>
                </div>
            </div>
            <div class="adm-table-wrap adm-table-wrap--inset">
                <table class="adm-table adm-table--compact">
                    <tbody>
                        <tr><th scope="row">Código BDP</th><td class="adm-mono"><?= e($codigo) ?></td><td class="adm-table__muted">fica livre para ser usado de novo</td></tr>
                        <tr><th scope="row">Histórico do exemplar</th><td class="adm-num"><strong><?= (int)$previa['movimentacoes'] ?></strong></td><td class="adm-table__muted">registro(s) apagado(s) junto</td></tr>
                        <?php if ($previa['linhas_planilha'] > 0): ?>
                            <tr><th scope="row">Linha da planilha original</th><td class="adm-num"><strong><?= (int)$previa['linhas_planilha'] ?></strong></td><td class="adm-table__muted">continua guardada, só deixa de apontar para este exemplar</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <aside class="adm-form-layout__side">
        <section class="adm-card adm-panel adm-form-section">
            <?php if ($bloqueios): ?>
                <div class="adm-notice adm-notice--red" role="alert">
                    <?= icon('ban') ?>
                    <div class="adm-notice__content">
                        <strong>Este exemplar não pode ser excluído de vez.</strong>
                        <ul><?php foreach ($bloqueios as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
                        <p>Para tirá-lo das listas sem perder o histórico, use “Arquivar exemplar” na página do exemplar.</p>
                    </div>
                </div>
                <p style="margin-top:12px"><a class="adm-button adm-button--primary adm-button--block" href="<?= e($urlExemplar) ?>#titulo-arquivo"><?= icon('archive') ?> Ir para Arquivar</a></p>
            <?php elseif (!$disponivel): ?>
                <?= admin_aviso('aviso', 'Falta atualizar o banco de dados', 'A exclusão definitiva precisa da migração 300 (php database/migrar.php). Enquanto isso, use “Arquivar”.') ?>
            <?php else: ?>
                <form method="post" class="adm-confirm-form" data-confirm="Tem certeza que quer EXCLUIR DE VEZ o exemplar <?= e($codigo) ?>? Esta ação não pode ser desfeita.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <label class="adm-field">
                        <span class="adm-field__label">Motivo <span class="adm-required" aria-hidden="true">*</span></span>
                        <textarea class="adm-textarea" name="motivo" rows="3" maxlength="500" required minlength="5" placeholder="Ex.: cadastrado duas vezes; o certo é o BDP-000123"><?= e($motivo) ?></textarea>
                        <span class="adm-field__hint">Fica registrado no histórico da obra, com seu nome e a data.</span>
                    </label>
                    <label class="adm-field">
                        <span class="adm-field__label">Para confirmar, digite o código <strong class="adm-mono"><?= e($codigo) ?></strong></span>
                        <input class="adm-input adm-mono" name="codigo_confirmacao" required autocomplete="off" placeholder="<?= e($codigo) ?>">
                    </label>
                    <label class="adm-check-confirm">
                        <input type="checkbox" name="confirmar" value="1" required>
                        <span>Tenho certeza: este exemplar foi cadastrado por engano e deve ser apagado. Sei que <strong>não dá para desfazer</strong>.</span>
                    </label>
                    <button type="submit" class="adm-button adm-button--danger adm-button--block"><?= icon('trash-2') ?> Excluir de vez</button>
                    <a class="adm-button adm-button--ghost adm-button--block" href="<?= e($urlExemplar) ?>">Cancelar</a>
                </form>
            <?php endif; ?>
        </section>
    </aside>
</div>

<?php
admin_page_end();
