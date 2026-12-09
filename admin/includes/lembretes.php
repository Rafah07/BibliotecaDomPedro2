<?php
/**
 * Lembretes que voltam sozinhos no calendário (pop-up no painel):
 *
 * - Mensal: a partir do primeiro dia útil de cada mês, lembra de importar de novo a planilha de alunos
 *   (para quem pode importar alunos). Some quando a pessoa clica em "Ok, já atualizei" naquele mês ou
 *   quando alguém já importou a planilha de alunos no mês.
 * - Anual: no primeiro acesso do ano, mostra a lista de revisão da biblioteca (informações, regras,
 *   alunos, conferência geral). Some quando a pessoa clica em "Ok, já revisei" naquele ano.
 *
 * Quem confirmou fica em acoes_administrativas (acao 'lembrete.visto', entidade 'lembrete-mensal' com
 * entidade_id AAAAMM, ou 'lembrete-anual' com entidade_id AAAA), sem migração. "Lembrar depois" e os
 * links da lista só escondem o pop-up até a pessoa sair do painel (sessão); o quadro no Início continua.
 *
 * Os pop-ups de novidade (novidades.php) vêm antes: aparece um aviso de cada vez.
 */

/** Primeiro mês com lembrete mensal e primeiro ano com a revisão anual (o sistema entrou em uso em 2026). */
const LEMBRETE_MENSAL_DESDE = '2027-01';
const LEMBRETE_ANUAL_DESDE = 2027;

const LEMBRETE_MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

/** Páginas para onde os links do lembrete podem levar (lembrete.php?ir=...). */
const LEMBRETE_DESTINOS = [
    'importar-alunos' => 'importar-alunos',
    'alunos' => 'alunos',
    'site-publico' => 'site-publico',
    'configuracoes' => 'configuracoes',
    'atrasos' => 'atrasos',
    'conferir-exemplares' => 'conferir-exemplares',
    'manutencao' => 'manutencao',
    'administradores' => 'administradores',
    'dashboard' => 'dashboard',
];

/** Data de hoje (fuso da escola). Fora de produção, LEMBRETES_HOJE=AAAA-MM-DD simula outra data (testes). */
function lembrete_hoje(): DateTimeImmutable
{
    $simulada = app_ambiente() !== 'production' ? (string)env('LEMBRETES_HOJE', '') : '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $simulada)) {
        return new DateTimeImmutable($simulada);
    }
    return new DateTimeImmutable('today');
}

/** Domingo de Páscoa (algoritmo de Meeus/Jones/Butcher, calendário gregoriano). */
function lembrete_pascoa(int $ano): DateTimeImmutable
{
    $a = $ano % 19; $b = intdiv($ano, 100); $c = $ano % 100; $d = intdiv($b, 4); $e = $b % 4;
    $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31);
    $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, $mes, $dia));
}

/** Feriados nacionais e os dias em que a escola costuma fechar (Carnaval, Sexta-feira Santa, Corpus Christi). */
function lembrete_feriados(int $ano): array
{
    $f = [];
    foreach (['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'] as $md) {
        $f[] = "$ano-$md";
    }
    $p = lembrete_pascoa($ano);
    foreach (['-48 days', '-47 days', '-2 days', '+60 days'] as $desloc) {
        $f[] = $p->modify($desloc)->format('Y-m-d');
    }
    return $f;
}

/** Primeiro dia útil do mês (segunda a sexta, fora feriados). */
function lembrete_primeiro_dia_util(int $ano, int $mes): DateTimeImmutable
{
    $feriados = lembrete_feriados($ano);
    $d = new DateTimeImmutable(sprintf('%04d-%02d-01', $ano, $mes));
    while ((int)$d->format('N') >= 6 || in_array($d->format('Y-m-d'), $feriados, true)) {
        $d = $d->modify('+1 day');
    }
    return $d;
}

