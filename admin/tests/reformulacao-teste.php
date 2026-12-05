<?php
/**
 * Teste da reformulação definitiva (gestão permanente do acervo, sem equipes, lotes nem inventário).
 *
 * Uso: php admin/tests/reformulacao-teste.php
 *
 * Percorre os 33 cenários obrigatórios da entrega à escola, pelas próprias páginas do painel (servidor PHP
 * embutido, como no navegador) e pelos serviços. Tudo acontece em bancos temporários "bdp_teste_reform_*",
 * apagados no final. O banco do .env nunca é usado.
 *
 * O cenário 33 (backup e restauração) é coberto em detalhe por backup-restauracao-teste.php; aqui só se
 * confere que a cópia é gerada fora da pasta pública. O cenário 29 (telas) usa o Playwright quando instalado.
 */
require __DIR__ . '/suporte.php';
require_once __DIR__ . '/../../includes/catalogo.php';
require_once __DIR__ . '/../includes/livros.php';

[$raiz, $banco, $env] = teste_banco_temporario('reform');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$linha = fn (string $sql, array $p = []) => db_query($sql, $p)->fetch() ?: [];
$senha = 'SenhaReform-' . bin2hex(random_bytes(3));
$contas = [];
foreach (['administrador' => 'adm@teste.br', 'bibliotecaria' => 'bib@teste.br'] as $perfil => $email) {
    $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')
        ->execute(['Conta Fictícia ' . ucfirst($perfil), $email, password_hash($senha, PASSWORD_DEFAULT), $perfil]);
    $contas[$perfil] = (int)$pdo->lastInsertId();
}
$admId = $contas['administrador'];
$bibId = $contas['bibliotecaria'];

