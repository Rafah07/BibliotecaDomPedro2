<?php
/**
 * Liga cada obra SEM categoria ao gênero tirado do Assunto da planilha Catalogar.
 * Os gêneros são as categorias da migração 290; as regras que reúnem as cerca de 800 grafias do
 * Assunto ("POESIA", "POESIAS", "PEOEMAS"...) num gênero estão em database/dados/generos-planilha.json.
 *
 * Uso:  php database/vincular-generos.php             só MOSTRA o que faria (não altera nada)
 *       php database/vincular-generos.php --aplicar   faz uma cópia de segurança conferida e,
 *                                                     só se ela der certo, liga as obras
 *       php database/vincular-generos.php --listar    grava em storage/logs/obras-sem-genero.md a
 *                                                     lista das obras que ficariam sem gênero
 *                                                     (número, título, autor, editora, ano, CDD)
 * O relatório também fica em storage/logs/vincular-generos.md (útil quando roda pelo cron).
 *
 * Obras com Assunto vazio ou não reconhecido podem ter o gênero escolhido à mão (pesquisado pelo
 * título e autor) em database/dados/generos-obras.json: [{"id": 12, "titulo": "...", "genero": "..."}].
 * Só vale se o número e o título baterem com a obra do banco (o mesmo arquivo não liga a obra errada
 * em outro computador) e se a obra ainda estiver sem categoria.
 *
 * O que muda: só acrescenta linhas em livro_categorias (categoria principal) para obras que ainda
 * não têm nenhuma categoria ativa. Obra que já tem categoria fica como está. O Assunto usado é o da
 * obra (livros.assunto, que guarda as correções); se estiver vazio, o da planilha original
 * (registros_legados.assunto_original). Nada é apagado nem reescrito. Pode rodar de novo sem problema.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config/database.php';

use Biblioteca\Support\Texto;

$aplicar = in_array('--aplicar', $argv ?? [], true);
$listar = in_array('--listar', $argv ?? [], true);
$pdo = db();
$saida = [];
$diz = function (string $t) use (&$saida) {
    echo $t . "\n";
    $saida[] = $t;
};
$gravarRelatorio = function () use (&$saida) {
    @file_put_contents(__DIR__ . '/../storage/logs/vincular-generos.md', implode("\n", $saida) . "\n");
};
if (!$pdo) {
    $diz('Sem conexão com o banco. Confira o .env.');
    $gravarRelatorio();
    exit(1);
}

$dados = json_decode((string)file_get_contents(__DIR__ . '/dados/generos-planilha.json'), true);
$regras = $dados['regras'] ?? [];
$manuais = [];
$arquivoManuais = getenv('BDP_GENEROS_OBRAS') ?: __DIR__ . '/dados/generos-obras.json'; // outro arquivo só nos testes
if (is_file($arquivoManuais)) {
    foreach (json_decode((string)file_get_contents($arquivoManuais), true) ?: [] as $o) {
        $manuais[(int)$o['id']] = [Texto::chave((string)$o['titulo']), (string)$o['genero']];
    }
}

/** Gênero do Assunto, ou null. Mesmo texto normalizado das regras: maiúsculas sem acento, só letras e números. */
function genero_do_assunto(?string $assunto, array $regras): ?string
{
    $t = ' ' . strtoupper(Texto::chave($assunto)) . ' ';
    if (trim($t) === '') {
        return null;
    }
    foreach ($regras as [$rx, $genero]) {
        if (preg_match('/' . $rx . '/', $t)) {
            return $genero;
        }
    }
    return null;
}

/** [livro_id => [titulo, assunto, genero, categoria_id]] das obras sem categoria que têm gênero. */
function generos_levantar(PDO $pdo, array $regras, array $manuais, array &$semGenero, array &$faltaCategoria, array &$semGeneroObras = []): array
{
    $categorias = [];
    foreach ($pdo->query('SELECT id, nome FROM categorias WHERE arquivado_em IS NULL')->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $categorias[Texto::chave($c['nome'])] = (int)$c['id'];
    }
    $sql = "SELECT l.id, l.titulo,
                   COALESCE(NULLIF(TRIM(l.assunto), ''),
                            (SELECT rl.assunto_original FROM registros_legados rl
                              WHERE rl.livro_id = l.id AND rl.assunto_original IS NOT NULL AND TRIM(rl.assunto_original) <> ''
                              ORDER BY rl.id DESC LIMIT 1)) AS assunto
            FROM livros l
            WHERE NOT EXISTS (SELECT 1 FROM livro_categorias lc JOIN categorias c ON c.id = lc.categoria_id AND c.arquivado_em IS NULL
                              WHERE lc.livro_id = l.id)
            ORDER BY l.id";
    $m = [];
    $semGenero = [];
    $faltaCategoria = [];
    $semGeneroObras = [];
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $genero = genero_do_assunto($l['assunto'], $regras);
        if ($genero === null && isset($manuais[(int)$l['id']]) && $manuais[(int)$l['id']][0] === Texto::chave($l['titulo'])) {
            $genero = $manuais[(int)$l['id']][1]; // escolhido à mão pelo título e autor
        }
        if ($genero === null) {
            $semGenero[(string)$l['assunto']] = ($semGenero[(string)$l['assunto']] ?? 0) + 1;
            $semGeneroObras[] = (int)$l['id'];
            continue;
        }
        $cid = $categorias[Texto::chave($genero)] ?? null;
        if ($cid === null) {
            $faltaCategoria[$genero] = ($faltaCategoria[$genero] ?? 0) + 1;
            continue;
        }
        $m[(int)$l['id']] = [(string)$l['titulo'], (string)$l['assunto'], $genero, $cid];
    }
    return $m;
}

