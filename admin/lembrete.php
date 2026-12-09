<?php
/**
 * Ações dos lembretes do calendário (includes/lembretes.php):
 * - POST acao=ok: "Ok, já atualizei" / "Ok, já revisei" (grava quem confirmou e quando).
 * - GET ir=<página>&tipo=mensal|anual: esconde o pop-up até o fim da sessão e abre a página.
 *   ir=voltar volta para a página em que a pessoa estava ("Lembrar depois").
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/lembretes.php';

auth_exigir('painel.ver');

$v = admin_param(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET, 'voltar');
$voltar = ($v !== '' && str_starts_with($v, '/') && !str_starts_with($v, '//') && !preg_match('/[\r\n\\\\]/', $v)) ? $v : admin_url('dashboard');
$tipo = admin_param(($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET, 'tipo');
if (!in_array($tipo, ['mensal', 'anual'], true)) {
    admin_redirecionar(admin_url('dashboard'));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    admin_exigir_csrf();
    try {
        lembrete_confirmar($tipo, (int)admin_param($_POST, 'periodo'));
    } catch (Throwable $e) {
        error_log('[biblioteca] lembrete: ' . $e->getMessage());
    }
    admin_redirecionar($voltar);
}

lembrete_adiar($tipo);
$ir = admin_param($_GET, 'ir');
admin_redirecionar(isset(LEMBRETE_DESTINOS[$ir]) ? admin_url(LEMBRETE_DESTINOS[$ir]) : $voltar);