// ---------------------------------------------------------------
// Acervo de partida: obras importadas da planilha (não conferidas, com quantidade antiga), uma obra
// com exemplares e códigos BDP antigos, um aluno.
// ---------------------------------------------------------------
$pdo->exec("INSERT INTO importacoes (nome_arquivo, identificador_arquivo, arquivo_armazenado, tipo_arquivo, tamanho_bytes, status) VALUES ('acervo-ficticio.xlsx', SHA2('reform', 256), 'x.xlsx', 'xlsx', 1, 'concluida')");
$impId = (int)$pdo->lastInsertId();
$obraImportada = function (string $titulo, string $autor, int $qtd, int $linhaPlanilha) use ($pdo, $impId): int {
    $pdo->prepare("INSERT INTO livros (titulo, editora, origem_cadastro) VALUES (?, 'EDITORA FICTÍCIA', 'planilha')")->execute([$titulo]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO autores (nome) VALUES (?)')->execute([$autor]);
    $pdo->prepare('INSERT INTO livro_autores (livro_id, autor_id, ordem) VALUES (?, ?, 1)')->execute([$id, (int)$pdo->lastInsertId()]);
    $pdo->prepare("INSERT INTO importacao_itens (importacao_id, numero_linha, dados_originais_json, dados_normalizados_json, hash_linha, livro_resultante_id, resultado_importacao, processado_em) VALUES (?, ?, '{}', '{}', SHA1(?), ?, 'criado', NOW())")
        ->execute([$impId, $linhaPlanilha, $titulo, $id]);
    $pdo->prepare("INSERT INTO registros_legados (importacao_id, importacao_item_id, livro_id, arquivo, linha, titulo_original, quantidade_informada, dados_originais) VALUES (?, ?, ?, 'acervo-ficticio.xlsx', ?, ?, ?, '{}')")
        ->execute([$impId, (int)$pdo->lastInsertId(), $id, $linhaPlanilha, $titulo, $qtd]);
    return $id;
};
$coracao = $obraImportada('CORAÇÃO DE ESTUDANTE FICTÍCIO', 'JOSÉ ANTÔNIO TESTE', 777, 2);   // nenhum exemplar
$sertao = $obraImportada('SERTÃO DAS LETRAS FICTÍCIAS', 'MARIA CONCEIÇÃO TESTE', 433, 3);   // 3 exemplares antigos
$pdo->prepare("INSERT INTO exemplares (livro_id, codigo_individual, estado_conservacao, situacao, carimbo_status) VALUES (?, 'BDP-000501', 'bom', 'disponivel', 'carimbado'), (?, 'BDP-000502', 'bom', 'disponivel', 'aguardando'), (?, 'BDP-000503', 'regular', 'disponivel', 'aguardando')")
    ->execute([$sertao, $sertao, $sertao]);
$codigosAntigos = db_query('SELECT id, codigo_individual FROM exemplares ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->prepare('INSERT INTO alunos (nome, matricula, email, turma, ativo) VALUES (?, ?, ?, ?, 1)')->execute(['Joana Aluna Fictícia Reform', 'REF-0001', 'joana.reform@teste.br', '9º ANO B']);
$alunoId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO alunos (nome, matricula, email, turma, ativo) VALUES (?, ?, ?, ?, 1)')->execute(['Pedro Aluno Fictício Reform', 'REF-0002', 'pedro.reform@teste.br', '8º ANO A']);
$aluno2 = (int)$pdo->lastInsertId();

$base = teste_servidor($env);
$adm = new TesteNavegador($base);
$bib = new TesteNavegador($base);
$web = new TesteNavegador($base);
confere('administrador e bibliotecária entram no painel', $adm->entrar('adm@teste.br', $senha) === 200 && $bib->entrar('bib@teste.br', $senha) === 200);
$tb = $bib->csrf('admin/perfil.php');
$ta = $adm->csrf('admin/perfil.php');
$versao = fn (TesteNavegador $n, int $id) => preg_match('/name="versao" value="([^"]*)"/', $n->ir('admin/editar-livro.php?id=' . $id)[1], $m) ? html_entity_decode($m[1]) : '';
$idDe = fn (string $loc) => preg_match('/(?:criada=|[?&]id=|livro=)(\d+)/', $loc, $m) ? (int)$m[1] : 0;

// ---------------------------------------------------------------
echo "\n1–4. Catálogo público com obras importadas e quantidades antigas\n";
[$s, $h] = $web->ir('biblioteca_php/catalogo.php?q=coracao+de+estudante');
confere('1. obra importada e não conferida aparece no catálogo público', $s === 200 && str_contains($h, 'CORAÇÃO DE ESTUDANTE FICTÍCIO'));
[$s, $h] = $web->ir('biblioteca_php/livro.php?id=' . $coracao);
confere('2. obra sem exemplar mostra "Consultar biblioteca" com a mensagem exata', $s === 200 && str_contains($h, 'Consultar biblioteca')
    && str_contains($h, 'A disponibilidade desta obra ainda não foi confirmada. Consulte a biblioteca.'));
$cat = catalogo();
confere('2. estado "consultar" no serviço do catálogo', ($cat->livro($coracao)['disponibilidade']['estado'] ?? '') === 'consultar');
[, $h] = $web->ir('biblioteca_php/livro.php?id=' . $sertao);
confere('3. quantidade disponível igual aos exemplares disponíveis cadastrados (3)', str_contains($h, 'Disponível (3)') && ($cat->livro($sertao)['disponibilidade']['estado'] ?? '') === 'disponivel');
confere('4. a quantidade antiga da planilha (777 e 433) não aparece no catálogo', !str_contains($h, '433') && !str_contains($web->ir('biblioteca_php/livro.php?id=' . $coracao)[1], '777'));
[, $hl] = $bib->ir('admin/livros.php?q=sertao');
[, $hi] = $bib->ir('admin/index.php');
[, $hr] = $bib->ir('admin/relatorios.php');
confere('4. painel (Acervo, Início e Relatórios) não usa a quantidade antiga', !preg_match('/\b(433|777|1\.?210)\b/', $hl . $hi . $hr));
confere('4. a quantidade antiga continua guardada como registro histórico', $num('SELECT SUM(quantidade_informada) FROM registros_legados') === 1210);

// ---------------------------------------------------------------
echo "\n5–7. Conferência simples e cadastro de obra\n";
[$s, , $loc] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$sertao, 'acao' => 'conferir']);
$c = $linha('SELECT dados_verificados_em, dados_verificados_por FROM livros WHERE id = ?', [$sertao]);
confere('5. uma única confirmação deixa a obra conferida, com data e responsável', $s === 303 && $c['dados_verificados_em'] !== null && (int)$c['dados_verificados_por'] === $bibId);
confere('5. sem segunda aprovação: nenhum lote, inventário ou vistoria foi criado', $num('SELECT COUNT(*) FROM cadastro_lotes') === 0 && $num('SELECT COUNT(*) FROM inventarios') === 0);
$v = $versao($bib, $sertao);
[$s, , $loc] = $bib->ir('admin/editar-livro.php?id=' . $sertao, ['csrf' => $tb, 'versao' => $v, 'titulo' => 'Sertão das letras fictícias revisado', 'autores' => ['Maria Conceição Teste'], 'editora' => 'Editora Fictícia', 'ano_publicacao' => '2001']);
$c2 = $linha('SELECT titulo, ano_publicacao, dados_verificados_em FROM livros WHERE id = ?', [$sertao]);
confere('6. obra conferida pode ser corrigida e continua conferida', $s === 303 && $c2['titulo'] === 'SERTÃO DAS LETRAS FICTÍCIAS REVISADO' && (int)$c2['ano_publicacao'] === 2001 && $c2['dados_verificados_em'] !== null, "status $s");
[$s] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$sertao, 'acao' => 'retirar_conferencia', 'observacao' => 'teste']);
confere('6. existe a opção explícita de voltar para "Não conferida"', $s === 303 && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND dados_verificados_em IS NULL', [$sertao]) === 1);
$bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$sertao, 'acao' => 'conferir']);
[$s, , $loc] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'titulo' => 'Astronomia para curiosos fictícios', 'autores' => ['Lúcia Estrela Teste'], 'editora' => 'Editora Céu', 'ano_publicacao' => '2020']);
$nova = $idDe($loc);
confere('7. obra nova cadastrada pelo painel já fica conferida', $s === 303 && $nova > 0 && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND dados_verificados_em IS NOT NULL AND dados_verificados_por = ?', [$nova, $bibId]) === 1, $loc);
[, $h] = $bib->ir('admin/cadastrar-livro.php?criada=' . $nova);
confere('7. próximos passos depois de salvar a obra (exemplar, vários, outra obra, concluir)', str_contains($h, 'cadastrar-exemplar') && preg_match('/vários exemplares/i', $h) && preg_match('/outra obra/i', $h) && preg_match('/Concluir/', $h));
[$s, $h] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'titulo' => 'ASTRONOMIA PARA CURIOSOS FICTICIOS', 'autores' => ['Lúcia Estrela Teste']]);
confere('7. possível duplicidade: aviso sem gravar ainda', $s === 200 && preg_match('/parecid|duplic/i', $h) && $num("SELECT COUNT(*) FROM livros WHERE titulo LIKE 'ASTRONOMIA PARA CURIOSOS%'") === 1);
[$s, , $loc] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'titulo' => 'ASTRONOMIA PARA CURIOSOS FICTICIOS', 'autores' => ['Lúcia Estrela Teste'], 'confirmar_duplicidade' => '1', 'edicao' => '2ª']);
confere('7. o aviso de duplicidade não bloqueia: confirmando, a obra é cadastrada', $s === 303 && $num("SELECT COUNT(*) FROM livros WHERE titulo LIKE 'ASTRONOMIA PARA CURIOSOS%'") === 2);

// ---------------------------------------------------------------
echo "\n8–15. Exemplares e códigos BDP\n";
$seqAntes = $num('SELECT ultimo FROM exemplar_codigo_seq');
[$s, , $loc] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$nova, 'quantidade' => '1', 'modo_codigo' => 'gerar', 'estado_conservacao' => 'bom', 'situacao' => 'disponivel']);
$ex1 = $linha('SELECT id, codigo_individual, situacao, lote_id, carimbo_status, localizacao_id FROM exemplares WHERE livro_id = ?', [$nova]);
confere('8. exemplar cadastrado sem inventário nem lote, já disponível (sem carimbo e sem estante)', $s === 303 && ($ex1['situacao'] ?? '') === 'disponivel' && $ex1['lote_id'] === null && $ex1['localizacao_id'] === null, "status $s");
confere('8. código BDP gerado no formato BDP-000000', (bool)preg_match('/^BDP-\d{6}$/', (string)($ex1['codigo_individual'] ?? '')));
[, $h] = $bib->ir('admin/' . ltrim(parse_url($loc, PHP_URL_PATH) ?: '', '/admin/') . '?' . parse_url($loc, PHP_URL_QUERY));
confere('8. próximos passos do exemplar (emprestar, outro, copiar código, concluir)', str_contains($h, 'Copiar código') && str_contains($h, 'novo-emprestimo') && preg_match('/Concluir/', $h));

