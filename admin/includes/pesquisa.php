<?php
/**
 * Componente de pesquisa das listas (parte do PHP). O comportamento fica em assets/js/pesquisa.js
 * e o visual em assets/css/pesquisa.css; as regras do servidor em src/Support/Pesquisa.php.
 * Usado pelo painel (via componentes.php) e pela área das equipes de organização.
 */
require_once __DIR__ . '/icones.php';

/**
 * Pesquisa de uma lista que já está inteira na tela (componente de assets/js/pesquisa.js).
 * Filtra enquanto digita, sem diferenciar maiúsculas, minúsculas e acentos, com contagem,
 * botão Limpar e aviso de "nenhum registro". $alvo é o seletor da tabela ou da lista
 * (ex.: '#lista-lotes'). Para listas pesquisadas no servidor, use <form method="get" data-pesquisa>
 * e admin_pesquisa_total().
 */
function admin_pesquisa_local(string $alvo, string $placeholder = 'Pesquisar na lista...', string $rotulo = 'Pesquisar na lista', string $classe = ''): string
{
    return '<div class="pq-local' . ($classe !== '' ? ' ' . e($classe) : '') . '" role="search">'
        . '<label class="adm-field-search">' . icon('search')
        . '<span class="adm-visually-hidden">' . e($rotulo) . '</span>'
        . '<input type="search" data-pesquisa-local="' . e($alvo) . '" placeholder="' . e($placeholder) . '" autocomplete="off">'
        . '</label></div>';
}

/** Atributo com o total de registros encontrados, lido pelo componente de pesquisa (contagem). */
function admin_pesquisa_total(int $total): string
{
    return ' data-pesquisa-total="' . $total . '"';
}
