<?php
/**
 * Avisos de novidade do painel (pop-up que aparece até a pessoa clicar em "Ok, entendi").
 *
 * Cada novidade tem um número (entidade_id) e fica marcada como vista por pessoa em acoes_administrativas
 * (acao 'novidade.vista', entidade 'novidade'), sem migração. O registro guarda quando foi visto, então
 * dá para saber se a bibliotecária já viu: ver novidades_quem_viu() ou a consulta em docs.
 *
 * "Mostrar onde fica" não conta como visto: leva até a página com o botão destacado e um balão com o
 * mesmo "Ok, entendi". Enquanto ela não clicar em Ok, o pop-up volta nas próximas páginas.
 */

/** Novidades ativas: chave => dados. 'permissoes' = quem pode usar a função (basta uma). */
const NOVIDADES = [
    'excluir-de-vez' => [
        'numero' => 1,
        'titulo' => 'Novidade: agora dá para excluir de vez',
        'texto' => 'Além de arquivar, agora você pode <strong>excluir de vez</strong> um exemplar ou uma obra cadastrados por engano (por exemplo, o mesmo livro cadastrado duas vezes). O sistema pede confirmação antes e só deixa excluir o que ainda não tem histórico, como empréstimos.',
        'balao' => 'É aqui: <strong>Excluir de vez</strong> apaga uma obra cadastrada por engano. No exemplar, o botão fica na página dele, logo abaixo de <strong>Arquivar exemplar</strong>.',
        'permissoes' => ['livros.arquivar', 'exemplares.gerenciar'],
        'ancora' => 'botao-excluir-de-vez',
    ],
    'conferir-exemplares' => [
        'numero' => 2,
        'titulo' => 'Novidade: obras e exemplares mais separados',
        'texto' => 'O Acervo foi atualizado. Agora tem a página <strong>Conferir exemplares</strong>: com o livro na mão, digite o código BDP, confira o estado, a estante e o carimbo e clique em <strong>Confere</strong>, que o sistema já passa para o próximo. E, ao pesquisar um <strong>código BDP</strong> na barra do topo, aparecem os botões <strong>Ver exemplar</strong> e <strong>Ver obra</strong>.',
        'balao' => 'É aqui: digite o <strong>código BDP</strong> do livro que está na sua mão (ou siga a fila abaixo). Depois de conferir, clique em <strong>Confere — salvar e ir para o próximo</strong>. A página fica no menu <strong>Acervo › Conferir exemplares</strong>. Na pesquisa do topo, um código BDP mostra <strong>Ver exemplar</strong> e <strong>Ver obra</strong>.',
        'permissoes' => ['exemplares.gerenciar'],
        'ancora' => 'campo-conferir-codigo',
    ],
    'codigo-so-numero' => [
        'numero' => 3,
        'titulo' => 'Novidade: código BDP só com o número e mudar de estante mais fácil',
        'texto' => 'Agora, em todo lugar que pede o código BDP, dá para digitar <strong>só o número</strong>: <strong>12</strong> ou <strong>000012</strong> já é reconhecido como <strong>BDP-000012</strong>. Na página de um exemplar tem o botão <strong>Mudar estante ou prateleira</strong> (ou <strong>Definir estante e prateleira</strong>, se ele ainda não tem lugar). E na lista de <strong>Exemplares</strong> você pode marcar vários e clicar em <strong>Mudar estante/prateleira</strong> para mover todos de uma vez.',
        'balao' => 'É aqui: na pesquisa dos exemplares, digite só o número do código (ex.: <strong>12</strong>). Para mover vários, marque as caixinhas da lista e clique em <strong>Mudar estante/prateleira</strong>. Para um só, abra o exemplar e use <strong>Mudar estante ou prateleira</strong>.',
        'permissoes' => ['exemplares.gerenciar'],
        'ancora' => 'campo-exemplares-pesquisa',
    ],
    'lembretes-alunos' => [
        'numero' => 4,
        'titulo' => 'Novidade: lembretes da lista de alunos e da revisão do ano',
        'texto' => 'A lista de alunos precisa ser <strong>atualizada todo mês</strong>. Agora, a partir do <strong>primeiro dia útil de cada mês</strong>, aparece um aviso lembrando de importar de novo a planilha da secretaria (ele some quando você clica em <strong>Ok, já atualizei</strong> ou quando a planilha é importada). E, no <strong>primeiro acesso de cada ano</strong>, aparece uma <strong>lista de revisão da biblioteca</strong>: informações, regras, alunos e o que mais conferir. Os lembretes começam em janeiro de 2027. As páginas <strong>Alunos</strong> e <strong>Importar Alunos</strong> também ganharam um passo a passo.',
        'balao' => 'É aqui: este quadro lembra que a lista de alunos deve ser importada de novo <strong>todo mês</strong>. Clique em <strong>Como fazer, passo a passo</strong> para ver o mini tutorial.',
        'permissoes' => ['alunos.importar'],
        'ancora' => 'aviso-alunos-todo-mes',
    ],
    'mais-lidos' => [
        'numero' => 5,
        'titulo' => 'Novidade: rankings de leitura (Mais lidos)',
        'texto' => 'Em <strong>Relatórios › Mais lidos (rankings)</strong> agora tem os <strong>livros mais emprestados</strong>, os <strong>autores mais lidos</strong>, as <strong>turmas</strong> e os <strong>alunos que mais leram</strong>, com exportação em PDF, CSV e Excel. No <strong>site público</strong>, uma página <strong>Mais lidos</strong> e destaques na página inicial aparecem <strong>sozinhos</strong> quando houver empréstimos suficientes, para incentivar a leitura. Lá o aluno aparece só como <strong>primeiro nome, inicial e turma</strong> (ex.: Ana S. · 2ºB). Para tirar os rankings do site, use <strong>Site público › Mais lidos (rankings)</strong>.',
        'balao' => 'É aqui: esta aba mostra os rankings de leitura do período escolhido. Para tirar os rankings do site (todos ou só o de alunos), vá em <strong>Site público › Mais lidos (rankings)</strong>.',
        'permissoes' => ['relatorios.ver'],
        'ancora' => 'rankings-leitura',
    ],
];

