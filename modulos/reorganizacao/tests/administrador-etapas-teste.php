<?php
/**
 * Administrador com as funções das quatro equipes pelo painel ("Trabalhar nas etapas"), num banco
 * temporário ("bdp_teste_admetapas_XXXX", apagado no final). Só dados fictícios.
 *
 *   1. Grupo 1: o administrador (sem atribuição nem equipe) cria, salva e encaminha registros, com a
 *      mesma reserva de edição e as mesmas validações dos participantes.
 *   2. Grupo 3: carimba sem reservar; o progresso do lote muda na hora; histórico com o administrador.
 *   3. Grupo 4: coloca na estante (inclusive com a etapa pausada para as equipes), revisa e desfaz o
 *      que um participante marcou, e confirma a conclusão do lote.
 *   4. Restrições: participantes continuam presos às equipes e lotes atribuídos; lote concluído não muda.
 *   5. Páginas e API: aba do inventário, etapas G1 a G4, "Fora dos lotes", API com o CSRF do painel.
 *
 * Uso: php modulos/reorganizacao/tests/administrador-etapas-teste.php
 */

use Biblioteca\Reorganizacao\Reorganizacao;
use Biblioteca\Services\AcervoException;

require __DIR__ . '/../../../admin/tests/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('admetapas');
$_SERVER['SCRIPT_NAME'] = '/modulos/reorganizacao/tests/administrador-etapas-teste.php';
require_once __DIR__ . '/../../../admin/includes/importacao.php';
if (!function_exists('exemplares_servico')) {
    require_once __DIR__ . '/../../../admin/includes/acervo-fisico.php';
}
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/cdd.php';
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$val = fn (string $sql, array $p = []) => db_query($sql, $p)->fetchColumn();
$recusa = function (callable $fn): ?string {
    try {
        $fn();
    } catch (AcervoException | RuntimeException $e) {
        return $e->getMessage();
    }
    return null;
};

$senha = 'SenhaDeTeste123';
$pdo->prepare("INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES ('Bibliotecária Fictícia', 'adm@teste.br', ?, 'administrador')")->execute([password_hash($senha, PASSWORD_DEFAULT)]);
$adm = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES ('Auxiliar Fictício', 'aux@teste.br', ?, 'administrador')")->execute([password_hash($senha, PASSWORD_DEFAULT)]);
$aux = (int)$pdo->lastInsertId();
$cddAdm = reorg_registrar_cdd(['id' => $adm, 'nome' => 'Bibliotecária Fictícia', 'perfil' => 'administrador', 'email' => 'adm@teste.br']);
$painel = exemplares_servico();
$org = new Biblioteca\Services\OrganizacaoFisicaService($pdo, $painel);
$est = $org->criarEstante(['identificacao' => 'E', 'prateleiras' => 2], $adm);
$prat = array_map('intval', array_column(db_query('SELECT id FROM localizacoes WHERE estante_id = ? ORDER BY ordem, id', [$est])->fetchAll(), 'id'));

