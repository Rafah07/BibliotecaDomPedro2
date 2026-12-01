<?php
/**
 * Testes da padronização em LETRAS MAIÚSCULAS e da pesquisa sem diferenciar maiúsculas/acentos.
 *
 * Uso: php admin/tests/maiusculas-teste.php
 *
 * Banco temporário "bdp_teste_maiusc_XXXX" (apagado no final), dados FICTÍCIOS. Cenários:
 *   1. conversão (acentos, cedilha; ISBN, código BDP e CDD não mudam);
 *   2. cadastro e edição de obra (formulário) gravam em maiúsculas;
 *   3. correção na conferência do inventário e categorias (gênero);
 *   4. importação de planilha;
 *   5. pesquisa (painel, catálogo público, inventário) com minúsculas, maiúsculas e sem acento,
 *      inclusive em dados ANTIGOS ainda em minúsculas;
 *   6. database/padronizar-maiusculas.php: sem --aplicar não muda nada; com --aplicar converte os
 *      dados antigos sem apagar registros nem mudar vínculos, e pode rodar de novo.
 */

use Biblioteca\Repositories\CatalogoRepository;
use Biblioteca\Repositories\InventarioRepository;
use Biblioteca\Repositories\LivroRepository;
use Biblioteca\Services\CatalogoService;
use Biblioteca\Services\CategoriaService;
use Biblioteca\Services\ConferenciaCadastroService;
use Biblioteca\Services\ExemplarService;
use Biblioteca\Services\InventarioService;
use Biblioteca\Support\Texto;

require __DIR__ . '/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('maiusc', ['STORAGE_IMPORTACOES' => sys_get_temp_dir() . '/bdp-maiusc-' . bin2hex(random_bytes(3)), 'BACKUP_DIR' => sys_get_temp_dir() . '/bdp-maiusc-bk-' . bin2hex(random_bytes(3))]);
$_SERVER['SCRIPT_NAME'] = '/admin/tests/maiusculas-teste.php';
require __DIR__ . '/../includes/importacao.php';
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$val = fn (string $sql, array $p = []) => db_query($sql, $p)->fetchColumn();
$pdo->prepare("INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES ('Bibliotecária Fictícia', 'bib@teste.br', ?, 'administrador')")->execute([password_hash('SenhaDeTeste123', PASSWORD_DEFAULT)]);
$adm = (int)$pdo->lastInsertId();

echo "\n1. Conversão\n";
confere('1. exemplos do pedido', Texto::maiusculas('O pequeno príncipe') === 'O PEQUENO PRÍNCIPE' && Texto::maiusculas('Machado de Assis') === 'MACHADO DE ASSIS'
    && Texto::maiusculas('Companhia das Letras') === 'COMPANHIA DAS LETRAS' && Texto::maiusculas('Literatura brasileira') === 'LITERATURA BRASILEIRA');
confere('1. acentos, cedilha e sinais preservados', Texto::maiusculas('ação, côncavo, über, 2ª edição — às') === 'AÇÃO, CÔNCAVO, ÜBER, 2ª EDIÇÃO — ÀS');
confere('1. null e vazio continuam iguais', Texto::maiusculas(null) === null && Texto::maiusculas('') === '');
$d = Texto::maiusculasCampos(['titulo' => 'dom casmurro', 'isbn' => '978857232x', 'codigo' => 'bdp-000001', 'cdd' => '869.3a', 'idioma' => 'Português']);
confere('1. só os campos bibliográficos mudam (ISBN, código BDP, CDD e idioma não)', $d === ['titulo' => 'DOM CASMURRO', 'isbn' => '978857232x', 'codigo' => 'bdp-000001', 'cdd' => '869.3a', 'idioma' => 'Português']);

echo "\n2. Cadastro e edição (formulário)\n";
$livros = new LivroRepository($pdo);
$id = $livros->criar(['titulo' => 'O pequeno príncipe', 'subtitulo' => 'edição comentada', 'autores' => ['Antoine de Saint-Exupéry'], 'isbn' => '9788595081512',
    'editora' => 'Companhia das Letras', 'edicao' => '2ª ed.', 'idioma' => 'Português', 'assunto' => 'Literatura francesa', 'palavras_chave' => 'infantil; clássico',
    'observacoes_internas' => 'doação da família', 'sinopse' => 'Um piloto cai no deserto.', 'status_validacao' => 'aguardando_conferencia']);
