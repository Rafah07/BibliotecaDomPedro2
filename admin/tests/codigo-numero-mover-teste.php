<?php
/**
 * Teste do código BDP só com o número ("12" = BDP-000012) nos campos que pedem código, da troca de
 * estante/prateleira na página do exemplar e de "Mudar estante/prateleira" com vários exemplares
 * selecionados na lista de Exemplares. Banco temporário "bdp_teste_codnum_*", apagado no final.
 * Uso: php admin/tests/codigo-numero-mover-teste.php
 */
use Biblioteca\Services\ExemplarService;
use Biblioteca\Services\OrganizacaoFisicaService;

require __DIR__ . '/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('codnum');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$val = fn (string $sql, array $p = []) => db_query($sql, $p)->fetchColumn();
$senha = 'SenhaCodNum-' . bin2hex(random_bytes(3));
$pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute(['Bia Fictícia', 'bib@teste.br', password_hash($senha, PASSWORD_DEFAULT), 'bibliotecaria']);
$bibId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO livros (titulo) VALUES ('PETER PAN FICTÍCIO')");
$obra = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO livros (titulo) VALUES ('1984 FICTÍCIO')");
$obra1984 = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO exemplares (livro_id, codigo_individual, estado_conservacao, situacao, carimbo_status) VALUES
    (?, 'BDP-000012', 'bom', 'disponivel', 'carimbado'), (?, 'BDP-000120', 'bom', 'disponivel', 'carimbado'), (?, 'BDP-000013', 'bom', 'disponivel', 'carimbado'),
    (?, 'BDP-000014', 'bom', 'disponivel', 'carimbado'), (?, 'BDP-000500', 'bom', 'disponivel', 'carimbado')")->execute([$obra, $obra, $obra, $obra, $obra1984]);