$pdo->prepare("INSERT INTO inventarios (titulo, status, iniciado_em, em_andamento_desde, aberto_por, responsavel_id) VALUES ('Inventário Fictício', 'em_andamento', NOW(), NOW(), ?, ?)")->execute([$adm, $adm]);
$invId = (int)$pdo->lastInsertId();
$r = reorg();
$lev = $r->levantamento();
$et = $r->etapas();
$periodo = $r->iniciarPeriodo(['nome' => 'Reorganização Fictícia', 'inicio' => date('Y-m-d')], $adm, $invId);
$S = [];
foreach (['ana' => ['Ana Fictícia', 'grupo1'], 'caio' => ['Caio Fictício', 'grupo3'], 'duda' => ['Duda Fictícia', 'grupo4'], 'eva' => ['Eva Fictícia', 'grupo4']] as $k => [$nome, $eq]) {
    $e = $r->entrar($nome, '10.0.2.' . (count($S) + 1));
    $s = $r->sessaoPorToken($e['token']);
    $r->escolherEquipe($s, $eq);
    $S[$k] = $r->sessao((int)$s['id']);
}
$lote = $r->criarLote(['nome' => 'Lote Fictício A', 'quantidade' => 4, 'responsavel_id' => $adm, 'grupo1' => [$S['ana']['id']], 'grupo3' => [$S['caio']['id']], 'grupo4' => [$S['duda']['id']]], $adm);
$usuarioAux = ['id' => $aux, 'nome' => 'Auxiliar Fictício'];
$A1 = Reorganizacao::atorAdministrador($usuarioAux, 'grupo1', $periodo);
$A3 = Reorganizacao::atorAdministrador($usuarioAux, 'grupo3', $periodo);
$A4 = Reorganizacao::atorAdministrador($usuarioAux, 'grupo4', $periodo);
$versao = fn (int $id) => (int)$val('SELECT versao FROM reorg_registros WHERE id = ?', [$id]);
$dados = fn (string $titulo, int $qtd) => ['titulo' => $titulo, 'autores' => 'SILVA, Ana Fictícia', 'editora' => 'Editora Teste', 'isbn_situacao' => 'nao_encontrado',
    'cdd_situacao' => 'nao_encontrada', 'quantidade' => (string)$qtd, 'aplicar_todos' => 'regular'];

// =====================================================================
echo "\n1. Grupo 1 pelo administrador (sem atribuição, sem equipe)\n";
confere('1. o administrador não tem sessão de participante nem atribuição', $num('SELECT COUNT(*) FROM reorg_sessoes') === 4 && $A1['id'] === null && $A1['administrador_id'] === $aux);
$regA = $lev->novoRegistro($A1, $lote);
confere('1. registro criado pelo administrador, reservado para ele', $regA['criado_nome'] === 'Auxiliar Fictício (administrador)' && (int)$regA['editando_admin_id'] === $aux && $regA['editando_sessao_id'] === null);
$lev->salvar($A1, (int)$regA['id'], $dados('Livro Fictício do Administrador', 2), $versao((int)$regA['id']));
confere('1. salvamento grava o administrador como autor da alteração', (int)$val('SELECT atualizado_admin_id FROM reorg_registros WHERE id = ?', [$regA['id']]) === $aux
    && (int)$val('SELECT completo FROM reorg_registros WHERE id = ?', [$regA['id']]) === 1);
