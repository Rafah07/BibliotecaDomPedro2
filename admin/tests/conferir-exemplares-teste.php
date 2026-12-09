<?php
/**
 * Teste da separação obra × exemplar: aba "Conferir exemplares" (um por vez, ajustes, Pular, conferir vários
 * pela lista), abas iguais no Acervo e pesquisa por código BDP com "Ver exemplar" e "Ver obra".
 * Banco temporário "bdp_teste_confex_*", apagado no final. Uso: php admin/tests/conferir-exemplares-teste.php
 */
require __DIR__ . '/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('confex');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'SenhaConfEx-' . bin2hex(random_bytes(3));
$pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute(['Bia Fictícia', 'bib@teste.br', password_hash($senha, PASSWORD_DEFAULT), 'bibliotecaria']);
$bibId = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO livros (titulo) VALUES ('DOM CASMURRO FICTÍCIO')");
$obra = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO exemplares (livro_id, codigo_individual, estado_conservacao, situacao, carimbo_status) VALUES
    (?, 'BDP-000101', 'bom', 'disponivel', 'aguardando'), (?, 'BDP-000102', 'bom', 'disponivel', 'carimbado'), (?, 'BDP-000103', 'regular', 'disponivel', 'carimbado')")->execute([$obra, $obra, $obra]);
