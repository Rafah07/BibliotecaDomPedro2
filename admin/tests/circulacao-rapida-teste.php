<?php
/**
 * Teste do Empréstimo rápido (matrícula + código BDP), da Devolução rápida (só o código) e do
 * Resumo do dia no Início (devolvem hoje, atrasados, empréstimos/devoluções de hoje e da semana,
 * com os links para as listas filtradas). Banco temporário "bdp_teste_rapido_*", apagado no final.
 * Só dados fictícios. Uso: php admin/tests/circulacao-rapida-teste.php
 */
require __DIR__ . '/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('rapido');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'SenhaRapido-' . bin2hex(random_bytes(3));
$contas = [];
foreach ([['Bia Fictícia', 'bib@teste.br', 'bibliotecaria']] as [$n, $em, $p]) {
    $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute([$n, $em, password_hash($senha, PASSWORD_DEFAULT), $p]);
    $contas[$p] = (int)$pdo->lastInsertId();
}
$pdo->exec("INSERT INTO livros (titulo) VALUES ('DOM CASMURRO FICTÍCIO')");
$obra = (int)$pdo->lastInsertId();
$ins = $pdo->prepare("INSERT INTO exemplares (livro_id, codigo_individual, estado_conservacao, situacao) VALUES (?, ?, 'bom', ?)");
foreach (['BDP-000012' => 'disponivel', 'BDP-000120' => 'disponivel', 'BDP-000013' => 'disponivel', 'BDP-000014' => 'manutencao', 'BDP-000015' => 'emprestado', 'BDP-000016' => 'emprestado'] as $c => $s) {
    $ins->execute([$obra, $c, $s]);
}
$ex = db_query('SELECT codigo_individual, id FROM exemplares')->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->exec("INSERT INTO alunos (nome, matricula, turma, ativo) VALUES ('Ana Souza Fictícia', '2026001', '2ºB', 1), ('Bruno Inativo Fictício', '2026002', '3ºA', 0), ('Carla Dias Fictícia', '2026003', '1ºC', 1)");
$al = db_query('SELECT matricula, id FROM alunos')->fetchAll(PDO::FETCH_KEY_PAIR);
$regras = Biblioteca\Support\RegrasCirculacao::doAmbiente('config_valor');
$hoje = $regras->hoje();
$agora = $regras->agora()->format('Y-m-d H:i:s');
$antes = fn (int $dias) => (new DateTimeImmutable($hoje))->modify("-$dias days")->format('Y-m-d');
// BDP-000015: vence hoje (Carla). BDP-000016: atrasado há 3 dias (Carla).
$m = $pdo->prepare('INSERT INTO emprestimos (exemplar_id, aluno_id, data_emprestimo, data_prevista, emprestado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?)');
$m->execute([$ex['BDP-000015'], $al['2026003'], $antes(14) . ' 10:00:00', $hoje, $contas['bibliotecaria'], $agora]);
$m->execute([$ex['BDP-000016'], $al['2026003'], $antes(20) . ' 10:00:00', $antes(3), $contas['bibliotecaria'], $agora]);
$empAtrasado = (int)$pdo->lastInsertId();

$base = teste_servidor($env);
$b = new TesteNavegador($base);
confere('entra no painel', $b->entrar('bib@teste.br', $senha) === 200);

echo "\n1. Atalhos\n";
[, $h] = $b->ir('admin/index.php');
confere('Início tem o botão Empréstimo rápido', str_contains($h, 'emprestimo-rapido.php') && str_contains($h, 'Empréstimo rápido'));
confere('Início tem o botão Devolução rápida', str_contains($h, 'devolucao-rapida.php'));
confere('menu lateral tem Empréstimo rápido e Devolução rápida', substr_count($h, 'adm-nav__label">Empréstimo rápido') === 1 && substr_count($h, 'adm-nav__label">Devolução rápida') === 1);
confere('barra do celular leva ao Empréstimo rápido', (bool)preg_match('/adm-nav-movel__item[^"]*" href="[^"]*emprestimo-rapido\.php"/', $h));

