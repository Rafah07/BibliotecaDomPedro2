<?php
/**
 * Ajuda no login, senha provisória com troca obrigatória e conta protegida (migração 310).
 *
 * Uso: php admin/tests/troca-senha-teste.php
 * Banco temporário "bdp_teste_trocasenha_*", apagado no final. O banco do .env nunca é usado.
 */
require __DIR__ . '/suporte.php';
require_once __DIR__ . '/../includes/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('trocasenha');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'Senha' . random_int(1000, 9999) . 'x';
$criar = function (string $nome, string $email, string $perfil = 'administrador') use ($pdo, $senha): int {
    $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil]);
    return (int)$pdo->lastInsertId();
};
$ana = $criar('Ana Coordenação Fictícia', 'ana@teste.br');
$bia = $criar('Bia Bibliotecária Fictícia', 'bia@teste.br', 'bibliotecaria');
$base = teste_servidor($env);

echo "\nTela de login\n";
$visitante = new TesteNavegador($base);
[$s, $h] = $visitante->ir('admin/login.php');
confere('login mostra "Esqueci minha senha ou e-mail"', $s === 200 && str_contains($h, 'Esqueci minha senha ou e-mail'));
confere('explica procurar outro administrador (coordenação ou bibliotecária/o)', str_contains($h, 'Procure outro administrador') && str_contains($h, 'coordenação') && str_contains($h, 'senha provisória'));
confere('mostra o contato da criadora do site (constantes de suporte.php)', str_contains($h, SUPORTE_TECNICO_NOME) && str_contains($h, SUPORTE_TECNICO_WHATSAPP_LINK) && str_contains($h, SUPORTE_TECNICO_LINKEDIN));
confere('login mostra "Não tenho conta ainda" com a coordenação', str_contains($h, 'Não tenho conta ainda') && str_contains($h, 'Procure a coordenação da escola'));
confere('nenhuma recuperação por e-mail ou código', !preg_match('/c[óo]digo de recupera|enviaremos|link de recupera/iu', $h));
confere('login sem erro técnico', teste_sem_erro_tecnico($h));

echo "\nRedefinir com senha provisória\n";
$nAna = new TesteNavegador($base);
confere('Ana entra', $nAna->entrar('ana@teste.br', $senha) === 200);
$tAna = $nAna->csrf('admin/perfil.php');
[, $h] = $nAna->ir('admin/administrador.php?id=' . $bia);
confere('formulário de outra conta tem "Pedir que troque no próximo acesso" marcado', str_contains($h, 'Pedir que troque no próximo acesso') && preg_match('/name="trocar_proximo" value="1" checked/', $h) === 1);
[, $h] = $nAna->ir('admin/administrador.php?id=' . $ana);
confere('na própria conta a opção não aparece', !str_contains($h, 'Pedir que troque no próximo acesso'));
$prov = 'Provisoria2026';
[$s] = $nAna->ir('admin/administrador.php?id=' . $bia, ['csrf' => $tAna, 'acao' => 'senha', 'senha' => $prov, 'senha_confirmacao' => $prov, 'trocar_proximo' => '1']);
confere('senha redefinida e marcada como provisória', $s === 303 && $num('SELECT trocar_senha FROM administradores WHERE id = ?', [$bia]) === 1);

echo "\nPrimeiro acesso com a provisória\n";
$nBia = new TesteNavegador($base);
$t = $nBia->csrf('admin/login.php');
$nBia->ir('admin/login.php', ['csrf' => $t, 'email' => 'bia@teste.br', 'senha' => $prov]);
[$s, , $loc] = $nBia->ir('admin/index.php');
confere('qualquer página manda para "Crie a sua nova senha"', $s === 302 && str_contains($loc, 'trocar-senha.php'));
[$s, , $loc] = $nBia->ir('admin/emprestimos.php');
confere('empréstimos também bloqueado até trocar', $s === 302 && str_contains($loc, 'trocar-senha.php'));
[$s, $h] = $nBia->ir('admin/trocar-senha.php');
confere('tela de troca abre', $s === 200 && str_contains($h, 'Crie a sua nova senha') && teste_sem_erro_tecnico($h));
$tBia = preg_match('/name="csrf" value="([a-f0-9]+)"/', $h, $m) ? $m[1] : '';
[$s, $h] = $nBia->ir('admin/trocar-senha.php', ['csrf' => $tBia, 'senha' => $prov, 'senha_confirmacao' => $prov]);
confere('repetir a provisória é recusado', $s === 200 && str_contains($h, 'diferente da senha provisória'));
[$s, $h] = $nBia->ir('admin/trocar-senha.php', ['csrf' => $tBia, 'senha' => 'curta1', 'senha_confirmacao' => 'curta1']);
confere('senha fraca é recusada', $s === 200 && $num('SELECT trocar_senha FROM administradores WHERE id = ?', [$bia]) === 1);
$nova = 'MinhaSenha99';
[$s, , $loc] = $nBia->ir('admin/trocar-senha.php', ['csrf' => $tBia, 'senha' => $nova, 'senha_confirmacao' => $nova]);
confere('senha nova gravada e marcação desligada', $s === 302 && $num('SELECT trocar_senha FROM administradores WHERE id = ?', [$bia]) === 0
    && password_verify($nova, (string)db_query('SELECT senha_hash FROM administradores WHERE id = ?', [$bia])->fetchColumn()));