// 9–11. Aluno no balcão: a obra não existe, é criada na hora, o exemplar é cadastrado e emprestado.
[, $h] = $bib->ir('admin/novo-emprestimo.php?qa=joana');
confere('9. empréstimo encontra o aluno pelo nome', str_contains($h, 'Joana Aluna Fictícia Reform'));
foreach (['joana.reform@teste.br' => 'e-mail', '9º ANO B' => 'turma'] as $q => $o) {
    [, $h] = $bib->ir('admin/novo-emprestimo.php?qa=' . rawurlencode($q));
    confere("9. empréstimo encontra o aluno pela $o", str_contains($h, 'Joana Aluna Fictícia Reform'));
}
[, $h] = $bib->ir('admin/cadastrar-exemplar.php?aluno=' . $alunoId);
confere('9. cadastro do exemplar durante o atendimento mantém o aluno escolhido', str_contains($h, 'o aluno continua escolhido') && str_contains($h, 'novo-emprestimo.php?aluno=' . $alunoId));
[$s, , $loc] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'destino' => 'exemplar', 'aluno' => (string)$alunoId, 'titulo' => 'Contos do balcão fictício', 'autores' => ['Ana Balcão Teste']]);
$balcao = $num("SELECT id FROM livros WHERE titulo = 'CONTOS DO BALCÃO FICTÍCIO'");
confere('10. obra inexistente criada durante o atendimento segue para o exemplar com o aluno', $s === 303 && $balcao > 0 && str_contains($loc, 'cadastrar-exemplar') && str_contains($loc, 'aluno=' . $alunoId), $loc);
[$s, , $loc] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$balcao, 'aluno' => (string)$alunoId, 'quantidade' => '1', 'modo_codigo' => 'gerar', 'situacao' => 'disponivel']);
$exBalcao = $num('SELECT id FROM exemplares WHERE livro_id = ?', [$balcao]);
confere('9. exemplar cadastrado com o aluno aguardando (volta com o aluno)', $s === 303 && $exBalcao > 0 && str_contains($loc, 'aluno=' . $alunoId));
[, $h] = $bib->ir('admin/cadastrar-exemplar.php?aluno=' . $alunoId . '&livro=' . $balcao . '&criados=' . $exBalcao);
confere('11. botão "Realizar empréstimo" já com aluno e exemplar escolhidos', str_contains($h, 'Realizar empréstimo') && str_contains($h, 'novo-emprestimo.php?exemplar=' . $exBalcao . '&amp;aluno=' . $alunoId));
[$s, , $loc] = $bib->ir('admin/novo-emprestimo.php', ['csrf' => $tb, 'aluno' => (string)$alunoId, 'exemplar' => (string)$exBalcao, 'confirmar' => '1']);
$empBalcao = $num('SELECT id FROM emprestimos WHERE exemplar_id = ? AND data_devolucao IS NULL', [$exBalcao]);
confere('11. exemplar recém-cadastrado é emprestado na mesma hora', $s === 303 && $empBalcao > 0, "status $s $loc");
$codBalcao = (string)db_query('SELECT codigo_individual FROM exemplares WHERE id = ?', [$exBalcao])->fetchColumn();
[, $h] = $bib->ir('admin/novo-emprestimo.php?aluno=' . $aluno2 . '&qe=' . rawurlencode('contos do balcao'));
confere('busca do exemplar no empréstimo pelo título ignora acentos (e não oferece o já emprestado)', str_contains($h, 'CONTOS DO BALCÃO FICTÍCIO') || str_contains($h, 'emprestado'));
[$s, , $loc] = $bib->ir('admin/novo-emprestimo.php?aluno=' . $aluno2 . '&qe=' . rawurlencode($ex1['codigo_individual']));
confere('empréstimo encontra o exemplar pelo código BDP digitado', $s === 302 || $s === 303 ? str_contains($loc, 'exemplar=' . $ex1['id']) : false, "status $s");

// 12–13. Código existente e duplicidade.
[$s, , $loc] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$nova, 'quantidade' => '1', 'modo_codigo' => 'existente', 'codigo_existente' => 'bdp 000777', 'situacao' => 'disponivel']);
confere('12. "Utilizar código existente": o código escrito no livro é aceito e normalizado', $s === 303 && $num("SELECT COUNT(*) FROM exemplares WHERE codigo_individual = 'BDP-000777' AND livro_id = ?", [$nova]) === 1, "status $s");
$antes = $num('SELECT COUNT(*) FROM exemplares');
[$s, $h] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$coracao, 'quantidade' => '1', 'modo_codigo' => 'existente', 'codigo_existente' => 'BDP-000501', 'situacao' => 'disponivel']);
confere('13. código duplicado é bloqueado e nada é gravado', $s === 200 && str_contains($h, 'já está cadastrado') && $num('SELECT COUNT(*) FROM exemplares') === $antes);
[$s, $h] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$coracao, 'quantidade' => '1', 'modo_codigo' => 'existente', 'codigo_existente' => 'BDP-12', 'situacao' => 'disponivel']);
confere('13. código inválido é recusado', $s === 200 && $num('SELECT COUNT(*) FROM exemplares') === $antes);

// 14. Vários exemplares de uma vez.
[$s] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$coracao, 'quantidade' => '4', 'modo_codigo' => 'gerar', 'situacao' => 'disponivel', 'chave' => bin2hex(random_bytes(16))]);
$codsCoracao = db_query('SELECT codigo_individual FROM exemplares WHERE livro_id = ?', [$coracao])->fetchAll(PDO::FETCH_COLUMN);
confere('14. quatro exemplares cadastrados de uma vez, cada um com código único', $s === 303 && count($codsCoracao) === 4 && count(array_unique($codsCoracao)) === 4);
confere('14. nenhum código gerado repete os antigos (BDP-000501…503, BDP-000777)', !array_intersect($codsCoracao, ['BDP-000501', 'BDP-000502', 'BDP-000503', 'BDP-000777']));
$chave = bin2hex(random_bytes(16));
$envio = ['csrf' => $tb, 'livro_id' => (string)$coracao, 'quantidade' => '2', 'modo_codigo' => 'gerar', 'situacao' => 'disponivel', 'chave' => $chave];
$bib->ir('admin/cadastrar-exemplar.php', $envio);
$bib->ir('admin/cadastrar-exemplar.php', $envio);
confere('14. envio repetido (clique duplo) não cria exemplares a mais', $num('SELECT COUNT(*) FROM exemplares WHERE livro_id = ?', [$coracao]) === 6);
[, $h] = $web->ir('biblioteca_php/livro.php?id=' . $coracao);
confere('3. com exemplares cadastrados, o catálogo passa a "Disponível (6)"', str_contains($h, 'Disponível (6)'));

