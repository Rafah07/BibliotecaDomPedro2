<?php
/**
 * "Finalizar o lote agora": o administrador termina um lote das equipes antes de atingir a quantidade
 * prevista, num banco temporário ("bdp_teste_finalizar_XXXX", apagado no final). Só dados fictícios.
 *
 *   1. Lote com 5 previstos e 2 livros que já passaram por todas as etapas: finaliza e conclui na hora;
 *      o lote permanente acompanha (capacidade 2, encerrado). Nada é apagado.
 *   2. Lote com 4 previstos, 1 livro cadastrado e 1 ainda no levantamento: finaliza sem concluir, não
 *      entram mais livros, os que estão continuam nas etapas e o "Concluir lote" funciona no fim.
 *   3. Recusas: lote sem nenhum livro registrado e lote já concluído.
 *   4. Página: botão "Finalizar com N livro(s)" e o envio pelo formulário.
 *
 * Uso: php modulos/reorganizacao/tests/finalizar-lote-teste.php
 */

use Biblioteca\Services\AcervoException;

require __DIR__ . '/../../../admin/tests/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('finalizar');
$_SERVER['SCRIPT_NAME'] = '/modulos/reorganizacao/tests/finalizar-lote-teste.php';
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
$cddAdm = reorg_registrar_cdd(['id' => $adm, 'nome' => 'Bibliotecária Fictícia', 'perfil' => 'administrador', 'email' => 'adm@teste.br']);
$org = new Biblioteca\Services\OrganizacaoFisicaService($pdo, exemplares_servico());
$est = $org->criarEstante(['identificacao' => 'Z', 'prateleiras' => 2], $adm);
$prat = (int)$val('SELECT id FROM localizacoes WHERE estante_id = ? ORDER BY ordem, id LIMIT 1', [$est]);

$pdo->prepare("INSERT INTO inventarios (titulo, status, iniciado_em, em_andamento_desde, aberto_por, responsavel_id) VALUES ('Inventário Fictício', 'em_andamento', NOW(), NOW(), ?, ?)")->execute([$adm, $adm]);
$invId = (int)$pdo->lastInsertId();
$r = reorg();
$lev = $r->levantamento();
$et = $r->etapas();
$r->iniciarPeriodo(['nome' => 'Reorganização Fictícia', 'inicio' => date('Y-m-d')], $adm, $invId);
$S = [];
foreach (['ana' => ['Ana Fictícia', 'grupo1'], 'caio' => ['Caio Fictício', 'grupo3'], 'duda' => ['Duda Fictícia', 'grupo4']] as $k => [$n, $eq]) {
    $e = $r->entrar($n, '10.0.3.' . (count($S) + 1));
    $s = $r->sessaoPorToken($e['token']);
    $r->escolherEquipe($s, $eq);
    $S[$k] = $r->sessao((int)$s['id']);
}
$novoReg = function (int $lote, string $titulo) use ($lev, $val, $S): int {
    $reg = $lev->novoRegistro($S['ana'], $lote);
    $lev->salvar($S['ana'], (int)$reg['id'], ['titulo' => $titulo, 'autores' => 'SOUZA, Autor Fictício', 'editora' => 'Editora Teste', 'isbn_situacao' => 'nao_encontrado',
        'cdd_situacao' => 'nao_encontrada', 'quantidade' => '1', 'aplicar_todos' => 'regular'], (int)$val('SELECT versao FROM reorg_registros WHERE id = ?', [$reg['id']]));
    return (int)$reg['id'];
};
$cadastrar = function (int $lote, int $reg) use ($lev, $adm, $cddAdm, $S) {
    $lev->encaminhar($lote, $S['ana']);
    $lev->aprovar($adm, $reg, true);
    $lev->cadastrar($adm, $reg, $cddAdm);
};
$terminar = function (int $lote, int $reg) use ($et, $val, $S, $prat) {
    $rex = (int)$val('SELECT id FROM reorg_registro_exemplares WHERE registro_id = ?', [$reg]);
    $et->marcarCarimbado($S['caio'], $rex);
    $et->encaminharG4($lote, $S['caio']);
    $et->colocarNaEstante($S['duda'], $rex, $prat);
};
$equipes = fn (string $nome, int $qtd) => $r->criarLote(['nome' => $nome, 'quantidade' => $qtd, 'responsavel_id' => $adm, 'grupo1' => [$S['ana']['id']],
    'grupo3' => [$S['caio']['id']], 'grupo4' => [$S['duda']['id']]], $adm);