/** A pessoa logada já confirmou este lembrete neste período? */
function lembrete_confirmado(string $tipo, int $periodo): bool
{
    $usuario = auth_usuario();
    return (bool)db_query("SELECT 1 FROM acoes_administrativas WHERE usuario_id = ? AND acao = 'lembrete.visto' AND entidade = ? AND entidade_id = ? LIMIT 1",
        [(int)($usuario['id'] ?? 0), 'lembrete-' . $tipo, $periodo])->fetchColumn();
}

/** Data e hora da última importação de alunos confirmada (de qualquer pessoa), ou null. */
function lembrete_ultima_importacao_alunos(): ?DateTimeImmutable
{
    try {
        $v = db_query("SELECT MAX(criado_em) FROM acoes_administrativas WHERE acao = 'alunos.importar'")->fetchColumn();
    } catch (Throwable $e) {
        return null;
    }
    return $v ? new DateTimeImmutable((string)$v) : null;
}

/**
 * Lembrete mensal pendente para a pessoa logada, ou null.
 * @return array{tipo: string, periodo: int, mes: string, desde: DateTimeImmutable}|null
 */
function lembrete_mensal_pendente(?DateTimeImmutable $hoje = null): ?array
{
    if (auth_usuario() === null || db_modo() !== 'mysql' || !auth_pode('alunos.importar')) {
        return null;
    }
    $hoje ??= lembrete_hoje();
    if ($hoje->format('Y-m') < LEMBRETE_MENSAL_DESDE) {
        return null;
    }
    $desde = lembrete_primeiro_dia_util((int)$hoje->format('Y'), (int)$hoje->format('n'));
    if ($hoje < $desde) {
        return null;
    }
    $periodo = (int)$hoje->format('Ym');
    try {
        if (lembrete_confirmado('mensal', $periodo)) {
            return null;
        }
        $ultima = lembrete_ultima_importacao_alunos();
        if ($ultima !== null && $ultima->format('Y-m') === $hoje->format('Y-m')) {
            return null; // a planilha já foi importada neste mês
        }
    } catch (Throwable $e) {
        return null; // sem banco, sem aviso: nunca atrapalha a página
    }
    return ['tipo' => 'mensal', 'periodo' => $periodo, 'mes' => LEMBRETE_MESES[(int)$hoje->format('n')], 'desde' => $desde];
}

/** Lista da revisão do início do ano: [id, título, explicação, destino, permissão]. */
function lembrete_revisao_itens(): array
{
    $itens = [
        ['informacoes', 'Atualizar as informações da biblioteca', 'Horário de funcionamento, contato, endereço e o texto "Sobre" do site.', 'site-publico', 'site.editar'],
        ['regras', 'Conferir se alguma regra mudou', 'Prazo de empréstimo, quantos livros cada aluno pode levar, renovações e a página "Regras" do site.', 'configuracoes', 'configuracoes.ver'],
        ['alunos', 'Importar a lista de alunos do novo ano', 'Peça à secretaria a planilha atualizada e importe de novo, para entrar quem chegou e mudar as turmas.', 'importar-alunos', 'alunos.importar'],
        ['saidas', 'Inativar os alunos que saíram da escola', 'Quem se formou ou foi transferido não deve fazer novos empréstimos.', 'alunos', 'alunos.inativar'],
        ['atrasos', 'Cobrar os livros que ficaram com alunos no ano passado', 'Veja os empréstimos atrasados antes de as turmas mudarem.', 'atrasos', 'emprestimos.ver'],
        ['acervo', 'Conferir o acervo', 'Livros que sumiram, chegaram ou precisam de reparo.', 'conferir-exemplares', 'exemplares.gerenciar'],
        ['contas', 'Revisar quem tem acesso ao painel', 'Tire o acesso de quem não trabalha mais na biblioteca.', 'administradores', 'usuarios.gerenciar'],
        ['backup', 'Fazer uma cópia de segurança', 'Guarde uma cópia do banco antes de começar o ano.', 'manutencao', 'sistema.manutencao'],
    ];
    return array_values(array_filter($itens, fn ($i) => auth_pode($i[4])));
}

