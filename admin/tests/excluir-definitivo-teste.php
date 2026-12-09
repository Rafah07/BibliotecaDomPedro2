<?php
/**
 * Teste da exclusão definitiva de exemplares e obras cadastrados por engano (migração 300).
 *
 * Uso: php admin/tests/excluir-definitivo-teste.php
 *
 * Tudo acontece num banco temporário "bdp_teste_excluir_*", apagado no final. O banco do .env nunca é usado.
 * Confere: exclusão do exemplar duplicado pela página (motivo, código digitado, "Tenho certeza"), bloqueios
 * (empréstimo devolvido, baixa, obra da planilha), exclusão da obra com exemplares/autores/CDD, o registro
 * no histórico, e que fora do serviço o banco continua recusando qualquer DELETE.
 */
require __DIR__ . '/suporte.php';
require_once __DIR__ . '/../includes/livros.php';
require_once __DIR__ . '/../includes/acervo-fisico.php';

use Biblioteca\Services\AcervoException;
use Biblioteca\Services\ExclusaoAcervoService;

[$raiz, $banco, $env] = teste_banco_temporario('excluir');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'SenhaExcluir-' . bin2hex(random_bytes(3));
$pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')
    ->execute(['Bibliotecária Fictícia', 'bib@teste.br', password_hash($senha, PASSWORD_DEFAULT), 'bibliotecaria']);
$bibId = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO alunos (nome, matricula, email, turma, ativo) VALUES (?, ?, ?, ?, 1)')->execute(['Aluno Fictício Excluir', 'EXC-0001', 'aluno.exc@teste.br', '9º ANO A']);
$alunoId = (int)$pdo->lastInsertId();

$base = teste_servidor($env);
$bib = new TesteNavegador($base);
confere('bibliotecária entra no painel', $bib->entrar('bib@teste.br', $senha) === 200);
$tb = $bib->csrf('admin/perfil.php');
$idDe = fn (string $loc) => preg_match('/(?:criada=|[?&]id=|livro=)(\d+)/', $loc, $m) ? (int)$m[1] : 0;
$servico = new ExclusaoAcervoService($pdo);
$recusa = function (callable $fn): ?string {
    try {
        $fn();
        return null;
    } catch (AcervoException $e) {
        return $e->getMessage();
    }
};

// ---------------------------------------------------------------
echo "\n1. Exemplar cadastrado duas vezes\n";
[$s, , $loc] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'titulo' => 'Contos duplicados fictícios', 'autores' => ['Ana Duplicada Teste'], 'editora' => 'Editora Teste']);
$obra = $idDe($loc);
confere('obra cadastrada pelo painel', $s === 303 && $obra > 0, $loc);
$bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$obra, 'quantidade' => '2', 'modo_codigo' => 'gerar', 'estado_conservacao' => 'bom', 'situacao' => 'disponivel']);
$exs = db_query('SELECT id, codigo_individual FROM exemplares WHERE livro_id = ? ORDER BY id', [$obra])->fetchAll(PDO::FETCH_KEY_PAIR);
confere('dois exemplares cadastrados', count($exs) === 2, (string)count($exs));
[$certo, $duplicado] = array_keys($exs);
$codDup = $exs[$duplicado];

[$s, $h] = $bib->ir('admin/detalhes-exemplar.php?id=' . $duplicado);
confere('página do exemplar mostra "Excluir de vez" ao lado de Arquivar', $s === 200 && str_contains($h, 'excluir-exemplar.php?id=' . $duplicado) && str_contains($h, 'Arquivar exemplar'));
[$s, $h] = $bib->ir('admin/excluir-exemplar.php?id=' . $duplicado);
confere('tela de exclusão pede motivo, código digitado, "Tenho certeza" e confirma no navegador',
    $s === 200 && str_contains($h, 'name="codigo_confirmacao"') && str_contains($h, 'Tenho certeza') && str_contains($h, 'data-confirm="Tem certeza') && str_contains($h, 'não dá para desfazer'));