// =====================================================================
echo "\n1. Lote com menos livros que o previsto, todos já nas estantes\n";
$l1 = $equipes('Estante Fictícia 1', 5);
$cad1 = (int)$val('SELECT cadastro_lote_id FROM reorg_lotes WHERE id = ?', [$l1]);
foreach (['Livro Fictício A', 'Livro Fictício B'] as $t) {
    $g = $novoReg($l1, $t);
    $cadastrar($l1, $g);
    $terminar($l1, $g);
}
$imp = $r->impedimentosConclusao($l1);
confere('1. antes: "Concluir lote" travado pelos 3 livros previstos que faltam', count($imp) === 1 && str_contains($imp[0], '3 exemplar(es) previsto(s)') && str_contains($imp[0], 'Finalizar o lote agora'), json_encode($imp));
$exAntes = db_query('SELECT id, codigo_individual, carimbo_status, localizacao_id, situacao FROM exemplares WHERE lote_id = ? ORDER BY id', [$cad1])->fetchAll();
$x = $r->finalizarAntes($l1, $adm, 'a estante tinha só 2 livros');
confere('1. finaliza com os 2 livros e conclui na hora', $x['concluido'] === true && $x['quantidade'] === 2 && $x['de'] === 5 && $val('SELECT status FROM reorg_lotes WHERE id = ?', [$l1]) === 'concluido', json_encode($x));
confere('1. quantidade final 2 (prevista inicial continua 5)', (int)$val('SELECT quantidade_prevista FROM reorg_lotes WHERE id = ?', [$l1]) === 2 && (int)$val('SELECT quantidade_inicial FROM reorg_lotes WHERE id = ?', [$l1]) === 5);
confere('1. lote permanente acompanha: capacidade 2 e encerrado', (int)$val('SELECT capacidade FROM cadastro_lotes WHERE id = ?', [$cad1]) === 2 && $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$cad1]) === 'encerrado', json_encode($x['avisos']));
confere('1. nenhum exemplar mudou', db_query('SELECT id, codigo_individual, carimbo_status, localizacao_id, situacao FROM exemplares WHERE lote_id = ? ORDER BY id', [$cad1])->fetchAll() === $exAntes);
confere('1. histórico guarda quem finalizou, de quanto para quanto e o motivo', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'lote_finalizado_antes' AND administrador_id = ? AND descricao LIKE '%2 de 5%' AND descricao LIKE '%só 2 livros%'", [$l1, $adm]) === 1
    && $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'reorganizacao.lote_finalizar_antes' AND entidade_id = ?", [$l1]) === 1);

// =====================================================================
echo "\n2. Lote finalizado com livros ainda nas etapas\n";
$l2 = $equipes('Estante Fictícia 2', 4);
$cad2 = (int)$val('SELECT cadastro_lote_id FROM reorg_lotes WHERE id = ?', [$l2]);
$gA = $novoReg($l2, 'Livro Fictício C');
$cadastrar($l2, $gA);
$gB = $novoReg($l2, 'Livro Fictício D ainda no levantamento');
$x = $r->finalizarAntes($l2, $adm);
confere('2. finaliza com 2 sem concluir e diz o que falta', $x['concluido'] === false && $x['quantidade'] === 2 && $x['falta'] && $val('SELECT status FROM reorg_lotes WHERE id = ?', [$l2]) !== 'concluido', json_encode($x));
confere('2. a falta não fala mais de livros previstos sem levantamento', !array_filter($x['falta'], fn ($m) => str_contains($m, 'previsto')), json_encode($x['falta']));
confere('2. não entram mais livros no levantamento', str_contains((string)$recusa(fn () => $novoReg($l2, 'Livro Fictício Extra')), 'já foram registrados'));
confere('2. o registro que estava no levantamento continua (nada apagado)', $val('SELECT status FROM reorg_registros WHERE id = ?', [$gB]) === 'rascunho');
confere('2. o lote permanente continua aceitando o cadastro que falta (1 de 2)', $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$cad2]) === 'aberto' && (int)$val('SELECT capacidade FROM cadastro_lotes WHERE id = ?', [$cad2]) === 2);
$cadastrar($l2, $gB);
confere('2. com o último cadastrado, o lote permanente fecha sozinho', $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$cad2]) === 'fechado');
$terminar($l2, $gA);
$terminar($l2, $gB);
confere('2. no fim, nada impede a conclusão', $r->impedimentosConclusao($l2) === [], json_encode($r->impedimentosConclusao($l2)));
$r->concluirLote($l2, $adm);
confere('2. "Concluir lote" funciona e o lote permanente é encerrado', $val('SELECT status FROM reorg_lotes WHERE id = ?', [$l2]) === 'concluido' && $val('SELECT status FROM cadastro_lotes WHERE id = ?', [$cad2]) === 'encerrado');