echo "\n2. Resumo do dia\n";
confere('quadro Resumo do dia aparece', str_contains($h, 'id="resumo-do-dia"'));
$valor = function (string $html, string $rotulo): ?int {
    return preg_match('/adm-mini__value">(\d+)<\/span>\s*<span class="adm-mini__title">' . preg_quote($rotulo, '/') . '</u', $html, $mm) ? (int)$mm[1] : null;
};
confere('1 livro devolve hoje', $valor($h, 'livro devolve hoje') === 1);
confere('1 empréstimo atrasado', $valor($h, 'empréstimo atrasado') === 1);
confere('0 empréstimos hoje (antes)', $valor($h, 'empréstimos hoje') === 0);
confere('link "devolvem hoje" filtra a lista pela devolução prevista', str_contains($h, 'emprestimos.php?situacao=ativos&amp;vence=' . $hoje));
[, $l] = $b->ir('admin/emprestimos.php?situacao=ativos&vence=' . $hoje);
confere('lista filtrada mostra só o que vence hoje', str_contains($l, 'BDP-000015') && !str_contains($l, 'BDP-000016') && str_contains($l, 'devolução prevista para hoje'));

echo "\n3. Empréstimo rápido: conferência\n";
[$s, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=2026001&codigo=12');
confere('"12" confere o BDP-000012 com o nome do aluno e o prazo', $s === 200 && str_contains($h, 'Ana Souza Fictícia') && str_contains($h, 'BDP-000012') && !str_contains($h, 'BDP-000120') && str_contains($h, 'Devolver até') && str_contains($h, 'Confirmar empréstimo'));
confere('a conferência não grava nada', $num('SELECT COUNT(*) FROM emprestimos') === 2);
[, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=999999&codigo=12');
confere('matrícula inexistente: aviso e link para pesquisar', str_contains($h, 'Nenhum aluno com a matrícula 999999.') && str_contains($h, 'Pesquisar o aluno') && !str_contains($h, 'Confirmar empréstimo'));
[, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=2026002&codigo=12');
confere('aluno inativo não pode', str_contains($h, 'está inativo') && !str_contains($h, 'Confirmar empréstimo'));
[, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=2026001&codigo=14');
confere('exemplar em manutenção não pode', str_contains($h, 'BDP-000014 não pode ser emprestado.') && !str_contains($h, 'Confirmar empréstimo'));
[, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=2026001&codigo=15');
confere('exemplar emprestado oferece registrar a devolução', str_contains($h, 'já está emprestado') && str_contains($h, 'O livro voltou? Registrar a devolução'));
[, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=2026001&codigo=999');
confere('código inexistente avisado', str_contains($h, 'O código BDP-000999 não existe.'));
[, $h] = $b->ir('admin/emprestimo-rapido.php?matricula=2026001&codigo=BDP-12X');
confere('código inválido avisado', str_contains($h, 'Código inválido.'));

echo "\n4. Empréstimo rápido: confirmar\n";
[$s] = $b->ir('admin/emprestimo-rapido.php', ['aluno' => (string)$al['2026001'], 'exemplar' => (string)$ex['BDP-000012']]);
confere('sem o token CSRF não grava', $s !== 303 && $num('SELECT COUNT(*) FROM emprestimos') === 2, (string)$s);
$t = $b->csrf('admin/emprestimo-rapido.php');
[$s, , $loc] = $b->ir('admin/emprestimo-rapido.php', ['csrf' => $t, 'aluno' => (string)$al['2026001'], 'exemplar' => (string)$ex['BDP-000012'], 'matricula' => '2026001', 'codigo' => '12']);
$novo = $num("SELECT id FROM emprestimos WHERE exemplar_id = ? AND data_devolucao IS NULL", [$ex['BDP-000012']]);
confere('confirmar registra e volta à tela vazia', $s === 303 && $novo > 0 && str_contains((string)$loc, 'emprestimo-rapido.php?feito=' . $novo), "$s $loc");
confere('prazo padrão da biblioteca', db_query('SELECT data_prevista FROM emprestimos WHERE id = ?', [$novo])->fetchColumn() === emprestimos_prevista_teste($regras));
confere('exemplar fica emprestado e a ação é registrada', db_query('SELECT situacao FROM exemplares WHERE id = ?', [$ex['BDP-000012']])->fetchColumn() === 'emprestado'
    && $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'emprestimo.registrar' AND entidade_id = ?", [$novo]) === 1);
[, $h] = $b->ir('admin/emprestimo-rapido.php?feito=' . $novo);
confere('mensagem de sucesso com "Outro livro para Ana"', str_contains($h, 'Empréstimo registrado.') && str_contains($h, 'Outro livro para Ana') && str_contains($h, 'matricula=2026001'));
[, $h] = $b->ir('admin/emprestimo-rapido.php', ['csrf' => $t, 'aluno' => (string)$al['2026003'], 'exemplar' => (string)$ex['BDP-000012'], 'matricula' => '2026003', 'codigo' => '12']);
confere('o mesmo exemplar de novo é recusado pelo serviço', str_contains($h, 'O empréstimo não foi registrado.') && $num('SELECT COUNT(*) FROM emprestimos WHERE exemplar_id = ?', [$ex['BDP-000012']]) === 1);

echo "\n5. Devolução rápida\n";
[, $h] = $b->ir('admin/devolucao-rapida.php?codigo=16');
confere('"16" mostra o empréstimo atrasado com o aluno', str_contains($h, 'Carla Dias Fictícia') && str_contains($h, 'Atrasado há 3 dias') && str_contains($h, 'Confirmar devolução'));
[, $h] = $b->ir('admin/devolucao-rapida.php?codigo=13');
confere('exemplar não emprestado: nada a devolver', str_contains($h, 'O exemplar BDP-000013 não está emprestado.') && !str_contains($h, 'Confirmar devolução'));
$t = $b->csrf('admin/devolucao-rapida.php');
[$s, , $loc] = $b->ir('admin/devolucao-rapida.php', ['csrf' => $t, 'emprestimo' => (string)$empAtrasado, 'codigo' => '16']);
confere('confirmar registra a devolução', $s === 303 && $num('SELECT COUNT(*) FROM emprestimos WHERE id = ? AND data_devolucao IS NOT NULL', [$empAtrasado]) === 1
    && db_query('SELECT situacao FROM exemplares WHERE id = ?', [$ex['BDP-000016']])->fetchColumn() === 'disponivel', "$s $loc");
[, $h] = $b->ir((string)parse_url((string)$loc, PHP_URL_PATH) . '?' . parse_url((string)$loc, PHP_URL_QUERY));
confere('mensagem de sucesso com os dias de atraso', str_contains($h, 'Devolução registrada.') && str_contains($h, '3 dias de atraso'));
[, $h] = $b->ir('admin/devolucao-rapida.php', ['csrf' => $t, 'emprestimo' => (string)$empAtrasado]);
confere('devolver de novo é recusado', str_contains($h, 'A devolução não foi registrada.'));

echo "\n6. Resumo do dia depois do atendimento\n";
[, $h] = $b->ir('admin/index.php');
confere('1 empréstimo hoje', $valor($h, 'empréstimo hoje') === 1);
confere('1 devolução hoje', $valor($h, 'devolução hoje') === 1);
confere('0 atrasados', $valor($h, 'empréstimos atrasados') === 0);
confere('semana conta o empréstimo e a devolução de hoje', $valor($h, 'empréstimo na semana') === 1 && $valor($h, 'devolução na semana') === 1);
[, $l] = $b->ir('admin/emprestimos.php?situacao=devolvidos&dev_de=' . $hoje . '&dev_ate=' . $hoje);
confere('lista das devoluções de hoje', str_contains($l, 'BDP-000016') && str_contains($l, 'devolvidos em hoje'));

echo "\n7. Sem login\n";
$anon = new TesteNavegador($base);
[$s1, , $l1] = $anon->ir('admin/emprestimo-rapido.php');
[$s2, , $l2] = $anon->ir('admin/devolucao-rapida.php');
confere('sem login, as telas rápidas pedem o login', $s1 === 302 && $s2 === 302 && str_contains((string)$l1, 'login.php') && str_contains((string)$l2, 'login.php'), "$s1 $s2");

/** Prazo padrão calculado pelas mesmas regras do serviço. */
function emprestimos_prevista_teste(Biblioteca\Support\RegrasCirculacao $r): string
{
    return $r->agora()->modify('+' . $r->prazoDias . ' days')->format('Y-m-d');
}

teste_resultado();
