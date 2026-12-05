<?php
/**
 * Excluir administrador (migração 280) e senha mínima de 8 caracteres.
 *
 * Uso: php admin/tests/administradores-excluir-teste.php
 * Banco temporário "bdp_teste_admexc_*", apagado no final. O banco do .env nunca é usado.
 */
require __DIR__ . '/suporte.php';
require_once __DIR__ . '/../includes/livros.php';

[$raiz, $banco, $env] = teste_banco_temporario('admexc');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'Senha' . random_int(1000, 9999) . 'x';
$criar = function (string $nome, string $email, string $perfil) use ($pdo, $senha): int {
    $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil]);
    return (int)$pdo->lastInsertId();
};
$ana = $criar('Ana Admin Fictícia', 'ana@teste.br', 'administrador');
$beto = $criar('Beto Admin Fictício', 'beto@teste.br', 'administrador');
$bia = $criar('Bia Bibliotecária Fictícia', 'bia@teste.br', 'bibliotecaria');
$base = teste_servidor($env);
$nAna = new TesteNavegador($base);
$nBeto = new TesteNavegador($base);
$nBia = new TesteNavegador($base);
confere('as três contas entram', $nAna->entrar('ana@teste.br', $senha) === 200 && $nBeto->entrar('beto@teste.br', $senha) === 200 && $nBia->entrar('bia@teste.br', $senha) === 200);
$tAna = $nAna->csrf('admin/perfil.php');

echo "\nSenha mínima de 8 caracteres\n";
confere('senha de 7 caracteres recusada', auth_senha_problema('abc1234', 'abc1234') !== null);
confere('senha de 8 caracteres com letras e números aceita', auth_senha_problema('abcd1234', 'abcd1234') === null);
confere('8 caracteres só com letras continua recusada', auth_senha_problema('abcdefgh', 'abcdefgh') !== null);
[, $h] = $nAna->ir('admin/administrador.php');
confere('formulário avisa "Pelo menos 8 caracteres"', str_contains($h, 'Pelo menos 8 caracteres') && str_contains($h, 'minlength="8"'));
[$s] = $nAna->ir('admin/administrador.php', ['csrf' => $tAna, 'acao' => 'salvar', 'nome' => 'Caio Novo Fictício', 'email' => 'caio@teste.br', 'perfil' => 'bibliotecaria', 'senha' => 'caio1234', 'senha_confirmacao' => 'caio1234', 'ativo' => '1']);
confere('conta nova com senha de 8 caracteres é cadastrada', $s === 303 && $num("SELECT COUNT(*) FROM administradores WHERE email = 'caio@teste.br'") === 1);
$caio = $num("SELECT id FROM administradores WHERE email = 'caio@teste.br'");
confere('nível escolhido (Bibliotecária) gravado', $num("SELECT COUNT(*) FROM administradores WHERE id = ? AND perfil = 'bibliotecaria'", [$caio]) === 1);

echo "\nEditar não muda o nível\n";
[$s] = $nAna->ir('admin/administrador.php?id=' . $bia, ['csrf' => $tAna, 'acao' => 'salvar', 'nome' => 'Bia Bibliotecária Fictícia', 'email' => 'bia@teste.br', 'cargo' => 'Bibliotecária', 'perfil' => 'bibliotecaria', 'ativo' => '1']);
confere('editar a função de uma bibliotecária mantém o nível Bibliotecária', $s === 303 && $num("SELECT COUNT(*) FROM administradores WHERE id = ? AND perfil = 'bibliotecaria' AND cargo = 'Bibliotecária'", [$bia]) === 1);