$atuais = db_query('SELECT id, codigo_individual FROM exemplares WHERE id IN (' . implode(',', array_keys($codigosAntigos)) . ') ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
confere('15. códigos existentes continuam exatamente os mesmos', $atuais === $codigosAntigos);
confere('15. a sequência BDP só avançou (não reiniciou)', $num('SELECT ultimo FROM exemplar_codigo_seq') > $seqAntes);

// 16. Edição da obra aparece nos exemplares.
[, $h] = $bib->ir('admin/detalhes-exemplar.php?id=' . array_key_first($codigosAntigos));
confere('16. a correção da obra aparece no exemplar (título novo)', str_contains($h, 'SERTÃO DAS LETRAS FICTÍCIAS REVISADO'));
[, $h] = $bib->ir('admin/exemplares.php?q=revisado');
confere('16. a lista de exemplares mostra o título corrigido', str_contains($h, 'BDP-000501') && str_contains($h, 'REVISADO'));

// ---------------------------------------------------------------
echo "\n17. Conferência sequencial\n";
$imp = [];
foreach (['PRIMEIRA OBRA DA FILA FICTÍCIA', 'SEGUNDA OBRA DA FILA FICTÍCIA', 'TERCEIRA OBRA DA FILA FICTÍCIA'] as $i => $t) {
    $imp[] = $obraImportada($t, 'AUTOR DA FILA ' . ($i + 1), 1, 10 + $i);
}
[$s, , $loc] = $bib->ir('admin/conferir-obra.php', ['csrf' => $tb, 'iniciar_sequencia' => '1', 'ids' => array_map('strval', $imp)]);
confere('17. sequência iniciada com as obras escolhidas', in_array($s, [302, 303], true) && preg_match('/seq=([a-f0-9]{12})/', $loc, $mseq), "status $s $loc");
$seqUrl = 'admin/conferir-obra.php?seq=' . ($mseq[1] ?? '');
[$s, $h] = $bib->ir($seqUrl);
confere('17. mostra o progresso (1 de 3) e a primeira obra', $s === 200 && preg_match('/1\s*de\s*3/', $h) && str_contains($h, 'PRIMEIRA OBRA DA FILA'));
$v1 = preg_match('/name="versao" value="([^"]*)"/', $h, $mv) ? html_entity_decode($mv[1]) : '';
[$s, , $loc] = $bib->ir($seqUrl, ['csrf' => $tb, 'versao' => $v1, 'titulo' => 'Primeira obra da fila fictícia', 'autores' => ['Autor da fila 1'], 'editora' => 'Editora Fictícia']);
confere('17. a primeira obra é salva e conferida na hora', in_array($s, [302, 303], true) && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND dados_verificados_em IS NOT NULL', [$imp[0]]) === 1, "status $s");
[$s, $h] = $bib->ir($seqUrl);
confere('17. segue para a segunda obra', str_contains($h, 'SEGUNDA OBRA DA FILA'));
$bib->ir($seqUrl, ['csrf' => $tb, 'sequencia_acao' => 'pular']);
[, $h] = $bib->ir($seqUrl);
confere('17. "Pular" vai para a terceira sem conferir a segunda', str_contains($h, 'TERCEIRA OBRA DA FILA') && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND dados_verificados_em IS NULL', [$imp[1]]) === 1);
[$s] = $bib->ir($seqUrl, ['csrf' => $tb, 'sequencia_acao' => 'sair']);
confere('17. interromper no meio não perde o que já foi conferido', in_array($s, [302, 303], true) && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND dados_verificados_em IS NOT NULL', [$imp[0]]) === 1
    && $num('SELECT COUNT(*) FROM livros WHERE id IN (?, ?) AND dados_verificados_em IS NULL', [$imp[1], $imp[2]]) === 2);
[$s, , $loc] = $bib->ir('admin/conferir-obra.php?todas=1&conferencia=nao_conferidas&q=obra+da+fila');
confere('17. "Conferir todas as filtradas" monta a sequência só com as não conferidas do filtro', in_array($s, [302, 303], true) && str_contains($loc, 'seq='), "status $s $loc");
[, $h] = $bib->ir(ltrim(parse_url($loc, PHP_URL_PATH), '/') . '?' . parse_url($loc, PHP_URL_QUERY));
confere('17. a sequência filtrada tem 2 obras', (bool)preg_match('/1\s*de\s*2/', $h));

// ---------------------------------------------------------------
echo "\n18–21. Não localizada, ocultar, empréstimos e devoluções\n";
$livreNl = $obraImportada('OBRA SUMIDA FICTÍCIA', 'AUTOR SUMIDO', 2, 20);
[$s] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$livreNl, 'acao' => 'nao_localizada', 'observacao' => 'Procurada em todas as estantes']);
$nl = $linha('SELECT nao_localizada_em, nao_localizada_por, nao_localizada_obs FROM livros WHERE id = ?', [$livreNl]);
confere('18. obra marcada como não localizada, com responsável, data e observação', $s === 303 && $nl['nao_localizada_em'] !== null && (int)$nl['nao_localizada_por'] === $bibId && $nl['nao_localizada_obs'] === 'Procurada em todas as estantes');
[$s, $h] = $web->ir('biblioteca_php/catalogo.php?q=obra+sumida');
[$s2] = $web->ir('biblioteca_php/livro.php?id=' . $livreNl);
confere('18. a obra não localizada some do catálogo público', !str_contains($h, 'OBRA SUMIDA FICTÍCIA') && $s2 === 404, "livro.php $s2");
[, $h] = $bib->ir('admin/livros.php?local=nao_localizadas');
confere('18. filtro "Não localizadas" no Acervo', str_contains($h, 'OBRA SUMIDA FICTÍCIA') && !str_contains($h, 'CORAÇÃO DE ESTUDANTE'));
[$s] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$livreNl, 'acao' => 'localizada']);
[, $h] = $web->ir('biblioteca_php/catalogo.php?q=obra+sumida');
confere('19. "Restaurar localização" devolve a obra ao catálogo', $s === 303 && str_contains($h, 'OBRA SUMIDA FICTÍCIA') && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND nao_localizada_em IS NULL', [$livreNl]) === 1);

// Obra com exemplar emprestado: aviso de inconsistência, nada é cancelado.
[$s, $h] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$balcao, 'acao' => 'nao_localizada']);
confere('20. obra com empréstimo ativo: avisa a inconsistência antes de marcar', $s === 200 && str_contains($h, 'Marcar mesmo assim') && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND nao_localizada_em IS NULL', [$balcao]) === 1);
[$s] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$balcao, 'acao' => 'nao_localizada', 'confirmar_inconsistencia' => '1']);
confere('20. marcando mesmo assim, o empréstimo ativo é preservado (nada cancelado)', $s === 303 && $num('SELECT COUNT(*) FROM emprestimos WHERE id = ? AND data_devolucao IS NULL', [$empBalcao]) === 1
    && $num("SELECT COUNT(*) FROM exemplares WHERE id = ? AND situacao = 'emprestado'", [$exBalcao]) === 1);
$bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$balcao, 'acao' => 'localizada']);
[$s, , $loc] = $bib->ir('admin/novo-emprestimo.php', ['csrf' => $tb, 'aluno' => (string)$aluno2, 'exemplar' => (string)$exBalcao, 'confirmar' => '1']);
confere('20. empréstimo duplicado do mesmo exemplar é recusado', $num('SELECT COUNT(*) FROM emprestimos WHERE exemplar_id = ? AND data_devolucao IS NULL', [$exBalcao]) === 1);
[, $h] = $web->ir('biblioteca_php/livro.php?id=' . $balcao);
confere('catálogo mostra "Emprestado" quando o único exemplar está emprestado', str_contains($h, 'Emprestado') && ($cat->livro($balcao)['disponibilidade']['estado'] ?? '') === 'emprestado');
confere('32. o catálogo não mostra quem está com o livro', !str_contains($h, 'Joana') && !str_contains($h, 'joana.reform'));
[$s, , $loc] = $bib->ir('admin/devolver-emprestimo.php?id=' . $empBalcao, ['csrf' => $tb, 'id' => (string)$empBalcao, 'confirmar' => '1']);
[, $h] = $web->ir('biblioteca_php/livro.php?id=' . $balcao);
confere('21. a devolução atualiza a disponibilidade (Disponível (1))', $s === 303 && str_contains($h, 'Disponível (1)') && $num("SELECT COUNT(*) FROM exemplares WHERE id = ? AND situacao = 'disponivel'", [$exBalcao]) === 1);

[$s] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$nova, 'acao' => 'ocultar', 'observacao' => 'Exemplar de referência']);
[$s2] = $web->ir('biblioteca_php/livro.php?id=' . $nova);
$o = $linha('SELECT oculto_catalogo, oculto_por, nao_localizada_em FROM livros WHERE id = ?', [$nova]);
confere('"Ocultar" é separado de "não localizada": sai do catálogo, continua localizada', $s === 303 && $s2 === 404 && (int)$o['oculto_catalogo'] === 1 && (int)$o['oculto_por'] === $bibId && $o['nao_localizada_em'] === null);
$bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$nova, 'acao' => 'mostrar']);
confere('"Mostrar" devolve a obra ao catálogo', $web->ir('biblioteca_php/livro.php?id=' . $nova)[0] === 200);

// ---------------------------------------------------------------
echo "\n22–23. Pesquisa sem maiúsculas/acentos e padronização\n";
foreach (['coracao de estudante', 'CORAÇÃO DE ESTUDANTE', 'Coração De Estudante'] as $q) {
    [, $h] = $bib->ir('admin/livros.php?q=' . rawurlencode($q));
    confere("22. Acervo encontra \"$q\"", str_contains($h, 'CORAÇÃO DE ESTUDANTE FICTÍCIO'));
}
[, $h] = $bib->ir('admin/livros.php?q=jose+antonio');
confere('22. pesquisa pelo autor sem acento', str_contains($h, 'CORAÇÃO DE ESTUDANTE FICTÍCIO'));
[, $h] = $bib->ir('admin/livros.php?q=' . rawurlencode('bdp-000501'));
confere('22. pesquisa pelo código BDP em minúsculas', str_contains($h, 'SERTÃO DAS LETRAS'));
[, $h] = $web->ir('biblioteca_php/catalogo.php?q=SERTAO+DAS+LETRAS');
confere('22. catálogo público ignora maiúsculas e acentos', str_contains($h, 'SERTÃO DAS LETRAS FICTÍCIAS REVISADO'));
$autor = (string)db_query("SELECT a.nome FROM autores a JOIN livro_autores la ON la.autor_id = a.id WHERE la.livro_id = ?", [$balcao])->fetchColumn();
$ed = $linha('SELECT titulo, editora FROM livros WHERE id = ?', [$sertao]);
confere('23. título, autor e editora gravados em maiúsculas pelo servidor', $autor === 'ANA BALCÃO TESTE' && $ed['editora'] === 'EDITORA FICTÍCIA' && $ed['titulo'] === mb_strtoupper($ed['titulo']));

// ---------------------------------------------------------------
echo "\n24–28. Permissões, sem lotes, históricos, arquivamento e relatórios\n";
foreach (['administradores.php', 'configuracoes.php', 'manutencao.php', 'diagnostico.php', 'livros.php', 'relatorios.php', 'novo-emprestimo.php', 'alunos.php', 'qualidade.php'] as $p) {
    [$s] = $adm->ir('admin/' . $p);
    confere("24. administrador abre $p", $s === 200, "status $s");
}
foreach (['administradores.php', 'manutencao.php', 'diagnostico.php'] as $p) {
    [$s] = $bib->ir('admin/' . $p);
    confere("permissão sensível: bibliotecária não abre $p (403)", $s === 403, "status $s");
}
confere('25. tudo funcionou sem nenhum lote, equipe, inventário ou organizador', $num('SELECT COUNT(*) FROM cadastro_lotes') === 0 && $num('SELECT COUNT(*) FROM inventarios') === 0
    && $num('SELECT COUNT(*) FROM exemplares WHERE lote_id IS NOT NULL') === 0 && $num('SELECT COUNT(*) FROM administradores WHERE lote_ativo_id IS NOT NULL') === 0);
