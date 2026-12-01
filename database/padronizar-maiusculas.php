<?php
/**
 * Padroniza em LETRAS MAIÚSCULAS os dados bibliográficos que JÁ ESTÃO no banco (os dados novos e os
 * editados já são gravados em maiúsculas pelo sistema).
 *
 * Uso:  php database/padronizar-maiusculas.php             só MOSTRA quantos registros mudariam e alguns
 *                                                          exemplos (não altera nada)
 *       php database/padronizar-maiusculas.php --aplicar   faz uma cópia de segurança conferida
 *                                                          (storage/backups ou BACKUP_DIR no .env) e, só
 *                                                          se ela der certo, converte
 *
 * No XAMPP: C:\xampp\php\php.exe database/padronizar-maiusculas.php
 *
 * Fica de fora de propósito do database/migrar.php: só roda quando alguém decide rodar.
 *
 * O que muda (só o texto, com mb_strtoupper em UTF-8; acentos e cedilha preservados):
 *   livros:     título, subtítulo, editora, edição, assunto, palavras-chave e observações internas
 *   autores:    nome
 *   categorias: nome (gênero)
 * O que NÃO muda: ISBN, código BDP, CDD, idioma, sinopse, ids e todos os vínculos entre obras,
 * autores, categorias e exemplares. Nenhum registro é apagado ou criado. A data de atualização das
 * obras é mantida. Pode ser rodado de novo sem problema (o que já está em maiúsculas é ignorado).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config/database.php';

use Biblioteca\Support\Texto;

const PADRONIZAR_TABELAS = [
    'livros' => ['titulo', 'subtitulo', 'editora', 'edicao', 'assunto', 'palavras_chave', 'observacoes_internas'],
    'autores' => ['nome'],
    'categorias' => ['nome'],
];

$argv = $argv ?? [];
$aplicar = in_array('--aplicar', $argv, true);
$pdo = db();
if (!$pdo) {
    fwrite(STDERR, "Sem conexão com o banco. Confira o .env.\n");
    exit(1);
}

/** Linhas que mudariam: [tabela => [id => [campo => novo valor]]] e exemplos para mostrar. */
function padronizar_levantar(PDO $pdo): array
{
    $mudancas = [];
    $exemplos = [];
    foreach (PADRONIZAR_TABELAS as $tabela => $campos) {
        $mudancas[$tabela] = [];
        $ultimo = 0;
        do {
            $linhas = $pdo->query("SELECT id, " . implode(', ', $campos) . " FROM `$tabela` WHERE id > $ultimo ORDER BY id LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($linhas as $l) {
                $ultimo = (int)$l['id'];
                foreach ($campos as $c) {
                    if ($l[$c] === null || $l[$c] === '') {
                        continue;
                    }
                    $novo = Texto::maiusculas((string)$l[$c]);
                    if ($novo !== $l[$c]) {
                        $mudancas[$tabela][$ultimo][$c] = $novo;
                        if (count($exemplos[$tabela] ?? []) < 5) {
                            $exemplos[$tabela][] = "$c: “{$l[$c]}” → “{$novo}”";
                        }
                    }
                }
            }
        } while (count($linhas) === 1000);
    }
    return [$mudancas, $exemplos];
}

[$mudancas, $exemplos] = padronizar_levantar($pdo);
echo 'Banco: ' . env('DB_NAME') . "\n\n";
$total = 0;
foreach ($mudancas as $tabela => $linhas) {
    $campos = array_sum(array_map('count', $linhas));
    $total += count($linhas);
    echo '  ' . str_pad($tabela, 12) . count($linhas) . " registro(s), $campos campo(s) a converter\n";
    foreach ($exemplos[$tabela] ?? [] as $ex) {
        echo "      ex.: $ex\n";
    }
}
if ($total === 0) {
    echo "\nTudo já está em maiúsculas: nada para converter.\n";
    exit(0);
}
if (!$aplicar) {
    echo "\nNada foi alterado. Para converter (com cópia de segurança antes): php database/padronizar-maiusculas.php --aplicar\n";
    exit(0);
}

// Cópia de segurança conferida antes de converter. Se falhar, nada é alterado.
echo "\nFazendo a cópia de segurança... ";
$pasta = (env('BACKUP_DIR') !== null && trim((string)env('BACKUP_DIR')) !== '') ? rtrim(trim((string)env('BACKUP_DIR')), '/\\') : __DIR__ . '/../storage/backups';
$arquivo = null;
try {
    \Biblioteca\Services\BackupService::prepararPasta($pasta);
    $arquivo = $pasta . DIRECTORY_SEPARATOR . 'biblioteca-dom-pedro-ii-antes-de-maiusculas-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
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
    $pdo->prepare("INSERT INTO backups (arquivo, origem, motivo, tamanho, sha256, tabelas, linhas, verificado) VALUES (?, 'servidor', 'Antes de padronizar em maiúsculas', ?, ?, ?, ?, 1)")
        ->execute([basename($arquivo), filesize($arquivo), hash_file('sha256', $arquivo), $resumo['tabelas'], $resumo['linhas']]);
    echo "ok (" . basename($arquivo) . ", " . $resumo['linhas'] . " linhas)\n";
} catch (Throwable $e) {
    if ($arquivo && is_file($arquivo)) {
        @unlink($arquivo);
    }
    fwrite(STDERR, "ERRO na cópia de segurança (" . $e->getMessage() . "). Nada foi alterado.\n");
    exit(1);
}

echo "Convertendo... ";
$pdo->beginTransaction();
try {
    foreach ($mudancas as $tabela => $linhas) {
        foreach ($linhas as $id => $campos) {
            $sets = array_map(fn ($c) => "`$c` = ?", array_keys($campos));
            if ($tabela === 'livros') {
                $sets[] = 'atualizado_em = atualizado_em'; // mantém a data da última edição
            }
            $pdo->prepare("UPDATE `$tabela` SET " . implode(', ', $sets) . ' WHERE id = ?')->execute([...array_values($campos), $id]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "\nERRO ao converter (" . $e->getMessage() . "). Nada foi alterado. Cópia: " . basename($arquivo) . "\n");
    exit(1);
}
[$sobra] = padronizar_levantar($pdo);
$resto = array_sum(array_map('count', $sobra));
echo $resto === 0 ? "ok\n" : "ATENÇÃO: $resto registro(s) não foram convertidos\n";
echo "Pronto. $total registro(s) convertido(s). Cópia de segurança: " . basename($arquivo) . "\n";
