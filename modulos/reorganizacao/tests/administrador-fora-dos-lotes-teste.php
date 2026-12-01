<?php
/**
 * Administrador trabalhando FORA DOS LOTES (o lote é opcional), num banco temporário
 * ("bdp_teste_foralotes_XXXX", apagado no final). Só dados fictícios.
 *
 *   1. Sem nenhum lote: registrar um ou vários exemplares não cria lote (nem "automático").
 *   2. Com lotes gerenciados em andamento: o administrador sem lote ativo registra fora dos lotes,
 *      com a mesma sequência BDP e as mesmas recusas de duplicidade.
 *   3. Lote ativo continua valendo; "Fora dos lotes" (escolherAtivo(null)) é registrado no histórico.
 *   4. Carimbo e estante pelo painel (fora das equipes) refletem no andamento do lote das equipes.
 *   5. Colaboradores temporários continuam presos às equipes e lotes atribuídos.
 *   6. Páginas: registro sem lote, código do carimbo e "Trabalhar fora dos lotes".
 *
 * Uso: php modulos/reorganizacao/tests/administrador-fora-dos-lotes-teste.php
 */

use Biblioteca\Reorganizacao\Reorganizacao;
use Biblioteca\Services\AcervoException;
use Biblioteca\Services\ExemplarService;
use Biblioteca\Services\LoteService;

require __DIR__ . '/../../../admin/tests/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('foralotes');
$_SERVER['SCRIPT_NAME'] = '/modulos/reorganizacao/tests/administrador-fora-dos-lotes-teste.php';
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

$painel = exemplares_servico();   // o mesmo serviço das páginas do painel (com o aviso para os módulos)
$lotes = new LoteService($pdo);
$pdo->exec("INSERT INTO livros (titulo, dados_verificados_em) VALUES ('Obra Fictícia Avulsa', NOW()), ('Outra Obra Fictícia', NOW())");
$livro = (int)$val("SELECT id FROM livros WHERE titulo = 'Obra Fictícia Avulsa'");
$livro2 = (int)$val("SELECT id FROM livros WHERE titulo = 'Outra Obra Fictícia'");
$org = new Biblioteca\Services\OrganizacaoFisicaService($pdo, $painel);
$est = $org->criarEstante(['identificacao' => 'F', 'prateleiras' => 2], $adm);
$prat = array_map('intval', array_column(db_query('SELECT id FROM localizacoes WHERE estante_id = ? ORDER BY ordem, id', [$est])->fetchAll(), 'id'));

// =====================================================================
echo "\n1. Sem nenhum lote\n";
$um = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $adm)[0];
$varios = $painel->cadastrarEmQuantidade($livro, ['situacao' => 'disponivel'], [[], [], []], $adm, bin2hex(random_bytes(16)));
confere('1. um exemplar registrado sem lote', $um['lote_id'] === null && $val('SELECT lote_id FROM exemplares WHERE id = ?', [$um['id']]) === null);
confere('1. vários exemplares numa operação, sem lote e com códigos seguidos', count($varios) === 3 && !array_filter(array_column($varios, 'lote_id'))
    && count(array_unique(array_merge([$um['codigo']], array_column($varios, 'codigo')))) === 4);
