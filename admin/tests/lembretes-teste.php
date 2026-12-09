<?php
/**
 * Teste dos lembretes do calendário (includes/lembretes.php): primeiro dia útil, pop-up mensal da lista de
 * alunos, revisão do início do ano, "Lembrar depois", "Ok", e a instrução nas páginas Alunos e Importar Alunos.
 * Banco temporário "bdp_teste_lembrete_*", apagado no final. As datas são simuladas com LEMBRETES_HOJE
 * (só vale fora de produção).
 *
 * Uso: php admin/tests/lembretes-teste.php
 */
require __DIR__ . '/suporte.php';
require_once __DIR__ . '/../includes/layout.php';

// ---------- Datas ----------
$pdu = fn (int $a, int $m) => lembrete_primeiro_dia_util($a, $m)->format('Y-m-d');
confere('Páscoa de 2027 é 28/03', lembrete_pascoa(2027)->format('Y-m-d') === '2027-03-28');
confere('janeiro/2027: dia 1 é feriado (sexta), primeiro dia útil é segunda, 04/01', $pdu(2027, 1) === '2027-01-04', $pdu(2027, 1));
confere('fevereiro/2027 começa numa segunda: 01/02', $pdu(2027, 2) === '2027-02-01', $pdu(2027, 2));
confere('maio/2027: 01 é sábado, primeiro dia útil 03/05', $pdu(2027, 5) === '2027-05-03', $pdu(2027, 5));
confere('agosto/2027: 01 é domingo, primeiro dia útil 02/08', $pdu(2027, 8) === '2027-08-02', $pdu(2027, 8));
confere('fevereiro/2027 tem Carnaval em 08 e 09/02', in_array('2027-02-08', lembrete_feriados(2027), true) && in_array('2027-02-09', lembrete_feriados(2027), true));
confere('março/2028: Carnaval cai em 28-29/02, março começa numa quarta: 01/03', $pdu(2028, 3) === '2028-03-01', $pdu(2028, 3));

[$raiz, $banco, $env] = teste_banco_temporario('lembrete', ['APP_ENV' => 'development']);
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$senha = 'SenhaLembrete-' . bin2hex(random_bytes(3));
foreach (['bib@teste.br' => 'bibliotecaria', 'adm@teste.br' => 'administrador'] as $email => $perfil) {
    $pdo->prepare('INSERT INTO administradores (nome, email, senha_hash, perfil) VALUES (?, ?, ?, ?)')->execute(['Maria Fictícia ' . $perfil, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil]);
}
$bibId = $num("SELECT id FROM administradores WHERE email = 'bib@teste.br'");
$admId = $num("SELECT id FROM administradores WHERE email = 'adm@teste.br'");
// As novidades vêm antes dos lembretes: aqui já foram vistas.
foreach ([$bibId, $admId] as $id) {
    foreach (NOVIDADES as $n) {
        $pdo->prepare("INSERT INTO acoes_administrativas (usuario_id, acao, entidade, entidade_id) VALUES (?, 'novidade.vista', 'novidade', ?)")->execute([$id, $n['numero']]);
    }
}
$vistos = fn (string $tipo, int $p) => $num("SELECT COUNT(*) FROM acoes_administrativas WHERE acao = 'lembrete.visto' AND entidade = ? AND entidade_id = ? AND usuario_id = ?", ['lembrete-' . $tipo, $p, $bibId]);

$entrar = function (string $data, string $email = 'bib@teste.br') use ($env, $senha): TesteNavegador {
    $n = new TesteNavegador(teste_servidor($env + ['LEMBRETES_HOJE' => $data]));
    confere("entra no painel em $data ($email)", $n->entrar($email, $senha) === 200);
    return $n;
};