echo "\nExcluir administrador\n";
[, $h] = $nAna->ir('admin/administrador.php?id=' . $beto);
confere('a página da conta mostra "Excluir administrador"', str_contains($h, 'Excluir administrador') && str_contains($h, 'name="acao" value="excluir"'));
[, $h] = $nAna->ir('admin/administrador.php?id=' . $ana);
confere('na própria conta não aparece a exclusão', !str_contains($h, 'value="excluir"') && str_contains($h, 'Você não pode excluir a sua própria conta'));
[$s] = $nAna->ir('admin/administrador.php?id=' . $ana, ['csrf' => $tAna, 'acao' => 'excluir', 'confirmar' => '1']);
confere('excluir a própria conta é recusado', $num('SELECT COUNT(*) FROM administradores WHERE id = ? AND excluido_em IS NULL AND ativo = 1', [$ana]) === 1);
[$s] = $nAna->ir('admin/administrador.php?id=' . $beto, ['csrf' => $tAna, 'acao' => 'excluir']);
confere('sem marcar a confirmação nada é excluído', $s === 200 && $num('SELECT COUNT(*) FROM administradores WHERE id = ? AND excluido_em IS NULL', [$beto]) === 1);
[$s] = $nBia->ir('admin/administrador.php?id=' . $beto, ['csrf' => $nBia->csrf('admin/perfil.php'), 'acao' => 'excluir', 'confirmar' => '1']);
confere('bibliotecária (operacional) não pode excluir contas (403)', $s === 403 && $num('SELECT COUNT(*) FROM administradores WHERE id = ? AND excluido_em IS NULL', [$beto]) === 1);
// Beto tem histórico: uma ação registrada em nome dele.
$pdo->prepare("INSERT INTO acoes_administrativas (usuario_id, acao, entidade, entidade_id, detalhes, ip) VALUES (?, 'livro.cadastrar', 'livro', 1, '{}', '127.0.0.1')")->execute([$beto]);
[$s, , $loc] = $nAna->ir('admin/administrador.php?id=' . $beto, ['csrf' => $tAna, 'acao' => 'excluir', 'confirmar' => '1']);
$b = db_query('SELECT ativo, excluido_em, excluido_por, email, senha_hash, nome FROM administradores WHERE id = ?', [$beto])->fetch();
confere('conta excluída (com quem e quando), sem senha e sem acesso', $s === 303 && $b['excluido_em'] !== null && (int)$b['excluido_por'] === $ana && (int)$b['ativo'] === 0 && $b['senha_hash'] === '');
confere('o histórico continua apontando para a conta, com o nome', $num('SELECT COUNT(*) FROM acoes_administrativas WHERE usuario_id = ?', [$beto]) === 1 && $b['nome'] === 'Beto Admin Fictício');
confere('a exclusão fica registrada no histórico de ações', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'usuario.excluir' AND entidade_id = ? AND usuario_id = ?", [$beto, $ana]) === 1);
[, $h] = $nAna->ir('admin/administradores.php');
confere('aviso de sucesso depois de excluir', str_contains($h, 'Administrador excluído'));
[, $h] = $nAna->ir('admin/administradores.php');
confere('a conta some da lista de administradores', !str_contains($h, 'Beto Admin Fictício') && str_contains($h, 'Ana Admin Fictícia'));
[$s] = $nAna->ir('admin/administrador.php?id=' . $beto);
confere('a página da conta excluída responde 404', $s === 404);
[$s] = $nBeto->ir('admin/index.php');
confere('a sessão aberta da pessoa excluída é encerrada', $s === 302);
$nB2 = new TesteNavegador($base);
confere('a pessoa excluída não entra mais', $nB2->entrar('beto@teste.br', $senha) !== 200);
[$s] = $nAna->ir('admin/administrador.php', ['csrf' => $tAna, 'acao' => 'salvar', 'nome' => 'Beto Volta Fictício', 'email' => 'beto@teste.br', 'perfil' => 'administrador', 'senha' => 'beto1234', 'senha_confirmacao' => 'beto1234', 'ativo' => '1']);
confere('o e-mail da conta excluída fica livre para uma conta nova', $s === 303 && $num("SELECT COUNT(*) FROM administradores WHERE email = 'beto@teste.br' AND excluido_em IS NULL") === 1);

echo "\nÚltimo administrador\n";
$novoBeto = $num("SELECT id FROM administradores WHERE email = 'beto@teste.br' AND excluido_em IS NULL");
$pdo->prepare('UPDATE administradores SET ativo = 0 WHERE id = ?')->execute([$novoBeto]);
$repo = new Biblioteca\Repositories\AdministradorRepository($pdo);
$erro = '';
try {
    $repo->excluir($ana, $caio);
} catch (RuntimeException $e) {
    $erro = $e->getMessage();
}
confere('a última conta de administrador ativa não pode ser excluída', str_contains($erro, 'única conta de administrador ativa') && $num('SELECT COUNT(*) FROM administradores WHERE id = ? AND excluido_em IS NULL', [$ana]) === 1);
$repo->excluir($bia, $ana);
confere('uma bibliotecária pode ser excluída mesmo com um só administrador', $num('SELECT COUNT(*) FROM administradores WHERE id = ? AND excluido_em IS NOT NULL', [$bia]) === 1);

teste_resultado();