$aberto = $lev->abrir((int)$regA['id'], $S['ana']);
confere('1. enquanto o administrador edita, a participante só consulta (mesma reserva)', $aberto['somente_leitura'] && str_contains($aberto['motivo_leitura'], 'Auxiliar Fictício'));
confere('1. validações iguais: quantidade acima do previsto é recusada', str_contains((string)$recusa(fn () => $lev->salvar($A1, (int)$regA['id'], $dados('X', 5), $versao((int)$regA['id']))), 'no máximo'));
$regB = $lev->novoRegistro($S['ana'], $lote);
$lev->salvar($S['ana'], (int)$regB['id'], $dados('Livro Fictício da Ana', 2), $versao((int)$regB['id']));
$x = $lev->encaminhar($lote, $A1);
confere('1. registro aberto por uma participante fica com ela (não é encaminhado por cima)', $x['exemplares'] === 2);
$lev->liberar((int)$regB['id'], $S['ana']);
$x = $lev->encaminhar($lote, $A1);
confere('1. o administrador encaminha os completos (dele e da equipe) à revisão', $x['exemplares'] === 2 && $num("SELECT COUNT(*) FROM reorg_registros WHERE lote_id = ? AND status = 'aguardando_revisao'", [$lote]) === 2);
confere('1. histórico identifica o administrador (registro criado e encaminhamento)', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND administrador_id = ? AND sessao_id IS NULL AND acao IN ('registro_criado', 'encaminhamento_g2')", [$lote, $aux]) === 3);
foreach ([$regA, $regB] as $g) {
    $lev->aprovar($adm, (int)$g['id'], true);
    $lev->cadastrar($adm, (int)$g['id'], $cddAdm);
}
$ex = db_query('SELECT x.id, x.exemplar_id, e.codigo_individual FROM reorg_registro_exemplares x JOIN exemplares e ON e.id = x.exemplar_id WHERE x.lote_id = ? ORDER BY x.id', [$lote])->fetchAll();
confere('1. lote com 4 exemplares cadastrados pelo Grupo 2', count($ex) === 4);

// =====================================================================
echo "\n2. Grupo 3 pelo administrador\n";
confere('2. o administrador não precisa (nem consegue) reservar', str_contains((string)$recusa(fn () => $et->reservar($A3, (int)$ex[0]['id'], 'grupo3')), 'não precisa reservar'));
$antes = $r->contadores($lote)['carimbados'];
$et->marcarCarimbado($A3, (int)$ex[0]['id']);
confere('2. carimbo do administrador atualiza o progresso do lote na hora', $r->contadores($lote)['carimbados'] === $antes + 1);
confere('2. a planilha mostra "(administrador)" e o exemplar permanente fica carimbado', $val('SELECT carimbado_nome FROM reorg_registro_exemplares WHERE id = ?', [$ex[0]['id']]) === 'Auxiliar Fictício (administrador)'
    && $val('SELECT carimbo_status FROM exemplares WHERE id = ?', [$ex[0]['exemplar_id']]) === 'carimbado');
confere('2. histórico do lote e do exemplar com o administrador', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'carimbacao' AND administrador_id = ?", [$lote, $aux]) === 1
    && $num("SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = ? AND responsavel_id = ?", [$ex[0]['exemplar_id'], $aux]) >= 1);
confere('2. marcar de novo é recusado (não duplica)', $recusa(fn () => $et->marcarCarimbado($A3, (int)$ex[0]['id'])) !== null);
$et->reservar($S['caio'], (int)$ex[1]['id'], 'grupo3');
confere('2. livro que está com um participante não é tomado pelo administrador', str_contains((string)$recusa(fn () => $et->marcarCarimbado($A3, (int)$ex[1]['id'])), 'Outra pessoa'));
$et->marcarCarimbado($S['caio'], (int)$ex[1]['id']);
$et->marcarCarimbado($A3, (int)$ex[2]['id']);
$et->marcarCarimbado($A3, (int)$ex[3]['id']);
$x = $et->encaminharG4($lote, $A3);
confere('2. o administrador encaminha os carimbados ao Grupo 4', $x['exemplares'] === 4);

// =====================================================================
echo "\n3. Grupo 4 pelo administrador\n";
$r->pausarEtapa($lote, 'grupo4', $adm, true);
confere('3. etapa pausada: a participante não altera', $recusa(fn () => $et->colocarNaEstante($S['duda'], (int)$ex[0]['id'])) !== null);
$et->colocarNaEstante($A4, (int)$ex[0]['id'], $prat[0]);
confere('3. o administrador continua trabalhando com a etapa pausada para as equipes', $r->contadores($lote)['organizados'] === 1
    && (int)$val('SELECT localizacao_id FROM exemplares WHERE id = ?', [$ex[0]['exemplar_id']]) === $prat[0]);
$r->pausarEtapa($lote, 'grupo4', $adm, false);
$et->colocarNaEstante($S['duda'], (int)$ex[1]['id']);
$et->desfazerEstante($A4, (int)$ex[1]['id']);
confere('3. o administrador revisa e desfaz a marcação da participante', $r->contadores($lote)['organizados'] === 1
    && $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'organizacao_desfeita' AND administrador_id = ?", [$lote, $aux]) === 1);
// Vários de uma vez (seleção na lista): mesma prateleira para todos; os recusados não travam os outros.
confere('3. vários: prateleira inexistente recusa a marcação inteira', $recusa(fn () => $et->colocarVariosNaEstante($A4, [(int)$ex[1]['id']], 999999)) !== null && $r->contadores($lote)['organizados'] === 1);
confere('3. vários: seleção vazia é recusada', $recusa(fn () => $et->colocarVariosNaEstante($A4, [])) !== null);
$v = $et->colocarVariosNaEstante($A4, [(int)$ex[0]['id'], (int)$ex[1]['id'], (int)$ex[2]['id'], (int)$ex[3]['id'], (int)$ex[3]['id'], 999999], $prat[1]);
confere('3. vários: 3 colocados, o já colocado e o inexistente voltam como erro', count($v['codigos']) === 3 && count($v['erros']) === 2
    && str_contains($v['erros'][0]['erro'], 'já foi colocado'), json_encode($v, JSON_UNESCAPED_UNICODE));
confere('3. vários: todos na prateleira escolhida, com usuário e hora', $num('SELECT COUNT(*) FROM exemplares WHERE localizacao_id = ? AND id IN (?, ?, ?)', [$prat[1], $ex[1]['exemplar_id'], $ex[2]['exemplar_id'], $ex[3]['exemplar_id']]) === 3
    && $num("SELECT COUNT(*) FROM reorg_registro_exemplares WHERE id IN (?, ?, ?) AND organizado_em IS NOT NULL AND organizado_nome = 'Auxiliar Fictício (administrador)'", [$ex[1]['id'], $ex[2]['id'], $ex[3]['id']]) === 3);
confere('3. vários: um registro no histórico para cada livro', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'organizacao' AND administrador_id = ?", [$lote, $aux]) >= 4);
$et->desfazerEstante($A4, (int)$ex[2]['id']);
confere('3. vários: cada livro continua com o seu Desfazer (volta para a localização anterior)', $r->contadores($lote)['organizados'] === 3
    && $val('SELECT localizacao_id FROM exemplares WHERE id = ?', [$ex[2]['exemplar_id']]) !== (string)$prat[1]);
$v = $et->colocarVariosNaEstante($A4, [(int)$ex[2]['id']], $prat[1]);
confere('3. vários: o desfeito pode ser marcado de novo', count($v['codigos']) === 1 && !$v['erros']);
$c = $r->contadores($lote);
confere('3. com o administrador, o lote chega a 100% organizado', $c['organizados'] === 4 && $c['percentual'] === 100, json_encode($c));
confere('3. "Colocado na estante" com o nome do administrador', $num("SELECT COUNT(*) FROM reorg_registro_exemplares WHERE lote_id = ? AND organizado_nome = 'Auxiliar Fictício (administrador)' AND organizado_sessao_id IS NULL", [$lote]) === 4);
$pend = $r->registrarPendencia($lote, 'outro', 'Conferir lombada', 'grupo4', $A4, $aux, ['registro_exemplar_id' => (int)$ex[2]['id']]);
confere('3. o administrador registra pendência como membro da etapa', (int)$val('SELECT administrador_id FROM reorg_pendencias WHERE id = ?', [$pend]) === $aux);
$r->atualizarPendencia($pend, 'resolvida', $aux, 'Conferido');
$r->concluirLote($lote, $aux);
confere('3. o administrador confirma a conclusão do lote', $val('SELECT status FROM reorg_lotes WHERE id = ?', [$lote]) === 'concluido');

// =====================================================================
echo "\n4. Restrições preservadas\n";
$lote2 = $r->criarLote(['nome' => 'Lote Fictício B', 'quantidade' => 1, 'responsavel_id' => $adm], $adm);
confere('4. lote concluído não muda nem pelo administrador', str_contains((string)$recusa(fn () => $et->desfazerEstante($A4, (int)$ex[0]['id'])), 'concluído'));
confere('4. participante do Grupo 4 sem lote atribuído continua recusado', $recusa(fn () => $lev->novoRegistro($S['eva'], $lote2)) !== null);
confere('4. participante do Grupo 1 não trabalha num lote que não é dele', $recusa(fn () => $lev->novoRegistro($S['ana'], $lote2)) !== null);
confere('4. participante não vira administrador por um campo no pedido', !Reorganizacao::ehAdministrador($S['ana']));

// =====================================================================
echo "\n5. Páginas e API do painel\n";
$base = teste_servidor($env);
$nav = new TesteNavegador($base);
confere('auxiliar (administrador não responsável) entra no painel', $nav->entrar('aux@teste.br', $senha) === 200);
[$s, $html] = $nav->ir('admin/inventario-detalhes.php?id=' . $invId);
confere('5. aba "Trabalhar nas etapas" no inventário', $s === 200 && str_contains($html, 'Trabalhar nas etapas') && str_contains($html, 'admin/etapas.php?inventario=' . $invId));
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?inventario=' . $invId . '&etapa=grupo1&lote=' . $lote2);
confere('5. G1 abre a área de trabalho do levantamento no painel', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'data-reorg-equipe') && str_contains($html, 'Novo registro'), "status $s");
$csrf = preg_match('/data-csrf="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
$api = fn (string $eq, array $p, ?string $tk = null) => $nav->ir('modulos/reorganizacao/admin/etapas-api.php?equipe=' . $eq, $p + ['csrf' => $tk ?? $csrf]);
[$s, $json] = $api('grupo1', ['acao' => 'novo', 'lote' => (string)$lote2]);
$j = json_decode($json, true);
confere('5. API: novo registro do Grupo 1 pelo administrador', $s === 200 && !empty($j['ok']) && str_contains($j['url'], 'etapas.php?etapa=grupo1&lote=' . $lote2), $json);
$regId = (int)($j['id'] ?? 0);
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?lote=' . $lote2 . '&reg=' . $regId);
confere('5. o registro abre no formulário do Grupo 1 (etapa lembrada)', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'data-reorg-form') && str_contains($html, 'Confirmar e avançar') && !str_contains($html, 'data-reorg-pausar-barra'));
[$s, $json] = $api('grupo1', ['acao' => 'salvar', 'id' => (string)$regId, 'versao' => (string)$versao($regId)] + $dados('Livro Fictício pela Página', 1));
confere('5. API: salvamento automático do Grupo 1', $s === 200 && !empty(json_decode($json, true)['completo']), $json);
[$s, $json] = $api('grupo1', ['acao' => 'encaminhar_g2', 'lote' => (string)$lote2]);
confere('5. API: encaminhar à revisão', $s === 200 && (json_decode($json, true)['exemplares'] ?? 0) === 1, $json);
[$s, $json] = $api('grupo1', ['acao' => 'sinal']);
confere('5. API: o administrador não tem sinal de participante (responde sem sessão)', $s === 200 && json_decode($json, true)['ok'] === true && $num('SELECT COUNT(*) FROM reorg_sessoes') === 4);
[$s] = $api('grupo3', ['acao' => 'carimbar', 'id' => '1'], 'token-errado');
confere('5. API recusa sem o CSRF do painel', $s === 419);
[$s] = (new TesteNavegador($base))->ir('modulos/reorganizacao/admin/etapas-api.php?equipe=grupo3', ['acao' => 'carimbar', 'id' => '1']);
confere('5. API recusa sem login do painel (nada é feito)', in_array($s, [302, 401, 403, 419], true), "status $s");
[$s] = $api('grupo2', ['acao' => 'carimbar', 'id' => '1']);
confere('5. API só aceita as etapas das equipes (G1, G3, G4)', $s === 422);
$lev->aprovar($adm, $regId, true);
$lev->cadastrar($adm, $regId, $cddAdm);
$rex = (int)$val('SELECT id FROM reorg_registro_exemplares WHERE lote_id = ? AND exemplar_id IS NOT NULL', [$lote2]);
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?etapa=grupo3&lote=' . $lote2);
confere('5. G3: planilha de carimbação com "Carimbado" e sem "Estou com este"', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'data-reorg-carimbar="' . $rex . '"') && !str_contains($html, 'data-reorg-reservar'));
confere('5. G3: caixinhas, "selecionar todos" e "Marcar selecionados como carimbados"; ações logo depois do código', str_contains($html, 'data-reorg-sel value="' . $rex . '"') && str_contains($html, 'data-reorg-sel-todos')
    && str_contains($html, 'data-reorg-carimbar-varios') && str_contains($html, 'reorg-planilha--compacta') && strpos($html, '<th>Ações</th>') < strpos($html, '<th>Título</th>'));
[$s, $json] = $api('grupo3', ['acao' => 'carimbar_lote', 'ids' => [(string)$rex, '999999']]);
$j = json_decode($json, true);
confere('5. API: vários carimbados de uma vez (o que não existe volta como erro, o resto é marcado)', $s === 200 && !empty($j['ok']) && count($j['codigos'] ?? []) === 1 && count($j['erros'] ?? []) === 1
    && $val('SELECT carimbo_status FROM exemplares WHERE id = (SELECT exemplar_id FROM reorg_registro_exemplares WHERE id = ?)', [$rex]) === 'carimbado', $json);
[$s, $json] = $api('grupo3', ['acao' => 'carimbar_lote', 'ids' => [(string)$rex]]);
$j = json_decode($json, true);
confere('5. API: carimbar de novo o mesmo livro não duplica (volta "já foi marcado")', $s === 200 && count($j['codigos'] ?? []) === 0 && str_contains($j['erros'][0]['erro'] ?? '', 'já foi marcado')
    && $num("SELECT COUNT(*) FROM reorg_historico WHERE acao = 'carimbacao' AND lote_id = ?", [$lote2]) === 1, $json);
[$s, $json] = $api('grupo3', ['acao' => 'carimbar_lote', 'ids' => []]);
confere('5. API: sem nada selecionado é recusado', $s === 422, "status $s");
[$s, $json] = $api('grupo3', ['acao' => 'encaminhar_g4', 'lote' => (string)$lote2]);
confere('5. API: encaminhar ao Grupo 4', $s === 200 && (json_decode($json, true)['exemplares'] ?? 0) === 1, $json);
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?etapa=grupo4&lote=' . $lote2);
confere('5. G4: lista com "Colocado na estante"', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'data-reorg-estante="' . $rex . '"'));
confere('5. G4: caixinhas de seleção, "selecionar todos" e escolha de estante/prateleira para vários', str_contains($html, 'data-reorg-sel value="' . $rex . '"') && str_contains($html, 'data-reorg-sel-todos')
    && str_contains($html, 'data-reorg-estante-varios') && str_contains($html, 'data-reorg-lote-prateleira') && str_contains($html, '<optgroup'));