// =====================================================================
echo "\n3. Recusas\n";
$l3 = $equipes('Estante Fictícia 3', 3);
confere('3. lote sem nenhum livro registrado é recusado (sugere apagar)', str_contains((string)$recusa(fn () => $r->finalizarAntes($l3, $adm)), 'Apagar lote')
    && (int)$val('SELECT quantidade_prevista FROM reorg_lotes WHERE id = ?', [$l3]) === 3);
confere('3. lote já concluído é recusado', str_contains((string)$recusa(fn () => $r->finalizarAntes($l1, $adm)), 'já está concluído'));

// =====================================================================
echo "\n4. Página do lote\n";
$base = teste_servidor($env);
$nav = new TesteNavegador($base);
confere('administrador entra no painel', $nav->entrar('adm@teste.br', $senha) === 200);
$l4 = $equipes('Estante Fictícia 4', 6);
$g4 = $novoReg($l4, 'Livro Fictício E');
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/lote.php?id=' . $l4);
confere('4. a visão geral mostra "Finalizar com 1 livro(s)"', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Finalizar o lote agora') && str_contains($html, 'Finalizar com 1 livro(s)'));
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/lote.php?id=' . $l3);
confere('4. lote sem livros não mostra o botão', $s === 200 && !str_contains($html, 'Finalizar com'));
$tk = preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
[$s] = $nav->ir('modulos/reorganizacao/admin/lote.php?id=' . $l4, ['csrf' => $tk, 'aba' => 'visao', 'acao' => 'finalizar_antes', 'motivo' => 'teste']);
confere('4. o formulário finaliza o lote', $s === 303 && (int)$val('SELECT quantidade_prevista FROM reorg_lotes WHERE id = ?', [$l4]) === 1, "status $s");
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/lote.php?id=' . $l4);
confere('4. depois a página abre e mostra a mensagem', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Lote finalizado com 1 livro(s) (eram previstos 6)'));

[$s, $html] = $nav->ir('admin/inventario-lotes.php?id=' . $invId);
$cad3 = (int)$val('SELECT cadastro_lote_id FROM reorg_lotes WHERE id = ?', [$l3]);
confere('4. lista de lotes do inventário tem atalhos "Finalizar lote" e "Apagar lote" ao lado do nome', $s === 200 && teste_sem_erro_tecnico($html)
    && str_contains($html, e(reorg_url('admin/lote.php?id=' . $l3) . '&aba=visao#finalizar')) && str_contains($html, e(admin_url('lote') . '?id=' . $cad3 . '&apagar=1#apagar')));
$principal = explode('id="lotes-concluidos"', $html)[0];
$grupo = explode('id="lotes-concluidos"', $html)[1] ?? '';
$nomeL1 = e('Estante Fictícia 1');
$nomeL3 = e('Estante Fictícia 3');
confere('4. lote concluído sai da lista principal e fica em "Lotes concluídos"', str_contains($html, 'Lotes concluídos (')
    && !str_contains($principal, $nomeL1) && str_contains($grupo, $nomeL1) && str_contains($principal, $nomeL3) && !str_contains($grupo, $nomeL3));
confere('4. lote concluído não mostra os atalhos', !str_contains($html, e(reorg_url('admin/lote.php?id=' . $l1) . '&aba=visao#finalizar')));
[$s, $html] = $nav->ir('modulos/reorganizacao/admin/lote.php?id=' . $l3);
confere('4. topo do lote tem "Finalizar lote" e "Apagar lote"; quadro com âncora #finalizar', $s === 200 && str_contains($html, '#finalizar') && str_contains($html, 'id="finalizar"') && str_contains($html, 'Apagar lote')
    && str_contains($html, 'Ainda não há livros registrados'));

teste_resultado();
