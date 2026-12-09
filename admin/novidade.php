<?php
/**
 * "Ok, entendi" do aviso de novidade (POST). Marca a novidade como vista pela pessoa logada e volta para
 * a página em que ela estava. GET volta ao Início. Ver includes/novidades.php.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/novidades.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    admin_redirecionar(admin_url('dashboard'));
}
admin_exigir_csrf();
$v = (string)($_POST['voltar'] ?? '');
$voltar = ($v !== '' && str_starts_with($v, '/') && !str_starts_with($v, '//') && !preg_match('/[\r\n]/', $v)) ? $v : admin_url('dashboard');
try {
    novidade_marcar_vista(admin_param($_POST, 'novidade'));
} catch (Throwable $e) {
    error_log('[biblioteca] novidade: ' . $e->getMessage());
}
admin_redirecionar($voltar);
