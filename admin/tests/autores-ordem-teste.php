<?php
/**
 * Autores na ordem natural ("CUNHA, CECÍLIA" → "CECÍLIA CUNHA"), num banco temporário. Só dados fictícios.
 *
 *   1. Texto::nomeAutor: inverte o formato de pessoa e deixa entidades e casos duvidosos como estão.
 *   2. Gravação nova (cadastro de obra) já sai na ordem natural.
 *   3. database/autores-ordem-natural.php: sem --aplicar só mostra; com --aplicar faz a cópia de
 *      segurança, inverte, une o autor repetido ao nome certo sem perder obras e arruma os textos do
 *      levantamento das equipes e da coleta. Rodar de novo não muda nada.
 *
 * Uso: php admin/tests/autores-ordem-teste.php
 */

use Biblioteca\Support\Texto;

require __DIR__ . '/suporte.php';

[$raiz, $banco, $env] = teste_banco_temporario('autores', ['BACKUP_DIR' => sys_get_temp_dir() . '/bdp-autores-bk-' . bin2hex(random_bytes(3))]);
$_SERVER['SCRIPT_NAME'] = '/admin/tests/autores-ordem-teste.php';
require __DIR__ . '/../includes/importacao.php';
$pdo = db();
$num = fn (string $sql, array $p = []) => (int)db_query($sql, $p)->fetchColumn();
$val = fn (string $sql, array $p = []) => db_query($sql, $p)->fetchColumn();

echo "\n1. Texto::nomeAutor\n";
$casos = ['Cunha, Cecilia' => 'CECILIA CUNHA', 'MEIRELES, Cecília' => 'CECÍLIA MEIRELES', 'Cecília Meireles' => 'CECÍLIA MEIRELES', 'Assis, Machado de' => 'MACHADO DE ASSIS',
    'ANDRADE, Carlos Drummond de' => 'CARLOS DRUMMOND DE ANDRADE', 'SOUZA, Maria (org.)' => 'MARIA SOUZA (ORG.)', 'CUNHA,CECILIA' => 'CECILIA CUNHA',
    'BRASIL, Ministério da Educação' => 'BRASIL, MINISTÉRIO DA EDUCAÇÃO', 'MELO NETO, João Cabral de' => 'JOÃO CABRAL DE MELO NETO', 'DEL PRIORE, Mary' => 'MARY DEL PRIORE',
    'SILVA, Paulo Pitaluga Costa e' => 'PAULO PITALUGA COSTA E SILVA', 'FERREIRA, Fábio.' => 'FÁBIO FERREIRA', 'BRAGA, Antonio C.' => 'ANTONIO C. BRAGA',
    'José Luis Neimberg, Cláudio Tomanini' => 'JOSÉ LUIS NEIMBERG, CLÁUDIO TOMANINI', 'A.L. MACHADO NETO, ZAHILÉ MACHADO NETO' => 'A.L. MACHADO NETO, ZAHILÉ MACHADO NETO',
    'Moacyr Scliar, Rubem Fonseca e Ana Miranda' => 'MOACYR SCLIAR, RUBEM FONSECA E ANA MIRANDA', 'PE. LÉO, SCJ' => 'PE. LÉO, SCJ', 'A, B, C' => 'A, B, C', 'Lobato, Monteiro 1920' => 'LOBATO, MONTEIRO 1920'];
foreach ($casos as $de => $para) {
    confere("1. “{$de}” → “{$para}”", Texto::nomeAutor($de) === $para, (string)Texto::nomeAutor($de));
}

echo "\n2. Gravação nova\n";
$livros = new Biblioteca\Repositories\LivroRepository($pdo);
$novo = $livros->criar(['titulo' => 'Obra Fictícia Nova', 'autores' => ['Fictícia, Autora', 'Autor Natural']]);
confere('2. cadastro de obra grava "AUTORA FICTÍCIA" e "AUTOR NATURAL"', array_column($pdo->query("SELECT a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = $novo ORDER BY la.ordem")->fetchAll(), 'nome') === ['AUTORA FICTÍCIA', 'AUTOR NATURAL']);

