<?php
/**
 * Gêneros da planilha Catalogar (migração 290) e database/vincular-generos.php.
 *
 * Uso: php admin/tests/generos-planilha-teste.php
 * Banco temporário "bdp_teste_generos_*", apagado no final. O banco do .env nunca é usado.
 */
require __DIR__ . '/suporte.php';

use Biblioteca\Support\Texto;

[$raiz, $banco, $env] = teste_banco_temporario('generos', [], true);
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$dados = json_decode((string)file_get_contents(__DIR__ . '/../../database/dados/generos-planilha.json'), true);
$nomes = array_column($dados['generos'], 'nome');
$migrar = function () use (&$saidaMigrar): int {
    $saidaMigrar = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../database/migrar.php') . ' 2>&1', $saidaMigrar, $c);
    return $c;
};
$script = function (bool $aplicar = false): array {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../database/vincular-generos.php') . ($aplicar ? ' --aplicar' : '') . ' 2>&1', $s, $c);
    return [$c, implode("\n", $s)];
};

echo "\nLista de gêneros\n";
confere('41 gêneros com nome e descrição', count($nomes) === 41 && count(array_filter($dados['generos'], fn ($g) => trim($g['descricao']) !== '' && mb_strlen($g['nome']) <= 80 && mb_strlen($g['descricao']) <= 255)) === 41);
confere('nenhum nome repetido (sem contar acentos e maiúsculas)', count(array_unique(array_map([Texto::class, 'chave'], $nomes))) === 41);
confere('toda regra aponta para um gênero da lista', !array_diff(array_unique(array_column($dados['regras'], 1)), $nomes));

echo "\nMigração 290 num banco novo\n";
confere('os 41 gêneros viram categorias ativas', $num('SELECT COUNT(*) FROM categorias WHERE arquivado_em IS NULL') === 41);
confere('com a descrição', $num("SELECT COUNT(*) FROM categorias WHERE nome = 'Poesia' AND descricao LIKE 'Poemas%'") === 1);

echo "\nMigração 290 num banco que já tem categorias\n";
// Simula o site: algumas categorias já cadastradas antes da 290, uma delas com outra grafia.
$pdo->exec("DELETE FROM categorias");
$pdo->exec("DELETE FROM schema_migracoes WHERE arquivo LIKE '290_%'");
$pdo->exec("INSERT INTO categorias (nome, descricao) VALUES ('POESIA', 'cadastrada pela bibliotecária'), ('Fantasia', NULL)");
$pdo->exec("INSERT INTO categorias (nome, descricao, arquivado_em) VALUES ('Teatro', 'desativada antes', NOW())");
$poesiaAntiga = $num("SELECT id FROM categorias WHERE nome = 'POESIA'");
confere('migrar.php aplica a 290 de novo sem erro', $migrar() === 0, implode("\n", $saidaMigrar));
confere('“POESIA” existente não é duplicada nem alterada', $num("SELECT COUNT(*) FROM categorias WHERE nome = 'Poesia' AND arquivado_em IS NULL") === 1
    && $num("SELECT COUNT(*) FROM categorias WHERE id = ? AND nome = 'POESIA' AND descricao = 'cadastrada pela bibliotecária'", [$poesiaAntiga]) === 1);
confere('categoria que não é da planilha (Fantasia) continua', $num("SELECT COUNT(*) FROM categorias WHERE nome = 'Fantasia' AND arquivado_em IS NULL") === 1);
confere('total: 40 novas + Poesia + Fantasia', $num('SELECT COUNT(*) FROM categorias WHERE arquivado_em IS NULL') === 42);
confere('a desativada continua desativada (e Teatro ativa existe)', $num("SELECT COUNT(*) FROM categorias WHERE nome = 'Teatro' AND arquivado_em IS NOT NULL AND descricao = 'desativada antes'") === 1
    && $num("SELECT COUNT(*) FROM categorias WHERE nome = 'Teatro' AND arquivado_em IS NULL") === 1);
$antes = $num('SELECT COUNT(*) FROM categorias');
$pdo->exec("DELETE FROM schema_migracoes WHERE arquivo LIKE '290_%'");
confere('rodar a 290 outra vez não acrescenta nada', $migrar() === 0 && $num('SELECT COUNT(*) FROM categorias') === $antes);

