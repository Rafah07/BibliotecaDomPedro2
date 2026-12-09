<?php
/**
 * Teste dos rankings de leitura ("Mais lidos"): relatório do painel (livros, autores, turmas e alunos),
 * página pública e destaques da página inicial que só aparecem com empréstimos suficientes,
 * nome abreviado dos alunos (primeiro nome, inicial e turma), chaves de desligar em Site público
 * e exportação. Banco temporário "bdp_teste_maislidos_*", com dados FICTÍCIOS, apagado no final.
 *
 * Uso: php admin/tests/mais-lidos-teste.php
 */
require __DIR__ . '/suporte.php';

use Biblioteca\Services\CatalogoService;
use Biblioteca\Services\RelatorioService;

[$raiz, $banco, $env] = teste_banco_temporario('maislidos');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'SenhaRanking-' . bin2hex(random_bytes(3));
$pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute(['Solange Fictícia', 'bib@teste.br', password_hash($senha, PASSWORD_DEFAULT), 'bibliotecaria']);
$bibId = (int)$pdo->lastInsertId();

echo "\n1. Nome abreviado do aluno\n";
confere('primeiro nome, inicial do último sobrenome e turma', RelatorioService::nomePublico('ANA CLARA DOS SANTOS', '2ºB') === 'Ana S. · 2ºB', RelatorioService::nomePublico('ANA CLARA DOS SANTOS', '2ºB'));
confere('partícula final não vira inicial', RelatorioService::nomePublico('João Pedro da Silva e Souza', '9A') === 'João S. · 9A');
confere('sem turma e sem sobrenome', RelatorioService::nomePublico('  Kauã  ', null) === 'Kauã');

// ---------- Dados fictícios ----------
$livros = [];
foreach (['DOM CASMURRO' => 'MACHADO DE ASSIS', 'O CORTIÇO' => 'ALUÍSIO AZEVEDO', 'MEMÓRIAS PÓSTUMAS' => 'MACHADO DE ASSIS', 'CAPITÃES DA AREIA' => 'JORGE AMADO', 'LIVRO OCULTO' => 'AUTOR OCULTO'] as $titulo => $autor) {
    $pdo->prepare("INSERT INTO livros (titulo, origem_cadastro, oculto_catalogo) VALUES (?, 'manual', ?)")->execute([$titulo, $titulo === 'LIVRO OCULTO' ? 1 : 0]);
    $id = (int)$pdo->lastInsertId();
    $autorId = $num('SELECT id FROM autores WHERE nome = ?', [$autor]);
    if (!$autorId) {
        $pdo->prepare('INSERT INTO autores (nome) VALUES (?)')->execute([$autor]);
        $autorId = (int)$pdo->lastInsertId();
    }
    $pdo->prepare('INSERT INTO livro_autores (livro_id, autor_id, ordem) VALUES (?, ?, 1)')->execute([$id, $autorId]);
    $pdo->prepare("INSERT INTO exemplares (livro_id, codigo_individual, situacao) VALUES (?, ?, 'disponivel')")->execute([$id, sprintf('BDP-%06d', $id)]);
    $livros[$titulo] = ['id' => $id, 'ex' => (int)$pdo->lastInsertId()];
}
$alunos = [];
foreach ([['ANA CLARA DOS SANTOS', '2ºB', 1], ['BRUNO LIMA', '2ºB', 1], ['CARLA MENDES ROCHA', '3ºA', 1], ['DIEGO INATIVO FARIAS', '3ºA', 0]] as $i => [$nome, $turma, $ativo]) {
    $pdo->prepare('INSERT INTO alunos (nome, matricula, turma, ativo) VALUES (?, ?, ?, ?)')->execute([$nome, 'FIC-RANK-' . $i, $turma, $ativo]);
    $alunos[$nome] = (int)$pdo->lastInsertId();
}
$emprestar = function (string $titulo, string $aluno, int $diasAtras = 10) use ($pdo, $livros, $alunos, $bibId) {
    $pdo->prepare('INSERT INTO emprestimos (exemplar_id, aluno_id, data_emprestimo, data_prevista, data_devolucao, emprestado_por) VALUES (?, ?, NOW() - INTERVAL ? DAY, CURDATE() - INTERVAL ? DAY, NOW() - INTERVAL ? DAY, ?)')
        ->execute([$livros[$titulo]['ex'], $alunos[$aluno], $diasAtras, $diasAtras - 7, $diasAtras - 5, $bibId]);
};