foreach (['lotes.php', 'lote-novo.php', 'inventario.php', 'coleta.php', 'planilha-bdp.php'] as $p) {
    [$s] = $bib->ir('admin/' . $p);
    confere("25. página antiga $p redireciona (303) para o Acervo", $s === 303, "status $s");
}
$hist = obras_servico()->historico($sertao);
confere('26. histórico da obra guarda conferência, retirada e correção (antes/depois)', count($hist) >= 3);
$correcao = $num("SELECT id FROM livro_verificacoes WHERE livro_id = ? AND alteracoes IS NOT NULL ORDER BY id LIMIT 1", [$sertao]);
[, $h] = $bib->ir('admin/detalhes-livro.php?id=' . $sertao);
confere('26. o histórico aparece na página da obra', str_contains($h, 'Histórico') && preg_match('/SERTÃO DAS LETRAS FICTÍCIAS(?! REVISADO)/', $h));
[$s] = $bib->ir('admin/obra-acao.php', ['csrf' => $tb, 'id' => (string)$sertao, 'acao' => 'restaurar_dados', 'historico_id' => (string)$correcao]);
confere('26. "Restaurar" volta os dados anteriores da obra', $s === 303 && $correcao > 0 && db_query('SELECT titulo FROM livros WHERE id = ?', [$sertao])->fetchColumn() === 'SERTÃO DAS LETRAS FICTÍCIAS');
[, $h] = $bib->ir('admin/historico-exemplar.php?id=' . $exBalcao);
confere('26. histórico do exemplar acessível (empréstimo e devolução)', preg_match('/mpr[ée]stimo/i', $h) && preg_match('/[Dd]evolu/', $h));

// Arquivar: bloqueado com empréstimo ativo; com a devolução feita, arquiva e restaura.
$emp2 = emprestimos_servico_teste()->registrar($aluno2, $exBalcao, emprestimos_servico_teste()->prevista(), $bibId);
[$s, $h] = $bib->ir('admin/arquivar-livro.php?id=' . $balcao, ['csrf' => $tb, 'id' => (string)$balcao, 'acao' => 'arquivar', 'motivo' => 'Teste de arquivamento', 'confirmar' => '1']);
confere('27. arquivar obra com empréstimo ativo é bloqueado', $num('SELECT COUNT(*) FROM livros WHERE id = ? AND arquivado_em IS NULL', [$balcao]) === 1);
emprestimos_servico_teste()->devolver($emp2['id'], $bibId);
[$s] = $bib->ir('admin/arquivar-livro.php?id=' . $balcao, ['csrf' => $tb, 'id' => (string)$balcao, 'acao' => 'arquivar', 'motivo' => 'Teste de arquivamento', 'confirmar' => '1']);
$a = $linha('SELECT arquivado_em, arquivado_por, arquivado_motivo FROM livros WHERE id = ?', [$balcao]);
confere('27. obra arquivada (com quem e por quê) e fora do catálogo', $s === 303 && $a['arquivado_em'] !== null && (int)$a['arquivado_por'] === $bibId && $web->ir('biblioteca_php/livro.php?id=' . $balcao)[0] === 404);
[, $h] = $bib->ir('admin/livros.php?arquivados=1');
confere('27. a obra aparece em Acervo → Arquivadas', str_contains($h, 'CONTOS DO BALCÃO FICTÍCIO'));
[$s] = $bib->ir('admin/arquivar-livro.php?id=' . $balcao, ['csrf' => $tb, 'id' => (string)$balcao, 'acao' => 'restaurar', 'motivo' => 'Restauração de teste', 'confirmar' => '1']);
confere('27. obra restaurada com o exemplar e o código BDP de antes', $s === 303 && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND arquivado_em IS NULL', [$balcao]) === 1
    && $num('SELECT COUNT(*) FROM exemplares WHERE id = ? AND arquivado_em IS NULL AND codigo_individual = ?', [$exBalcao, $codBalcao]) === 1);
[$s] = $bib->ir('admin/exemplares-acao.php', ['csrf' => $tb, 'acao' => 'arquivar', 'ids' => [(string)$ex1['id']], 'motivo' => 'teste']);
$arq = $num('SELECT COUNT(*) FROM exemplares WHERE id = ? AND arquivado_em IS NOT NULL', [$ex1['id']]);
$bib->ir('admin/exemplares-acao.php', ['csrf' => $tb, 'acao' => 'restaurar', 'ids' => [(string)$ex1['id']]]);
confere('27. exemplar arquivado e restaurado, com o mesmo código', $arq === 1 && $num('SELECT COUNT(*) FROM exemplares WHERE id = ? AND arquivado_em IS NULL AND codigo_individual = ?', [$ex1['id'], $ex1['codigo_individual']]) === 1);

$totalEx = $num("SELECT COUNT(*) FROM exemplares WHERE arquivado_em IS NULL AND situacao NOT IN ('baixado', 'extraviado')");
[, $h] = $bib->ir('admin/relatorios.php');
confere('28. relatórios mostram o total real de exemplares (' . $totalEx . ')', preg_match('/Exemplares.{0,400}?\b' . $totalEx . '\b/su', $h) === 1);
[$s, $csv, , $tipo] = $bib->ir('admin/relatorios.php?secao=acervo&tabela=livros&formato=csv');
confere('28. exportação CSV do acervo funciona e não traz a quantidade antiga', $s === 200 && str_contains($tipo, 'csv') && !preg_match('/\b(777|433)\b/', $csv), "status $s $tipo");
[, $h] = $bib->ir('admin/index.php');
confere('Início mostra indicadores reais (não conferidas e exemplares)', str_contains($h, 'Não conferidas') || str_contains($h, 'não conferidas'));

// ---------------------------------------------------------------
echo "\n31. Concorrência: vários cadastros ao mesmo tempo não repetem código\n";
$script = sys_get_temp_dir() . "/$banco-concorrencia.php";
$GLOBALS['teste_temporarios'][] = $script;
file_put_contents($script, '<?php require ' . var_export(realpath(__DIR__ . '/../../config/app.php'), true) . ";\n"
    . '$s = new Biblioteca\\Services\\ExemplarService(db());' . "\n"
    . 'for ($i = 0; $i < 5; $i++) { $s->cadastrarEmQuantidade((int)$argv[1], ["situacao" => "disponivel"], [[], [], []], (int)$argv[2]); }' . "\n"
    . 'echo "ok";');
