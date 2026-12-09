<?php
/**
 * Teste do aviso de novidade (includes/novidades.php): pop-up até "Ok, entendi", "Mostrar onde fica"
 * com o botão destacado, registro de quem viu. Banco temporário "bdp_teste_novidade_*", apagado no final.
 *
 * Uso: php admin/tests/novidades-teste.php
 */
require __DIR__ . '/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('novidade');
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'SenhaNovidade-' . bin2hex(random_bytes(3));
foreach (['bib@teste.br' => 'bibliotecaria', 'adm@teste.br' => 'administrador'] as $email => $perfil) {
    $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute(['Maria Fictícia ' . $perfil, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil]);
}
$bibId = $num("SELECT id FROM administradores WHERE email = 'bib@teste.br'");
$pdo->exec("INSERT INTO livros (titulo, origem_cadastro) VALUES ('OBRA FICTÍCIA DA NOVIDADE', 'manual')");
$obra = (int)$pdo->lastInsertId();

$base = teste_servidor($env);
$bib = new TesteNavegador($base);
$adm = new TesteNavegador($base);
confere('entram no painel', $bib->entrar('bib@teste.br', $senha) === 200 && $adm->entrar('adm@teste.br', $senha) === 200);
$tb = $bib->csrf('admin/perfil.php');

[, $h] = $bib->ir('admin/index.php');
confere('pop-up aparece com "Olá", o texto, "Ok, entendi" e "Mostrar onde fica"', str_contains($h, 'class="adm-novidade"') && str_contains($h, 'Olá, Maria!') && str_contains($h, 'excluir de vez')
    && str_contains($h, 'Ok, entendi') && str_contains($h, 'Mostrar onde fica'));
[, $h2] = $bib->ir('admin/livros.php');
confere('sem clicar em Ok, o pop-up continua nas outras páginas', str_contains($h2, 'class="adm-novidade"'));
preg_match('/href="([^"]*novidade=excluir-de-vez[^"]*)"/', $h, $m);
$mostrar = html_entity_decode($m[1] ?? '');
confere('"Mostrar onde fica" leva à página da obra com o botão', str_contains($mostrar, 'detalhes-livro.php?id=' . $obra) && str_contains($mostrar, '#botao-excluir-de-vez'), $mostrar);
[$s, $h] = $bib->ir('admin/' . preg_replace('#^.*?admin/#', '', strtok($mostrar, '#')));
confere('lá o botão aparece destacado com o balão explicando, sem o pop-up por cima', $s === 200 && str_contains($h, 'id="botao-excluir-de-vez"') && str_contains($h, 'adm-novidade-destaque')
    && str_contains($h, 'adm-novidade-balao') && !str_contains($h, 'class="adm-novidade"'));
confere('"Mostrar onde fica" sozinho não conta como visto', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'novidade.vista'") === 0);
[$s, , $loc] = $bib->ir('admin/novidade.php', ['csrf' => $tb, 'novidade' => 'excluir-de-vez', 'voltar' => '/admin/detalhes-livro.php?id=' . $obra, 'acao' => 'ok']);
confere('"Ok, entendi" volta para a mesma página', $s === 303 && str_contains($loc, 'detalhes-livro.php?id=' . $obra), "$s $loc");
confere('fica registrado que ela viu, com data', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'novidade.vista' AND usuario_id = ? AND criado_em IS NOT NULL", [$bibId]) === 1);
[, $h] = $bib->ir('admin/index.php');
confere('depois do Ok, o aviso de excluir não aparece mais (vem a próxima novidade)', !str_contains($h, 'excluir de vez') && str_contains($h, 'Conferir exemplares'));
$bib->ir('admin/novidade.php', ['csrf' => $tb, 'novidade' => 'excluir-de-vez', 'voltar' => '/admin/index.php', 'acao' => 'ok']);
confere('clicar de novo não duplica o registro', $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'novidade.vista' AND usuario_id = ?", [$bibId]) === 1);
[, $h] = $adm->ir('admin/index.php');
confere('para outra pessoa que ainda não viu, o pop-up continua', str_contains($h, 'class="adm-novidade"'));
[$s, , $loc] = $bib->ir('admin/novidade.php', ['novidade' => 'excluir-de-vez', 'voltar' => '/admin/index.php']);
confere('sem o código de segurança, nada é gravado', $s !== 303 || $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'novidade.vista'") === 1);
[$s, , $loc] = $bib->ir('admin/novidade.php', ['csrf' => $tb, 'novidade' => 'excluir-de-vez', 'voltar' => '//site-externo.example/x']);
confere('não redireciona para fora do painel', $s === 303 && !str_contains($loc, 'site-externo'));

// Novidade seguinte (vem depois do Ok da anterior), cada uma com seu "Mostrar onde fica".
foreach ([['conferir-exemplares', 'conferir-exemplares.php', 'campo-conferir-codigo'], ['codigo-so-numero', 'exemplares.php', 'campo-exemplares-pesquisa'], ['lembretes-alunos', 'importar-alunos.php', 'aviso-alunos-todo-mes'], ['mais-lidos', 'relatorios.php', 'rankings-leitura']] as [$chave, $pagina, $ancora]) {
    [, $h] = $bib->ir('admin/index.php');
    preg_match('/href="([^"]*novidade=' . $chave . '[^"]*)"/', $h, $m);
    $mostrar = html_entity_decode($m[1] ?? '');
    confere("$chave: pop-up aparece com \"Mostrar onde fica\" levando à página certa", str_contains($h, 'class="adm-novidade"') && str_contains($mostrar, $pagina) && str_contains($mostrar, '#' . $ancora), $mostrar);
    [$s, $h] = $bib->ir('admin/' . preg_replace('#^.*?admin/#', '', strtok($mostrar, '#')));
    confere("$chave: lá aparece o destaque e o balão, sem o pop-up", $s === 200 && str_contains($h, 'id="' . $ancora . '"') && str_contains($h, 'adm-novidade-destaque') && str_contains($h, 'adm-novidade-balao') && !str_contains($h, 'class="adm-novidade"'));
    $bib->ir('admin/novidade.php', ['csrf' => $tb, 'novidade' => $chave, 'voltar' => '/admin/index.php', 'acao' => 'ok']);
}
[, $h] = $bib->ir('admin/index.php');
confere('depois de todos os Ok, nenhum pop-up', !str_contains($h, 'class="adm-novidade"'));
confere('as cinco ficam registradas para ela', $num("SELECT COUNT(DISTINCT entidade_id) FROM acoes_administrativas WHERE acao = 'novidade.vista' AND usuario_id = ?", [$bibId]) === 5);

$log = (string)@file_get_contents(sys_get_temp_dir() . '/bdp-teste-servidor-' . parse_url($base, PHP_URL_PORT) . '.log');
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), mb_substr($log, 0, 400));
teste_resultado();