$base = teste_servidor($env);
$visitante = new TesteNavegador($base);

echo "\n2. Sem empréstimos suficientes: nada aparece no site\n";
for ($i = 0; $i < 4; $i++) {
    $emprestar('DOM CASMURRO', 'ANA CLARA DOS SANTOS');
}
[, $h] = $visitante->ir('index.php');
confere('página inicial sem as seções de ranking nem item no menu', !str_contains($h, 'Livros mais emprestados') && !str_contains($h, 'Autores mais lidos') && !str_contains($h, 'mais-lidos.php'));
[$s, $h] = $visitante->ir('biblioteca_php/mais-lidos.php');
confere('página Mais lidos explica que ainda está sendo preparada', $s === 200 && str_contains($h, 'ainda estão sendo preparados') && !str_contains($h, 'Ana'));

echo "\n3. Com empréstimos suficientes\n";
foreach ([['DOM CASMURRO', 'BRUNO LIMA'], ['DOM CASMURRO', 'CARLA MENDES ROCHA'], ['O CORTIÇO', 'ANA CLARA DOS SANTOS'], ['O CORTIÇO', 'BRUNO LIMA'],
          ['MEMÓRIAS PÓSTUMAS', 'ANA CLARA DOS SANTOS'], ['CAPITÃES DA AREIA', 'CARLA MENDES ROCHA'], ['CAPITÃES DA AREIA', 'DIEGO INATIVO FARIAS'],
          ['LIVRO OCULTO', 'DIEGO INATIVO FARIAS'], ['LIVRO OCULTO', 'DIEGO INATIVO FARIAS'], ['LIVRO OCULTO', 'DIEGO INATIVO FARIAS'], ['LIVRO OCULTO', 'DIEGO INATIVO FARIAS'], ['LIVRO OCULTO', 'DIEGO INATIVO FARIAS']] as [$t, $a]) {
    $emprestar($t, $a);
}
$emprestar('O CORTIÇO', 'BRUNO LIMA', 500); // fora dos últimos 12 meses
[, $h] = $visitante->ir('index.php');
confere('página inicial mostra "Livros mais emprestados" e "Autores mais lidos"', str_contains($h, 'Livros mais emprestados') && str_contains($h, 'Autores mais lidos') && str_contains($h, 'mais-lidos.php'));
confere('pódio com degraus na página inicial', substr_count($h, 'class="podio-degraus"') === 2 && str_contains($h, 'podio-item--1'));
confere('Dom Casmurro em 1º lugar com 6 empréstimos', (bool)preg_match('/1º lugar: <\/span><a[^>]*>DOM CASMURRO<\/a><\/strong><span class="podio-detalhe">6 empréstimos/', $h));
confere('Machado de Assis é o autor mais lido (7)', (bool)preg_match('/1º lugar: <\/span><a[^>]*>MACHADO DE ASSIS<\/a><\/strong><span class="podio-detalhe">7 empréstimos/', $h));
confere('livro oculto do catálogo não aparece', !str_contains($h, 'LIVRO OCULTO') && !str_contains($h, 'AUTOR OCULTO'));
[$s, $h] = $visitante->ir('biblioteca_php/mais-lidos.php');
confere('página Mais lidos com livros, autores, alunos e turmas', $s === 200 && str_contains($h, 'Alunos que mais leram') && str_contains($h, 'Turmas que mais leram') && str_contains($h, 'Autores mais lidos'));
confere('cada ranking vai só até o 5º lugar', !str_contains($h, '6º lugar') && substr_count($h, 'class="podio-degraus"') === 4);
confere('aluno aparece só como primeiro nome, inicial e turma', str_contains($h, 'Ana S. · 2ºB') && str_contains($h, 'Bruno L. · 2ºB') && str_contains($h, 'Carla R. · 3ºA'));
confere('nome completo, matrícula e aluno inativo nunca aparecem', !str_contains($h, 'ANA CLARA') && !str_contains($h, 'SANTOS') && !str_contains($h, 'FIC-RANK') && !str_contains($h, 'Diego') && !str_contains($h, 'DIEGO'));
confere('últimos 12 meses ignoram o empréstimo antigo (O Cortiço com 2)', (bool)preg_match('/>O CORTIÇO<\/a><\/strong><span[^>]*>2 empréstimos/', $h) && !str_contains($h, '3 empréstimos'));
[, $h] = $visitante->ir('biblioteca_php/mais-lidos.php?periodo=tudo');
confere('"Desde o início" conta o empréstimo antigo', str_contains($h, '3 empréstimos'));
[, $h] = $visitante->ir('biblioteca_php/mais-lidos.php?periodo=%3Cscript%3E');
confere('período inválido volta para 12 meses sem refletir o texto', !str_contains($h, '<script>alert') && !str_contains($h, '%3Cscript'));
[, $h] = $visitante->ir('biblioteca_php/catalogo.php');
confere('menu do site ganha "Mais lidos"', str_contains($h, 'biblioteca_php/mais-lidos.php'));