[$s, $h] = $bib->ir('admin/excluir-exemplar.php', ['csrf' => $tb, 'id' => (string)$duplicado, 'motivo' => 'cadastrado duas vezes', 'codigo_confirmacao' => 'BDP-999999', 'confirmar' => '1']);
confere('código errado: não exclui e explica', $s === 200 && str_contains($h, 'Digite o código') && $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$duplicado]) === 1);
[$s, $h] = $bib->ir('admin/excluir-exemplar.php', ['csrf' => $tb, 'id' => (string)$duplicado, 'motivo' => 'cadastrado duas vezes', 'codigo_confirmacao' => $codDup]);
confere('sem "Tenho certeza": não exclui', $s === 200 && str_contains($h, 'Tenho certeza') && $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$duplicado]) === 1);
[$s, $h] = $bib->ir('admin/excluir-exemplar.php', ['csrf' => $tb, 'id' => (string)$duplicado, 'motivo' => 'ok', 'codigo_confirmacao' => $codDup, 'confirmar' => '1']);
confere('motivo curto: não exclui', $s === 200 && str_contains($h, 'motivo') && $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$duplicado]) === 1);

[$s, , $loc] = $bib->ir('admin/excluir-exemplar.php', ['csrf' => $tb, 'id' => (string)$duplicado, 'motivo' => 'Cadastrado duas vezes por engano', 'codigo_confirmacao' => strtolower($codDup), 'confirmar' => '1']);
confere('exclusão confirmada volta para a obra', $s === 303 && str_contains($loc, 'detalhes-livro.php?id=' . $obra), "status $s $loc");
confere('o exemplar duplicado saiu do banco, com o histórico dele', $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$duplicado]) === 0 && $num('SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = ?', [$duplicado]) === 0);
confere('o exemplar certo continua intacto', $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$certo]) === 1 && $num('SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = ?', [$certo]) > 0);
$acao = db_query("SELECT * FROM acoes_administrativas WHERE acao = 'exemplar.excluir'")->fetch();
$det = json_decode((string)($acao['detalhes'] ?? ''), true) ?: [];
confere('fica registrado quem excluiu, o código e o motivo', $acao && (int)$acao['usuario_id'] === $bibId && ($det['codigo'] ?? '') === $codDup && ($det['motivo'] ?? '') === 'Cadastrado duas vezes por engano');
[, $h] = $bib->ir('admin/detalhes-livro.php?id=' . $obra);
confere('histórico da obra mostra a exclusão do exemplar', str_contains($h, $codDup . ' excluído de vez'));
confere('a reserva do código continua guardada (o gerador não repete o número)', $num('SELECT COUNT(*) FROM exemplar_codigo_reservas WHERE codigo = ?', [$codDup]) <= 1
    && $num('SELECT ultimo FROM exemplar_codigo_seq') >= (int)substr($codDup, 4));
[$s] = $bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$obra, 'quantidade' => '1', 'modo_codigo' => 'existente', 'codigo_existente' => $codDup, 'situacao' => 'disponivel']);
confere('o código do exemplar excluído pode ser escrito de novo num cadastro correto', $num('SELECT COUNT(*) FROM exemplares WHERE codigo_individual = ?', [$codDup]) === 1, "status $s");
$reaproveitado = $num('SELECT id FROM exemplares WHERE codigo_individual = ?', [$codDup]);

