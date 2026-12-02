<?php
/**
 * Apagar um lote já iniciado (migração 260) e apagar um registro do levantamento em QUALQUER etapa,
 * num banco temporário ("bdp_teste_apagar_XXXX", apagado no final). Só dados fictícios.
 *
 *   1. Lote gerenciado em carimbagem é apagado: os exemplares continuam no acervo como estavam
 *      (código, carimbo, estante), ficam fora dos lotes; quem apagou fica no histórico.
 *   2. Recusas: confirmação errada, lote encerrado, lote já apagado; o lote some das listas.
 *   3. O gatilho continua impedindo trocar lote/ordem de um exemplar fora da exclusão.
 *   4. Lote das equipes apagado: registros ainda não cadastrados ficam guardados, equipes encerradas.
 *   5. Registro do levantamento apagado em cada etapa (G1 incompleto de outra pessoa, G2, G3 carimbado,
 *      G4 na estante): deixa de travar o lote, códigos BDP recebem baixa, histórico guarda quem apagou.
 *   6. Páginas: "Apagar este lote" (digitar "Lote 00N") e "Apagar este registro".
 *
 * Uso: php modulos/reorganizacao/tests/apagar-lote-registro-teste.php
 */

use Biblioteca\Repositories\LoteRepository;
use Biblioteca\Services\AcervoException;
use Biblioteca\Services\LoteService;

require __DIR__ . '/../../../admin/tests/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('apagar');
$_SERVER['SCRIPT_NAME'] = '/modulos/reorganizacao/tests/apagar-lote-registro-teste.php';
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
    } catch (AcervoException | RuntimeException | PDOException $e) {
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
$lotes = new LoteService($pdo, $painel);
$repo = new LoteRepository($pdo);
$pdo->exec("INSERT INTO livros (titulo, dados_verificados_em) VALUES ('Obra Fictícia do Lote', NOW())");
$livro = (int)$val("SELECT id FROM livros WHERE titulo = 'Obra Fictícia do Lote'");
$org = new Biblioteca\Services\OrganizacaoFisicaService($pdo, $painel);
$est = $org->criarEstante(['identificacao' => 'Z', 'prateleiras' => 2], $adm);
$prat = array_map('intval', array_column(db_query('SELECT id FROM localizacoes WHERE estante_id = ? ORDER BY ordem, id', [$est])->fetchAll(), 'id'));

confere('0. migração 260 aplicada (exclusão disponível)', $lotes->exclusaoDisponivel());

// =====================================================================
echo "\n1. Apagar um lote gerenciado já iniciado (em carimbagem)\n";
$l1 = $lotes->criar(['capacidade' => 3, 'usuarios' => [$aux, $adm]], $adm);
$lotes->escolherAtivo($l1, $aux);
$ex = [];
foreach ([1, 2, 3] as $_) {
    $ex[] = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $aux)[0];
}
confere('1. lote cheio fechou sozinho', $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$l1]) === 'fechado');
$painel->marcarCarimbado([(int)$ex[0]['id']], $adm);
$painel->transferir((int)$ex[0]['id'], $prat[0], $adm);
confere('1. lote em carimbagem (trabalho já começou)', $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$l1]) === 'em_carimbagem');
$pdo->exec("UPDATE administradores SET lote_ativo_id = $l1 WHERE id = $aux"); // ainda com o lote como ativo
$antes = db_query('SELECT id, codigo_individual, carimbo_status, localizacao_id, livro_id, situacao FROM exemplares WHERE lote_id = ? ORDER BY id', [$l1])->fetchAll();
$previa = $lotes->previaExclusao($l1);
confere('1. prévia conta o que está ligado ao lote', $previa['exemplares'] === 3 && $previa['carimbados'] === 1 && $previa['organizados'] === 1 && $previa['participantes'] === 2, json_encode($previa));
confere('1. confirmação errada é recusada e nada muda', str_contains((string)$recusa(fn () => $lotes->excluir($l1, $adm, 'Lote 999')), 'digite exatamente')
    && $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$l1]) === 'em_carimbagem' && $num('SELECT COUNT(*) FROM exemplares WHERE lote_id = ?', [$l1]) === 3);