/** A primeira novidade que a pessoa logada ainda não confirmou com "Ok, entendi" (ou null). */
function novidade_pendente(): ?array
{
    $usuario = auth_usuario();
    if ($usuario === null || db_modo() !== 'mysql') {
        return null;
    }
    foreach (NOVIDADES as $chave => $n) {
        if (!array_filter($n['permissoes'], 'auth_pode')) {
            continue;
        }
        try {
            $visto = db_query("SELECT 1 FROM acoes_administrativas WHERE usuario_id = ? AND acao = 'novidade.vista' AND entidade = 'novidade' AND entidade_id = ? LIMIT 1",
                [(int)$usuario['id'], $n['numero']])->fetchColumn();
        } catch (Throwable $e) {
            return null; // sem banco, sem aviso: nunca atrapalha a página
        }
        if (!$visto) {
            return ['chave' => $chave] + $n;
        }
    }
    return null;
}

/** Marca a novidade como vista pela pessoa logada (uma vez só). */
function novidade_marcar_vista(string $chave): bool
{
    $n = NOVIDADES[$chave] ?? null;
    $usuario = auth_usuario();
    if ($n === null || $usuario === null) {
        return false;
    }
    $ja = db_query("SELECT 1 FROM acoes_administrativas WHERE usuario_id = ? AND acao = 'novidade.vista' AND entidade = 'novidade' AND entidade_id = ? LIMIT 1",
        [(int)$usuario['id'], $n['numero']])->fetchColumn();
    if (!$ja) {
        registrar_acao('novidade.vista', 'novidade', $n['numero'], ['novidade' => $chave]);
    }
    return true;
}

/** Quem já viu cada novidade: [chave => [[nome, perfil, visto_em], ...]]. */
function novidades_quem_viu(): array
{
    $r = [];
    foreach (NOVIDADES as $chave => $n) {
        $r[$chave] = db_query("SELECT u.nome, u.perfil, MIN(a.criado_em) AS visto_em FROM acoes_administrativas a JOIN administradores u ON u.id = a.usuario_id
                               WHERE a.acao = 'novidade.vista' AND a.entidade = 'novidade' AND a.entidade_id = ? GROUP BY u.id, u.nome, u.perfil ORDER BY visto_em",
            [$n['numero']])->fetchAll();
    }
    return $r;
}