/**
 * Revisão anual pendente para a pessoa logada, ou null.
 * @return array{tipo: string, periodo: int}|null
 */
function lembrete_anual_pendente(?DateTimeImmutable $hoje = null): ?array
{
    if (auth_usuario() === null || db_modo() !== 'mysql' || !auth_pode('site.editar')) {
        return null;
    }
    $hoje ??= lembrete_hoje();
    $ano = (int)$hoje->format('Y');
    if ($ano < LEMBRETE_ANUAL_DESDE) {
        return null;
    }
    try {
        if (lembrete_confirmado('anual', $ano)) {
            return null;
        }
    } catch (Throwable $e) {
        return null;
    }
    return ['tipo' => 'anual', 'periodo' => $ano];
}

/** Esconde o pop-up até o fim da sessão (o quadro no Início continua). */
function lembrete_adiar(string $tipo): void
{
    auth_sessao();
    $_SESSION['lembretes_adiados'][$tipo] = true;
}

function lembrete_adiado(string $tipo): bool
{
    return !empty($_SESSION['lembretes_adiados'][$tipo]);
}

/** Grava "Ok" do lembrete do período atual (uma vez só). Recusa período que não é o de hoje. */
function lembrete_confirmar(string $tipo, int $periodo): bool
{
    $atual = match ($tipo) {
        'mensal' => (int)lembrete_hoje()->format('Ym'),
        'anual' => (int)lembrete_hoje()->format('Y'),
        default => null,
    };
    if ($atual === null || $periodo !== $atual || auth_usuario() === null) {
        return false;
    }
    if (!lembrete_confirmado($tipo, $periodo)) {
        registrar_acao('lembrete.visto', 'lembrete-' . $tipo, $periodo, ['lembrete' => $tipo]);
    }
    unset($_SESSION['lembretes_adiados'][$tipo]);
    return true;
}

function lembrete_url(string $destino, string $tipo): string
{
    return admin_url('lembrete') . '?ir=' . rawurlencode($destino) . '&tipo=' . rawurlencode($tipo);
}

function lembrete_voltar_atual(): string
{
    return (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: admin_url('dashboard'));
}

/** Formulário "Ok" do lembrete (POST com CSRF). */
function lembrete_form_ok(array $l, string $rotulo, string $classe = 'adm-button--primary'): string
{
    return '<form method="post" action="' . e(admin_url('lembrete')) . '" class="adm-novidade__form">'
        . csrf_campo()
        . '<input type="hidden" name="tipo" value="' . e($l['tipo']) . '">'
        . '<input type="hidden" name="periodo" value="' . (int)$l['periodo'] . '">'
        . '<input type="hidden" name="voltar" value="' . e(lembrete_voltar_atual()) . '">'
        . '<button type="submit" name="acao" value="ok" class="adm-button ' . $classe . '">' . icon('check') . ' ' . e($rotulo) . '</button></form>';
}

/** Lista de revisão com caixinhas (marcadas ficam guardadas só neste navegador) e link para cada página. */
function lembrete_revisao_lista_html(int $ano, bool $viaLembrete): string
{
    $html = '<ul class="adm-lembrete-lista" data-revisao-ano="' . $ano . '">';
    foreach (lembrete_revisao_itens() as [$id, $titulo, $explica, $destino]) {
        $href = $viaLembrete ? lembrete_url($destino, 'anual') : admin_url($destino);
        $html .= '<li><label><input type="checkbox" data-revisao-item="' . e($id) . '"><span><strong>' . e($titulo) . '</strong><small>' . e($explica) . '</small></span></label>'
            . '<a class="adm-button adm-button--ghost adm-button--sm" href="' . e($href) . '">Abrir ' . icon('arrow-right') . '</a></li>';
    }
    return $html . '</ul>';
}

function lembrete_primeiro_nome(): string
{
    return explode(' ', trim((string)(auth_usuario()['nome'] ?? '')))[0];
}