$nome = LoteRepository::nome(['numero' => $val('SELECT numero FROM cadastro_lotes WHERE id = ?', [$l1])]);
$lotes->excluir($l1, $adm, '  ' . mb_strtolower($nome) . ' ', 'Lote criado por engano');
$depois = db_query('SELECT id, codigo_individual, carimbo_status, localizacao_id, livro_id, situacao FROM exemplares WHERE id IN (' . implode(',', array_column($ex, 'id')) . ') ORDER BY id')->fetchAll();
confere('1. o lote fica guardado como "apagado", com quem apagou e o motivo', $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$l1]) === 'excluido'
    && (int)$val('SELECT excluido_por FROM cadastro_lotes WHERE id = ?', [$l1]) === $adm && $val('SELECT exclusao_motivo FROM cadastro_lotes WHERE id = ?', [$l1]) === 'Lote criado por engano');
confere('1. exemplares continuam no acervo com o mesmo código, carimbo, estante e obra', $antes === $depois);
confere('1. exemplares ficam fora dos lotes', $num('SELECT COUNT(*) FROM exemplares WHERE id IN (' . implode(',', array_column($ex, 'id')) . ') AND lote_id IS NULL AND lote_ordem IS NULL') === 3);
confere('1. o histórico do lote guarda de onde cada exemplar saiu e quem apagou', $num("SELECT COUNT(*) FROM lote_eventos WHERE lote_id = ? AND tipo = 'exemplar_fora_do_lote'", [$l1]) === 3
    && $num("SELECT COUNT(*) FROM lote_eventos WHERE lote_id = ? AND tipo = 'lote_excluido' AND administrador_id = ?", [$l1, $adm]) === 1
    && $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'lote.excluir' AND entidade_id = ? AND usuario_id = ?", [$l1, $adm]) === 1);
confere('1. ninguém fica trabalhando no lote apagado e os participantes saem', $num('SELECT COUNT(*) FROM administradores WHERE lote_ativo_id = ?', [$l1]) === 0
    && $num('SELECT COUNT(*) FROM cadastro_lote_usuarios WHERE lote_id = ? AND removido_em IS NULL', [$l1]) === 0);
confere('1. exemplar carimbado e na estante (fora do lote) segue disponível', $val('SELECT situacao FROM exemplares WHERE id = ?', [$ex[0]['id']]) === 'disponivel');
$novo = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $aux)[0];
confere('1. o próximo registro de quem estava no lote é feito fora dos lotes', $novo['lote_id'] === null);

// =====================================================================
echo "\n2. Recusas e listas\n";
confere('2. apagar de novo é recusado', str_contains((string)$recusa(fn () => $lotes->excluir($l1, $adm, $nome)), 'já foi apagado'));
confere('2. lote apagado não recebe participantes nem volta a ser escolhido', $recusa(fn () => $lotes->atribuir($l1, [$adm], $adm)) !== null && $recusa(fn () => $lotes->escolherAtivo($l1, $adm)) !== null);
confere('2. o gatilho impede um lote apagado de voltar a uma etapa', str_contains((string)$recusa(fn () => $pdo->exec("UPDATE cadastro_lotes SET status = 'aberto' WHERE id = $l1")), 'não volta'));
confere('2. some de "Meus lotes", dos lotes em andamento e do Histórico', !in_array($l1, array_map('intval', array_column($repo->meusLotes($aux), 'id')), true)
    && !in_array($l1, array_map('intval', array_column($repo->lotesEmAndamento(), 'id')), true) && !in_array($l1, array_map('intval', array_column($repo->historico([])['itens'], 'id')), true));