// ---------------------------------------------------------------
echo "\n2. Bloqueios do exemplar\n";
$emp = emprestimos_servico_exc()->registrar($alunoId, $certo, emprestimos_servico_exc()->prevista(), $bibId);
$m = $recusa(fn () => $servico->excluirExemplar($certo, $bibId, 'teste com empréstimo'));
confere('emprestado agora: recusado', $m !== null && str_contains($m, 'emprestado'), (string)$m);
emprestimos_servico_exc()->devolver($emp['id'], $bibId);
$m = $recusa(fn () => $servico->excluirExemplar($certo, $bibId, 'teste com empréstimo'));
confere('já emprestado antes (devolvido): recusado, com o motivo', $m !== null && str_contains($m, 'empréstimo(s) no histórico'), (string)$m);
[$s, $h] = $bib->ir('admin/excluir-exemplar.php?id=' . $certo);
confere('a página explica o bloqueio e oferece Arquivar, sem formulário de exclusão', $s === 200 && str_contains($h, 'não pode ser excluído de vez') && str_contains($h, 'Ir para Arquivar') && !str_contains($h, 'name="codigo_confirmacao"'));
[$s] = $bib->ir('admin/excluir-exemplar.php', ['csrf' => $tb, 'id' => (string)$certo, 'motivo' => 'forçando pelo formulário', 'codigo_confirmacao' => $exs[$certo], 'confirmar' => '1']);
confere('enviar o formulário à força também não apaga', $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$certo]) === 1 && $num('SELECT COUNT(*) FROM emprestimos WHERE exemplar_id = ?', [$certo]) === 1);
exemplares_servico()->baixar($reaproveitado, $bibId, 'danificado sem conserto', 'dano');
$m = $recusa(fn () => $servico->excluirExemplar($reaproveitado, $bibId, 'teste baixa'));
confere('exemplar com baixa: recusado', $m !== null && str_contains($m, 'baixa'), (string)$m);

$trava = null;
try {
    $pdo->exec('DELETE FROM exemplares WHERE id = ' . $reaproveitado);
} catch (PDOException $e) {
    $trava = $e->getMessage();
}
confere('fora do botão, o banco continua recusando apagar exemplar', $trava !== null && $num('SELECT COUNT(*) FROM exemplares WHERE id = ?', [$reaproveitado]) === 1);
$trava = null;
try {
    $pdo->exec('DELETE FROM movimentacoes WHERE exemplar_id = ' . $certo);
} catch (PDOException $e) {
    $trava = $e->getMessage();
}
confere('fora do botão, o histórico do exemplar também não é apagado', $trava !== null);
confere('as variáveis de liberação ficam limpas depois de uma recusa', db_query('SELECT @bdp_excluir_exemplar IS NULL AND @bdp_excluir_obra IS NULL')->fetchColumn() == 1);

// ---------------------------------------------------------------
echo "\n3. Obra cadastrada duas vezes\n";
[$s, , $loc] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'titulo' => 'Contos duplicados fictícios', 'autores' => ['Ana Duplicada Teste'], 'confirmar_duplicidade' => '1']);
$obraDup = $idDe($loc);
confere('obra duplicada cadastrada', $s === 303 && $obraDup > 0 && $obraDup !== $obra);
$bib->ir('admin/cadastrar-exemplar.php', ['csrf' => $tb, 'livro_id' => (string)$obraDup, 'quantidade' => '2', 'modo_codigo' => 'gerar', 'estado_conservacao' => 'bom', 'situacao' => 'disponivel']);
$catId = $num('SELECT id FROM categorias ORDER BY id LIMIT 1');
if ($catId) {
    $pdo->prepare('INSERT INTO livro_categorias (livro_id, categoria_id) VALUES (?, ?)')->execute([$obraDup, $catId]);
}
$pdo->prepare("INSERT INTO classificacoes_cdd (livro_id, cdd_proposta, cdd_aprovada, status, aprovado_por, aprovado_em) VALUES (?, '869.3', '869.3', 'aprovada', ?, NOW())")->execute([$obraDup, $bibId]);
$pdo->prepare("INSERT INTO classificacoes_cdd_historico (livro_id, classificacao_id, tipo, cdd_nova, responsavel_id) VALUES (?, ?, 'aprovacao', '869.3', ?)")->execute([$obraDup, (int)$pdo->lastInsertId(), $bibId]);
$codsDup = db_query('SELECT codigo_individual FROM exemplares WHERE livro_id = ?', [$obraDup])->fetchAll(PDO::FETCH_COLUMN);
confere('obra duplicada tem 2 exemplares, autor, histórico e CDD', count($codsDup) === 2 && $num('SELECT COUNT(*) FROM livro_autores WHERE livro_id = ?', [$obraDup]) === 1
    && $num('SELECT COUNT(*) FROM livro_verificacoes WHERE livro_id = ?', [$obraDup]) > 0 && $num('SELECT COUNT(*) FROM classificacoes_cdd WHERE livro_id = ?', [$obraDup]) === 1);