/** Endereço da página onde o botão da novidade aparece (com o destaque ligado). */
function novidade_url_mostrar(string $chave): string
{
    if ($chave === 'excluir-de-vez') {
        try {
            $id = (int)db_query('SELECT id FROM livros WHERE arquivado_em IS NULL AND unificado_em_id IS NULL ORDER BY id LIMIT 1')->fetchColumn();
        } catch (Throwable $e) {
            $id = 0;
        }
        if ($id > 0) {
            return admin_url('detalhes-livro') . '?id=' . $id . '&novidade=' . $chave . '#' . NOVIDADES[$chave]['ancora'];
        }
    }
    if ($chave === 'conferir-exemplares') {
        return admin_url('conferir-exemplares') . '?novidade=' . $chave . '#' . NOVIDADES[$chave]['ancora'];
    }
    if ($chave === 'codigo-so-numero') {
        return admin_url('exemplares') . '?novidade=' . $chave . '#' . NOVIDADES[$chave]['ancora'];
    }
    if ($chave === 'lembretes-alunos') {
        return admin_url('importar-alunos') . '?novidade=' . $chave . '#' . NOVIDADES[$chave]['ancora'];
    }
    if ($chave === 'mais-lidos') {
        return admin_url('relatorios') . '?secao=leitura&novidade=' . $chave . '#' . NOVIDADES[$chave]['ancora'];
    }
    return admin_url('acervo');
}

/** Formulário "Ok, entendi" (usado no pop-up e no balão). */
function novidade_form_ok(string $chave, string $voltar, string $classe = 'adm-button--primary'): string
{
    return '<form method="post" action="' . e(admin_url('novidade')) . '" class="adm-novidade__form">'
        . csrf_campo()
        . '<input type="hidden" name="novidade" value="' . e($chave) . '">'
        . '<input type="hidden" name="voltar" value="' . e($voltar) . '">'
        . '<button type="submit" name="acao" value="ok" class="adm-button ' . $classe . '">' . icon('check') . ' Ok, entendi</button></form>';
}

/** Pop-up da novidade pendente. Não aparece na própria página do "Mostrar onde fica" (lá vai o balão). */
function novidade_popup_html(): string
{
    if (isset($_GET['novidade'])) {
        return '';
    }
    $n = novidade_pendente();
    if ($n === null) {
        return '';
    }
    // Só o caminho da página (sem a consulta): nada vindo do endereço é repetido no HTML.
    $voltar = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: admin_url('dashboard'));
    return '<div class="adm-novidade" role="dialog" aria-modal="true" aria-labelledby="novidade-titulo">'
        . '<div class="adm-novidade__caixa">'
        . '<div class="adm-novidade__icone">' . icon('sparkles') . '</div>'
        . '<h2 id="novidade-titulo">' . e($n['titulo']) . '</h2>'
        . '<p>Olá, ' . e(explode(' ', (string)(auth_usuario()['nome'] ?? ''))[0]) . '! ' . $n['texto'] . '</p>'
        . '<div class="adm-novidade__acoes">'
        . '<a class="adm-button adm-button--ghost" href="' . e(novidade_url_mostrar($n['chave'])) . '">' . icon('map-pin') . ' Mostrar onde fica</a>'
        . novidade_form_ok($n['chave'], $voltar)
        . '</div></div></div>';
}

/** Balão ao lado do botão destacado (página aberta pelo "Mostrar onde fica"). */
function novidade_balao_html(string $chave): string
{
    if (($_GET['novidade'] ?? '') !== $chave || !isset(NOVIDADES[$chave])) {
        return '';
    }
    $voltar = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) . (isset($_GET['id']) ? '?id=' . (int)$_GET['id'] : '');
    return '<div class="adm-novidade-balao" role="status">' . icon('sparkles') . '<div><p>' . NOVIDADES[$chave]['balao'] . '</p>'
        . novidade_form_ok($chave, $voltar, 'adm-button--primary adm-button--sm') . '</div></div>';
}