confere('2. continua acessível pelo filtro "Lote apagado"', in_array($l1, array_map('intval', array_column($repo->historico(['status' => 'excluido'])['itens'], 'id')), true));
// Lote encerrado não pode ser apagado.
$l2 = $lotes->criar(['capacidade' => 1, 'usuarios' => [$adm]], $adm);
$lotes->escolherAtivo($l2, $adm);
$e2 = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $adm)[0];
$painel->marcarCarimbado([(int)$e2['id']], $adm);
$lotes->confirmarCarimbagem($l2, $adm);
$lotes->organizar($l2, [(int)$e2['id']], $prat[1], $adm);
$lotes->encerrar($l2, $adm);
$nome2 = LoteRepository::nome(['numero' => $val('SELECT numero FROM cadastro_lotes WHERE id = ?', [$l2])]);
confere('2. lote encerrado não é apagado', str_contains((string)$recusa(fn () => $lotes->excluir($l2, $adm, $nome2)), 'encerrado') && $val('SELECT lote_id FROM exemplares WHERE id = ?', [$e2['id']]) == $l2);

// =====================================================================
echo "\n3. Gatilho do exemplar continua protegendo lote e ordem\n";
confere('3. trocar o lote de um exemplar fora da exclusão é recusado', str_contains((string)$recusa(fn () => $pdo->exec('UPDATE exemplares SET lote_id = NULL, lote_ordem = NULL WHERE id = ' . (int)$e2['id'])), 'não mudam'));
$pdo->exec('SET @bdp_excluir_lote = ' . (int)$l1);
confere('3. a liberação de um lote não vale para exemplares de outro lote', str_contains((string)$recusa(fn () => $pdo->exec('UPDATE exemplares SET lote_id = NULL, lote_ordem = NULL WHERE id = ' . (int)$e2['id'])), 'não mudam'));
$pdo->exec('SET @bdp_excluir_lote = NULL');

// =====================================================================
echo "\n4. Lote das equipes apagado\n";
$pdo->prepare("INSERT INTO inventarios (titulo, status, iniciado_em, em_andamento_desde, aberto_por, responsavel_id) VALUES ('Inventário Fictício', 'em_andamento', NOW(), NOW(), ?, ?)")->execute([$adm, $adm]);
$invId = (int)$pdo->lastInsertId();
$r = reorg();
$lev = $r->levantamento();
$et = $r->etapas();
$r->iniciarPeriodo(['nome' => 'Reorganização Fictícia', 'inicio' => date('Y-m-d')], $adm, $invId);
$S = [];
foreach (['ana' => ['Ana Fictícia', 'grupo1'], 'bia' => ['Bia Fictícia', 'grupo1'], 'caio' => ['Caio Fictício', 'grupo3'], 'duda' => ['Duda Fictícia', 'grupo4']] as $k => [$n, $eq]) {
    $e = $r->entrar($n, '10.0.2.' . (count($S) + 1));
    $s = $r->sessaoPorToken($e['token']);
    $r->escolherEquipe($s, $eq);
    $S[$k] = $r->sessao((int)$s['id']);
}
$novoReg = function (int $lote, array $sessao, string $titulo, int $qtd = 1) use ($lev, $val): int {
    $reg = $lev->novoRegistro($sessao, $lote);
    $lev->salvar($sessao, (int)$reg['id'], ['titulo' => $titulo, 'autores' => 'SOUZA, Autor Fictício', 'editora' => 'Editora Teste', 'isbn_situacao' => 'nao_encontrado',
        'cdd_situacao' => 'nao_encontrada', 'quantidade' => (string)$qtd, 'aplicar_todos' => 'regular'], (int)$val('SELECT versao FROM reorg_registros WHERE id = ?', [$reg['id']]));
    return (int)$reg['id'];
};
$equipes = fn (string $nomeLote, int $qtd) => $r->criarLote(['nome' => $nomeLote, 'quantidade' => $qtd, 'responsavel_id' => $adm, 'grupo1' => [$S['ana']['id'], $S['bia']['id']],
    'grupo3' => [$S['caio']['id']], 'grupo4' => [$S['duda']['id']]], $adm);