$ids = db_query('SELECT codigo_individual, id FROM exemplares ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$org = new OrganizacaoFisicaService($pdo, new ExemplarService($pdo));
$estA = $org->criarEstante(['identificacao' => 'A', 'prateleiras' => 2], $bibId);
$estB = $org->criarEstante(['identificacao' => 'B', 'prateleiras' => 2], $bibId);
$pratsA = array_map('intval', $pdo->query("SELECT id FROM localizacoes WHERE estante_id = $estA ORDER BY ordem")->fetchAll(PDO::FETCH_COLUMN));
$pratsB = array_map('intval', $pdo->query("SELECT id FROM localizacoes WHERE estante_id = $estB ORDER BY ordem")->fetchAll(PDO::FETCH_COLUMN));
$local = fn (string $codigo) => $val('SELECT localizacao_id FROM exemplares WHERE codigo_individual = ?', [$codigo]);

echo "\n1. Mover exemplar entre estantes só com o número\n";
$mv = $org->moverExemplar('12', $pratsA[0], $bibId, 'teste');
confere('"12" move o BDP-000012 (não o BDP-000120)', (int)$local('BDP-000012') === $pratsA[0] && $local('BDP-000120') === null && $mv['codigo'] === 'BDP-000012', json_encode($mv));
$org->moverExemplar('000013', $pratsA[1], $bibId);
confere('"000013" move o BDP-000013', (int)$local('BDP-000013') === $pratsA[1]);
$recusou = null;
try {
    $org->moverExemplar('0', $pratsA[0], $bibId);
} catch (Biblioteca\Services\AcervoException $e) {
    $recusou = $e->getMessage();
}
confere('"0" é recusado com mensagem clara', $recusou !== null && str_contains($recusou, 'só o número'), (string)$recusou);

$base = teste_servidor($env);
$b = new TesteNavegador($base);
confere('entra no painel', $b->entrar('bib@teste.br', $senha) === 200);
$t = $b->csrf('admin/perfil.php');

echo "\n2. Campos de código nas páginas\n";
[, $h] = $b->ir('admin/conferir-exemplares.php?codigo=12');
confere('Conferir exemplares: "12" abre o BDP-000012', str_contains($h, 'ce-codigo">BDP-000012'));
[$s, $h] = $b->ir('admin/detalhes-exemplar.php?codigo=13');
confere('Ficha do exemplar: "13" abre o BDP-000013', $s === 200 && str_contains($h, '<h1 class="adm-mono">BDP-000013</h1>'));
[$s, , $loc] = $b->ir('admin/organizacao-fisica.php', ['csrf' => $t, 'acao' => 'mover_exemplar', 'codigo' => '14', 'destino_id' => (string)$pratsB[0], 'voltar' => '/admin/organizacao-fisica.php']);
confere('Estantes › Mover exemplar: "14" move o BDP-000014', $s === 303 && (int)$local('BDP-000014') === $pratsB[0], "$s $loc");
confere('a ação recente registra o código completo', $num("SELECT COUNT(*) FROM operacoes WHERE descricao LIKE 'Exemplar BDP-000014 movido%'") === 1);

echo "\n3. Pesquisas livres\n";
[, $h] = $b->ir('admin/exemplares.php?q=12');
$p12 = strpos($h, '>BDP-000012<');
$p120 = strpos($h, '>BDP-000120<');
confere('Exemplares: "12" mostra o BDP-000012 primeiro (e também os que contêm 12)', $p12 !== false && $p120 !== false && $p12 < $p120);
[, $h] = $b->ir('admin/exemplares.php?q=1984');
confere('Exemplares: "1984" continua achando o título 1984', str_contains($h, '>BDP-000500<'));
[, $h] = $b->ir('admin/exemplares.php?q=BDP-12');
confere('Exemplares: "BDP-12" mostra só o BDP-000012', str_contains($h, '>BDP-000012<') && !str_contains($h, '>BDP-000120<'));
[, $h] = $b->ir('admin/livros.php?q=12');
confere('Acervo (Obras): "12" oferece "Ver exemplar" do BDP-000012', str_contains($h, 'detalhes-exemplar.php?id=' . $ids['BDP-000012']));
$sug = json_decode($b->ir('admin/api/acervo/sugestoes.php?q=12')[1], true);
confere('Pesquisa do topo: "12" sugere o BDP-000012 em primeiro', ($sug['sugestoes'][0]['codigo'] ?? '') === 'BDP-000012', json_encode($sug));
$sug = json_decode($b->ir('admin/api/acervo/sugestoes.php?q=' . rawurlencode('bdp-12'))[1], true);
confere('Pesquisa do topo: "bdp-12" também sugere o BDP-000012', ($sug['sugestoes'][0]['codigo'] ?? '') === 'BDP-000012', json_encode($sug));

echo "\n4. Ficha do exemplar: mudar ou definir estante e prateleira\n";
[, $h] = $b->ir('admin/detalhes-exemplar.php?id=' . $ids['BDP-000120']);
confere('sem localização: botão "Definir estante e prateleira" e o formulário já aberto', str_contains($h, 'Definir estante e prateleira') && preg_match('/id="acao-localizacao" open/', $h) === 1 && str_contains($h, 'Ainda sem localização'));
[$s] = $b->ir('admin/detalhes-exemplar.php?id=' . $ids['BDP-000120'], ['csrf' => $t, 'id' => (string)$ids['BDP-000120'], 'acao' => 'transferir', 'localizacao_id' => (string)$pratsB[1], 'motivo' => '']);
confere('definir a localização grava a prateleira', $s === 303 && (int)$local('BDP-000120') === $pratsB[1]);
[, $h] = $b->ir('admin/detalhes-exemplar.php?id=' . $ids['BDP-000120']);
confere('com localização: botão "Mudar estante ou prateleira" com o lugar atual', str_contains($h, 'Mudar estante ou prateleira') && str_contains($h, 'acao=localizacao#acao-localizacao') && preg_match('/id="acao-localizacao" open/', $h) === 0);
[, $h] = $b->ir('admin/detalhes-exemplar.php?id=' . $ids['BDP-000120'] . '&acao=localizacao');
confere('o botão abre o formulário de mudar', preg_match('/id="acao-localizacao" open/', $h) === 1 && str_contains($h, 'Nova estante e prateleira'));
[$s] = $b->ir('admin/detalhes-exemplar.php?id=' . $ids['BDP-000120'], ['csrf' => $t, 'id' => (string)$ids['BDP-000120'], 'acao' => 'transferir', 'localizacao_id' => (string)$pratsA[0], 'motivo' => 'mudou']);
confere('mudar de estante grava a nova prateleira e o histórico', $s === 303 && (int)$local('BDP-000120') === $pratsA[0]
    && $num("SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = ? AND tipo = 'localizacao'", [$ids['BDP-000120']]) === 2);

echo "\n5. Lista de Exemplares: mover vários de uma vez\n";
[, $h] = $b->ir('admin/exemplares.php');
confere('a barra de seleção tem "Mudar estante/prateleira"', str_contains($h, 'Mudar estante/prateleira') && str_contains($h, 'movimentacao-lote.php'));
$voltar = '/admin/exemplares.php?q=PETER';
$sel = [$ids['BDP-000012'], $ids['BDP-000013'], $ids['BDP-000014']];
[$s, $h] = $b->ir('admin/movimentacao-lote.php', ['csrf' => $t, 'acao' => 'previa', 'ids' => $sel, 'origem' => 'selecao', 'voltar' => $voltar]);
confere('os selecionados vão direto para "Escolher o destino"', $s === 200 && str_contains($h, 'Para onde vão os 3 exemplares') && str_contains($h, 'href="' . $voltar . '"'), (string)$s);
preg_match('/name="chave" value="([^"]+)"/', $h, $m);
$chave = $m[1] ?? '';
[$s, $h] = $b->ir('admin/movimentacao-lote.php', ['csrf' => $t, 'acao' => 'revisar', 'ids' => $sel, 'destino_id' => (string)$pratsB[1], 'chave' => $chave, 'voltar' => $voltar]);
confere('revisar mostra o total e o destino', $s === 200 && str_contains($h, 'Confirme a movimentação') && str_contains($h, 'Confirmar movimentação'));
[$s, , $loc] = $b->ir('admin/movimentacao-lote.php', ['csrf' => $t, 'acao' => 'confirmar', 'ids' => $sel, 'destino_id' => (string)$pratsB[1], 'chave' => $chave, 'confirmo' => '1', 'voltar' => $voltar]);
confere('confirmar move os 3 e volta para a lista de Exemplares', $s === 303 && str_contains($loc, $voltar)
    && $num('SELECT COUNT(*) FROM exemplares WHERE localizacao_id = ? AND id IN (' . implode(',', $sel) . ')', [$pratsB[1]]) === 3, "$s $loc");
confere('cada um ganhou uma linha no histórico', $num("SELECT COUNT(*) FROM movimentacoes WHERE tipo = 'localizacao' AND exemplar_id IN (" . implode(',', $sel) . ") AND descricao LIKE '%movimentação em lote%'") === 3);
[$s, , $loc] = $b->ir('admin/movimentacao-lote.php', ['csrf' => $t, 'acao' => 'previa', 'ids' => $sel, 'voltar' => '//fora.example/x']);
confere('endereço de volta de fora do painel é ignorado', $s === 200);

echo "\n6. Pop-up de novidade\n";
[, $h] = $b->ir('admin/index.php');
$visto = fn () => $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'novidade.vista' AND usuario_id = ?", [$bibId]);
foreach (['excluir-de-vez', 'conferir-exemplares'] as $k) {
    $b->ir('admin/novidade.php', ['csrf' => $t, 'novidade' => $k, 'voltar' => '/admin/index.php', 'acao' => 'ok']);
}
[, $h] = $b->ir('admin/index.php');
confere('aparece o aviso da atualização (só o número + mudar estante)', str_contains($h, 'class="adm-novidade"') && str_contains($h, 'só o número') && str_contains($h, 'Mudar estante/prateleira'));
[, $h] = $b->ir('admin/exemplares.php?novidade=codigo-so-numero');
confere('"Mostrar onde fica" destaca a pesquisa dos exemplares com o balão', str_contains($h, 'id="campo-exemplares-pesquisa"') && str_contains($h, 'adm-novidade-balao'));
$b->ir('admin/novidade.php', ['csrf' => $t, 'novidade' => 'codigo-so-numero', 'voltar' => '/admin/index.php', 'acao' => 'ok']);
[, $h] = $b->ir('admin/index.php');
confere('depois do Ok, não aparece mais (pode vir a novidade seguinte)', !str_contains($h, 'só o número') && $visto() === 3);

$log = (string)@file_get_contents(sys_get_temp_dir() . '/bdp-teste-servidor-' . parse_url($base, PHP_URL_PORT) . '.log');
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), mb_substr($log, 0, 400));
teste_resultado();
