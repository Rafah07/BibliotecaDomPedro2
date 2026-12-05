<?php
/**
 * Ações sobre a obra (POST), chamadas pela página da obra e pela lista do Acervo.
 *
 *   conferir               confirma a conferência sem alterar dados
 *   retirar_conferencia    volta para "Não conferida" (ação explícita)
 *   nao_localizada         marca como não localizada (observação opcional). Com exemplares disponíveis ou
 *                          empréstimos ativos mostra o aviso e só grava com confirmar_inconsistencia=1.
 *   localizada             restaura a localização
 *   ocultar / mostrar      visibilidade no catálogo público (independente da localização)
 *   restaurar_dados        devolve os valores anteriores de uma linha do histórico (historico_id)
 *
 * Conferência, localização, visibilidade e disponibilidade são independentes: nenhuma ação mexe nas outras.
 * Arquivar/restaurar a obra fica em arquivar-livro.php (tela de confirmação com o que está ligado à obra).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/livros.php';

use Biblioteca\Services\AcervoException;
use Biblioteca\Services\ObraService;

$usuario = auth_exigir('livros.editar');
if (!livros_persistem()) {
    admin_pagina_erro('Disponível só com o banco de dados', 'No modo demonstrativo as obras são fictícias.', 'book');
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    admin_redirecionar(admin_url('acervo'));
}
admin_exigir_csrf();

$id = (int)($_POST['id'] ?? 0);
$acao = admin_param($_POST, 'acao');
$uid = (int)$usuario['id'];
$obras = obras_servico();
$v = (string)($_POST['voltar'] ?? '');
$voltar = ($v !== '' && str_starts_with($v, '/') && !str_starts_with($v, '//') && !preg_match('/[\r\n]/', $v))
    ? $v : admin_url('detalhes-livro') . '?id=' . $id;
$livro = livros_repo()->buscar($id);
if (!$livro) {
    admin_flash('erro', 'Obra não encontrada.');
    admin_redirecionar(admin_url('acervo'));
}
$obs = mb_substr(admin_param($_POST, 'observacao'), 0, 500);

try {
    switch ($acao) {
        case 'conferir':
            $obras->conferir($id, null, $uid);
            admin_flash('sucesso', 'Conferência confirmada.', 'A data e o seu nome ficaram registrados.');
            break;
        case 'retirar_conferencia':
            $obras->retirarConferencia($id, $uid, $obs);
            admin_flash('sucesso', 'A obra voltou para "Não conferida".');
            break;
        case 'nao_localizada':
            $confirmado = admin_param($_POST, 'confirmar_inconsistencia') === '1';
            try {
                $obras->marcarNaoLocalizada($id, $uid, $obs, $confirmado);
            } catch (AcervoException $e) {
                $vinc = $obras->vinculosLocalizacao($id);
                if (!$confirmado && ($vinc['disponiveis'] > 0 || $vinc['emprestimos'] > 0)) {
                    obra_acao_confirmar($livro, $vinc, $obs, $voltar);
                    exit;
                }
                throw $e;
            }
            admin_flash('sucesso', 'Obra marcada como não localizada.', 'Ela saiu do catálogo público. Os exemplares e empréstimos não foram alterados. Para desfazer, use "Restaurar localização".');
            break;
        case 'localizada':
            $obras->restaurarLocalizacao($id, $uid);
            admin_flash('sucesso', 'Localização restaurada.', (int)$livro['oculto_catalogo'] === 1 ? 'A obra continua oculta do catálogo porque foi ocultada separadamente.' : 'A obra voltou ao catálogo público.');
            break;
        case 'ocultar':
            $obras->ocultar($id, $uid, $obs);
            admin_flash('sucesso', 'Obra ocultada do catálogo público.', 'Ela continua no acervo e pode ser emprestada normalmente.');
            break;
        case 'mostrar':
            $obras->mostrar($id, $uid);
            admin_flash('sucesso', 'A obra voltou a aparecer no catálogo público.');
            break;
        case 'restaurar_dados':
            $mudou = $obras->restaurarDados($id, (int)($_POST['historico_id'] ?? 0), $uid);
            admin_flash('sucesso', $mudou ? 'Dados anteriores restaurados.' : 'Os dados já estavam iguais aos anteriores.', $mudou ? 'Campos: ' . implode(', ', array_keys($mudou)) . '. A restauração também ficou no histórico.' : '');
            break;
        default:
            throw new AcervoException('Ação desconhecida.');
    }
} catch (AcervoException $e) {
    admin_flash('erro', $e->getMessage());
} catch (PDOException $e) {
    error_log('[biblioteca] obra-acao ' . $acao . ' ' . $id . ': ' . $e->getMessage());
    admin_flash('erro', 'Não foi possível concluir. Tente novamente.');
}
admin_redirecionar($voltar);

/** Tela do aviso de inconsistência: a bibliotecária decide se segue mesmo assim. */
function obra_acao_confirmar(array $livro, array $vinc, string $obs, string $voltar): void
{
    admin_page_start('acervo', 'Marcar como não localizada', 'Acervo', 'Obras, exemplares e códigos BDP', ACERVO_CSS);
    ?>
    <section class="adm-page-head"><div><h1>Marcar como não localizada</h1><p><strong><?= e($livro['titulo']) ?></strong></p></div></section>
    <section class="adm-card adm-panel ag-largura">
        <?= admin_aviso('aviso', 'Confira antes de continuar', ObraService::avisoInconsistencia($vinc)) ?>
        <form method="post" class="ag-acoes" style="margin-top:16px">
            <?= csrf_campo() ?>
            <input type="hidden" name="id" value="<?= (int)$livro['id'] ?>">
            <input type="hidden" name="acao" value="nao_localizada">
            <input type="hidden" name="observacao" value="<?= e($obs) ?>">
            <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
            <input type="hidden" name="confirmar_inconsistencia" value="1">
            <a class="adm-button adm-button--ghost" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$livro['id'] . '#exemplares') ?>"><?= icon('list') ?> Ver os exemplares</a>
            <a class="adm-button adm-button--ghost" href="<?= e($voltar) ?>">Cancelar</a>
            <button type="submit" class="adm-button adm-button--primary"><?= icon('map-pin-off') ?> Marcar mesmo assim</button>
        </form>
    </section>
    <?php
    admin_page_end(ACERVO_JS);
}