$la = $equipes('Estante Fictícia A', 3);
$cadA = (int)$val('SELECT cadastro_lote_id FROM reorg_lotes WHERE id = ?', [$la]);
$rA1 = $novoReg($la, $S['ana'], 'Livro Fictício Cadastrado', 1);
$lev->encaminhar($la, $S['ana']);
$lev->aprovar($adm, $rA1, true);
$lev->cadastrar($adm, $rA1, $cddAdm);
$rA2 = $novoReg($la, $S['bia'], 'Livro Fictício Ainda no G1', 1);
$exA = (int)$val('SELECT exemplar_id FROM reorg_registro_exemplares WHERE registro_id = ?', [$rA1]);
$nomeA = LoteRepository::nome(['numero' => $val('SELECT numero FROM cadastro_lotes WHERE id = ?', [$cadA])]);
$pdo->beginTransaction();
$lotes->excluir($cadA, $adm, $nomeA, 'Teste');
$mod = modulo_gancho('lote.excluido', $cadA, $adm, 'Teste');
$pdo->commit();
confere('4. o gancho informa os registros guardados (ainda sem código BDP)', ($mod[0]['registros_guardados'] ?? null) === 1, json_encode($mod));
confere('4. o registro do Grupo 1 continua guardado como estava', $val('SELECT status FROM reorg_registros WHERE id = ?', [$rA2]) === 'rascunho' && $val('SELECT titulo FROM reorg_registros WHERE id = ?', [$rA2]) === 'Livro Fictício Ainda no G1');
confere('4. o exemplar já cadastrado ficou no acervo, fora dos lotes', $val('SELECT lote_id FROM exemplares WHERE id = ?', [$exA]) === null && $val('SELECT situacao FROM exemplares WHERE id = ?', [$exA]) !== 'baixado');
confere('4. equipes encerradas e lote das equipes bloqueado', $val('SELECT status FROM reorg_lotes WHERE id = ?', [$la]) === 'concluido'
    && $num('SELECT COUNT(*) FROM reorg_atribuicoes WHERE lote_id = ? AND encerrada_em IS NULL', [$la]) === 0
    && $recusa(fn () => $novoReg($la, $S['ana'], 'Outro', 1)) !== null);