[, $h] = $bib->ir('admin/detalhes-livro.php?id=' . $obraDup);
confere('página da obra mostra "Excluir de vez" ao lado de Arquivar obra', str_contains($h, 'excluir-obra.php?id=' . $obraDup) && str_contains($h, 'Arquivar obra'));
[$s, $h] = $bib->ir('admin/excluir-obra.php?id=' . $obraDup);
confere('tela da obra lista o que vai junto (inclusive os códigos) e pede EXCLUIR', $s === 200 && str_contains($h, $codsDup[0]) && str_contains($h, 'name="palavra_confirmacao"') && str_contains($h, 'data-confirm="Tem certeza'));
[$s, $h] = $bib->ir('admin/excluir-obra.php', ['csrf' => $tb, 'id' => (string)$obraDup, 'motivo' => 'Cadastrada duas vezes', 'palavra_confirmacao' => 'apagar', 'confirmar' => '1']);
confere('palavra errada: não exclui', $s === 200 && str_contains($h, 'Digite a palavra') && $num('SELECT COUNT(*) FROM livros WHERE id = ?', [$obraDup]) === 1);
$autoresAntes = $num('SELECT COUNT(*) FROM autores');
[$s, , $loc] = $bib->ir('admin/excluir-obra.php', ['csrf' => $tb, 'id' => (string)$obraDup, 'motivo' => 'Cadastrada duas vezes', 'palavra_confirmacao' => 'excluir', 'confirmar' => '1']);
confere('exclusão da obra volta para o Acervo', $s === 303 && str_contains($loc, 'livros.php'), "status $s $loc");
confere('obra, exemplares, autores ligados, histórico e CDD saíram do banco', $num('SELECT COUNT(*) FROM livros WHERE id = ?', [$obraDup]) === 0
    && $num('SELECT COUNT(*) FROM exemplares WHERE livro_id = ?', [$obraDup]) === 0 && $num('SELECT COUNT(*) FROM livro_autores WHERE livro_id = ?', [$obraDup]) === 0
    && $num('SELECT COUNT(*) FROM livro_verificacoes WHERE livro_id = ?', [$obraDup]) === 0 && $num('SELECT COUNT(*) FROM classificacoes_cdd WHERE livro_id = ?', [$obraDup]) === 0
    && $num('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ?', [$obraDup]) === 0);
confere('o cadastro do autor e a obra certa continuam', $num('SELECT COUNT(*) FROM autores') === $autoresAntes && $num('SELECT COUNT(*) FROM livros WHERE id = ?', [$obra]) === 1);
$acao = db_query("SELECT detalhes FROM acoes_administrativas WHERE acao = 'livro.excluir'")->fetchColumn();
$det = json_decode((string)$acao, true) ?: [];
confere('fica registrado o título, os códigos dos exemplares e o motivo', ($det['titulo'] ?? '') === 'CONTOS DUPLICADOS FICTÍCIOS' && count($det['exemplares'] ?? []) === 2 && ($det['motivo'] ?? '') === 'Cadastrada duas vezes');
[, $h] = $bib->ir('admin/detalhes-livro.php?id=' . $obraDup);
[$s2] = $bib->ir('admin/index.php');
confere('página da obra excluída diz "não encontrada" e o Início abre normalmente', (bool)preg_match('/não encontrad/i', $h) && $s2 === 200, "início $s2");

