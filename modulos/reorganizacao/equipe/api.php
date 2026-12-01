<?php
/**
 * API JSON da Central de Equipes. Toda chamada exige a sessão temporária ativa deste navegador e o
 * token CSRF (cabeçalho X-CSRF-Token). As permissões (lote atribuído, equipe, etapa aberta) são
 * conferidas no servidor pelos serviços do módulo.
 */
require __DIR__ . '/../includes/equipe.php';
require __DIR__ . '/../includes/equipe-acoes.php';

use Biblioteca\Reorganizacao\Levantamento;
use Biblioteca\Reorganizacao\RegistroConflitoException;
use Biblioteca\Reorganizacao\Reorganizacao;
use Biblioteca\Reorganizacao\SessaoEncerradaException;
use Biblioteca\Services\AcervoException;

reorg_equipe_cabecalhos();

function reorg_json(array $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!reorg_modulo_ativo()) {
    reorg_json(['ok' => false, 'erro' => 'Indisponível.'], 404);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reorg_json(['ok' => false, 'erro' => 'Use POST.'], 405);
}
reorg_equipe_sessao_php();
if (!reorg_equipe_csrf_valido()) {
    reorg_json(['ok' => false, 'erro' => 'A página ficou aberta por muito tempo. Recarregue e tente de novo.'], 419);
}
$sessao = reorg_equipe_sessao();
if (!$sessao) {
    reorg_json(['ok' => false, 'encerrada' => true, 'erro' => 'Sua sessão foi encerrada. Entre novamente para continuar.'], 401);
}

$r = reorg();
$p = $_POST;
$int = fn (string $c) => (int)($p[$c] ?? 0);
$sim = fn (string $c) => in_array((string)($p[$c] ?? ''), ['1', 'true', 'on'], true);

try {
    switch ((string)($p['acao'] ?? '')) {
        case 'sinal':
            $estado = $r->sinal($sessao, $sim('trabalhando'), $int('registro') ?: null);
            reorg_json(['ok' => true, 'agora' => date('Y-m-d H:i:s')] + $estado);
        case 'notificacoes_lidas':
            $r->marcarNotificacoesLidas($sessao, (array)($p['ids'] ?? []));
            reorg_json(['ok' => true]);
        case 'solicitar':
            $id = $r->solicitar($sessao, (string)($p['tipo'] ?? ''), $p);
            reorg_json(['ok' => true, 'id' => $id]);
        case 'pausar':
            reorg_json(['ok' => true, 'resumo' => $r->pausarParticipante($sessao)]);
        case 'retomar':
            $r->retomarParticipante($sessao);
            reorg_json(['ok' => true]);
        case 'sair':
            $r->sair($sessao);
            unset($_SESSION['reorg_token']);
            session_regenerate_id(true);
            reorg_json(['ok' => true, 'url' => reorg_url('equipe/')]);
    }
    // Trabalho das etapas (Grupo 1, 3 e 4): as mesmas ações do administrador no painel.
    $x = reorg_equipe_executar($r, $sessao, $p, reorg_url('equipe/'));
    if ($x !== null) {
        reorg_json(['ok' => true] + $x);
    }
    reorg_json(['ok' => false, 'erro' => 'Ação inválida.'], 400);
} catch (SessaoEncerradaException $e) {
    unset($_SESSION['reorg_token']);
    reorg_json(['ok' => false, 'encerrada' => true, 'erro' => $e->getMessage()], 401);
} catch (RegistroConflitoException $e) {
    reorg_json(['ok' => false, 'conflito' => true, 'erro' => $e->getMessage(),
        'atual' => array_intersect_key($e->atual, array_flip([...Levantamento::CAMPOS, 'versao', 'estados', 'atualizado_nome', 'atualizado_em']))], 409);
} catch (AcervoException $e) {
    reorg_json(['ok' => false, 'erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('[reorganizacao] API da equipe: ' . $e->getMessage());
    reorg_json(['ok' => false, 'erro' => 'Erro ao salvar — tente novamente.'], 500);
}