confere('4. histórico das equipes registra quem apagou', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'lote_apagado' AND administrador_id = ?", [$la, $adm]) === 1);
confere('4. o lote some das listas das equipes e não pode ser reaberto', !in_array($la, array_map('intval', array_column($r->lotes(), 'id')), true)
    && !in_array($la, $r->lotesDoInventario($invId), true) && str_contains((string)$recusa(fn () => $r->reabrirLote($la, $adm, 'tentativa')), 'apagado'));

// =====================================================================
echo "\n5. Apagar um registro em qualquer etapa\n";
$lb = $equipes('Estante Fictícia 1B', 6);
$g1 = $novoReg($lb, $S['ana'], 'Livro Fictício G2', 1);
$lev->encaminhar($lb, $S['ana']);                              // G2 (aguardando revisão)
$g3 = $novoReg($lb, $S['ana'], 'Livro Fictício G3', 2);
$g4 = $novoReg($lb, $S['ana'], 'Livro Fictício G4', 1);
$lev->encaminhar($lb, $S['ana']);
foreach ([$g3, $g4] as $id) {
    $lev->aprovar($adm, $id, true);
    $lev->cadastrar($adm, $id, $cddAdm);
}
$xs3 = db_query('SELECT id, exemplar_id FROM reorg_registro_exemplares WHERE registro_id = ? ORDER BY ordem', [$g3])->fetchAll();
$x4 = db_query('SELECT id, exemplar_id FROM reorg_registro_exemplares WHERE registro_id = ?', [$g4])->fetch();
$et->marcarCarimbado($S['caio'], (int)$xs3[0]['id']);
$et->marcarCarimbado($S['caio'], (int)$x4['id']);
$et->encaminharG4($lb, $S['caio']);
$et->colocarNaEstante($S['duda'], (int)$x4['id']);
// Registros em branco do Grupo 1 (como os nº 14 e 27 do print), um deles em edição por outra pessoa.
$vazio1 = (int)$lev->novoRegistro($S['bia'], $lb)['id'];
$vazio2 = (int)$lev->novoRegistro($S['ana'], $lb)['id'];
$c = $r->contadores($lb);
confere('5. antes: registros incompletos aparecem "Em levantamento"', $c['em_levantamento'] >= 2, json_encode($c));

$x = $lev->apagarPeloAdministrador($vazio1, $aux, 'registro em branco');
confere('5. registro em branco de outra pessoa (G1) é apagado por qualquer administrador', $val('SELECT status FROM reorg_registros WHERE id = ?', [$vazio1]) === 'descartado' && $x['baixados'] === []);
$lev->apagarPeloAdministrador($vazio2, $adm);
$c = $r->contadores($lb);
confere('5. depois: os incompletos não contam mais e não travam o avanço', $c['em_levantamento'] === 0, json_encode($c));
$lev->apagarPeloAdministrador($g1, $adm, 'duplicado');
confere('5. registro aguardando revisão (G2) é apagado', $val('SELECT status FROM reorg_registros WHERE id = ?', [$g1]) === 'descartado' && $r->contadores($lb)['aguardando_revisao'] === 0);
$p3 = $lev->previaApagar($g3);
confere('5. prévia do G3 mostra a etapa e os 2 códigos BDP que serão baixados', count($p3['codigos']) === 2 && str_contains($p3['etapa'], 'carimbado'), $p3['etapa']);
$x = $lev->apagarPeloAdministrador($g3, $adm, 'livro de outro lote');
confere('5. registro já cadastrado e carimbado (G3): os 2 exemplares recebem baixa', count($x['baixados']) === 2
    && $num("SELECT COUNT(*) FROM exemplares WHERE id IN (?, ?) AND situacao = 'baixado' AND baixa_tipo = 'outro' AND baixado_por = ?", [$xs3[0]['exemplar_id'], $xs3[1]['exemplar_id'], $adm]) === 2);
confere('5. os exemplares baixados saem da lista do Grupo 3', !array_intersect(array_map('intval', array_column($et->planilhaCarimbacao($lb, 'todos'), 'id')), array_map('intval', array_column($xs3, 'id'))));
$r->registrarPendencia($lb, 'outro', 'Pendência fictícia do registro', 'grupo4', null, $adm, ['registro_id' => $g4]);
$lev->apagarPeloAdministrador($g4, $adm);
confere('5. registro já guardado na estante (G4) é apagado, com baixa e fora da lista do G4', $val('SELECT situacao FROM exemplares WHERE id = ?', [$x4['exemplar_id']]) === 'baixado'
    && !in_array((int)$x4['id'], array_map('intval', array_column($et->exemplaresG4($lb, 'todos'), 'id')), true));
confere('5. pendências do registro apagado são resolvidas', $num("SELECT COUNT(*) FROM reorg_pendencias WHERE registro_id = ? AND status <> 'resolvida'", [$g4]) === 0);
confere('5. apagar de novo é recusado', str_contains((string)$recusa(fn () => $lev->apagarPeloAdministrador($g4, $adm)), 'já foi apagado'));
confere('5. histórico das equipes guarda quem apagou cada registro', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'registro_apagado'", [$lb]) === 5
    && $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'registro_apagado' AND administrador_id = ?", [$lb, $aux]) === 1);
confere('5. as linhas continuam guardadas (filtro "Descartados")', count($lev->registrosDoLote($lb, 'descartados')) === 5);
$c = $r->contadores($lb);
confere('5. o lote fica sem nada travando (só falta o que ainda não foi levantado)', $c['registrados'] === 0 && $c['codigos'] === 0, json_encode($c));

// =====================================================================
echo "\n6. Páginas do painel\n";
$base = teste_servidor($env);
$nav = new TesteNavegador($base);
confere('administrador entra no painel', $nav->entrar('adm@teste.br', $senha) === 200);
$l3 = $lotes->criar(['capacidade' => 5, 'usuarios' => [$adm]], $adm);
$lotes->escolherAtivo($l3, $adm);
$e3 = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $adm)[0];
$nome3 = LoteRepository::nome(['numero' => $val('SELECT numero FROM cadastro_lotes WHERE id = ?', [$l3])]);
[$s, $html] = $nav->ir('admin/lote.php?id=' . $l3 . '&apagar=1');
confere('6. a página do lote mostra "Apagar este lote" com o aviso do que está ligado', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Apagar este lote')
    && str_contains($html, 'continuam no acervo exatamente como estão') && str_contains($html, 'digite <strong>' . $nome3 . '</strong>'));
$tk = preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
[$s, $html] = $nav->ir('admin/lote.php', ['csrf' => $tk, 'id' => (string)$l3, 'acao' => 'excluir', 'confirmacao' => 'apagar', 'motivo' => '']);
confere('6. confirmação errada pela página não apaga', $s === 303 && $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$l3]) === 'aberto');
[$s] = $nav->ir('admin/lote.php', ['csrf' => $tk, 'id' => (string)$l3, 'acao' => 'excluir', 'confirmacao' => $nome3, 'motivo' => 'teste da página']);
confere('6. com a confirmação certa o lote é apagado e o exemplar fica fora dos lotes', $s === 303 && $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$l3]) === 'excluido'
    && $val('SELECT lote_id FROM exemplares WHERE id = ?', [$e3['id']]) === null);