// ---------------------------------------------------------------
echo "\n4. Bloqueios da obra\n";
$m = $recusa(fn () => $servico->excluirObra($obra, $bibId, 'tentativa'));
confere('obra com exemplar que já foi emprestado: recusada, dizendo qual exemplar', $m !== null && str_contains($m, 'Exemplar ' . $exs[$certo]), (string)$m);
$pdo->exec("INSERT INTO importacoes (nome_arquivo, identificador_arquivo, arquivo_armazenado, tipo_arquivo, tamanho_bytes, status) VALUES ('acervo.xlsx', SHA2('exc', 256), 'x.xlsx', 'xlsx', 1, 'concluida')");
$imp = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO livros (titulo, origem_cadastro) VALUES ('OBRA DA PLANILHA FICTÍCIA', 'planilha')");
$daPlanilha = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO importacao_itens (importacao_id, numero_linha, dados_originais_json, dados_normalizados_json, hash_linha, livro_resultante_id, resultado_importacao, processado_em) VALUES (?, 2, '{}', '{}', SHA1('exc'), ?, 'criado', NOW())")->execute([$imp, $daPlanilha]);
$pdo->prepare("INSERT INTO registros_legados (importacao_id, importacao_item_id, livro_id, arquivo, linha, titulo_original, quantidade_informada, dados_originais) VALUES (?, ?, ?, 'acervo.xlsx', 2, 'OBRA DA PLANILHA FICTÍCIA', 1, '{}')")->execute([$imp, (int)$pdo->lastInsertId(), $daPlanilha]);
[$s, $h] = $bib->ir('admin/excluir-obra.php?id=' . $daPlanilha);
confere('obra que veio da planilha: bloqueada, explicando e oferecendo Arquivar obra', $s === 200 && str_contains($h, 'Veio da planilha original') && str_contains($h, 'arquivar-livro.php?id=' . $daPlanilha) && !str_contains($h, 'name="palavra_confirmacao"'));
$bib->ir('admin/excluir-obra.php', ['csrf' => $tb, 'id' => (string)$daPlanilha, 'motivo' => 'forçando', 'palavra_confirmacao' => 'EXCLUIR', 'confirmar' => '1']);
confere('enviar à força não apaga a obra da planilha', $num('SELECT COUNT(*) FROM livros WHERE id = ?', [$daPlanilha]) === 1 && $num('SELECT COUNT(*) FROM registros_legados WHERE livro_id = ?', [$daPlanilha]) === 1);

// ---------------------------------------------------------------
echo "\n5. Arquivar continua funcionando\n";
[$s, , $loc] = $bib->ir('admin/cadastrar-livro.php', ['csrf' => $tb, 'acao' => 'salvar', 'titulo' => 'Obra para arquivar fictícia', 'autores' => ['Teste Arquivo']]);
$arq = $idDe($loc);
[$s] = $bib->ir('admin/arquivar-livro.php', ['csrf' => $tb, 'id' => (string)$arq, 'acao' => 'arquivar', 'motivo' => 'só arquivando', 'confirmar' => '1']);
confere('arquivar obra continua igual (fica no banco, arquivada)', $s === 303 && $num('SELECT COUNT(*) FROM livros WHERE id = ? AND arquivado_em IS NOT NULL', [$arq]) === 1);
[, $h] = $bib->ir('admin/arquivar-livro.php?id=' . $arq);
confere('obra arquivada também oferece "Excluir de vez"', str_contains($h, 'excluir-obra.php?id=' . $arq));
[$s] = $bib->ir('admin/excluir-obra.php', ['csrf' => $tb, 'id' => (string)$arq, 'motivo' => 'Era engano mesmo', 'palavra_confirmacao' => 'EXCLUIR', 'confirmar' => '1']);
confere('obra arquivada sem histórico pode ser excluída de vez', $s === 303 && $num('SELECT COUNT(*) FROM livros WHERE id = ?', [$arq]) === 0);

$logServidor = (string)@file_get_contents(sys_get_temp_dir() . '/bdp-teste-servidor-' . parse_url($base, PHP_URL_PORT) . '.log');
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $logServidor), mb_substr($logServidor, 0, 400));

teste_resultado();

function emprestimos_servico_exc(): Biblioteca\Services\EmprestimoService
{
    static $s = null;
    return $s ??= new Biblioteca\Services\EmprestimoService(db(), new Biblioteca\Support\RegrasCirculacao(fuso: 'America/Sao_Paulo'));
}