$ids = db_query('SELECT codigo_individual, id FROM exemplares ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->exec("INSERT INTO localizacoes (setor, estante, prateleira) VALUES ('GERAL', '3', '1')");
$local = (int)$pdo->lastInsertId();

$base = teste_servidor($env);
$b = new TesteNavegador($base);
confere('entra no painel', $b->entrar('bib@teste.br', $senha) === 200);
$t = $b->csrf('admin/perfil.php');

echo "\n1. Abas do Acervo e página de conferência\n";
foreach (['admin/livros.php', 'admin/exemplares.php', 'admin/conferir-exemplares.php'] as $p) {
    [$s, $h] = $b->ir($p);
    confere("$p tem as mesmas abas (Obras, Exemplares, Conferir exemplares)", $s === 200 && str_contains($h, '> Obras</a>') && str_contains($h, '> Exemplares') && str_contains($h, 'conferir-exemplares.php'));
}
[, $h] = $b->ir('admin/conferir-exemplares.php');
confere('mostra o primeiro não conferido (BDP-000101) e o andamento 0 de 3', str_contains($h, 'BDP-000101') && str_contains($h, '0 de 3 exemplares conferidos') && str_contains($h, 'Confere — salvar e ir para o próximo'));
confere('tem "Ver exemplar" e "Ver obra"', str_contains($h, 'detalhes-exemplar.php?id=' . $ids['BDP-000101']) && str_contains($h, 'detalhes-livro.php?id=' . $obra));

echo "\n2. Conferir com ajustes\n";
[$s, , $loc] = $b->ir('admin/conferir-exemplares.php', ['csrf' => $t, 'id' => (string)$ids['BDP-000101'], 'estado_conservacao' => 'regular', 'localizacao_id' => (string)$local, 'carimbado' => '1', 'observacao' => 'etiqueta descolando']);
$e = db_query('SELECT * FROM exemplares WHERE id = ?', [$ids['BDP-000101']])->fetch();
confere('"Confere" grava a data e vai para o próximo', $s === 303 && $e['conferido_em'] !== null && str_contains($loc, 'depois=BDP-000101'), "$s $loc");
confere('os ajustes foram salvos (conservação, estante, carimbo)', $e['estado_conservacao'] === 'regular' && (int)$e['localizacao_id'] === $local && $e['carimbo_status'] === 'carimbado');
confere('o histórico registra quem conferiu e a observação', $num("SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = ? AND descricao LIKE 'Exemplar conferido%etiqueta descolando' AND responsavel_id = ?", [$ids['BDP-000101'], $bibId]) === 1);
[, $h] = $b->ir('admin/' . preg_replace('#^.*?admin/#', '', $loc));
confere('o próximo é o BDP-000102, 1 de 3 conferidos', str_contains($h, 'id="ce-codigo" class="adm-mono ce-codigo">BDP-000102') && str_contains($h, '1 de 3 exemplares conferidos'));
[, $h] = $b->ir('admin/conferir-exemplares.php?depois=BDP-000102');
confere('"Pular" mostra o seguinte (BDP-000103)', str_contains($h, 'ce-codigo">BDP-000103'));
[, $h] = $b->ir('admin/conferir-exemplares.php?codigo=bdp+000101');
confere('digitar o código do livro em mãos abre esse exemplar (mesmo já conferido)', str_contains($h, 'ce-codigo">BDP-000101') && str_contains($h, 'Conferido em'));
[, $h] = $b->ir('admin/conferir-exemplares.php?codigo=BDP-009999');
confere('código sem cadastro avisa', str_contains($h, 'Código não encontrado'));
[, $h] = $b->ir('admin/conferir-exemplares.php?localizacao=' . $local);
confere('filtro "Só da estante": 1 de 1 conferido, nada pendente', str_contains($h, '1 de 1 exemplares conferidos') && str_contains($h, 'já foram conferidos'));

echo "\n3. Lista de exemplares\n";
[, $h] = $b->ir('admin/exemplares.php?conferencia=nunca');
confere('filtro Conferência: só os não conferidos', !str_contains($h, '>BDP-000101<') && str_contains($h, '>BDP-000102<') && str_contains($h, 'Marcar como conferidos'));
[$s] = $b->ir('admin/exemplares-acao.php', ['csrf' => $t, 'acao' => 'conferir', 'ids' => [$ids['BDP-000102'], $ids['BDP-000103']], 'voltar' => '/admin/exemplares.php']);
confere('"Marcar como conferidos" na lista confere vários', $s === 303 && $num('SELECT COUNT(*) FROM exemplares WHERE conferido_em IS NOT NULL') === 3);
[, $h] = $b->ir('admin/conferir-exemplares.php');
confere('com tudo conferido, a página avisa', str_contains($h, 'Todos os exemplares já foram conferidos'));

echo "\n4. Pesquisa por código BDP: ver obra ou exemplar\n";
[, $j] = $b->ir('admin/api/acervo/sugestoes.php?id=0&q=BDP-000102');
$sug = json_decode($j, true)['sugestoes'][0] ?? [];
confere('a sugestão do código traz o exemplar e a obra', ($sug['tipo'] ?? '') === 'exemplar' && ($sug['exemplar_id'] ?? 0) === $ids['BDP-000102'] && ($sug['livro_id'] ?? 0) === $obra, $j);
[, $h] = $b->ir('admin/index.php');
confere('a pesquisa do topo sabe abrir o exemplar', str_contains($h, 'data-sugestoes-exemplar=') && str_contains($h, 'código BDP...'));
[, $h] = $b->ir('admin/livros.php?q=bdp-000102');
confere('pesquisar o código no Acervo mostra "Ver exemplar" e "Ver obra"', str_contains($h, 'Código BDP encontrado') && str_contains($h, 'detalhes-exemplar.php?id=' . $ids['BDP-000102']) && str_contains($h, '> Ver obra</a>'));
[, $h] = $b->ir('admin/detalhes-exemplar.php?id=' . $ids['BDP-000102']);
confere('a ficha do exemplar diz que é exemplar físico e tem "Ver obra"', str_contains($h, 'Ficha do exemplar físico') && str_contains($h, 'Ver obra'));
[, $h] = $b->ir('admin/detalhes-livro.php?id=' . $obra);
confere('a ficha da obra diz que é a obra', str_contains($h, 'Obra · registro bibliográfico'));

$log = (string)@file_get_contents(sys_get_temp_dir() . '/bdp-teste-servidor-' . parse_url($base, PHP_URL_PORT) . '.log');
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), mb_substr($log, 0, 600));
teste_resultado();
