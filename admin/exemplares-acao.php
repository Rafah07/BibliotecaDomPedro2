<?php
/**
 * Ações rápidas sobre exemplares (POST), usadas pelo resultado do cadastro, pela lista de exemplares e pela
 * página da obra. Carimbo e estante são só acompanhamento: nenhuma destas ações libera ou bloqueia empréstimo.
 *
 *   carimbar / carimbar_todos   marca como carimbado (ids[] ou todos[])
 *   estante / estante_todos     guarda na estante escolhida (localizacao_id)
 *   arquivar / restaurar        arquiva (recusado com empréstimo em aberto) ou restaura
 *   conferir                    marca os selecionados como conferidos (o livro físico confere com o cadastro)
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/acervo-fisico.php';

use Biblioteca\Services\AcervoException;

$usuario = fisico_iniciar('exemplares.gerenciar');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    admin_redirecionar(admin_url('exemplares'));
}
admin_exigir_csrf();

/** Só volta para endereços do próprio painel (evita redirecionamento para fora do site). */
function exemplares_acao_voltar(): string
{
    $v = (string)($_POST['voltar'] ?? '');
    if ($v !== '' && str_starts_with($v, '/') && !str_starts_with($v, '//') && !preg_match('/[\r\n]/', $v)) {
        return $v;
    }
    return admin_url('exemplares');
}

$voltar = exemplares_acao_voltar();
$acao = admin_param($_POST, 'acao');
$todos = str_ends_with($acao, '_todos');
$lista = $todos ? ($_POST['todos'] ?? []) : ($_POST['ids'] ?? []);
$ids = is_array($lista) ? array_values(array_unique(array_filter(array_map('intval', $lista), fn ($i) => $i > 0))) : [];
$servico = exemplares_servico();
$uid = (int)$usuario['id'];

try {
    if (!$ids) {
        throw new AcervoException('Selecione pelo menos um exemplar.');
    }
    switch ($todos ? substr($acao, 0, -6) : $acao) {
        case 'carimbar':
            $marcados = $servico->marcarCarimbado($ids, $uid);
            admin_flash('sucesso', $marcados ? count($marcados) . ' exemplar(es) marcado(s) como carimbado(s).' : 'Os exemplares escolhidos já estavam carimbados.');
            break;
        case 'estante':
            $local = (int)($_POST['localizacao_id'] ?? 0);
            if ($local <= 0) {
                throw new AcervoException('Escolha a estante.');
            }
            $n = 0;
            foreach ($ids as $id) {
                $n += $servico->transferir($id, $local, $uid, 'Colocado na estante') ? 1 : 0;
            }
            admin_flash('sucesso', $n . ' exemplar(es) guardado(s) na estante.');
            break;
        case 'conferir':
            $n = 0;
            foreach ($ids as $id) {
                $servico->conferir($id, $uid, 'Conferido pela lista de exemplares');
                $n++;
            }
            admin_flash('sucesso', $n . ' exemplar(es) marcado(s) como conferido(s).', 'A data e o seu nome ficaram no histórico de cada um.');
            break;
        case 'arquivar':
            $motivo = mb_substr(admin_param($_POST, 'motivo'), 0, 255);
            foreach ($ids as $id) {
                $servico->arquivar($id, $uid, $motivo);
            }
            admin_flash('sucesso', count($ids) . ' exemplar(es) arquivado(s).', 'O código BDP continua reservado e o exemplar pode ser restaurado.');
            break;
        case 'restaurar':
            foreach ($ids as $id) {
                $servico->restaurar($id, $uid);
            }
            admin_flash('sucesso', count($ids) . ' exemplar(es) restaurado(s).');
            break;
        default:
            throw new AcervoException('Ação desconhecida.');
    }
} catch (AcervoException $e) {
    admin_flash('erro', $e->getMessage());
} catch (PDOException $e) {
    error_log('[biblioteca] exemplares-acao: ' . $e->getMessage());
    admin_flash('erro', 'Não foi possível concluir. Tente novamente.');
}
admin_redirecionar($voltar);
