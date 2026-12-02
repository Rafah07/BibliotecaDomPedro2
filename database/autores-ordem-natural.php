<?php
/**
 * Coloca na ordem natural os nomes de autores gravados como "SOBRENOME, Nome":
 * "CUNHA, CECÍLIA" → "CECÍLIA CUNHA". Os dados novos já são gravados assim pelo sistema
 * (Texto::nomeAutor); este script arruma os que JÁ ESTÃO no banco.
 *
 * Uso:  php database/autores-ordem-natural.php             só MOSTRA o que mudaria (não altera nada)
 *       php database/autores-ordem-natural.php --aplicar   faz uma cópia de segurança conferida e,
 *                                                          só se ela der certo, arruma
 * O relatório também fica em storage/logs/autores-ordem-natural.md (útil quando roda pelo cron).
 *
 * O que muda:
 *   autores                 nome invertido. Se o nome certo já existe (ex.: "CECÍLIA MEIRELES" e
 *                           "MEIRELES, CECÍLIA"), as obras passam para o autor certo e o repetido sai.
 *   reorg_registros.autores texto do levantamento das equipes (vários separados por ";")
 *   coleta_itens.autor      texto da coleta antiga (vários separados por ";")
 * Só inverte o formato de pessoa (uma vírgula, sem números, sem palavra de entidade como
 * "Ministério" ou "Editora"). Nenhuma obra, exemplar ou código BDP muda; as colunas "_original"
 * da importação ficam como estão. Pode ser rodado de novo sem problema.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config/database.php';

use Biblioteca\Support\Texto;

$aplicar = in_array('--aplicar', $argv ?? [], true);
$pdo = db();
$saida = [];
$diz = function (string $t) use (&$saida) {
    echo $t . "\n";
    $saida[] = $t;
};
$gravarRelatorio = function () use (&$saida) {
    @file_put_contents(__DIR__ . '/../storage/logs/autores-ordem-natural.md', implode("\n", $saida) . "\n");
};
if (!$pdo) {
    $diz('Sem conexão com o banco. Confira o .env.');
    $gravarRelatorio();
    exit(1);
}
$tabelaExiste = fn (string $t) => (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = " . $pdo->quote($t))->fetchColumn();
$lista = fn (?string $v) => implode('; ', array_map(fn ($a) => (string)Texto::nomeAutor($a), array_values(array_filter(array_map('trim', explode(';', (string)$v)), fn ($a) => $a !== ''))));

/** [autores => [id => [de, para]], textos => [tabela.coluna => [id => [de, para]]]] */
function autores_levantar(PDO $pdo, callable $lista, callable $tabelaExiste): array
{
    $m = ['autores' => [], 'textos' => []];
    foreach ($pdo->query('SELECT id, nome FROM autores ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $novo = (string)Texto::nomeAutor($a['nome']);
        if ($novo !== $a['nome'] && $novo !== '') {
            $m['autores'][(int)$a['id']] = [$a['nome'], $novo];
        }
    }
    foreach (['reorg_registros' => 'autores', 'coleta_itens' => 'autor'] as $t => $c) {
        if (!$tabelaExiste($t)) {
            continue;
        }
        foreach ($pdo->query("SELECT id, `$c` AS v FROM `$t` WHERE `$c` LIKE '%,%'")->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $novo = $lista($l['v']);
            if ($novo !== $l['v']) {
                $m['textos']["$t.$c"][(int)$l['id']] = [$l['v'], $novo];
            }
        }
    }
    return $m;
}

$m = autores_levantar($pdo, $lista, $tabelaExiste);
$diz('# Autores na ordem natural — ' . date('d/m/Y H:i'));
$diz('');
$diz('Banco: ' . env('DB_NAME') . ($aplicar ? ' · APLICANDO' : ' · só prévia, nada é alterado'));
$diz('');
$diz('- Autores cadastrados a arrumar: ' . count($m['autores']));
foreach ($m['textos'] as $tc => $l) {
    $diz("- Textos em $tc: " . count($l));
}
$diz('');
foreach ($m['autores'] as $id => [$de, $para]) {
    $diz("- “{$de}” → “{$para}”");
}
foreach ($m['textos'] as $tc => $l) {
    foreach (array_slice($l, 0, 30, true) as $id => [$de, $para]) {
        $diz("- $tc #$id: “{$de}” → “{$para}”");
    }
    if (count($l) > 30) {
        $diz('- ... e mais ' . (count($l) - 30));
    }
}
$total = count($m['autores']) + array_sum(array_map('count', $m['textos']));
if ($total === 0) {
    $diz('');
    $diz('Nada para arrumar: todos os autores já estão na ordem natural.');
    $gravarRelatorio();
    exit(0);
}
if (!$aplicar) {
    $diz('');
    $diz('Nada foi alterado. Para arrumar (com cópia de segurança antes): php database/autores-ordem-natural.php --aplicar');
    $gravarRelatorio();
    exit(0);
}

// Cópia de segurança conferida antes. Se falhar, nada é alterado.
$pasta = (env('BACKUP_DIR') !== null && trim((string)env('BACKUP_DIR')) !== '') ? rtrim(trim((string)env('BACKUP_DIR')), '/\\') : __DIR__ . '/../storage/backups';
$arquivo = null;
try {
    \Biblioteca\Services\BackupService::prepararPasta($pasta);
    $arquivo = $pasta . DIRECTORY_SEPARATOR . 'biblioteca-dom-pedro-ii-antes-de-autores-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
    $fb = fopen($arquivo, 'xb');
    if ($fb === false) {
        throw new RuntimeException('não foi possível criar o arquivo em ' . $pasta);
    }
    try {
        $resumo = (new \Biblioteca\Services\BackupService($pdo))->exportar($fb);
    } finally {
        fclose($fb);
    }
    clearstatcache(true, $arquivo);
    if (!\Biblioteca\Services\BackupService::terminaCompleto($arquivo)) {
        throw new RuntimeException('a cópia ficou incompleta');
    }
    $pdo->prepare("INSERT INTO backups (arquivo, origem, motivo, tamanho, sha256, tabelas, linhas, verificado) VALUES (?, 'servidor', 'Antes de colocar os autores na ordem natural', ?, ?, ?, ?, 1)")
        ->execute([basename($arquivo), filesize($arquivo), hash_file('sha256', $arquivo), $resumo['tabelas'], $resumo['linhas']]);
    $diz('');
    $diz('Cópia de segurança: ' . basename($arquivo) . ' (' . $resumo['linhas'] . ' linhas)');
} catch (Throwable $e) {
    if ($arquivo && is_file($arquivo)) {
        @unlink($arquivo);
    }
    $diz('ERRO na cópia de segurança (' . $e->getMessage() . '). Nada foi alterado.');
    $gravarRelatorio();
    exit(1);
}

$unidos = 0;
$pdo->beginTransaction();
try {
    $buscar = $pdo->prepare('SELECT id FROM autores WHERE nome = ? AND id <> ?');
    foreach ($m['autores'] as $id => [$de, $para]) {
        $buscar->execute([$para, $id]);
        $certo = $buscar->fetchColumn();
        if ($certo === false) {
            $pdo->prepare('UPDATE autores SET nome = ? WHERE id = ?')->execute([$para, $id]);
            continue;
        }
        // O nome certo já existe: as obras passam para ele (sem repetir o vínculo) e o repetido sai.
        $certo = (int)$certo;
        $pdo->prepare('UPDATE livro_autores la LEFT JOIN livro_autores ja ON ja.livro_id = la.livro_id AND ja.autor_id = ? SET la.autor_id = ? WHERE la.autor_id = ? AND ja.livro_id IS NULL')
            ->execute([$certo, $certo, $id]);
        $pdo->prepare('DELETE FROM livro_autores WHERE autor_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM autores WHERE id = ?')->execute([$id]);
        $unidos++;
    }
    foreach ($m['textos'] as $tc => $l) {
        [$t, $c] = explode('.', $tc);
        $up = $pdo->prepare("UPDATE `$t` SET `$c` = ? WHERE id = ?");
        foreach ($l as $id => [$de, $para]) {
            $up->execute([mb_substr($para, 0, $t === 'reorg_registros' ? 1500 : 500), $id]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $diz('ERRO ao arrumar (' . $e->getMessage() . '). Nada foi alterado. Cópia: ' . basename($arquivo));
    $gravarRelatorio();
    exit(1);
}
$sobra = autores_levantar($pdo, $lista, $tabelaExiste);
$resto = count($sobra['autores']) + array_sum(array_map('count', $sobra['textos']));
$diz('');
$diz('Pronto: ' . $total . ' item(ns) arrumado(s)' . ($unidos ? ", $unidos autor(es) repetido(s) unido(s) ao nome certo" : '') . '.' . ($resto ? " ATENÇÃO: $resto não foram arrumados." : ''));
$gravarRelatorio();
