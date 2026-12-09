<?php
/**
 * Criar uma senha nova no primeiro acesso depois de uma senha provisória (migração 310).
 *
 * Quem esqueceu a senha procura outro administrador, que redefine com uma senha provisória em
 * Administradores (com "Pedir que troque no próximo acesso" marcado). Ao entrar com ela, toda página do
 * painel manda para cá (auth_exigir) até a pessoa criar uma senha só dela. O mesmo vale para a senha
 * inicial de uma conta nova. Não há envio de e-mail nem código de recuperação.
 */
require_once __DIR__ . '/includes/icones.php';
require_once __DIR__ . '/includes/menu.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/administradores.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

$usuario = auth_usuario();
if (!$usuario) {
    header('Location: ' . admin_base() . 'login.php');
    exit;
}
$voltar = is_string($_POST['voltar'] ?? $_GET['voltar'] ?? null) ? ($_POST['voltar'] ?? $_GET['voltar']) : '';
$base = admin_base();
$destino = ($voltar !== '' && str_starts_with($voltar, $base) && !str_contains($voltar, '//') && !str_contains($voltar, '\\')
    && !str_contains($voltar, 'trocar-senha.php')) ? $voltar : admin_url('dashboard');
if (empty($usuario['trocar_senha'])) {
    header('Location: ' . $destino);
    exit;
}

$erro = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_valido()) {
        $erro = 'A página ficou aberta por muito tempo. Tente novamente.';
    } else {
        try {
            $nova = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
            $hashAtual = (string)administradores_repo()->senhaHash($usuario['id']);
            if ($nova !== '' && password_verify($nova, $hashAtual)) {
                $erro = 'A nova senha precisa ser diferente da senha provisória.';
            } else {
                $erro = auth_senha_problema($nova, is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '');
            }
            if (!$erro) {
                $hash = password_hash($nova, PASSWORD_DEFAULT);
                administradores_repo()->definirSenha($usuario['id'], $hash, false);
                auth_renovar_marca_senha($hash);
                registrar_acao('usuario.trocar_senha', 'administrador', $usuario['id'], ['motivo' => 'senha provisória']);
                admin_flash('sucesso', 'Senha criada.', 'A partir de agora, entre com a sua nova senha. Ela é só sua: não a compartilhe.');
                header('Location: ' . $destino);
                exit;
            }
        } catch (Throwable $e) {
            error_log('[biblioteca] Erro ao trocar a senha provisória: ' . $e->getMessage());
            $erro = 'Não foi possível gravar a nova senha agora. Tente novamente em instantes.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#123d73">
    <meta name="robots" content="noindex">
    <title>Criar nova senha | Painel — Biblioteca Dom Pedro II</title>
    <?= favicon_tags() ?>
    <?= tema_script() ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/admin.css?v=20261115mob')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/acervo.css?v=20261115mob')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/classificacao.css?v=20261115mob')) ?>">
</head>
<body class="adm-body adm-login">
<?= tema_botao('adm-icon-button adm-login__tema') ?>
<main class="adm-login__box">
    <div class="adm-login__brand">
        <span class="adm-brand__logo"><?= icon('library-big') ?></span>
        <div>
            <strong>Biblioteca Dom Pedro II</strong>
            <small>Painel administrativo</small>
        </div>
    </div>
    <section class="adm-card adm-panel">
        <h1>Crie a sua nova senha</h1>
        <p class="adm-login__lead">Olá, <?= htmlspecialchars(explode(' ', trim((string)$usuario['nome']))[0]) ?>! Você entrou com uma senha provisória, entregue por outro administrador. Para continuar, crie uma senha que só você saiba.</p>
        <?php if ($erro): ?>
            <div class="adm-notice adm-notice--red" role="alert"><?= icon('circle-alert') ?><div><strong><?= htmlspecialchars($erro) ?></strong></div></div>
        <?php endif; ?>
        <form method="post" class="adm-login__form" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="voltar" value="<?= htmlspecialchars($voltar) ?>">
            <input type="hidden" name="username" value="<?= htmlspecialchars((string)($usuario['email'] ?? '')) ?>" autocomplete="username">
            <label class="adm-field">
                <span class="adm-field__label">Nova senha</span>
                <input class="adm-input" type="password" name="senha" minlength="<?= AUTH_SENHA_MINIMA ?>" maxlength="72" required autocomplete="new-password" autofocus>
                <span class="adm-field__hint">Pelo menos <?= AUTH_SENHA_MINIMA ?> caracteres, com letras e números.</span>
            </label>
            <label class="adm-field">
                <span class="adm-field__label">Confirmação da nova senha</span>
                <input class="adm-input" type="password" name="senha_confirmacao" maxlength="72" required autocomplete="new-password">
            </label>
            <button type="submit" class="adm-button adm-button--primary adm-button--block"><?= icon('key-round') ?> Criar senha e continuar</button>
        </form>
    </section>
    <form method="post" class="adm-login__sair-form" action="<?= htmlspecialchars(admin_base() . 'logout.php') ?>">
        <?= csrf_campo() ?>
        <button type="submit" class="adm-link adm-login__sair"><?= icon('log-out') ?> Sair sem trocar agora</button>
    </form>
</main>
</body>
</html>
