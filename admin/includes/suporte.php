<?php
/**
 * Contato de apoio técnico do sistema (consertos, erros, dúvidas técnicas, melhorias).
 *
 * O texto é FIXO no código de propósito: não pode ser alterado pelo painel, nem por administradores
 * (mesma regra da página "Criadoras do site"). Para trocar o contato, edite as constantes abaixo.
 */
require_once __DIR__ . '/icones.php';

const SUPORTE_TECNICO_NOME = 'Rafaella Gomes';
const SUPORTE_TECNICO_WHATSAPP = '(65) 99313-7382';
const SUPORTE_TECNICO_WHATSAPP_LINK = 'https://wa.me/5565993137382';
const SUPORTE_TECNICO_LINKEDIN = 'https://www.linkedin.com/in/rafaellagomes-dev';

/** Cartão com as instruções de apoio técnico (Início e Central de Ajuda). */
function suporte_tecnico_html(): string
{
    $nome = htmlspecialchars(SUPORTE_TECNICO_NOME, ENT_QUOTES, 'UTF-8');
    $tel = htmlspecialchars(SUPORTE_TECNICO_WHATSAPP, ENT_QUOTES, 'UTF-8');
    $wa = htmlspecialchars(SUPORTE_TECNICO_WHATSAPP_LINK, ENT_QUOTES, 'UTF-8');
    $li = htmlspecialchars(SUPORTE_TECNICO_LINKEDIN, ENT_QUOTES, 'UTF-8');
    return '<section class="adm-card adm-suporte" aria-labelledby="adm-suporte-titulo">'
        . '<span class="adm-icon-box adm-tone--blue">' . icon('life-buoy') . '</span>'
        . '<div class="adm-suporte__texto">'
        . '<h2 id="adm-suporte-titulo">Precisa de apoio técnico?</h2>'
        . '<p>Se o sistema apresentar erros, precisar de consertos, ajustes, melhorias ou houver qualquer dúvida técnica, '
        . 'consulte a criadora do site, <strong>' . $nome . '</strong>.</p>'
        . '<ul class="adm-suporte__contatos">'
        . '<li><a class="adm-button adm-button--ghost adm-button--sm" href="' . $wa . '" target="_blank" rel="noopener noreferrer">'
        . icon('phone') . ' WhatsApp ' . $tel . '</a></li>'
        . '<li><a class="adm-button adm-button--ghost adm-button--sm" href="' . $li . '" target="_blank" rel="noopener noreferrer">'
        . icon('linkedin') . ' LinkedIn</a></li>'
        . '</ul></div></section>';
}

/** Linha curta com o contato, mostrada no rodapé de todas as páginas do painel. */
function suporte_tecnico_rodape_html(): string
{
    return 'Apoio técnico: ' . htmlspecialchars(SUPORTE_TECNICO_NOME, ENT_QUOTES, 'UTF-8')
        . ' · <a href="' . htmlspecialchars(SUPORTE_TECNICO_WHATSAPP_LINK, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">WhatsApp '
        . htmlspecialchars(SUPORTE_TECNICO_WHATSAPP, ENT_QUOTES, 'UTF-8') . '</a>'
        . ' · <a href="' . htmlspecialchars(SUPORTE_TECNICO_LINKEDIN, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">LinkedIn</a>';
}