$semGenero = $faltaCategoria = $semGeneroObras = [];
$m = generos_levantar($pdo, $regras, $manuais, $semGenero, $faltaCategoria, $semGeneroObras);
if ($listar) {
    $linhas = ['# Obras sem gênero — ' . date('d/m/Y H:i'), '', 'número | título | subtítulo | autor | editora | ano | CDD | Assunto', ''];
    $det = $pdo->prepare("SELECT l.id, l.titulo, l.subtitulo, l.editora, l.ano_publicacao, l.assunto,
            (SELECT GROUP_CONCAT(a.nome SEPARATOR '; ') FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = l.id) AS autores,
            (SELECT COALESCE(cc.cdd_aprovada, cc.cdd_proposta, cc.cdd_original) FROM classificacoes_cdd cc WHERE cc.livro_id = l.id LIMIT 1) AS cdd
            FROM livros l WHERE l.id = ?");
    foreach ($semGeneroObras as $id) {
        $det->execute([$id]);
        $o = $det->fetch(PDO::FETCH_ASSOC);
        $linhas[] = implode(' | ', array_map(fn ($v) => str_replace(['|', "\n", "\r"], ['/', ' ', ' '], (string)$v),
            [$o['id'], $o['titulo'], $o['subtitulo'], $o['autores'], $o['editora'], $o['ano_publicacao'], $o['cdd'], $o['assunto']]));
    }
    @file_put_contents(__DIR__ . '/../storage/logs/obras-sem-genero.md', implode("\n", $linhas) . "\n");
    echo count($semGeneroObras) . " obra(s) sem gênero listadas em storage/logs/obras-sem-genero.md\n";
    exit(0);
}
$porGenero = [];
foreach ($m as [, , $g]) {
    $porGenero[$g] = ($porGenero[$g] ?? 0) + 1;
}
arsort($porGenero);
arsort($semGenero);

$diz('# Ligar obras aos gêneros da planilha — ' . date('d/m/Y H:i'));
$diz('');
$diz('Banco: ' . env('DB_NAME') . ($aplicar ? ' · APLICANDO' : ' · só prévia, nada é alterado'));
$diz('');
$diz('- Obras sem categoria que vão ganhar gênero: ' . count($m));
$diz('- Obras sem categoria que ficam sem gênero (Assunto vazio ou não reconhecido): ' . array_sum($semGenero));
if ($faltaCategoria) {
    $diz('- Obras cujo gênero não está cadastrado como categoria ativa (rode antes php database/migrar.php): ' . array_sum($faltaCategoria));
}
$diz('');
$diz('## Por gênero');
foreach ($porGenero as $g => $n) {
    $diz("- $g: $n");
}
if ($semGenero) {
    $diz('');
    $diz('## Ficam sem gênero (Assunto → obras)');
    foreach (array_slice($semGenero, 0, 40, true) as $a => $n) {
        $diz('- ' . ($a === '' ? '(Assunto vazio)' : "“{$a}”") . ": $n");
    }
    if (count($semGenero) > 40) {
        $diz('- ... e mais ' . (count($semGenero) - 40) . ' grafias');
    }
}
if (!$m) {
    $diz('');
    $diz('Nada para ligar.');
    $gravarRelatorio();
    exit(0);
}
if (!$aplicar) {
    $diz('');
    $diz('Nada foi alterado. Para ligar (com cópia de segurança antes): php database/vincular-generos.php --aplicar');
    $gravarRelatorio();
    exit(0);
}

// Cópia de segurança conferida antes. Se falhar, nada é alterado.
$pasta = (env('BACKUP_DIR') !== null && trim((string)env('BACKUP_DIR')) !== '') ? rtrim(trim((string)env('BACKUP_DIR')), '/\\') : __DIR__ . '/../storage/backups';
$arquivo = null;
try {
    \Biblioteca\Services\BackupService::prepararPasta($pasta);
    $arquivo = $pasta . DIRECTORY_SEPARATOR . 'biblioteca-dom-pedro-ii-antes-de-generos-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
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
    $pdo->prepare("INSERT INTO backups (arquivo, origem, motivo, tamanho, sha256, tabelas, linhas, verificado) VALUES (?, 'servidor', 'Antes de ligar as obras aos gêneros da planilha', ?, ?, ?, ?, 1)")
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

$pdo->beginTransaction();
try {
    // INSERT IGNORE: se a obra já tiver um vínculo (arquivado) com a mesma categoria, nada é duplicado.
    $liga = $pdo->prepare('INSERT IGNORE INTO livro_categorias (livro_id, categoria_id, principal) VALUES (?, ?, TRUE)');
    $ligadas = 0;
    foreach ($m as $livroId => [, , , $cid]) {
        $liga->execute([$livroId, $cid]);
        $ligadas += $liga->rowCount();
    }
    $pdo->prepare("INSERT INTO acoes_administrativas (usuario_id, acao, entidade, entidade_id, detalhes) VALUES (NULL, 'categoria.vincular_generos', 'categoria', NULL, ?)")
        ->execute([json_encode(['obras' => $ligadas, 'por_genero' => $porGenero, 'backup' => basename($arquivo)], JSON_UNESCAPED_UNICODE)]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $diz('ERRO ao ligar (' . $e->getMessage() . '). Nada foi alterado. Cópia: ' . basename($arquivo));
    $gravarRelatorio();
    exit(1);
}
$diz('');
$diz("Pronto: $ligadas obra(s) ligada(s) ao gênero.");
$gravarRelatorio();