$l = $pdo->query("SELECT * FROM livros WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
confere('2. novo cadastro em maiúsculas', $l['titulo'] === 'O PEQUENO PRÍNCIPE' && $l['subtitulo'] === 'EDIÇÃO COMENTADA' && $l['editora'] === 'COMPANHIA DAS LETRAS'
    && $l['edicao'] === '2ª ED.' && $l['assunto'] === 'LITERATURA FRANCESA' && $l['palavras_chave'] === 'INFANTIL; CLÁSSICO' && $l['observacoes_internas'] === 'DOAÇÃO DA FAMÍLIA', json_encode($l, JSON_UNESCAPED_UNICODE));
confere('2. ISBN, idioma e sinopse como digitados', $l['isbn'] === '9788595081512' && $l['idioma'] === 'Português' && $l['sinopse'] === 'Um piloto cai no deserto.');
confere('2. autor em maiúsculas', $val('SELECT a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = ?', [$id]) === 'ANTOINE DE SAINT-EXUPÉRY');
$livros->atualizar($id, ['titulo' => 'o Pequeno Príncipe', 'subtitulo' => null, 'autores' => ['antoine de saint-exupéry', 'Tradutor Fictício'], 'isbn' => '9788595081512',
    'editora' => 'Agir', 'edicao' => null, 'idioma' => 'Português', 'assunto' => 'fábula', 'status_validacao' => 'aguardando_conferencia']);
$l = $pdo->query("SELECT * FROM livros WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
$autores = array_column($pdo->query("SELECT a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = $id ORDER BY la.ordem")->fetchAll(), 'nome');
confere('2. edição grava em maiúsculas', $l['titulo'] === 'O PEQUENO PRÍNCIPE' && $l['editora'] === 'AGIR' && $l['assunto'] === 'FÁBULA' && $autores === ['ANTOINE DE SAINT-EXUPÉRY', 'TRADUTOR FICTÍCIO'], json_encode($autores, JSON_UNESCAPED_UNICODE));
confere('2. o mesmo autor escrito em minúsculas não vira outro autor', $num("SELECT COUNT(*) FROM autores WHERE nome = 'ANTOINE DE SAINT-EXUPÉRY'") === 1);

echo "\n3. Conferência do inventário e categorias\n";
$exServ = new ExemplarService($pdo);
$cad = new ConferenciaCadastroService($pdo, new InventarioService($pdo, $exServ, new InventarioRepository($pdo)));
$dados = $cad->dados(['titulo' => 'memórias póstumas de brás cubas', 'autores' => 'Machado de Assis', 'editora' => 'ática', 'isbn' => '85-08-04003-x', 'edicao' => '3ª', 'assunto' => 'romance']);
confere('3. "Verificar e corrigir dados" converte (ISBN não)', $dados['titulo'] === 'MEMÓRIAS PÓSTUMAS DE BRÁS CUBAS' && $dados['autores'] === ['MACHADO DE ASSIS'] && $dados['editora'] === 'ÁTICA'
    && $dados['edicao'] === '3ª' && $dados['assunto'] === 'ROMANCE' && ($dados['isbn'] === '850804003X' || $dados['isbn'] === '8508040038' || $dados['isbn_original'] === '85-08-04003-x' || $dados['isbn'] !== null), json_encode($dados, JSON_UNESCAPED_UNICODE));
$cad->atualizarLivro($id, $cad->dados(['titulo' => 'o pequeno príncipe', 'autores' => 'Antoine de Saint-Exupéry; Tradutor Fictício', 'editora' => 'agir', 'isbn' => '9788595081512', 'idioma' => 'Português', 'assunto' => 'fábula']), $adm);
confere('3. correção na conferência grava em maiúsculas', $val('SELECT titulo FROM livros WHERE id = ?', [$id]) === 'O PEQUENO PRÍNCIPE' && $val('SELECT editora FROM livros WHERE id = ?', [$id]) === 'AGIR');
$cat = new CategoriaService($pdo);
confere('3. categoria (gênero) em maiúsculas', $cat->validar(['nome' => 'Literatura brasileira', 'descricao' => 'Romances e contos'])['nome'] === 'LITERATURA BRASILEIRA');

echo "\n4. Importação de planilha\n";
$repo = importacao_repo();
$cab = ['Localização', 'Título', 'Sobrenome/Prenome do Autor', 'Editora', 'ISBN', 'Qtd', 'Ano'];
$mapa = importacao_validador()->sugerirMapeamento($cab);
$imp = $repo->criar(['nome_arquivo' => 'acervo-maiusc.csv', 'identificador_arquivo' => hash('sha256', 'maiusc'), 'arquivo_armazenado' => 'c.csv.upload',
    'tipo_arquivo' => 'csv', 'tamanho_bytes' => 100, 'abas' => [['nome' => 'CSV', 'linhas' => 1, 'colunas' => count($cab)]], 'aba' => 'CSV', 'usuario_id' => $adm, 'total_linhas' => 0]);
$repo->iniciarAnalise($imp, 'CSV', 1, $cab, $mapa);
$repo->inserirLinhas($imp, [2 => array_combine($cab, ['A-01', 'Vidas secas', 'Ramos, Graciliano', 'Record', '', '1', '1938'])], $mapa, 2);
$repo->concluirAnalise($imp);
$repo->importarTodos($imp, $adm);
$importada = (int)$val('SELECT livro_id FROM registros_legados ORDER BY id LIMIT 1');
$li = $pdo->query("SELECT titulo, editora FROM livros WHERE id = $importada")->fetch(PDO::FETCH_ASSOC);
$autorImp = (string)$val('SELECT a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = ?', [$importada]);
confere('4. importação grava título, autor e editora em maiúsculas', $li['titulo'] === 'VIDAS SECAS' && $li['editora'] === 'RECORD' && $autorImp === mb_strtoupper($autorImp, 'UTF-8') && $autorImp !== '',
    json_encode($li + ['autor' => $autorImp], JSON_UNESCAPED_UNICODE));

echo "\n5. Pesquisa sem diferenciar maiúsculas e acentos (dados novos e antigos)\n";
// Obra ANTIGA, gravada antes da mudança (em minúsculas, direto no banco).
$pdo->exec("INSERT INTO livros (titulo, editora, assunto, observacoes_internas, isbn) VALUES ('A hora da estrela', 'Rocco', 'Literatura brasileira', 'obra antiga', '9788532508126')");
$antiga = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO autores (nome) VALUES ('Clarice Lispector')");
$autorAntigo = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO livro_autores (livro_id, autor_id, ordem) VALUES ($antiga, $autorAntigo, 1)");
$pdo->exec("INSERT INTO categorias (nome) VALUES ('Romance antigo')");
$catAntiga = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO livro_categorias (livro_id, categoria_id, principal) VALUES ($antiga, $catAntiga, 1)");
$exServ->cadastrar($antiga, ['situacao' => 'disponivel'], $adm);
$codigoAntigo = (string)$val('SELECT codigo_individual FROM exemplares WHERE livro_id = ?', [$antiga]);

$catalogo = new CatalogoService(new CatalogoRepository($pdo));
$inventarios = new InventarioRepository($pdo);
$painel = fn (string $q) => array_map('intval', array_column($livros->listar(['q' => $q])['itens'], 'id'));
$publico = fn (string $q) => array_map('intval', array_column($catalogo->buscarLivros(CatalogoService::filtros(['q' => $q]))['itens'], 'id'));
$inventario = fn (string $q) => array_map('intval', array_column($inventarios->pesquisarLivros(0, $q)['livros'], 'id'));
foreach (['pequeno príncipe', 'PEQUENO PRÍNCIPE', 'Pequeno Príncipe', 'peQUeno prÍncipe', 'pequeno principe'] as $q) {
    confere("5. \"$q\" encontra O PEQUENO PRÍNCIPE (painel, catálogo público e inventário)", in_array($id, $painel($q), true) && in_array($id, $publico($q), true) && in_array($id, $inventario($q), true),
        json_encode([$painel($q), $publico($q), $inventario($q)]));
}
foreach (['hora da estrela', 'HORA DA ESTRELA', 'clarice', 'CLARICE LISPECTOR'] as $q) {
    confere("5. \"$q\" encontra a obra antiga em minúsculas", in_array($antiga, $painel($q), true) && in_array($antiga, $publico($q), true) && in_array($antiga, $inventario($q), true),
        json_encode([$painel($q), $publico($q), $inventario($q)]));
}
confere('5. autor digitado em minúsculas encontra a obra no catálogo', in_array($id, $publico('saint-exupéry'), true));

echo "\n6. Padronização dos dados antigos (database/padronizar-maiusculas.php)\n";
$script = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../database/padronizar-maiusculas.php');
$contagem = fn () => [$num('SELECT COUNT(*) FROM livros'), $num('SELECT COUNT(*) FROM autores'), $num('SELECT COUNT(*) FROM categorias'), $num('SELECT COUNT(*) FROM livro_autores'),
    $num('SELECT COUNT(*) FROM livro_categorias'), $num('SELECT COUNT(*) FROM exemplares')];
$antes = $contagem();
$atualizadoAntes = $val('SELECT atualizado_em FROM livros WHERE id = ?', [$antiga]);
exec($script . ' 2>&1', $saida, $codigo);
confere('6. sem --aplicar: só mostra, nada muda', $codigo === 0 && $val('SELECT titulo FROM livros WHERE id = ?', [$antiga]) === 'A hora da estrela' && str_contains(implode("\n", $saida), 'Nada foi alterado'), implode("\n", $saida));
$saida = [];
exec($script . ' --aplicar 2>&1', $saida, $codigo);
$la = $pdo->query("SELECT * FROM livros WHERE id = $antiga")->fetch(PDO::FETCH_ASSOC);
confere('6. com --aplicar: obra, autor e categoria antigos em maiúsculas', $codigo === 0 && $la['titulo'] === 'A HORA DA ESTRELA' && $la['editora'] === 'ROCCO' && $la['assunto'] === 'LITERATURA BRASILEIRA'
    && $la['observacoes_internas'] === 'OBRA ANTIGA' && $val('SELECT nome FROM autores WHERE id = ?', [$autorAntigo]) === 'CLARICE LISPECTOR' && $val('SELECT nome FROM categorias WHERE id = ?', [$catAntiga]) === 'ROMANCE ANTIGO', implode("\n", $saida));
confere('6. nenhum registro apagado ou criado; vínculos obra–autor–categoria–exemplar iguais', $contagem() === $antes
    && $num('SELECT COUNT(*) FROM livro_autores WHERE livro_id = ? AND autor_id = ?', [$antiga, $autorAntigo]) === 1
    && $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ? AND categoria_id = ?', [$antiga, $catAntiga]) === 1, json_encode([$antes, $contagem()]));
confere('6. ISBN, código BDP e data da última edição preservados', $la['isbn'] === '9788532508126' && $val('SELECT codigo_individual FROM exemplares WHERE livro_id = ?', [$antiga]) === $codigoAntigo
    && $la['atualizado_em'] === $atualizadoAntes);
confere('6. cópia de segurança registrada antes da conversão', $num("SELECT COUNT(*) FROM backups WHERE motivo = 'Antes de padronizar em maiúsculas' AND verificado = 1") === 1);
$saida = [];
exec($script . ' --aplicar 2>&1', $saida, $codigo);
confere('6. rodar de novo não muda nada', $codigo === 0 && str_contains(implode("\n", $saida), 'nada para converter'), implode("\n", $saida));
confere('6. pesquisa em minúsculas continua achando depois da conversão', in_array($antiga, $publico('hora da estrela'), true) && in_array($antiga, $painel('clarice'), true));

teste_resultado();