confere('1. nenhum lote foi criado para isso (nem automático)', $num('SELECT COUNT(*) FROM cadastro_lotes') === 0);
confere('1. histórico identifica o administrador e o trabalho fora dos lotes', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'exemplar.cadastrar' AND usuario_id = ? AND JSON_EXTRACT(detalhes, '$.fora_dos_lotes') = true", [$adm]) === 2);

// =====================================================================
echo "\n2. Lotes gerenciados em andamento, administrador fora deles\n";
$l1 = $lotes->criar(['capacidade' => 2, 'usuarios' => [$aux]], $adm);
$fora = $painel->cadastrar($livro2, ['situacao' => 'disponivel'], $adm)[0];
confere('2. sem lote ativo, o registro é feito fora dos lotes (não é recusado)', $fora['lote_id'] === null);
$codigoCarimbo = 'BDP-000500';
$comCodigo = $painel->cadastrarComCodigo($livro2, $codigoCarimbo, ['situacao' => 'disponivel', 'carimbo' => 'carimbado'], $adm);
confere('2. código já escrito no carimbo é atribuído fora dos lotes e o exemplar nasce carimbado', $comCodigo['codigo'] === $codigoCarimbo && $comCodigo['lote_id'] === null
    && $val('SELECT carimbo_status FROM exemplares WHERE id = ?', [$comCodigo['id']]) === 'carimbado');
confere('2. código BDP repetido é recusado (mesma regra de dentro dos lotes)', str_contains((string)$recusa(fn () => $painel->cadastrarComCodigo($livro, $codigoCarimbo, ['situacao' => 'disponivel'], $adm)), 'já pertence'));
$depois = $painel->cadastrar($livro2, ['situacao' => 'disponivel'], $adm)[0];
confere('2. a sequência BDP é a mesma (o código digitado maior avança a numeração)', $depois['codigo'] === 'BDP-000501');
confere('2. nenhum código repetido no banco', !$num('SELECT COUNT(*) FROM (SELECT codigo_individual FROM exemplares GROUP BY codigo_individual HAVING COUNT(*) > 1) x'));
confere('2. o lote gerenciado não recebeu nada do trabalho fora dos lotes', $num('SELECT total FROM cadastro_lotes WHERE id = ?', [$l1]) === 0);

// =====================================================================
echo "\n3. Lote ativo é opcional\n";
$lotes->escolherAtivo($l1, $aux);
$noLote = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $aux)[0];
confere('3. com lote ativo, o exemplar entra no lote (vagas respeitadas)', (int)$noLote['lote_id'] === $l1 && $noLote['lote_ordem'] === 1);
confere('3. participante que não está no lote não registra nele', $recusa(fn () => $lotes->escolherAtivo($l1, $adm)) !== null);
$lotes->escolherAtivo(null, $aux);
$foraAux = $painel->cadastrar($livro, ['situacao' => 'disponivel'], $aux)[0];
confere('3. "Fora dos lotes": o próximo registro fica sem lote', $foraAux['lote_id'] === null && $val('SELECT lote_ativo_id FROM administradores WHERE id = ?', [$aux]) === null);
confere('3. a troca para "Fora dos lotes" fica no histórico', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'lote.fora' AND usuario_id = ? AND entidade_id = ?", [$aux, $l1]) === 1);

// =====================================================================
echo "\n4. Carimbo e estante fora das equipes refletem no lote das equipes\n";
$invId = (function () use ($pdo, $adm): int {
    $pdo->prepare("INSERT INTO inventarios (titulo, status, iniciado_em, em_andamento_desde, aberto_por, responsavel_id) VALUES ('Inventário Fictício', 'em_andamento', NOW(), NOW(), ?, ?)")->execute([$adm, $adm]);
    return (int)$pdo->lastInsertId();
})();
$r = reorg();
$lev = $r->levantamento();
$et = $r->etapas();
$r->iniciarPeriodo(['nome' => 'Reorganização Fictícia', 'inicio' => date('Y-m-d')], $adm, $invId);
$S = [];
foreach (['ana' => ['Ana Fictícia', 'grupo1'], 'caio' => ['Caio Fictício', 'grupo3'], 'duda' => ['Duda Fictícia', 'grupo4'], 'eva' => ['Eva Fictícia', 'grupo4']] as $k => [$nome, $eq]) {
    $e = $r->entrar($nome, '10.0.1.' . (count($S) + 1));
    $s = $r->sessaoPorToken($e['token']);
    $r->escolherEquipe($s, $eq);
    $S[$k] = $r->sessao((int)$s['id']);
}
$lote = $r->criarLote(['nome' => 'Lote Fictício das Equipes', 'quantidade' => 4, 'responsavel_id' => $adm, 'grupo1' => [$S['ana']['id']], 'grupo3' => [$S['caio']['id']], 'grupo4' => [$S['duda']['id']]], $adm);
$reg = $lev->novoRegistro($S['ana'], $lote);
$lev->salvar($S['ana'], (int)$reg['id'], ['titulo' => 'Livro Fictício das Equipes', 'autores' => 'SILVA, Ana Fictícia', 'editora' => 'Editora Teste', 'isbn_situacao' => 'nao_encontrado',
    'cdd_situacao' => 'nao_encontrada', 'quantidade' => '4', 'aplicar_todos' => 'regular'], (int)$val('SELECT versao FROM reorg_registros WHERE id = ?', [$reg['id']]));
$lev->encaminhar($lote, $S['ana']);
$lev->aprovar($adm, (int)$reg['id'], true);
$lev->cadastrar($adm, (int)$reg['id'], $cddAdm);
$x = db_query('SELECT x.id, x.exemplar_id, e.codigo_individual FROM reorg_registro_exemplares x JOIN exemplares e ON e.id = x.exemplar_id WHERE x.lote_id = ? ORDER BY x.id', [$lote])->fetchAll();
confere('4. lote das equipes com 4 exemplares cadastrados pelo Grupo 2', count($x) === 4);
$antes = $r->contadores($lote);

// Grupo 3 carimba o primeiro; o administrador carimba os outros três pela Planilha BDP (fora da equipe).
$et->marcarCarimbado($S['caio'], (int)$x[0]['id']);
$painel->marcarCarimbado([(int)$x[1]['exemplar_id'], (int)$x[2]['exemplar_id'], (int)$x[3]['exemplar_id']], $adm);
$c = $r->contadores($lote);
confere('4. carimbo do administrador aparece no Grupo 3 (nada pendente)', $antes['aguardando_carimbacao'] === 4 && $c['aguardando_carimbacao'] === 0 && $c['carimbados'] === 4, json_encode($c));
confere('4. o Grupo 3 vê quem carimbou (administrador), sem apagar a marcação da equipe', $val('SELECT carimbado_nome FROM reorg_registro_exemplares WHERE id = ?', [$x[1]['id']]) === 'Bibliotecária Fictícia (administrador)'
    && $val('SELECT carimbado_nome FROM reorg_registro_exemplares WHERE id = ?', [$x[0]['id']]) === 'Caio Fictício');
confere('4. histórico do lote registra o administrador responsável', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'carimbacao' AND administrador_id = ?", [$lote, $adm]) === 3);
$painel->marcarCarimbado([(int)$x[1]['exemplar_id']], $adm);
confere('4. repetir o carimbo não duplica nada', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'carimbacao' AND administrador_id = ?", [$lote, $adm]) === 3);

// Desfazer o carimbo pelo painel (antes do encaminhamento) devolve ao Grupo 3.
$painel->voltarAguardandoCarimbo((int)$x[3]['exemplar_id'], $adm, 'marcado por engano');
confere('4. carimbo desfeito pelo administrador volta para o Grupo 3', $r->contadores($lote)['aguardando_carimbacao'] === 1);
$painel->marcarCarimbado([(int)$x[3]['exemplar_id']], $adm);

$et->encaminharG4($lote, $S['caio']);
// Grupo 4 coloca um na estante; o administrador guarda outro pela Movimentação/Detalhes (transferir).
$et->colocarNaEstante($S['duda'], (int)$x[0]['id']);
$painel->transferir((int)$x[1]['exemplar_id'], $prat[0], $adm, 'organização pelo administrador');
$c = $r->contadores($lote);
confere('4. estante definida pelo administrador conta como "Colocado na estante" no Grupo 4', $c['organizados'] === 2 && $c['conferidos'] === 2, json_encode($c));
confere('4. o exemplar sai da lista "Para guardar" do Grupo 4', !in_array((int)$x[1]['id'], array_map('intval', array_column($et->paraGuardar($lote), 'id')), true) && count($et->paraGuardar($lote)) === 2);
confere('4. o exemplar permanente também foi organizado (mesmo banco, mesmas regras)', (int)$val('SELECT localizacao_id FROM exemplares WHERE id = ?', [$x[1]['exemplar_id']]) === $prat[0]
    && $val('SELECT organizado_por FROM exemplares WHERE id = ?', [$x[1]['exemplar_id']]) == $adm);
$painel->transferir((int)$x[1]['exemplar_id'], null, $adm, 'voltou para a triagem');
confere('4. de volta à triagem pelo painel: o "Colocado na estante" é desfeito no lote', $r->contadores($lote)['organizados'] === 1 && count($et->paraGuardar($lote)) === 3);
$painel->transferir((int)$x[1]['exemplar_id'], $prat[1], $adm);
$painel->transferir((int)$x[2]['exemplar_id'], $prat[1], $adm);
$painel->transferir((int)$x[3]['exemplar_id'], $prat[1], $adm);
$c = $r->contadores($lote);
confere('4. com o trabalho do administrador, o lote chega a 100% organizado', $c['organizados'] === 4 && $c['percentual'] === 100, json_encode($c));
confere('4. o administrador é avisado de que a organização terminou', $num("SELECT COUNT(*) FROM reorg_historico WHERE lote_id = ? AND acao = 'etapa_concluida'", [$lote]) >= 2);
confere('4. nenhum lote fictício foi criado', $num('SELECT COUNT(*) FROM cadastro_lotes') === 2);

// =====================================================================
echo "\n5. Colaboradores temporários continuam presos às equipes e lotes atribuídos\n";
confere('5. participante do Grupo 4 sem lote atribuído não mexe no lote', $recusa(fn () => $et->colocarNaEstante($S['eva'], (int)$x[0]['id'])) !== null);
confere('5. participante do Grupo 3 não faz a etapa do Grupo 4', $recusa(fn () => $et->colocarNaEstante($S['caio'], (int)$x[0]['id'])) !== null);
confere('5. participante do Grupo 1 não carimba', $recusa(fn () => $et->marcarCarimbado($S['ana'], (int)$x[0]['id'])) !== null);

// =====================================================================
echo "\n6. Páginas do painel\n";
$base = teste_servidor($env);
$nav = new TesteNavegador($base);
confere('administrador entra no painel', $nav->entrar('adm@teste.br', $senha) === 200);
[$s, $html] = $nav->ir('admin/cadastrar-exemplar.php?livro=' . $livro);
confere('6. registro de exemplar abre sem lote, mostrando "Fora dos lotes"', $s === 200 && teste_sem_erro_tecnico($html) && str_contains($html, 'Fora dos lotes') && str_contains($html, 'O livro já tem código BDP no carimbo'));
$tk = preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
$ch = preg_match('/name="chave" value="([a-f0-9]{32})"/', $html, $m) ? $m[1] : '';
[$s, $html] = $nav->ir('admin/cadastrar-exemplar.php', ['csrf' => $tk, 'livro_id' => (string)$livro, 'chave' => $ch, 'quantidade' => '1', 'situacao' => 'disponivel', 'codigo_modo' => 'carimbo',
    'codigo' => ' bdp-000777 ', 'confirmar' => '1', 'acao' => 'registrar']);
confere('6. código do carimbo pela página: exemplar criado carimbado e sem lote', $s === 303 && $val("SELECT carimbo_status FROM exemplares WHERE codigo_individual = 'BDP-000777'") === 'carimbado'
    && $val("SELECT lote_id FROM exemplares WHERE codigo_individual = 'BDP-000777'") === null, "status $s");
[$s, $html] = $nav->ir('admin/cadastrar-exemplar.php', ['csrf' => $tk, 'livro_id' => (string)$livro, 'chave' => bin2hex(random_bytes(16)), 'quantidade' => '1', 'situacao' => 'disponivel', 'codigo_modo' => 'carimbo',
    'codigo' => 'BDP-000777', 'confirmar' => '1', 'acao' => 'registrar']);
confere('6. o mesmo código de novo é recusado pela página', $s === 200 && str_contains($html, 'já pertence') && $num("SELECT COUNT(*) FROM exemplares WHERE codigo_individual = 'BDP-000777'") === 1);
$nExAntes = $num('SELECT COUNT(*) FROM exemplares');
[$s] = $nav->ir('admin/cadastrar-exemplar.php', ['csrf' => $tk, 'livro_id' => (string)$livro, 'chave' => bin2hex(random_bytes(16)), 'quantidade' => '2', 'situacao' => 'disponivel', 'confirmar' => '1', 'acao' => 'registrar']);
confere('6. vários exemplares pela página, fora dos lotes', $s === 303 && $num('SELECT COUNT(*) FROM exemplares') === $nExAntes + 2 && $num('SELECT COUNT(*) FROM exemplares WHERE lote_id IS NULL AND id > (SELECT MAX(id) - 2 FROM exemplares)') === 2);
$naux = new TesteNavegador($base);
$naux->entrar('aux@teste.br', $senha);
$lotes->escolherAtivo($l1, $aux);
[$s, $html] = $naux->ir('admin/inventario-conferencia.php?id=' . $invId);
confere('6. a conferência oferece "Trabalhar fora dos lotes" a quem tem lote ativo', $s === 200 && str_contains($html, 'Trabalhar fora dos lotes'));
$tk = preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
[$s] = $naux->ir('admin/lotes.php', ['csrf' => $tk, 'acao' => 'ativo', 'lote_id' => '', 'voltar' => 'admin/inventario-conferencia.php?id=' . $invId]);
confere('6. "Trabalhar fora dos lotes" pela página tira o lote ativo', $s === 303 && $val('SELECT lote_ativo_id FROM administradores WHERE id = ?', [$aux]) === null);
foreach (['planilha-bdp.php?aba=lotes', 'planilha-bdp.php', 'inventario-conferencia.php?id=' . $invId, 'exemplares.php', 'movimentacao-lote.php', 'novo-emprestimo.php'] as $p) {
    [$s, $html] = $nav->ir('admin/' . $p);
    confere("6. $p abre sem lote ativo", $s === 200 && teste_sem_erro_tecnico($html), "status $s");
}

teste_resultado();