[$s, $json] = $api('grupo4', ['acao' => 'estante', 'id' => (string)$rex, 'localizacao_id' => (string)$prat[0]]);
confere('5. API: colocado na estante, progresso do lote em 100%', $s === 200 && $r->contadores($lote2)['organizados'] === 1, $json);
[$s, $json] = $api('grupo4', ['acao' => 'desfazer_estante', 'id' => (string)$rex]);
[$s, $json] = $api('grupo4', ['acao' => 'estante_lote', 'ids' => [(string)$rex], 'localizacao_id' => (string)$prat[1]]);
$j = json_decode($json, true);
confere('5. API: "Colocar selecionados na estante" (vários de uma vez)', $s === 200 && !empty($j['ok']) && count($j['codigos'] ?? []) === 1 && $r->contadores($lote2)['organizados'] === 1
    && (int)$val('SELECT localizacao_id FROM exemplares WHERE id = (SELECT exemplar_id FROM reorg_registro_exemplares WHERE id = ?)', [$rex]) === $prat[1], $json);
confere('5. histórico das ações pela página com o administrador', $num('SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND administrador_id = ? AND sessao_id IS NULL', [$lote2, $aux]) >= 4);
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?etapa=grupo2&lote=' . $lote2);
confere('5. G2: leva à revisão do lote', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Abrir a revisão do lote'));
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?etapa=grupo3&lote=fora');
confere('5. "Fora dos lotes": atalhos para as páginas permanentes (Planilha BDP)', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'admin/planilha-bdp.php') && str_contains($html, 'fora dos lotes'));
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/etapas.php?etapa=grupo4&lote=' . $lote);
confere('5. lote concluído abre só para consulta', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Lote concluído'));
$S2 = new TesteNavegador($base);
[$s, $html] = $S2->ir('modulos/reorganizacao/admin/etapas.php');
confere('5. sem login do painel, a página não abre', $s !== 200 || !str_contains($html, 'Trabalhar nas etapas'));

teste_resultado();