/** Pop-up do lembrete pendente (depois das novidades). Vazio se houver novidade, adiamento ou nada a lembrar. */
function lembrete_popup_html(): string
{
    if (isset($_GET['novidade']) || novidade_pendente() !== null) {
        return '';
    }
    $pagina = basename((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
    $nome = e(lembrete_primeiro_nome());

    $anual = lembrete_anual_pendente();
    if ($anual !== null && !lembrete_adiado('anual')) {
        $ano = $anual['periodo'];
        return '<div class="adm-novidade adm-lembrete" role="dialog" aria-modal="true" aria-labelledby="lembrete-titulo">'
            . '<div class="adm-novidade__caixa adm-lembrete__caixa">'
            . '<div class="adm-novidade__icone">' . icon('list-checks') . '</div>'
            . '<h2 id="lembrete-titulo">Revisão do início do ano ' . $ano . '</h2>'
            . '<p>Olá, ' . $nome . '! Começou um ano novo. Antes de voltar aos empréstimos, confira esta lista. Vá marcando o que já fez; ela também fica no <strong>Início</strong> até você clicar em <strong>Ok, já revisei</strong>.</p>'
            . lembrete_revisao_lista_html($ano, true)
            . '<div class="adm-novidade__acoes">'
            . '<a class="adm-button adm-button--ghost" href="' . e(lembrete_url('voltar', 'anual') . '&voltar=' . rawurlencode(lembrete_voltar_atual())) . '">' . icon('clock') . ' Lembrar depois</a>'
            . lembrete_form_ok($anual, 'Ok, já revisei')
            . '</div></div></div>';
    }

    $mensal = lembrete_mensal_pendente();
    if ($mensal !== null && !lembrete_adiado('mensal') && $pagina !== 'importar-alunos.php') {
        return '<div class="adm-novidade adm-lembrete" role="dialog" aria-modal="true" aria-labelledby="lembrete-titulo">'
            . '<div class="adm-novidade__caixa">'
            . '<div class="adm-novidade__icone">' . icon('graduation-cap') . '</div>'
            . '<h2 id="lembrete-titulo">Hora de atualizar a lista de alunos</h2>'
            . '<p>Olá, ' . $nome . '! Começou ' . e($mensal['mes']) . '. Peça à secretaria a planilha de alunos atualizada e <strong>importe de novo</strong> em <strong>Importar Alunos</strong>, para a lista da biblioteca acompanhar a da escola: alunos novos, mudanças de turma e quem saiu.</p>'
            . '<div class="adm-novidade__acoes">'
            . '<a class="adm-button adm-button--ghost" href="' . e(lembrete_url('voltar', 'mensal') . '&voltar=' . rawurlencode(lembrete_voltar_atual())) . '">' . icon('clock') . ' Lembrar depois</a>'
            . '<a class="adm-button adm-button--ghost" href="' . e(lembrete_url('importar-alunos', 'mensal')) . '">' . icon('file-up') . ' Importar agora</a>'
            . lembrete_form_ok($mensal, 'Ok, já atualizei')
            . '</div></div></div>';
    }
    return '';
}

/** Quadros no Início enquanto os lembretes estiverem pendentes (mesmo depois de "Lembrar depois"). */
function lembretes_inicio_html(): string
{
    $html = '';
    $anual = lembrete_anual_pendente();
    if ($anual !== null) {
        $html .= '<section class="adm-card adm-panel adm-lembrete-quadro" aria-labelledby="lembrete-anual-titulo">'
            . '<div class="adm-panel__header"><div><h2 id="lembrete-anual-titulo">' . icon('list-checks') . ' Revisão do início do ano ' . $anual['periodo'] . '</h2>'
            . '<p>Confira cada item e clique em <strong>Ok, já revisei</strong> quando terminar.</p></div></div>'
            . lembrete_revisao_lista_html($anual['periodo'], false)
            . '<div class="adm-form-actions">' . lembrete_form_ok($anual, 'Ok, já revisei') . '</div></section>';
    }
    $mensal = lembrete_mensal_pendente();
    if ($mensal !== null) {
        $html .= '<div class="adm-lembrete-aviso" role="status">' . icon('graduation-cap')
            . '<div><strong>Lista de alunos de ' . e($mensal['mes']) . ' ainda não foi atualizada</strong>'
            . '<p>Todo mês, importe de novo a planilha de alunos da secretaria. ' . e(lembrete_ultima_importacao_texto()) . '</p>'
            . '<div class="adm-novidade__acoes adm-lembrete-quadro__acoes"><a class="adm-button adm-button--primary adm-button--sm" href="' . e(admin_url('importar-alunos')) . '">' . icon('file-up') . ' Importar Alunos</a>'
            . lembrete_form_ok($mensal, 'Ok, já atualizei', 'adm-button--ghost adm-button--sm') . '</div></div></div>';
    }
    return $html;
}

/** "Última importação: 03/02/2027." ou "Ainda não houve importação pela página Importar Alunos." */
function lembrete_ultima_importacao_texto(): string
{
    $u = lembrete_ultima_importacao_alunos();
    return $u === null ? 'Ainda não houve importação pela página Importar Alunos.' : 'Última importação: ' . $u->format('d/m/Y') . '.';
}

/** Instrução fixa das páginas Alunos e Importar Alunos: atualizar todo mês + mini tutorial. */
function lembrete_alunos_instrucao_html(bool $naPaginaImportar): string
{
    $hoje = lembrete_hoje();
    $mesFeito = ($u = lembrete_ultima_importacao_alunos()) !== null && $u->format('Y-m') === $hoje->format('Y-m');
    $tom = $mesFeito ? 'green' : 'blue';
    $passos = [
        'Peça à secretaria a <strong>planilha de alunos atualizada</strong> (Excel .xlsx ou .csv), no começo de cada mês.',
        $naPaginaImportar ? 'Nesta página, arraste a planilha para o quadro <strong>Nova importação de alunos</strong> e clique em <strong>Ler planilha</strong>.'
            : 'Abra <strong>Importar Alunos</strong>, arraste a planilha para o quadro e clique em <strong>Ler planilha</strong>.',
        'Confira se cada coluna está ligada ao campo certo (nome, matrícula, turma, turno, e-mail) e marque como <strong>Ignorar</strong> o que a biblioteca não usa.',
        'Na prévia, escolha <strong>Incluir novos e atualizar existentes</strong> para corrigir quem mudou de turma (revise cada alteração), ou <strong>Somente incluir alunos novos</strong> se só quer acrescentar quem chegou. Depois confirme.',
        'Depois, em <strong>Alunos</strong>, inative quem saiu da escola (a importação não tira ninguém sozinha).',
    ];
    $lista = '';
    foreach ($passos as $p) {
        $lista .= '<li>' . $p . '</li>';
    }
    $destaque = $naPaginaImportar && ($_GET['novidade'] ?? '') === 'lembretes-alunos' ? ' adm-novidade-destaque' : '';
    return ($naPaginaImportar ? novidade_balao_html('lembretes-alunos') : '')
        . '<div class="adm-notice adm-notice--' . $tom . ' adm-lembrete-instrucao' . $destaque . '" role="note"' . ($naPaginaImportar ? ' id="aviso-alunos-todo-mes"' : '') . '>' . icon($mesFeito ? 'circle-check' : 'calendar-clock')
        . '<div class="adm-notice__content"><strong>Atualize a lista de alunos todo mês</strong>'
        . '<p>A lista da biblioteca só acompanha a escola se a planilha da secretaria for importada de novo a cada mês. '
        . ($mesFeito ? 'Neste mês já foi feito. ' : '') . e(lembrete_ultima_importacao_texto()) . '</p>'
        . '<details class="adm-lembrete-tutorial"><summary>Como fazer, passo a passo</summary><ol>' . $lista . '</ol></details>'
        . '</div></div>';
}