// ---------- Dezembro de 2026: nada (começa em 2027) ----------
$b = $entrar('2026-12-09');
[, $h] = $b->ir('admin/index.php');
confere('dezembro de 2026: nenhum lembrete ainda', !str_contains($h, 'adm-lembrete') || !str_contains($h, 'class="adm-novidade adm-lembrete"'));
[, $h] = $b->ir('admin/importar-alunos.php');
confere('Importar Alunos mostra a instrução "todo mês" com o passo a passo', str_contains($h, 'Atualize a lista de alunos todo mês') && str_contains($h, 'Como fazer, passo a passo') && str_contains($h, 'Ler planilha'));
[, $h] = $b->ir('admin/alunos.php');
confere('Alunos também mostra a instrução', str_contains($h, 'Atualize a lista de alunos todo mês') && str_contains($h, 'Ainda não houve importação'));

// ---------- 2 de janeiro de 2027 (sábado): antes do primeiro dia útil o mensal não aparece, mas a revisão sim ----------
$b = $entrar('2027-01-02');
[, $h] = $b->ir('admin/index.php');
confere('primeiro acesso do ano: pop-up da revisão com a lista', str_contains($h, 'Revisão do início do ano 2027') && str_contains($h, 'Importar a lista de alunos do novo ano')
    && str_contains($h, 'Atualizar as informações da biblioteca') && str_contains($h, 'Ok, já revisei') && str_contains($h, 'Lembrar depois'));
confere('a lista só mostra o que a pessoa pode fazer (bibliotecária não vê backup nem contas)', !str_contains($h, 'Fazer uma cópia de segurança') && !str_contains($h, 'Revisar quem tem acesso'));
confere('antes do primeiro dia útil, sem lembrete mensal', !str_contains($h, 'Hora de atualizar a lista de alunos'));
// "Abrir" um item: vai para a página sem o pop-up por cima; no Início fica o quadro.
preg_match('/href="([^"]*lembrete\.php\?ir=site-publico[^"]*)"/', $h, $m);
[$s, , $loc] = $b->ir('admin/' . preg_replace('#^.*?admin/#', '', html_entity_decode($m[1] ?? '')));
confere('"Abrir" leva à página do item', $s === 303 && str_contains($loc, 'site-publico'), "$s $loc");
[, $h] = $b->ir('admin/index.php');
confere('depois de abrir um item, o pop-up some nesta sessão mas o quadro continua no Início', !str_contains($h, 'class="adm-novidade adm-lembrete"') && str_contains($h, 'adm-lembrete-quadro') && str_contains($h, 'Revisão do início do ano 2027'));
confere('"Lembrar depois" não conta como revisado', $vistos('anual', 2027) === 0);
$t = $b->csrf('admin/perfil.php');
[$s, , $loc] = $b->ir('admin/lembrete.php', ['csrf' => $t, 'tipo' => 'anual', 'periodo' => '2026', 'voltar' => '/admin/index.php', 'acao' => 'ok']);
confere('Ok com o ano errado não grava', $vistos('anual', 2026) === 0 && $vistos('anual', 2027) === 0);
[$s, , $loc] = $b->ir('admin/lembrete.php', ['tipo' => 'anual', 'periodo' => '2027', 'voltar' => '/admin/index.php', 'acao' => 'ok']);
confere('sem o código de segurança, nada é gravado', $vistos('anual', 2027) === 0);
[$s, , $loc] = $b->ir('admin/lembrete.php', ['csrf' => $t, 'tipo' => 'anual', 'periodo' => '2027', 'voltar' => '//fora.example/x', 'acao' => 'ok']);
confere('"Ok, já revisei" grava uma vez e não redireciona para fora', $s === 303 && !str_contains($loc, 'fora.example') && $vistos('anual', 2027) === 1, "$s $loc");
[, $h] = $b->ir('admin/index.php');
confere('depois do Ok, a revisão some (pop-up e quadro)', !str_contains($h, 'Revisão do início do ano'));

