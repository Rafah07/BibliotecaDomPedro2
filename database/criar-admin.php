<?php
/**
 * Cria (ou reativa) uma conta de administrador no MySQL. Desde a migração 200 o painel tem um único
 * perfil: toda conta é administradora, com acesso total.
 *
 * Uso: php database/criar-admin.php "Nome Completo" email@escola ["Função"]
 * A função é opcional e só identifica a pessoa (ex.: "Bibliotecária"). Os nomes de perfil antigos
 * (bibliotecaria, auxiliar, consulta) ainda são aceitos e viram a função correspondente.
 * A senha é pedida no terminal (não fica no histórico do shell).
 *
 * --protegida (migração 310): conta da criadora do sistema, para apoio técnico. Não aparece em
 *   Administradores nem nos totais e não pode ser desativada nem excluída pelo painel.
 * BDP_NOVA_SENHA_HASH: em vez da senha, o hash já pronto (password_hash), para rodar sem terminal
 *   (ex.: cron da Hostinger) sem deixar a senha escrita em lugar nenhum.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../admin/includes/auth.php';

$protegida = in_array('--protegida', $argv, true);
$args = array_values(array_filter($argv, fn ($a) => $a !== '--protegida'));
[, $nome, $email, $funcao] = $args + [null, '', '', ''];
$email = mb_strtolower(trim((string)$email));
$antigos = ['administrador' => 'Administrador', 'bibliotecaria' => 'Bibliotecária', 'auxiliar' => 'Auxiliar de biblioteca', 'consulta' => 'Consulta'];
$funcao = $antigos[mb_strtolower(trim((string)$funcao))] ?? mb_substr(trim((string)$funcao), 0, 100);
$funcao = $funcao !== '' ? $funcao : 'Administrador';
if (trim((string)$nome) === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php database/criar-admin.php \"Nome\" email [\"Função\"]\n");
    exit(1);
}
$hashPronto = getenv('BDP_NOVA_SENHA_HASH') ?: null;
if ($hashPronto !== null && !str_starts_with($hashPronto, '$2y$') && !str_starts_with($hashPronto, '$argon2')) {
    fwrite(STDERR, "BDP_NOVA_SENHA_HASH precisa ser um hash de password_hash().\n");
    exit(1);
}
$senha = getenv('BDP_NOVA_SENHA') ?: ($hashPronto !== null ? str_repeat('x', 8) : null);
if ($senha === null) {
    echo 'Senha (mínimo 8 caracteres): ';
    if (DIRECTORY_SEPARATOR === '/') {
        system('stty -echo');
    }
    $senha = trim((string)fgets(STDIN));
    if (DIRECTORY_SEPARATOR === '/') {
        system('stty echo');
    }
    echo "\n";
}
if (mb_strlen($senha) < 8) {
    fwrite(STDERR, "A senha precisa ter pelo menos 8 caracteres.\n");
    exit(1);
}
try {
    db_query(
        'INSERT INTO administradores (nome, email, senha_hash, perfil, cargo) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE nome = VALUES(nome), senha_hash = VALUES(senha_hash), perfil = VALUES(perfil), cargo = VALUES(cargo), ativo = 1',
        [trim($nome), $email, $hashPronto ?? password_hash($senha, PASSWORD_DEFAULT), 'administrador', $funcao]
    );
    $temColunas = db_query("SHOW COLUMNS FROM administradores LIKE 'protegida'")->fetch() !== false;
    if ($protegida && !$temColunas) {
        throw new RuntimeException('Aplique a migração 310 antes de criar a conta protegida (php database/migrar.php).');
    }
    if ($temColunas) {
        // Conta criada pela linha de comando: a senha é definitiva (não pede troca no primeiro acesso).
        db_query('UPDATE administradores SET trocar_senha = 0' . ($protegida ? ', protegida = 1' : '') . ' WHERE email = ?', [$email]);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Administrador $email salvo (função: $funcao)" . ($protegida ? ', conta PROTEGIDA (fora da lista, não pode ser excluída)' : '') . ".\n";
