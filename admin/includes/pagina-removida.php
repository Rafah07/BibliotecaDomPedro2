<?php
/**
 * Páginas da organização antiga (inventários, lotes, equipes, Planilha BDP, dúvidas, coleta) foram retiradas
 * na reformulação definitiva (migração 270). Os endereços continuam existindo só para que links e favoritos
 * antigos levem à página que substitui cada uma. Os dados dessas etapas continuam guardados no banco como
 * histórico: nada foi apagado.
 */
require_once __DIR__ . '/layout.php';

function pagina_removida(string $destino = 'acervo', string $mensagem = ''): never
{
    auth_exigir('painel.ver');
    admin_flash('info', 'Esta etapa não existe mais.', $mensagem !== '' ? $mensagem
        : 'O sistema foi simplificado: obras e exemplares são cadastrados e conferidos direto no Acervo, sem inventários, lotes ou equipes. Os registros antigos continuam guardados.');
    admin_redirecionar(admin_url($destino));
}