// ---------- 4 de janeiro (primeiro dia útil): lembrete mensal ----------
$b = $entrar('2027-01-04');
[, $h] = $b->ir('admin/index.php');
confere('no primeiro dia útil aparece o pop-up da lista de alunos', str_contains($h, 'Hora de atualizar a lista de alunos') && str_contains($h, 'Começou janeiro') && str_contains($h, 'Importar agora') && str_contains($h, 'Ok, já atualizei'));
confere('a revisão do ano não volta depois de confirmada', !str_contains($h, 'Revisão do início do ano'));
[, $h] = $b->ir('admin/livros.php');
confere('sem confirmar, o pop-up continua nas outras páginas', str_contains($h, 'Hora de atualizar a lista de alunos'));
[, $h] = $b->ir('admin/importar-alunos.php');
confere('na própria página Importar Alunos o pop-up não cobre a tela', !str_contains($h, 'Hora de atualizar a lista de alunos') && str_contains($h, 'Atualize a lista de alunos todo mês'));
[$s, , $loc] = $b->ir('admin/lembrete.php?ir=importar-alunos&tipo=mensal');
[, $h] = $b->ir('admin/livros.php');
confere('"Importar agora" abre Importar Alunos e esconde o pop-up nesta sessão', $s === 303 && str_contains($loc, 'importar-alunos') && !str_contains($h, 'Hora de atualizar a lista de alunos'));
[, $h] = $b->ir('admin/index.php');
confere('no Início fica o aviso "ainda não foi atualizada"', str_contains($h, 'Lista de alunos de janeiro ainda não foi atualizada'));
// Alguém importou a planilha neste mês: o lembrete some para todos.
$pdo->exec("INSERT INTO acoes_administrativas (usuario_id, acao, entidade, criado_em) VALUES ($admId, 'alunos.importar', 'alunos', '2027-01-04 10:00:00')");
[, $h] = $b->ir('admin/index.php');
confere('depois de uma importação no mês, o aviso some sozinho', !str_contains($h, 'Lista de alunos de janeiro') && !str_contains($h, 'Hora de atualizar a lista de alunos'));
[, $h] = $b->ir('admin/importar-alunos.php');
confere('Importar Alunos mostra que neste mês já foi feito', str_contains($h, 'Neste mês já foi feito') && str_contains($h, 'Última importação: 04/01/2027'));

// ---------- Fevereiro: volta; "Ok, já atualizei" confirma ----------
$b = $entrar('2027-02-01');
[, $h] = $b->ir('admin/index.php');
confere('no mês seguinte o lembrete volta', str_contains($h, 'Hora de atualizar a lista de alunos') && str_contains($h, 'Começou fevereiro'));
$t = $b->csrf('admin/perfil.php');
$b->ir('admin/lembrete.php', ['csrf' => $t, 'tipo' => 'mensal', 'periodo' => '202702', 'voltar' => '/admin/index.php', 'acao' => 'ok']);
$b->ir('admin/lembrete.php', ['csrf' => $t, 'tipo' => 'mensal', 'periodo' => '202702', 'voltar' => '/admin/index.php', 'acao' => 'ok']);
[, $h] = $b->ir('admin/index.php');
confere('"Ok, já atualizei" grava uma vez só, com data, e o aviso some', $vistos('mensal', 202702) === 1 && !str_contains($h, 'Hora de atualizar a lista de alunos') && !str_contains($h, 'Lista de alunos de fevereiro'));

// ---------- Cada pessoa confirma por si; o administrador vê a lista completa ----------
$a = $entrar('2027-02-01', 'adm@teste.br');
[, $h] = $a->ir('admin/index.php');
confere('para quem ainda não revisou, a revisão do ano aparece mesmo em fevereiro, com os itens de administrador', str_contains($h, 'Revisão do início do ano 2027')
    && str_contains($h, 'Fazer uma cópia de segurança') && str_contains($h, 'Revisar quem tem acesso ao painel'));

// ---------- Produção ignora a data simulada ----------
putenv('APP_ENV=production');
putenv('LEMBRETES_HOJE=2030-01-01');
confere('em produção a data simulada é ignorada', lembrete_hoje()->format('Y-m-d') === (new DateTimeImmutable('today'))->format('Y-m-d'));

$log = '';
foreach (glob(sys_get_temp_dir() . '/bdp-teste-servidor-*.log') as $f) {
    $log .= (string)@file_get_contents($f);
}
confere('servidor sem erros de PHP no log', !preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log), mb_substr($log, 0, 400));
teste_resultado();