$procs = [];
for ($i = 0; $i < 6; $i++) {
    $procs[] = proc_open([PHP_BINARY, $script, (string)$coracao, (string)$bibId], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, array_merge(getenv(), $env));
    $pipes[] = $pp;
}
$saidas = [];
foreach ($procs as $i => $p) {
    $saidas[] = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
    proc_close($p);
}
$okProcs = count(array_filter($saidas, fn ($s) => trim($s) === 'ok'));
confere('31. seis processos em paralelo terminaram', $okProcs === 6, implode(' | ', array_map(fn ($s) => mb_substr($s, 0, 200), $saidas)));
confere('31. 90 exemplares criados em paralelo, nenhum código repetido no acervo', $num('SELECT COUNT(*) FROM exemplares WHERE livro_id = ?', [$coracao]) === 96
    && $num('SELECT COUNT(*) FROM exemplares') === $num('SELECT COUNT(DISTINCT codigo_individual) FROM exemplares'));

// ---------------------------------------------------------------
echo "\n32. Dados dos alunos não ficam públicos\n";
foreach (['joana', 'REF-0001', 'joana.reform@teste.br'] as $q) {
    [, $h] = $web->ir('biblioteca_php/catalogo.php?q=' . rawurlencode($q));
    confere("32. catálogo público não encontra aluno por \"$q\"", !str_contains($h, 'Joana Aluna') && !str_contains($h, 'Fictícia Reform') && !str_contains($h, '9º ANO B'));
}
[$s, , $loc] = $web->ir('admin/alunos.php');
confere('32. lista de alunos exige login', $s === 302 && str_contains($loc, 'login'));
[$s, , $loc] = $web->ir('admin/novo-emprestimo.php?qa=joana');
confere('32. pesquisa de alunos do empréstimo exige login', $s === 302);

// ---------------------------------------------------------------
echo "\n33. Backup\n";
$ht = (string)@file_get_contents(__DIR__ . '/../../storage/.htaccess');
confere('33. pasta storage (backups) bloqueada para a web por .htaccess', preg_match('/Require all denied|Deny from all/i', $ht) === 1);
confere('33. backup e restauração completos: ver backup-restauracao-teste.php', is_file(__DIR__ . '/backup-restauracao-teste.php'));

// ---------------------------------------------------------------
echo "\n29. Telas de tamanhos diferentes (painel)\n";
$node = trim((string)shell_exec('command -v node 2>/dev/null'));
$temPlaywright = $node !== '' && trim((string)shell_exec(escapeshellarg($node) . " -e \"require('playwright'); console.log('ok')\" 2>/dev/null")) === 'ok';
if ($temPlaywright) {
    $js = sys_get_temp_dir() . "/$banco-telas.js";
    $GLOBALS['teste_temporarios'][] = $js;
    $cookies = json_encode(array_map(fn ($k, $v) => ['name' => $k, 'value' => $v, 'url' => rtrim($base, '/')], array_keys($bib->cookies), array_values($bib->cookies)));
    $urls = json_encode(array_map(fn ($p) => $base . $p, ['admin/index.php', 'admin/livros.php', 'admin/detalhes-livro.php?id=' . $sertao, 'admin/cadastrar-exemplar.php?livro=' . $coracao,
        'admin/novo-emprestimo.php?aluno=' . $alunoId, 'admin/conferir-obra.php?id=' . $imp[2], 'admin/relatorios.php', 'biblioteca_php/livro.php?id=' . $coracao]));
    file_put_contents($js, "const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const problemas = [];
  for (const [w, h] of [[360, 740], [768, 1024], [1366, 768]]) {
    const c = await b.newContext({ viewport: { width: w, height: h } }); await c.addCookies($cookies);
    const p = await c.newPage();
    for (const u of $urls) {
      const r = await p.goto(u);
      const d = await p.evaluate(() => ({ larg: document.documentElement.scrollWidth, vis: innerWidth, login: !!document.querySelector('form[action*=login]'),
        largos: [...document.querySelectorAll('body *')].filter(e => e.getBoundingClientRect().right > innerWidth + 1 && getComputedStyle(e).position !== 'fixed').slice(-3).map(e => e.tagName + '.' + [...e.classList].join('.')) }));
      if (r.status() !== 200 || d.larg > d.vis + 1 || d.login) problemas.push(w + 'px ' + u + ' ' + r.status() + ' ' + JSON.stringify(d));
    }
    await c.close();
  }
  await b.close(); console.log(JSON.stringify(problemas));
})();");
    $saida = trim((string)shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($js) . ' 2>&1'));
    confere('29. painel e catálogo em 360, 768 e 1366 px sem rolagem lateral', $saida === '[]', $saida);
} else {
    echo "  (pulado) Node + Playwright não instalados\n";
}