echo "\nLigar obras aos gêneros\n";
$cat = fn (string $nome) => $num('SELECT id FROM categorias WHERE nome = ? AND arquivado_em IS NULL', [$nome]);
$livro = function (string $titulo, ?string $assunto) use ($pdo): int {
    $pdo->prepare("INSERT INTO livros (titulo, assunto, origem_cadastro) VALUES (?, ?, 'planilha')")->execute([$titulo, $assunto]);
    return (int)$pdo->lastInsertId();
};
$l = [
    'poesia' => $livro('LIVRO FICTÍCIO DE POEMAS', 'PEOEMAS'),
    'infanto' => $livro('LIVRO FICTÍCIO JUVENIL', 'LITERATURA INFANTO-JUVENIL'),
    'mt' => $livro('LIVRO FICTÍCIO DE MT', 'HISTÓRIA DE MATO GROSSO'),
    'psico' => $livro('LIVRO FICTÍCIO DE PSICOLOGIA', 'PSICOLOGIA DO DESENVOLVIMENTO'),
    'edfis' => $livro('LIVRO FICTÍCIO DE ESPORTE', 'EDUCAÇÃO FÍSICA'),
    'vazio' => $livro('LIVRO FICTÍCIO SEM ASSUNTO', null),
    'estranho' => $livro('LIVRO FICTÍCIO ESTRANHO', 'XYZW'),
    'jatem' => $livro('LIVRO FICTÍCIO JÁ CLASSIFICADO', 'ROMANCE'),
    'legado' => $livro('LIVRO FICTÍCIO SÓ NA PLANILHA', ''),
];
$pdo->prepare('INSERT INTO livro_categorias (livro_id, categoria_id, principal) VALUES (?, ?, 1)')->execute([$l['jatem'], $cat('Fantasia')]);
// Assunto só no registro original da planilha.
$pdo->prepare("INSERT INTO importacoes (nome_arquivo, identificador_arquivo, arquivo_armazenado, tipo_arquivo, tamanho_bytes, status) VALUES ('planilha-ficticia.xlsx', ?, 'x.xlsx', 'xlsx', 100, 'concluida')")->execute([hash('sha256', 'ficticia')]);
$imp = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO importacao_itens (importacao_id, numero_linha, dados_originais_json, dados_normalizados_json, hash_linha) VALUES (?, 2, '{}', '{}', ?)")->execute([$imp, sha1('linha')]);
$item = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO registros_legados (importacao_id, importacao_item_id, livro_id, arquivo, linha, assunto_original, quantidade_informada, dados_originais) VALUES (?, ?, ?, 'planilha-ficticia.xlsx', 2, 'CRONICAS', 1, '{}')")->execute([$imp, $item, $l['legado']]);
$vinculos = $num('SELECT COUNT(*) FROM livro_categorias');

[$c, $out] = $script();
confere('prévia termina sem erro', $c === 0, $out);
confere('prévia conta 6 obras a ligar e 2 sem gênero', str_contains($out, 'vão ganhar gênero: 6') && str_contains($out, 'ficam sem gênero (Assunto vazio ou não reconhecido): 2'), $out);
confere('prévia não altera nada', $num('SELECT COUNT(*) FROM livro_categorias') === $vinculos);
confere('prévia grava o relatório em storage/logs', str_contains((string)@file_get_contents(__DIR__ . '/../../storage/logs/vincular-generos.md'), 'só prévia'));