confere('depois da troca o painel abre normalmente', $nBia->ir('admin/index.php')[0] === 200);
$nBia2 = new TesteNavegador($base);
confere('a provisória não serve mais', $nBia2->entrar('bia@teste.br', $prov) !== 200 && $nBia2->entrar('bia@teste.br', $nova) === 200);

echo "\nRedefinir sem pedir troca\n";
[$s] = $nAna->ir('admin/administrador.php?id=' . $bia, ['csrf' => $tAna, 'acao' => 'senha', 'senha' => 'OutraSenha7', 'senha_confirmacao' => 'OutraSenha7', 'trocar_proximo' => '0']);
confere('desmarcado: a senha vale direto, sem troca', $s === 303 && $num('SELECT trocar_senha FROM administradores WHERE id = ?', [$bia]) === 0);

echo "\nConta nova: senha inicial provisória\n";
[$s] = $nAna->ir('admin/administrador.php', ['csrf' => $tAna, 'acao' => 'salvar', 'nome' => 'Caio Novo Fictício', 'email' => 'caio@teste.br', 'perfil' => 'bibliotecaria', 'senha' => 'caio1234', 'senha_confirmacao' => 'caio1234', 'ativo' => '1', 'trocar_proximo' => '1']);
confere('conta nova pela página completa nasce com troca obrigatória', $s === 303 && $num("SELECT trocar_senha FROM administradores WHERE email = 'caio@teste.br'") === 1);
[$s] = $nAna->ir('admin/perfil.php', ['csrf' => $tAna, 'acao' => 'cadastro_rapido', 'nome' => 'Duda Rápida Fictícia', 'email' => 'duda@teste.br', 'senha' => 'duda1234']);
confere('cadastro rápido também nasce com troca obrigatória', $num("SELECT trocar_senha FROM administradores WHERE email = 'duda@teste.br'") === 1);

echo "\nConta protegida (criadora do site)\n";
$hash = password_hash('Protegida2026x', PASSWORD_DEFAULT);
$saida = []; $cod = 0;
putenv('BDP_NOVA_SENHA_HASH=' . $hash);
$cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../database/criar-admin.php') . ' "Suporte Fictício" suporte@teste.br "Suporte técnico" --protegida 2>&1';
exec($cmd, $saida, $cod);
putenv('BDP_NOVA_SENHA_HASH');
$prot = $num("SELECT id FROM administradores WHERE email = 'suporte@teste.br'");
confere('criar-admin.php --protegida cria a conta protegida', $cod === 0 && $prot > 0 && $num('SELECT protegida FROM administradores WHERE id = ?', [$prot]) === 1, implode(' ', $saida));
[, $h] = $nAna->ir('admin/administradores.php');
confere('não aparece na lista de Administradores', !str_contains($h, 'suporte@teste.br') && !str_contains($h, 'Suporte Fictício') && str_contains($h, 'Ana Coordenação'));
[$s] = $nAna->ir('admin/administradores.php?q=suporte');
[, $h] = $nAna->ir('admin/administradores.php?q=suporte');
confere('nem pesquisando pelo e-mail', !str_contains($h, 'suporte@teste.br'));
[$s] = $nAna->ir('admin/administrador.php?id=' . $prot);
confere('a página da conta não abre para outros (404)', $s === 404);
[$s] = $nAna->ir('admin/administrador.php?id=' . $prot, ['csrf' => $tAna, 'acao' => 'excluir', 'confirmar' => '1']);
confere('excluir pelo painel é impossível', $num('SELECT COUNT(*) FROM administradores WHERE id = ? AND excluido_em IS NULL AND ativo = 1', [$prot]) === 1);
[$s] = $nAna->ir('admin/administrador.php?id=' . $prot, ['csrf' => $tAna, 'acao' => 'senha', 'senha' => 'Invasao123', 'senha_confirmacao' => 'Invasao123']);
confere('redefinir a senha dela pelo painel é impossível', !password_verify('Invasao123', (string)db_query('SELECT senha_hash FROM administradores WHERE id = ?', [$prot])->fetchColumn()));
$repo = new Biblioteca\Repositories\AdministradorRepository($pdo);
$recusou = false;
try { $repo->excluir($prot, $ana); } catch (RuntimeException $e) { $recusou = str_contains($e->getMessage(), 'protegida'); }
confere('o repositório recusa excluir', $recusou);
$recusou = false;
try { $repo->atualizar($prot, 'Suporte Fictício', 'suporte@teste.br', 'x', false); } catch (RuntimeException $e) { $recusou = str_contains($e->getMessage(), 'protegida'); }
confere('o repositório recusa desativar', $recusou);
$nProt = new TesteNavegador($base);
confere('a conta protegida entra direto, sem pedir troca', $nProt->entrar('suporte@teste.br', 'Protegida2026x') === 200);
[$s, $h] = $nProt->ir('admin/perfil.php');
confere('Meu perfil da conta protegida abre', $s === 200 && str_contains($h, 'Suporte Fictício'));
$resumo = $repo->resumo();
confere('não entra nos totais da página Administradores', $resumo['total'] === $num('SELECT COUNT(*) FROM administradores WHERE excluido_em IS NULL AND protegida = 0'));
// A conta protegida não conta como "outro administrador ativo": a escola nunca fica só com ela.
$pdo->exec("UPDATE administradores SET ativo = 0 WHERE email IN ('caio@teste.br','duda@teste.br')");
$recusou = false;
try { $repo->excluir($ana, $prot); } catch (RuntimeException $e) { $recusou = str_contains($e->getMessage(), 'única conta de administrador'); }
confere('a última conta de administrador visível continua protegida pela trava', $recusou);

teste_resultado();
