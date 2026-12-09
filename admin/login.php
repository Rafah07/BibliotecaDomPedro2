<?php
require_once __DIR__ . '/includes/icones.php';
require_once __DIR__ . '/includes/menu.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/suporte.php';

/** Só aceita voltar para páginas dentro de admin/ (evita redirecionamento para outro site). */
function login_destino(string $voltar): string
{
    $base = admin_base();
    if ($voltar !== '' && str_starts_with($voltar, $base) && !str_contains($voltar, '//') && !str_contains($voltar, '\\')) {
        return $voltar;
    }
    return admin_url('dashboard');
}

// A tela de login não pode ser embutida em outro site (clickjacking) nem guardada em cache.
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

$voltar = is_string($_POST['voltar'] ?? $_GET['voltar'] ?? null) ? ($_POST['voltar'] ?? $_GET['voltar']) : '';
$erro = null;
$email = '';
try {
    if (auth_usuario()) {
        header('Location: ' . login_destino($voltar));
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
        if (!csrf_valido()) {
            $erro = 'A página ficou aberta por muito tempo. Tente entrar novamente.';
        } else {
            $erro = auth_login($email, is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '');
            if ($erro === null) {
                header('Location: ' . login_destino($voltar));
                exit;
            }
        }
    }
} catch (DbIndisponivel $e) {
    $erro = $e->getMessage();
} catch (Throwable $e) {
    error_log('[biblioteca] Erro no login: ' . $e->getMessage());
    $erro = 'Não foi possível entrar agora. Tente novamente em instantes.';
}
$demo = auth_demo_disponivel();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#123d73">
    <meta name="robots" content="noindex">
    <title>Entrar | Painel — Biblioteca Dom Pedro II</title>
    <?= favicon_tags() ?>
    <?= tema_script() ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/admin.css?v=20261115mob')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/acervo.css?v=20261115mob')) ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(admin_asset('assets/css/classificacao.css?v=20261115mob')) ?>">
</head>
<body class="adm-body adm-login">
<?php // Módulo temporário de reorganização: botão discreto "Equipe de organização" só com período ativo (some se a pasta for removida).
if (is_file(__DIR__ . '/../modulos/reorganizacao/includes/login-botao.php')) { include __DIR__ . '/../modulos/reorganizacao/includes/login-botao.php'; } ?>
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
        <h1>Entrar no painel</h1>
        <p class="adm-login__lead">Área restrita aos funcionários da biblioteca. Use sua conta de administrador.</p>
        <?php if ($erro): ?>
            <div class="adm-notice adm-notice--red" role="alert"><?= icon('circle-alert') ?><div><strong><?= htmlspecialchars($erro) ?></strong></div></div>
        <?php endif; ?>
        <form method="post" class="adm-login__form" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="voltar" value="<?= htmlspecialchars($voltar) ?>">
            <label class="adm-field">
                <span class="adm-field__label">E-mail</span>
                <input class="adm-input" type="email" name="email" required autocomplete="username" value="<?= htmlspecialchars($email) ?>" autofocus>
            </label>
            <label class="adm-field">
                <span class="adm-field__label">Senha</span>
                <input class="adm-input" type="password" name="senha" required autocomplete="current-password">
            </label>
            <button type="submit" class="adm-button adm-button--primary adm-button--block"><?= icon('log-in') ?> Entrar</button>
        </form>
        <?php if ($demo): ?>
            <div class="adm-notice adm-notice--blue adm-notice--compact">
                <?= icon('info') ?>
                <div>
                    <strong>Modo demonstrativo (<?= db_configurado() ? 'sem conexão com o MySQL' : 'banco MySQL não configurado' ?>).</strong>
                    <p>Sem o MySQL interligado, o painel pode ser acessado do mesmo jeito com dados fictícios. Entre com <code>Bibliotecaria@demo</code> e a senha <code><?= htmlspecialchars(AUTH_SENHA_DEMO) ?></code>.</p>
                    <p>Também existe <code>auxiliar@demo</code> (mesma senha). As duas contas são de administrador, com acesso total.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php // Ajuda para quem não consegue entrar. Sem envio de e-mail nem código de recuperação (decisão do projeto):
              // quem esqueceu procura outro administrador, que redefine com uma senha provisória. ?>
        <div class="adm-login__ajuda">
            <details class="adm-login__duvida" id="esqueci-senha">
                <summary><?= icon('key-round') ?> Esqueci minha senha ou e-mail</summary>
                <div class="adm-login__resposta">
                    <p><strong>Procure outro administrador do painel</strong>: a coordenação ou outra bibliotecária ou bibliotecário. Por segurança, o painel não envia senha por e-mail.</p>
                    <p>Como funciona:</p>
                    <ol>
                        <li>O administrador abre <strong>Administradores</strong> no painel e encontra a sua conta pelo nome. Lá aparece o seu e-mail de acesso, caso você não lembre.</li>
                        <li>Em <strong>Redefinir senha</strong>, ele cria uma <strong>senha provisória</strong> e entrega a você pessoalmente.</li>
                        <li>Você entra com o seu e-mail e a senha provisória.</li>
                        <li>O painel pede que você crie uma senha nova, só sua. Pronto: é só usar a nova senha daí em diante.</li>
                    </ol>
                    <div class="adm-login__suporte">
                        <p><strong>Não deu certo?</strong> Se não houver outro administrador disponível ou o problema continuar, procure a criadora do site, <strong><?= htmlspecialchars(SUPORTE_TECNICO_NOME) ?></strong>.</p>
                        <p class="adm-login__contatos">
                            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= htmlspecialchars(SUPORTE_TECNICO_WHATSAPP_LINK) ?>" target="_blank" rel="noopener noreferrer"><?= icon('phone') ?> WhatsApp <?= htmlspecialchars(SUPORTE_TECNICO_WHATSAPP) ?></a>
                            <a class="adm-button adm-button--ghost adm-button--sm" href="<?= htmlspecialchars(SUPORTE_TECNICO_LINKEDIN) ?>" target="_blank" rel="noopener noreferrer"><?= icon('linkedin') ?> LinkedIn</a>
                        </p>
                    </div>
                </div>
            </details>
            <details class="adm-login__duvida" id="sem-conta">
                <summary><?= icon('user-plus') ?> Não tenho conta ainda</summary>
                <div class="adm-login__resposta">
                    <p>As contas do painel são só para quem trabalha na biblioteca e na coordenação. <strong>Procure a coordenação da escola</strong> e peça o cadastro da sua conta.</p>
                    <p>A coordenação cadastra o seu nome e e-mail e entrega pessoalmente uma senha provisória. No primeiro acesso, você cria a sua própria senha.</p>
                    <p class="adm-table__muted">Alunos não precisam de conta: o catálogo do site da biblioteca é aberto a todos.</p>
                </div>
            </details>
        </div>
    </section>
    <a class="adm-link" href="<?= htmlspecialchars(admin_url('site')) ?>"><?= icon('arrow-left') ?> Voltar ao site da biblioteca</a>
</main>
</body>
</html>