[$s, $html] = $nav->ir('admin/lote.php?id=' . $l3);
confere('6. o lote apagado abre só para consulta, com quem apagou', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Este lote foi apagado') && str_contains($html, 'Bibliotecária Fictícia')
    && !str_contains($html, 'Apagar este lote'));
[$s, $html] = $nav->ir('admin/lotes.php');
confere('6. Histórico de Lotes abre e mostra o contador "Lote apagado"', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Lote apagado'));
[$s, $html] = $nav->ir('admin/lotes.php?status=excluido');
confere('6. filtro "Lote apagado" lista os lotes apagados', $s === 200 && str_contains($html, $nome3));
$lc = $equipes('Estante Fictícia C', 4);
$vazio3 = (int)$lev->novoRegistro($S['bia'], $lc)['id'];
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/lote.php?id=' . $lc . '&aba=g1&f=rascunhos');
confere('6. lista do Grupo 1 mostra o link "Apagar" em cada registro', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'registro.php?id=' . $vazio3) && str_contains($html, 'reorg-apagar-link')
    && str_contains($html, 'Apagar lote'));
$volta = reorg_url('admin/lote.php?id=' . $lc) . '&aba=g1&f=rascunhos';
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/registro.php?id=' . $vazio3 . '&apagar=1&volta=' . rawurlencode($volta));
confere('6. página do registro mostra "Apagar este registro" aberto, com a etapa', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Apagar este registro')
    && str_contains($html, 'Grupo 1 (em levantamento)') && str_contains($html, 'nenhum exemplar do acervo é afetado'));
$tk = preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
[$s] = $nav->ir('modulos/reorganizacao/admin/registro.php?id=' . $vazio3, ['csrf' => $tk, 'acao' => 'apagar', 'volta' => $volta, 'motivo' => 'em branco']);
confere('6. sem marcar a confirmação, não apaga', $s === 303 && $val('SELECT status FROM reorg_registros WHERE id = ?', [$vazio3]) === 'rascunho');
[$s] = $nav->ir('modulos/reorganizacao/admin/registro.php?id=' . $vazio3, ['csrf' => $tk, 'acao' => 'apagar', 'volta' => $volta, 'motivo' => 'em branco', 'confirmo' => '1']);
confere('6. com a confirmação, o registro é apagado pela página', $s === 303 && $val('SELECT status FROM reorg_registros WHERE id = ?', [$vazio3]) === 'descartado');
foreach (['inventario-lotes.php?id=' . $invId, 'inventario-conferencia.php?id=' . $invId, 'planilha-bdp.php?aba=lotes', 'lotes-produtividade.php'] as $p) {
    [$s, $html] = $nav->ir('admin/' . $p);
    confere("6. $p abre com lotes apagados", $s === 200 && teste_sem_erro_tecnico($html), "status $s");
}
foreach (['admin/etapas.php?inventario=' . $invId, 'admin/historico.php?inventario=' . $invId, 'admin/lote.php?id=' . $la] as $p) {
    [$s, $html] = $nav->ir('modulos/reorganizacao/' . $p);
    confere("6. módulo: $p abre", $s === 200 && teste_sem_erro_tecnico($html), "status $s");
}

teste_resultado();