$backups = $num('SELECT COUNT(*) FROM backups');
[$c, $out] = $script(true);
confere('--aplicar termina sem erro', $c === 0 && str_contains($out, 'Pronto: 6 obra(s)'), $out);
confere('faz cópia de segurança conferida antes', $num('SELECT COUNT(*) FROM backups') === $backups + 1 && str_contains($out, 'Cópia de segurança: biblioteca-dom-pedro-ii-antes-de-generos-'));
$genero = fn (int $id) => (string)db_query('SELECT c.nome FROM livro_categorias lc JOIN categorias c ON c.id = lc.categoria_id WHERE lc.livro_id = ? AND lc.principal = 1', [$id])->fetchColumn();
confere('“PEOEMAS” → a categoria Poesia que já existia', $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ? AND categoria_id = ?', [$l['poesia'], $poesiaAntiga]) === 1);
confere('“LITERATURA INFANTO-JUVENIL” → Literatura infantojuvenil', $genero($l['infanto']) === 'Literatura infantojuvenil');
confere('“HISTÓRIA DE MATO GROSSO” → História de Mato Grosso', $genero($l['mt']) === 'História de Mato Grosso');
confere('“PSICOLOGIA DO DESENVOLVIMENTO” → Psicologia', $genero($l['psico']) === 'Psicologia');
confere('“EDUCAÇÃO FÍSICA” → Esportes e educação física', $genero($l['edfis']) === 'Esportes e educação física');
confere('Assunto só no registro da planilha (CRONICAS) → Crônicas', $genero($l['legado']) === 'Crônicas');
confere('obra sem Assunto e Assunto desconhecido ficam sem categoria', $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id IN (?, ?)', [$l['vazio'], $l['estranho']]) === 0);
confere('obra que já tinha categoria não muda', $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ?', [$l['jatem']]) === 1 && $genero($l['jatem']) === 'Fantasia');
confere('Assunto das obras não é alterado', $num("SELECT COUNT(*) FROM livros WHERE id = ? AND assunto = 'PEOEMAS'", [$l['poesia']]) === 1);
confere('fica registrado no histórico de ações', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'categoria.vincular_generos'") === 1);
[$c, $out] = $script(true);
confere('rodar de novo não liga nada a mais', $c === 0 && str_contains($out, 'Nada para ligar') && $num('SELECT COUNT(*) FROM livro_categorias') === $vinculos + 6);

echo "\nObras sem gênero: lista e escolha à mão\n";
$l['manual1'] = $livro('O GARIMPEIRO DO RIO DAS GARÇAS', null);
$l['manual2'] = $livro('NOVA ENCICLOPÉDIA BARSA', '.');
$l['manual3'] = $livro('LIVRO FICTÍCIO TROCADO', null);
$pdo->prepare("INSERT INTO autores (nome) VALUES ('MONTEIRO LOBATO')")->execute();
$pdo->prepare('INSERT INTO livro_autores (livro_id, autor_id) VALUES (?, ?)')->execute([$l['manual1'], (int)$pdo->lastInsertId()]);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../database/vincular-generos.php') . ' --listar 2>&1', $s, $c);
$lista = (string)@file_get_contents(__DIR__ . '/../../storage/logs/obras-sem-genero.md');
confere('--listar grava as obras sem gênero com número, título e autor', $c === 0 && str_contains($lista, $l['manual1'] . ' | O GARIMPEIRO DO RIO DAS GARÇAS |') && str_contains($lista, 'MONTEIRO LOBATO') && str_contains($lista, (string)$l['vazio'] . ' | LIVRO FICTÍCIO SEM ASSUNTO'), $lista);
confere('--listar não altera nada', $num('SELECT COUNT(*) FROM livro_categorias') === $vinculos + 6);
$json = tempnam(sys_get_temp_dir(), 'gen');
$GLOBALS['teste_temporarios'][] = $json;
file_put_contents($json, json_encode([
    ['id' => $l['manual1'], 'titulo' => 'O Garimpeiro do Rio das Garças', 'genero' => 'Literatura infantojuvenil'],
    ['id' => $l['manual2'], 'titulo' => 'NOVA ENCICLOPÉDIA BARSA', 'genero' => 'Enciclopédias, dicionários e atlas'],
    ['id' => $l['manual3'], 'titulo' => 'OUTRO TÍTULO QUALQUER', 'genero' => 'Romance'],
    ['id' => $l['jatem'], 'titulo' => 'LIVRO FICTÍCIO JÁ CLASSIFICADO', 'genero' => 'Romance'],
], JSON_UNESCAPED_UNICODE));
putenv("BDP_GENEROS_OBRAS=$json");
[$c, $out] = $script(true);
putenv('BDP_GENEROS_OBRAS');
confere('escolha à mão: liga as obras do arquivo', $c === 0 && str_contains($out, 'Pronto: 2 obra(s)'), $out);
confere('obra escolhida à mão recebe o gênero', $genero($l['manual1']) === 'Literatura infantojuvenil' && $genero($l['manual2']) === 'Enciclopédias, dicionários e atlas');
confere('número com título diferente não liga nada', $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ?', [$l['manual3']]) === 0);
confere('obra que já tinha categoria continua com a dela', $genero($l['jatem']) === 'Fantasia' && $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ?', [$l['jatem']]) === 1);

echo "\nSite público\n";
$base = teste_servidor($env);
$h = (string)@file_get_contents($base . 'biblioteca_php/generos.php');
confere('página Categorias mostra os gêneros que têm obras', str_contains($h, 'Literatura infantojuvenil') && str_contains($h, 'História de Mato Grosso') && str_contains($h, 'Crônicas'));
confere('gênero sem nenhuma obra não aparece', !str_contains($h, 'Pesquisa e metodologia'));

foreach (glob(__DIR__ . '/../../storage/backups/biblioteca-dom-pedro-ii-antes-de-generos-*.sql') ?: [] as $f) {
    if (filemtime($f) >= time() - 600) {
        @unlink($f);
    }
}
teste_resultado();
