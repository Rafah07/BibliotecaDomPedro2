<?php
/**
 * CONFERIR OBRA (migração 270) — uma obra ou várias em sequência.
 *
 *   ?id=N                         confere uma obra: abre os dados, permite corrigir e "Confirmar conferência".
 *   POST iniciar_sequencia + ids[] obras selecionadas na página Acervo.
 *   ?todas=1&(filtros da lista)   todas as obras filtradas (até 2.000), na ordem da lista.
 *   ?seq=<código>                 conferência sequencial em andamento: uma obra de cada vez, a próxima abre
 *                                 sozinha depois de confirmar. "Pular" e "Sair" a qualquer momento.
 *
 * Cada confirmação é gravada na hora (nada fica pendente): sair no meio não perde nenhuma obra já conferida.
 * Não há lotes, equipes, aprovação posterior nem encerramento. A seleção nunca confirma obras sozinha: cada
 * obra é aberta para a bibliotecária conferir.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/livros.php';

$usuario = auth_exigir('livros.editar');
auth_sessao();
$base = admin_url('conferir-obra');
const CONFERENCIA_MAXIMO = 2000;

/** Começa uma sequência com estes ids e abre a primeira obra. */
function conferencia_iniciar(array $ids, string $voltar): never
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
    if (!$ids) {
        admin_flash('aviso', 'Nenhuma obra selecionada.', 'Marque as obras que deseja conferir na lista.');
        admin_redirecionar($voltar);
    }
    $codigo = bin2hex(random_bytes(6));
    $_SESSION['conferencia_seq'] = array_slice(array_filter($_SESSION['conferencia_seq'] ?? [], fn ($s) => ($s['criado'] ?? 0) > time() - 86400), -4, null, true);
    $_SESSION['conferencia_seq'][$codigo] = ['ids' => array_slice($ids, 0, CONFERENCIA_MAXIMO), 'posicao' => 0, 'conferidas' => 0, 'puladas' => 0, 'criado' => time(), 'voltar' => $voltar];
    admin_redirecionar(admin_url('conferir-obra') . '?seq=' . $codigo);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && admin_param($_POST, 'iniciar_sequencia') === '1') {
    admin_exigir_csrf();
    conferencia_iniciar((array)($_POST['ids'] ?? []), acervo_voltar_url());
}
if (admin_param($_GET, 'todas') === '1') {
    if (!livros_persistem()) {
        admin_redirecionar(admin_url('acervo'));
    }
    $f = livros_filtros($_GET);
    $f['arquivados'] = '';
    conferencia_iniciar(livros_repo()->idsFiltrados($f, CONFERENCIA_MAXIMO), acervo_voltar_url());
}

$sequencia = null;
$codigoSeq = preg_match('/^[a-f0-9]{12}$/', admin_param($_GET, 'seq')) ? admin_param($_GET, 'seq') : '';
if ($codigoSeq !== '') {
    $seq = $_SESSION['conferencia_seq'][$codigoSeq] ?? null;
    if (!$seq) {
        admin_flash('aviso', 'Esta conferência sequencial não está mais aberta.', 'As obras já confirmadas continuam conferidas. Selecione as obras de novo para continuar.');
        admin_redirecionar(acervo_voltar_url());
    }
    $urlSeq = $base . '?seq=' . $codigoSeq;
    $finalizar = function (string $titulo) use ($codigoSeq): never {
        $s = $_SESSION['conferencia_seq'][$codigoSeq];
        unset($_SESSION['conferencia_seq'][$codigoSeq]);
        admin_flash('sucesso', $titulo, $s['conferidas'] . ' obra(s) conferida(s)' . ($s['puladas'] ? ', ' . $s['puladas'] . ' pulada(s)' : '')
            . (count($s['ids']) - $s['posicao'] > 0 ? ', ' . (count($s['ids']) - $s['posicao']) . ' não aberta(s)' : '') . '. Tudo o que foi confirmado já está salvo.');
        admin_redirecionar($s['voltar'] ?: admin_url('acervo'));
    };
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array(admin_param($_POST, 'sequencia_acao'), ['pular', 'sair'], true)) {
        admin_exigir_csrf();
        if (admin_param($_POST, 'sequencia_acao') === 'sair') {
            $finalizar('Conferência encerrada.');
        }
        $_SESSION['conferencia_seq'][$codigoSeq]['posicao']++;
        $_SESSION['conferencia_seq'][$codigoSeq]['puladas']++;
        admin_redirecionar($urlSeq);
    }
    // Pula obras que foram arquivadas no meio do caminho.
    while (true) {
        $s = $_SESSION['conferencia_seq'][$codigoSeq];
        if ($s['posicao'] >= count($s['ids'])) {
            $finalizar('Conferência sequencial concluída.');
        }
        $atual = (int)$s['ids'][$s['posicao']];
        if (livros_persistem() && db_query('SELECT 1 FROM livros WHERE id = ? AND arquivado_em IS NULL', [$atual])->fetchColumn()) {
            break;
        }
        $_SESSION['conferencia_seq'][$codigoSeq]['posicao']++;
        $_SESSION['conferencia_seq'][$codigoSeq]['puladas']++;
    }
    $_GET['id'] = (string)$atual;
    $sequencia = ['total' => count($s['ids']), 'posicao' => $s['posicao'], 'conferidas' => $s['conferidas'], 'puladas' => $s['puladas'], 'url' => $urlSeq];
    $urlCancelar = $s['voltar'] ?: admin_url('acervo');
    $aposConferir = function (int $id) use ($codigoSeq, $urlSeq): string {
        $_SESSION['conferencia_seq'][$codigoSeq]['posicao']++;
        $_SESSION['conferencia_seq'][$codigoSeq]['conferidas']++;
        return $urlSeq;
    };
} else {
    $aposConferir = fn (int $id): string => admin_url('detalhes-livro') . '?id=' . $id;
}

const CONFERIR_OBRA = true;
require __DIR__ . '/editar-livro.php';