echo "\n4. Painel: relatório Mais lidos\n";
$bib = new TesteNavegador($base);
confere('entra no painel', $bib->entrar('bib@teste.br', $senha) === 200);
[$s, $h] = $bib->ir('admin/relatorios.php?secao=leitura&periodo=todo');
confere('aba Mais lidos abre com os quatro rankings', $s === 200 && str_contains($h, 'Livros mais emprestados no período') && str_contains($h, 'Autores mais lidos no período')
    && str_contains($h, 'Turmas que mais leram no período') && str_contains($h, 'Alunos que mais leram no período'), teste_sem_erro_tecnico($h) ? '' : 'erro técnico');
confere('alunos no painel com nome completo e "como aparece no site"', str_contains($h, 'ANA CLARA DOS SANTOS') && str_contains($h, 'Ana S. · 2ºB') && str_contains($h, 'Não aparece (inativo)'));
confere('indicadores: leitores diferentes e autores diferentes', str_contains($h, 'Leitores diferentes') && str_contains($h, 'Autores diferentes lidos'));
[$s, $csv] = $bib->ir('admin/relatorios.php?secao=leitura&periodo=todo&tabela=autores_mais_lidos&formato=csv');
confere('exporta autores mais lidos em CSV', $s === 200 && str_contains($csv, 'MACHADO DE ASSIS'));
[$s, $h] = $bib->ir('admin/relatorios.php?secao=emprestimos');
confere('aba Empréstimos continua funcionando', $s === 200 && str_contains($h, 'Empréstimos do período'));
$t = $bib->csrf('admin/site-publico.php');
[, $h] = $bib->ir('admin/site-publico.php');
confere('Site público mostra as chaves e que já há empréstimos suficientes', str_contains($h, 'id="mais-lidos"') && str_contains($h, 'Tirar só o ranking de alunos do site') && str_contains($h, 'Já há empréstimos suficientes'));

echo "\n5. Chaves de desligar\n";
$campos = ['csrf' => $t];
foreach (\Biblioteca\Services\SiteConteudo::CAMPOS as $k => $c) {
    $campos[$k] = '';
}
$bib->ir('admin/site-publico.php', ['ocultar_ranking_alunos' => '1'] + $campos);
$visitante = new TesteNavegador($base);
[, $h] = $visitante->ir('biblioteca_php/mais-lidos.php');
confere('ranking de alunos desligado: alunos somem, livros continuam', !str_contains($h, 'Alunos que mais leram') && !str_contains($h, 'Ana S.') && str_contains($h, 'Livros mais emprestados'));
$bib->ir('admin/site-publico.php', ['ocultar_rankings' => '1'] + $campos);
$visitante = new TesteNavegador($base);
[, $h] = $visitante->ir('index.php');
confere('rankings desligados: somem da página inicial e do menu', !str_contains($h, 'Livros mais emprestados') && !str_contains($h, 'mais-lidos.php'));
[, $h] = $visitante->ir('biblioteca_php/mais-lidos.php');
confere('rankings desligados: a página não mostra nada', str_contains($h, 'ainda estão sendo preparados') && !str_contains($h, 'DOM CASMURRO'));
$bib->ir('admin/site-publico.php', $campos);
[, $h] = (new TesteNavegador($base))->ir('biblioteca_php/mais-lidos.php');
confere('religando, tudo volta', str_contains($h, 'Ana S. · 2ºB'));

$log = (string)@file_get_contents(sys_get_temp_dir() . '/bdp-teste-servidor-' . parse_url($base, PHP_URL_PORT) . '.log');
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), mb_substr($log, 0, 600));
teste_resultado();
