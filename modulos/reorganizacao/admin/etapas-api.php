<?php
/**
 * API JSON do administrador trabalhando nas etapas das equipes (admin/etapas.php). Usa o login e o
 * CSRF do painel e as MESMAS ações da Central de Equipes (includes/equipe-acoes.php), com o "ator" do
 * administrador: sem atribuição, sem equipe e sem sessão temporária. A etapa vem do pedido.
 */
require __DIR__ . '/../includes/admin.php';
require __DIR__ . '/../includes/equipe-acoes.php';

use Biblioteca\Reorganizacao\Levantamento;
use Biblioteca\Reorganizacao\RegistroConflitoException;
use Biblioteca\Reorganizacao\Reorganizacao;
use Biblioteca\Services\AcervoException;

$usuario = auth_exigir('painel.ver', true);
reorg_admin_exigir_modulo(true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_resposta(['ok' => false, 'erro' => 'Use POST.'], 405);
}
if (!csrf_valido()) {
    api_resposta(['ok' => false, 'erro' => 'A página ficou aberta por muito tempo. Recarregue e tente de novo.'], 419);
}

$r = reorg();
$equipe = (string)($_GET['equipe'] ?? $_POST['equipe'] ?? ''); // a etapa vai no endereço da API (data-api)
if (!in_array($equipe, Reorganizacao::EQUIPES_PARTICIPANTES, true)) {
    api_resposta(['ok' => false, 'erro' => 'Escolha a etapa (Grupo 1, 3 ou 4).'], 422);
}
$ator = Reorganizacao::atorAdministrador($usuario, $equipe, (int)($r->periodoAtivo()['id'] ?? 0) ?: null);

try {
    // O administrador não tem sessão temporária: sinal e notificações dos participantes não se aplicam.
    if ((string)($_POST['acao'] ?? '') === 'sinal') {
        api_resposta(['ok' => true, 'notificacoes' => []]);
    }
    $x = reorg_equipe_executar($r, $ator, $_POST, reorg_url('admin/etapas.php?etapa=' . $equipe));
    if ($x === null) {
        api_resposta(['ok' => false, 'erro' => 'Ação inválida.'], 400);
    }
    api_resposta(['ok' => true] + $x);
} catch (RegistroConflitoException $e) {
    api_resposta(['ok' => false, 'conflito' => true, 'erro' => $e->getMessage(),
        'atual' => array_intersect_key($e->atual, array_flip([...Levantamento::CAMPOS, 'versao', 'estados', 'atualizado_nome', 'atualizado_em']))], 409);
} catch (AcervoException $e) {
    api_resposta(['ok' => false, 'erro' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('[reorganizacao] API das etapas (administrador): ' . $e->getMessage());
    api_resposta(['ok' => false, 'erro' => 'Erro ao salvar. Tente novamente.'], 500);
}
