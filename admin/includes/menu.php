<?php
require_once __DIR__ . '/../../config/app.php';

/**
 * Itens do menu administrativo.
 * 'pronta' => true indica uma página já desenvolvida; as demais abrem a tela "Em desenvolvimento".
 * Quando uma página for criada, basta preencher 'arquivo' e marcar 'pronta' => true.
 */
const ADMIN_MENU = [
    // Gestão definitiva (migração 270): seis áreas principais. Tudo o que é complementar fica dentro delas.
    'Biblioteca' => [
        'dashboard' => ['label' => 'Início', 'icon' => 'house', 'arquivo' => 'index.php', 'pronta' => true],

        // ACERVO — obras, exemplares, conferência, pendências e cadastros.
        'acervo' => ['label' => 'Acervo', 'icon' => 'library-big', 'arquivo' => 'livros.php', 'pronta' => true],
        'cadastrar-livro' => ['label' => 'Cadastrar obra', 'icon' => 'plus', 'arquivo' => 'cadastrar-livro.php', 'pronta' => true, 'pai' => 'acervo', 'permissao' => 'livros.editar'],
        'cadastrar-exemplar' => ['label' => 'Cadastrar exemplar', 'icon' => 'book-plus', 'arquivo' => 'cadastrar-exemplar.php', 'pronta' => true, 'pai' => 'acervo', 'permissao' => 'exemplares.gerenciar'],
        'exemplares' => ['label' => 'Exemplares e códigos BDP', 'icon' => 'book-copy', 'arquivo' => 'exemplares.php', 'pronta' => true, 'pai' => 'acervo'],
        'conferir-exemplares' => ['label' => 'Conferir exemplares', 'icon' => 'clipboard-check', 'arquivo' => 'conferir-exemplares.php', 'pronta' => true, 'pai' => 'acervo'],
        'categorias' => ['label' => 'Gêneros e categorias', 'icon' => 'tags', 'arquivo' => 'categorias.php', 'pronta' => true, 'pai' => 'acervo'],
        'classificacao' => ['label' => 'Classificação CDD', 'icon' => 'list-tree', 'arquivo' => 'classificacao.php', 'pronta' => true, 'pai' => 'acervo'],
        'organizacao-fisica' => ['label' => 'Estantes', 'icon' => 'columns-3', 'arquivo' => 'organizacao-fisica.php', 'pronta' => true, 'pai' => 'acervo'],
        'etiquetas' => ['label' => 'Etiquetas', 'icon' => 'tag', 'arquivo' => 'etiquetas.php', 'pronta' => true, 'pai' => 'acervo', 'permissao' => 'etiquetas.gerar'],

        // EMPRÉSTIMOS E DEVOLUÇÕES — dados pessoais dos alunos: só com emprestimos.ver.
        'emprestimos' => ['label' => 'Empréstimos e devoluções', 'icon' => 'book-open-check', 'arquivo' => 'emprestimos.php', 'pronta' => true, 'permissao' => 'emprestimos.ver'],
        'emprestimo-rapido' => ['label' => 'Empréstimo rápido', 'icon' => 'zap', 'arquivo' => 'emprestimo-rapido.php', 'pronta' => true, 'pai' => 'emprestimos', 'permissao' => 'emprestimos.registrar'],
        'devolucao-rapida' => ['label' => 'Devolução rápida', 'icon' => 'zap', 'arquivo' => 'devolucao-rapida.php', 'pronta' => true, 'pai' => 'emprestimos', 'permissao' => 'emprestimos.registrar'],
        'novo-emprestimo' => ['label' => 'Novo empréstimo', 'icon' => 'plus', 'arquivo' => 'novo-emprestimo.php', 'pronta' => true, 'pai' => 'emprestimos', 'permissao' => 'emprestimos.registrar'],
        'devolucoes' => ['label' => 'Devoluções', 'icon' => 'rotate-ccw', 'arquivo' => 'devolucoes.php', 'pronta' => true, 'pai' => 'emprestimos', 'permissao' => 'emprestimos.ver'],
        'atrasos' => ['label' => 'Atrasados', 'icon' => 'clock-alert', 'arquivo' => 'atrasos.php', 'pronta' => true, 'pai' => 'emprestimos', 'permissao' => 'emprestimos.ver'],

        // ALUNOS
        'alunos' => ['label' => 'Alunos', 'icon' => 'graduation-cap', 'arquivo' => 'alunos.php', 'pronta' => true, 'permissao' => 'alunos.ver'],
        'importar-alunos' => ['label' => 'Importar alunos', 'icon' => 'users', 'arquivo' => 'importar-alunos.php', 'pronta' => true, 'pai' => 'alunos', 'permissao' => 'alunos.importar'],

        // RELATÓRIOS
        'relatorios' => ['label' => 'Relatórios', 'icon' => 'chart-column', 'arquivo' => 'relatorios.php', 'pronta' => true, 'permissao' => 'relatorios.ver'],
        'relatorio-circulacao' => ['label' => 'Circulação do acervo', 'icon' => 'book-open-check', 'arquivo' => 'relatorio-circulacao.php', 'pronta' => true, 'pai' => 'relatorios', 'permissao' => 'relatorios.ver'],
        'atividades' => ['label' => 'Histórico de ações', 'icon' => 'history', 'arquivo' => 'relatorios.php?secao=atividades', 'pronta' => true, 'pai' => 'relatorios', 'permissao' => 'relatorios.atividades'],

        // CONFIGURAÇÕES
        'configuracoes' => ['label' => 'Configurações', 'icon' => 'settings', 'arquivo' => 'configuracoes.php', 'pronta' => true, 'permissao' => 'configuracoes.ver'],
        'administradores' => ['label' => 'Administradores', 'icon' => 'users', 'arquivo' => 'administradores.php', 'pronta' => true, 'pai' => 'configuracoes', 'permissao' => 'usuarios.gerenciar'],
        'site-publico' => ['label' => 'Site público', 'icon' => 'globe', 'arquivo' => 'site-publico.php', 'pronta' => true, 'pai' => 'configuracoes', 'permissao' => 'site.editar'],
        'importar' => ['label' => 'Importar planilha', 'icon' => 'file-spreadsheet', 'arquivo' => 'importacao.php', 'pronta' => true, 'pai' => 'configuracoes', 'permissao' => 'importacao.ver'],
        'manutencao' => ['label' => 'Backup e manutenção', 'icon' => 'database-backup', 'arquivo' => 'manutencao.php', 'pronta' => true, 'pai' => 'configuracoes', 'permissao' => 'sistema.manutencao'],
        'diagnostico' => ['label' => 'Diagnóstico do sistema', 'icon' => 'activity', 'arquivo' => 'diagnostico.php', 'pronta' => true, 'pai' => 'configuracoes', 'permissao' => 'sistema.manutencao'],
        // Manual de uso: aberto a todos (também no menu do perfil, header.php).
        'ajuda' => ['label' => 'Manual e ajuda', 'icon' => 'circle-help', 'arquivo' => 'ajuda.php', 'pronta' => true],
    ],
    'Sistema' => [
        'site' => ['label' => 'Ver o site', 'icon' => 'globe', 'url' => '', 'pronta' => true],
        'sair' => ['label' => 'Sair', 'icon' => 'log-out', 'acao' => 'logout'],
    ],
    // Páginas internas: não aparecem no menu, mas usam admin_url() e destacam a área a que pertencem.
    'Interno' => [
        // Retiradas na reformulação (migração 270): o endereço leva à página que as substitui.
        'coleta' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'coleta.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'duvidas' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'duvidas.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario-comparacao' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario-comparacao.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario-conferencia' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario-conferencia.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario-detalhes' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario-detalhes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario-editar' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario-editar.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario-lotes' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario-lotes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'inventario-relatorio' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'inventario-relatorio.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'lote' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'lote.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'lote-novo' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'lote-novo.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'lotes' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'lotes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'lotes-produtividade' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'lotes-produtividade.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'planilha-bdp' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'planilha-bdp.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'planilha-bdp-versoes' => ['label' => 'Página antiga', 'icon' => 'info', 'arquivo' => 'planilha-bdp-versoes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'conferir-obra' => ['label' => 'Conferir obra', 'icon' => 'check-check', 'arquivo' => 'conferir-obra.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'obra-acao' => ['label' => 'Situação da obra', 'icon' => 'library-big', 'arquivo' => 'obra-acao.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'exemplares-acao' => ['label' => 'Exemplares', 'icon' => 'book-copy', 'arquivo' => 'exemplares-acao.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'editar-livro' => ['label' => 'Editar obra', 'icon' => 'pencil', 'arquivo' => 'editar-livro.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'arquivar-livro' => ['label' => 'Arquivar obra', 'icon' => 'archive', 'arquivo' => 'arquivar-livro.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'excluir-obra' => ['label' => 'Excluir obra', 'icon' => 'trash-2', 'arquivo' => 'excluir-obra.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'novidade' => ['label' => 'Novidade', 'icon' => 'sparkles', 'arquivo' => 'novidade.php', 'pronta' => true, 'oculto' => true, 'pai' => 'dashboard'],
        'lembrete' => ['label' => 'Lembrete', 'icon' => 'calendar-clock', 'arquivo' => 'lembrete.php', 'pronta' => true, 'oculto' => true, 'pai' => 'dashboard'],
        'excluir-exemplar' => ['label' => 'Excluir exemplar', 'icon' => 'trash-2', 'arquivo' => 'excluir-exemplar.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'detalhes-livro' => ['label' => 'Obra', 'icon' => 'book-open', 'arquivo' => 'detalhes-livro.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'detalhes-exemplar' => ['label' => 'Exemplar', 'icon' => 'book-copy', 'arquivo' => 'detalhes-exemplar.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'historico-exemplar' => ['label' => 'Histórico do exemplar', 'icon' => 'history', 'arquivo' => 'historico-exemplar.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'qualidade' => ['label' => 'Qualidade do acervo', 'icon' => 'sparkles', 'arquivo' => 'qualidade.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo', 'permissao' => 'qualidade.ver'],
        'aquisicoes' => ['label' => 'Aquisições', 'icon' => 'inbox', 'arquivo' => 'aquisicoes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'baixas' => ['label' => 'Baixas do acervo', 'icon' => 'package-x', 'arquivo' => 'baixas.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'ocorrencias' => ['label' => 'Ocorrências e conservação', 'icon' => 'triangle-alert', 'arquivo' => 'ocorrencias.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'categoria' => ['label' => 'Categoria', 'icon' => 'tags', 'arquivo' => 'categoria.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'classificar-livro' => ['label' => 'Classificar livro', 'icon' => 'book-marked', 'arquivo' => 'classificar-livro.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'revisao-cdd' => ['label' => 'Fila de aprovação CDD', 'icon' => 'list-checks', 'arquivo' => 'revisao-cdd.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'historico-cdd' => ['label' => 'Histórico CDD', 'icon' => 'history', 'arquivo' => 'historico-cdd.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'relatorio-cdd' => ['label' => 'Relatórios CDD', 'icon' => 'file-chart-column', 'arquivo' => 'relatorio-cdd.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'organizacao-etiquetas' => ['label' => 'Etiquetas das estantes', 'icon' => 'printer', 'arquivo' => 'organizacao-etiquetas.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'organizacao-mapa' => ['label' => 'Mapa das estantes', 'icon' => 'map', 'arquivo' => 'organizacao-mapa.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'movimentacao-lote' => ['label' => 'Mover vários exemplares', 'icon' => 'move', 'arquivo' => 'movimentacao-lote.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'localizacoes' => ['label' => 'Localizações anteriores', 'icon' => 'map-pin', 'arquivo' => 'localizacoes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'localizacao' => ['label' => 'Localização', 'icon' => 'map-pin', 'arquivo' => 'localizacao.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'etiqueta-modelos' => ['label' => 'Modelos de etiqueta', 'icon' => 'ruler', 'arquivo' => 'etiqueta-modelos.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'acoes-recentes' => ['label' => 'Ações recentes (desfazer)', 'icon' => 'undo-2', 'arquivo' => 'acoes-recentes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'emprestimo' => ['label' => 'Empréstimo', 'icon' => 'book-open-check', 'arquivo' => 'emprestimo.php', 'pronta' => true, 'oculto' => true, 'pai' => 'emprestimos'],
        'devolver-emprestimo' => ['label' => 'Registrar devolução', 'icon' => 'rotate-ccw', 'arquivo' => 'devolver-emprestimo.php', 'pronta' => true, 'oculto' => true, 'pai' => 'emprestimos'],
        'renovar-emprestimo' => ['label' => 'Renovar empréstimo', 'icon' => 'refresh-cw', 'arquivo' => 'renovar-emprestimo.php', 'pronta' => true, 'oculto' => true, 'pai' => 'emprestimos'],
        'historico-aluno' => ['label' => 'Histórico do aluno', 'icon' => 'graduation-cap', 'arquivo' => 'historico-aluno.php', 'pronta' => true, 'oculto' => true, 'pai' => 'alunos'],
        'aluno' => ['label' => 'Aluno', 'icon' => 'graduation-cap', 'arquivo' => 'aluno.php', 'pronta' => true, 'oculto' => true, 'pai' => 'alunos'],
        'aluno-editar' => ['label' => 'Cadastro do aluno', 'icon' => 'user-plus', 'arquivo' => 'aluno-editar.php', 'pronta' => true, 'oculto' => true, 'pai' => 'alunos'],
        'relatorio-atividades' => ['label' => 'Relatório de atividades', 'icon' => 'activity', 'arquivo' => 'relatorio-atividades.php', 'pronta' => true, 'oculto' => true, 'pai' => 'relatorios', 'permissao' => 'relatorios.ver'],
        'historico-importacoes' => ['label' => 'Histórico de importações', 'icon' => 'history', 'arquivo' => 'historico-importacoes.php', 'pronta' => true, 'oculto' => true, 'pai' => 'configuracoes'],
        'detalhes-importacao' => ['label' => 'Detalhes da importação', 'icon' => 'file-spreadsheet', 'arquivo' => 'detalhes-importacao.php', 'pronta' => true, 'oculto' => true, 'pai' => 'configuracoes'],
        'isbn-invalidos' => ['label' => 'ISBNs inválidos', 'icon' => 'barcode', 'arquivo' => 'isbn-invalidos.php', 'pronta' => true, 'oculto' => true, 'pai' => 'configuracoes'],
        'administrador' => ['label' => 'Administrador', 'icon' => 'user-round', 'arquivo' => 'administrador.php', 'pronta' => true, 'oculto' => true, 'pai' => 'configuracoes'],
        'capa-livro' => ['label' => 'Capa do livro', 'icon' => 'image', 'arquivo' => 'capa-livro.php', 'pronta' => true, 'oculto' => true, 'pai' => 'acervo'],
        'perfil' => ['label' => 'Meu perfil', 'icon' => 'user-round', 'arquivo' => 'perfil.php', 'pronta' => true, 'oculto' => true],
    ],
];

/** Procura um item do menu pelo id. */
function admin_menu_item(string $id): ?array
{
    foreach (ADMIN_MENU as $itens) {
        if (isset($itens[$id])) {
            return $itens[$id];
        }
    }
    return null;
}

/**
 * Caminho da pasta admin/ no navegador (ex.: "/admin/" ou "/BibliotecaDomPedro2/admin/").
 * Calculado a partir da raiz da aplicação (config/app.php), funciona também nas subpastas de admin/.
 */
/**
 * Módulo opcional (pasta modulos/<nome>) presente e ligado? Cada módulo define, no bootstrap.php,
 * a função modulo_<nome>_ativo(). Sem a pasta (módulo removido), devolve false sem erro.
 */
function admin_modulo_ativo(string $nome): bool
{
    static $cache = [];
    if (isset($cache[$nome])) {
        return $cache[$nome];
    }
    $arquivo = __DIR__ . '/../../modulos/' . basename($nome) . '/bootstrap.php';
    if (!preg_match('/^[a-z0-9_]+$/', $nome) || !is_file($arquivo)) {
        return $cache[$nome] = false;
    }
    try {
        require_once $arquivo;
        $funcao = 'modulo_' . $nome . '_ativo';
        return $cache[$nome] = function_exists($funcao) && $funcao();
    } catch (Throwable $e) {
        error_log('[biblioteca] Módulo ' . $nome . ': ' . $e->getMessage());
        return $cache[$nome] = false;
    }
}

function admin_base(): string
{
    return url('admin/');
}

/** Endereço de um arquivo dentro de admin/ (CSS, JS, páginas). URLs externas ficam como estão. */
function admin_asset(string $path): string
{
    if (preg_match('#^https?://#', $path)) {
        return $path;
    }
    // CSS e JS ganham a versão pela data do arquivo (o navegador não fica com uma versão antiga em cache).
    return preg_match('#\.(css|js)(\?|$)#', $path) ? url_versionada('admin/' . $path) : admin_base() . $path;
}

/** Endereço de uma página administrativa a partir do id do menu. */
function admin_url(string $id): string
{
    if (str_contains($id, '?')) {
        // "pagina?filtro=valor": endereço da página com a consulta (atalhos com filtro já aplicado).
        [$pagina, $consulta] = explode('?', $id, 2);
        return admin_url($pagina) . (str_contains(admin_url($pagina), '?') ? '&' : '?') . $consulta;
    }
    $item = admin_menu_item($id);
    if ($item && isset($item['url'])) {
        return url($item['url']); // página fora do painel (ex.: site público)
    }
    if ($item && !empty($item['pronta'])) {
        return admin_base() . $item['arquivo'];
    }
    return admin_base() . 'em-desenvolvimento.php?pagina=' . rawurlencode($id);
}