echo "\n3. Arrumar os dados que já estão no banco\n";
$pdo->exec("INSERT INTO livros (titulo) VALUES ('OBRA A'), ('OBRA B'), ('OBRA C')");
[$la, $lb, $lc] = array_map('intval', array_column($pdo->query("SELECT id FROM livros WHERE titulo IN ('OBRA A', 'OBRA B', 'OBRA C') ORDER BY titulo")->fetchAll(), 'id'));
$pdo->exec("INSERT INTO autores (nome) VALUES ('CUNHA, CECÍLIA'), ('MEIRELES, CECÍLIA'), ('CECÍLIA MEIRELES'), ('BRASIL, MINISTÉRIO DA EDUCAÇÃO')");
$id = fn (string $n) => (int)$val('SELECT id FROM autores WHERE nome = ?', [$n]);
[$cunha, $meirInv, $meir, $mec] = [$id('CUNHA, CECÍLIA'), $id('MEIRELES, CECÍLIA'), $id('CECÍLIA MEIRELES'), $id('BRASIL, MINISTÉRIO DA EDUCAÇÃO')];
$pdo->exec("INSERT INTO livro_autores (livro_id, autor_id, ordem) VALUES ($la, $cunha, 1), ($lb, $meirInv, 1), ($lc, $meirInv, 1), ($lc, $meir, 2), ($la, $mec, 2)");
$temColeta = (bool)$val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'coleta_itens'");
$script = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../database/autores-ordem-natural.php');
$antesLinks = $num('SELECT COUNT(*) FROM livro_autores');
exec($script . ' 2>&1', $saida, $codigo);
$txt = implode("\n", $saida);
confere('3. sem --aplicar: mostra a lista e não muda nada', $codigo === 0 && str_contains($txt, '“CUNHA, CECÍLIA” → “CECÍLIA CUNHA”') && str_contains($txt, 'Nada foi alterado')
    && $val('SELECT nome FROM autores WHERE id = ?', [$cunha]) === 'CUNHA, CECÍLIA', $txt);
confere('3. entidade não aparece na lista', !str_contains($txt, 'MINISTÉRIO DA EDUCAÇÃO BRASIL'));
$saida = [];
exec($script . ' --aplicar 2>&1', $saida, $codigo);
$txt = implode("\n", $saida);
confere('3. com --aplicar: "CUNHA, CECÍLIA" vira "CECÍLIA CUNHA" (mesmo autor, mesma obra)', $codigo === 0 && $val('SELECT nome FROM autores WHERE id = ?', [$cunha]) === 'CECÍLIA CUNHA'
    && $num('SELECT COUNT(*) FROM livro_autores WHERE livro_id = ? AND autor_id = ?', [$la, $cunha]) === 1, $txt);
confere('3. "MEIRELES, CECÍLIA" repetido é unido a "CECÍLIA MEIRELES": as obras B e C ficam com ela, sem vínculo repetido', $num('SELECT COUNT(*) FROM autores WHERE id = ?', [$meirInv]) === 0
    && $num('SELECT COUNT(*) FROM livro_autores WHERE autor_id = ? AND livro_id IN (?, ?)', [$meir, $lb, $lc]) === 2 && $num('SELECT COUNT(*) FROM livro_autores WHERE livro_id = ?', [$lc]) === 1, $txt);
confere('3. nenhuma obra perdeu autor (só o vínculo repetido saiu)', $num('SELECT COUNT(*) FROM livro_autores') === $antesLinks - 1
    && $num('SELECT COUNT(*) FROM livros l WHERE l.id IN (?, ?, ?) AND NOT EXISTS (SELECT 1 FROM livro_autores x WHERE x.livro_id = l.id)', [$la, $lb, $lc]) === 0);
confere('3. entidade fica como estava', $val('SELECT nome FROM autores WHERE id = ?', [$mec]) === 'BRASIL, MINISTÉRIO DA EDUCAÇÃO');
confere('3. cópia de segurança registrada antes', $num("SELECT COUNT(*) FROM backups WHERE motivo = 'Antes de colocar os autores na ordem natural' AND verificado = 1") === 1, $txt);
$saida = [];
exec($script . ' --aplicar 2>&1', $saida, $codigo);
confere('3. rodar de novo não muda nada', $codigo === 0 && str_contains(implode("\n", $saida), 'Nada para arrumar'), implode("\n", $saida));

teste_resultado();