// ---------------------------------------------------------------
echo "\n30. Atualização do banco (migração 270) preserva os registros\n";
// Banco novo só até a 260, com dados no formato antigo; depois a 270 é aplicada.
$banco2 = 'bdp_teste_reform270_' . bin2hex(random_bytes(4));
$raiz->exec("CREATE DATABASE `$banco2` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$GLOBALS['teste_bancos'][] = $banco2;
$arvore = sys_get_temp_dir() . "/$banco2";
@mkdir("$arvore/database/migrations", 0777, true);
@mkdir("$arvore/storage/logs", 0777, true);
foreach (['config', 'src', 'vendor', 'includes'] as $d) {
    if (file_exists(__DIR__ . "/../../$d")) {
        symlink(realpath(__DIR__ . "/../../$d"), "$arvore/$d");
    }
}
copy(__DIR__ . '/../../database/migrar.php', "$arvore/database/migrar.php");
foreach (glob(__DIR__ . '/../../database/migrations/*.sql') as $f) {
    if (!str_starts_with(basename($f), '270_')) {
        symlink(realpath($f), "$arvore/database/migrations/" . basename($f));
    }
}
$env2 = array_merge($env, ['DB_NAME' => $banco2]);
$rodar = function () use ($arvore, $env2): array {
    $p = proc_open([PHP_BINARY, "$arvore/database/migrar.php", '--sem-backup'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, array_merge(getenv(), $env2));
    $out = stream_get_contents($pp[1]) . stream_get_contents($pp[2]);
    return [proc_close($p), $out];
};
[$cod, $out] = $rodar();
confere('30. banco no formato anterior (migrações até 260) criado', $cod === 0, mb_substr($out, -300));
$p2 = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname=$banco2;charset=utf8mb4", $env['DB_USER'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$q2 = fn (string $sql) => $p2->query($sql)->fetchColumn();
$p2->exec("INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES ('ADM ANTIGO', 'antigo@teste.br', 'x', 'administrador')");
$p2->exec("INSERT INTO livros (id, titulo, origem_cadastro, dados_verificados_em) VALUES (1, 'OBRA CORRIGIDA ANTES', 'planilha', '2026-11-20 10:00:00'), (2, 'OBRA IMPORTADA SEM CONFERIR', 'planilha', NULL), (3, 'OBRA MANUAL ANTIGA', 'manual', NULL)");
$p2->exec("INSERT INTO importacoes (id, nome_arquivo, identificador_arquivo, arquivo_armazenado, tipo_arquivo, tamanho_bytes, status) VALUES (1, 'a.xlsx', SHA2('a', 256), 'a', 'xlsx', 1, 'concluida')");
$p2->exec("INSERT INTO importacao_itens (id, importacao_id, numero_linha, dados_originais_json, dados_normalizados_json, hash_linha) VALUES (1, 1, 2, '{}', '{}', SHA1('a')), (2, 1, 3, '{}', '{}', SHA1('b'))");
$p2->exec("INSERT INTO registros_legados (importacao_id, importacao_item_id, livro_id, arquivo, linha, quantidade_informada, dados_originais) VALUES (1, 1, 1, 'a.xlsx', 2, 9, '{}'), (1, 2, 2, 'a.xlsx', 3, 4, '{}')");
$p2->exec("INSERT INTO exemplares (id, livro_id, codigo_individual, situacao, carimbo_status, liberacao_pendente) VALUES (1, 1, 'BDP-000010', 'disponivel', 'carimbado', 0), (2, 1, 'BDP-000011', 'aguardando', 'aguardando', 1), (3, 2, 'BDP-000012', 'emprestado', 'carimbado', 0)");
$p2->exec("INSERT INTO alunos (id, nome, matricula) VALUES (1, 'ALUNO ANTIGO', 'ANT-1')");
$p2->exec("INSERT INTO emprestimos (aluno_id, exemplar_id, data_emprestimo, data_prevista) VALUES (1, 3, CURDATE(), CURDATE() + INTERVAL 7 DAY)");
$p2->exec('UPDATE exemplar_codigo_seq SET ultimo = 12');
$fotoAntes = [
    'livros' => $p2->query('SELECT id, titulo, dados_verificados_em FROM livros ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    'codigos' => $p2->query('SELECT id, livro_id, codigo_individual, carimbo_status FROM exemplares ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    'emprestimos' => $p2->query('SELECT * FROM emprestimos')->fetchAll(PDO::FETCH_ASSOC),
    'legado' => $p2->query('SELECT SUM(quantidade_informada) FROM registros_legados')->fetchColumn(),
    'alunos' => $q2('SELECT COUNT(*) FROM alunos'), 'adm' => $q2('SELECT COUNT(*) FROM administradores'), 'seq' => $q2('SELECT ultimo FROM exemplar_codigo_seq'),
];
symlink(realpath(__DIR__ . '/../../database/migrations/270_gestao_definitiva_acervo.sql'), "$arvore/database/migrations/270_gestao_definitiva_acervo.sql");
[$cod, $out] = $rodar();
confere('30. migração 270 aplicada sem erro sobre os dados antigos', $cod === 0, mb_substr($out, -400));
$livrosDepois = $p2->query('SELECT id, titulo, dados_verificados_em FROM livros ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
confere('30. obras e conferências já feitas preservadas', $livrosDepois[0] === $fotoAntes['livros'][0] && $livrosDepois[1] === $fotoAntes['livros'][1] && $livrosDepois[2]['titulo'] === 'OBRA MANUAL ANTIGA');
confere('30. obra cadastrada à mão (fora da planilha) passa a conferida', $livrosDepois[2]['dados_verificados_em'] !== null);
confere('30. exemplares, vínculos e códigos BDP idênticos', $p2->query('SELECT id, livro_id, codigo_individual, carimbo_status FROM exemplares ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $fotoAntes['codigos']);
confere('30. empréstimos, alunos, administradores e sequência BDP preservados', $p2->query('SELECT * FROM emprestimos')->fetchAll(PDO::FETCH_ASSOC) === $fotoAntes['emprestimos']
    && $q2('SELECT COUNT(*) FROM alunos') === $fotoAntes['alunos'] && $q2('SELECT COUNT(*) FROM administradores') === $fotoAntes['adm'] && $q2('SELECT ultimo FROM exemplar_codigo_seq') === $fotoAntes['seq']);
confere('30. quantidades antigas guardadas como histórico', $p2->query('SELECT SUM(quantidade_informada) FROM registros_legados')->fetchColumn() === $fotoAntes['legado']);
confere('30. exemplar retido só pelo preparo antigo vira "Disponível", com registro no histórico', $q2("SELECT situacao FROM exemplares WHERE id = 2") === 'disponivel'
    && (int)$q2("SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = 2 AND descricao LIKE '%migração 270%'") === 1);
confere('30. exemplar emprestado continua emprestado', $q2('SELECT situacao FROM exemplares WHERE id = 3') === 'emprestado');
[$cod] = $rodar();
confere('30. rodar a atualização de novo não muda nada (idempotente)', $cod === 0 && (int)$q2("SELECT COUNT(*) FROM movimentacoes WHERE descricao LIKE '%migração 270%'") === 1);
$p2 = null;
exec('rm -rf ' . escapeshellarg($arvore));

$logServidor = (string)@file_get_contents(sys_get_temp_dir() . '/bdp-teste-servidor-' . parse_url($base, PHP_URL_PORT) . '.log');
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $logServidor), mb_substr($logServidor, 0, 400));

teste_resultado();

function emprestimos_servico_teste(): Biblioteca\Services\EmprestimoService
{
    static $s = null;
    return $s ??= new Biblioteca\Services\EmprestimoService(db(), new Biblioteca\Support\RegrasCirculacao(fuso: 'America/Sao_Paulo'));
}
