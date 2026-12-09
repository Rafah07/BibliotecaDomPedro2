<?php
/**
 * Empréstimo rápido e devolução rápida (uma tela, duas abas).
 *
 * Emprestar: matrícula do aluno + código BDP (aceita só o número: 12 = BDP-000012). O sistema
 * mostra o nome do aluno, o título e o prazo para conferir; "Confirmar empréstimo" grava pelo
 * EmprestimoService::registrar (as mesmas regras do Novo empréstimo: aluno ativo, limite, atraso,
 * exemplar disponível, transação com bloqueio). O prazo é o padrão da biblioteca; para mudar o
 * prazo ou escrever observação, o link leva ao Novo empréstimo com tudo já escolhido.
 *
 * Devolver (devolucao-rapida.php): só o código BDP. Mostra o empréstimo em aberto para conferir e
 * "Confirmar devolução" grava pelo EmprestimoService::devolver (agora, sem avaliar conservação).
 * Para avaliar a conservação ou registrar dano, o link abre a devolução completa.
 *
 * Nada é gravado sem o clique em Confirmar (POST com CSRF). Depois de gravar, a tela volta vazia
 * para o próximo atendimento e mostra o que acabou de ser feito.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/emprestimos.php';

use Biblioteca\Services\CirculacaoException;
use Biblioteca\Services\EmprestimoService;
use Biblioteca\Support\CodigoBdp;

$modo = ($modoRapido ?? 'emprestar') === 'devolver' ? 'devolver' : 'emprestar';
$usuario = emprestimos_iniciar('emprestimos.registrar');
$repo = emprestimos_repo();
$servico = emprestimos_servico();
$hoje = emprestimos_hoje();
$urlEmprestar = admin_url('emprestimo-rapido');
$urlDevolver = admin_url('devolucao-rapida');
$base = $modo === 'devolver' ? $urlDevolver : $urlEmprestar;

$matricula = mb_substr(trim(admin_param($_POST, 'matricula', admin_param($_GET, 'matricula'))), 0, 40);
$codigoTexto = mb_substr(trim(admin_param($_POST, 'codigo', admin_param($_GET, 'codigo'))), 0, 30);
$feitoId = (int)($_GET['feito'] ?? 0);

$erro = null;          // operação recusada ao confirmar
$problema = null;      // [titulo, mensagem] do que impede a conferência
$aluno = null;
$exemplar = null;
$aberto = null;        // empréstimo em aberto (devolução)
$feito = null;         // o que acabou de ser gravado
$codigo = null;
$impedimentoAluno = null;

/** Data com o dia da semana: "23/12/2026 (quarta-feira)". */
function rapido_data_semana(string $ymd): string
{
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $d = new DateTimeImmutable($ymd);
    return $d->format('d/m/Y') . ' (' . $dias[(int)$d->format('w')] . ')';
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        admin_exigir_csrf();
        try {
            if ($modo === 'emprestar') {
                $alunoId = (int)($_POST['aluno'] ?? 0);
                $exemplarId = (int)($_POST['exemplar'] ?? 0);
                if ($alunoId <= 0 || $exemplarId <= 0) {
                    throw new CirculacaoException('Digite a matrícula e o código BDP e confira antes de confirmar.');
                }
                $r = $servico->registrar($alunoId, $exemplarId, $servico->prevista(), (int)$usuario['id']);
                admin_redirecionar(admin_url_filtros($urlEmprestar, ['feito' => $r['id']]));
            } else {
                $emprestimoId = (int)($_POST['emprestimo'] ?? 0);
                if ($emprestimoId <= 0) {
                    throw new CirculacaoException('Digite o código BDP e confira antes de confirmar.');
                }
                $servico->devolver($emprestimoId, (int)$usuario['id']);
                admin_redirecionar(admin_url_filtros($urlDevolver, ['feito' => $emprestimoId]));
            }
        } catch (CirculacaoException $e) {
            $erro = $e->getMessage();
        }
    }

    // O que acabou de ser feito (depois do redirecionamento): a tela volta vazia para o próximo.
    if ($feitoId > 0 && $matricula === '' && $codigoTexto === '') {
        $feito = $repo->buscar($feitoId, $hoje);
        if ($feito && $modo === 'devolver' && $feito['data_devolucao'] === null) {
            $feito = null;
        }
    }

    // Conferência: localiza o aluno e o exemplar sem gravar nada.
    if ($codigoTexto !== '') {
        $codigo = CodigoBdp::normalizar($codigoTexto);
        if ($codigo === null) {
            $problema = ['Código inválido.', CodigoBdp::mensagemInvalido($codigoTexto)];
        } else {
            $exemplar = $repo->exemplarPorCodigo($codigo);
            if (!$exemplar) {
                $problema = ['O código ' . $codigo . ' não existe.', 'Nenhum exemplar tem este código. Confira o número escrito na etiqueta.'];
            }
        }
    }
    if ($modo === 'emprestar' && $matricula !== '') {
        $aluno = $repo->alunoPorMatricula($matricula);
        if (!$aluno) {
            $problema ??= ['Nenhum aluno com a matrícula ' . $matricula . '.', 'Confira a matrícula com o aluno. Se não souber, pesquise pelo nome no Novo empréstimo.'];
        } elseif (!(int)$aluno['ativo']) {
            $problema ??= ['O cadastro de ' . $aluno['nome'] . ' está inativo.', 'Empréstimos só podem ser feitos para alunos ativos.'];
        } else {
            $impedimentoAluno = $servico->impedimentoAluno((int)$aluno['id']);
            if ($impedimentoAluno) {
                $problema ??= [$aluno['nome'] . ' não pode levar outro livro agora.', $impedimentoAluno];
            }
        }
    }
    if ($exemplar && $modo === 'emprestar' && !$problema) {
        $disponivel = $exemplar['situacao'] === 'disponivel' && $exemplar['arquivado_em'] === null && !$exemplar['emprestimo_aberto'];
        if (!$disponivel) {
            $problema = [$exemplar['codigo_individual'] . ' não pode ser emprestado.', $exemplar['arquivado_em'] !== null ? 'O livro está arquivado.'
                : (EmprestimoService::MOTIVOS_INDISPONIVEL[$exemplar['emprestimo_aberto'] ? 'emprestado' : $exemplar['situacao']] ?? 'Exemplar indisponível.')];
        }
    }
    if ($exemplar && $modo === 'devolver') {
        if ($exemplar['emprestimo_aberto']) {
            $aberto = $repo->buscar((int)$exemplar['emprestimo_aberto'], $hoje);
        } else {
            $problema = ['O exemplar ' . $exemplar['codigo_individual'] . ' não está emprestado.', 'Situação atual: ' . mb_strtolower(emprestimos_situacao_exemplar($exemplar['situacao'])) . '. Não há devolução para registrar.'];
        }
    }
} catch (PDOException $e) {
    http_response_code(500);
    admin_pagina_erro('Não foi possível carregar o atendimento rápido', emprestimos_erro_tecnico($e, 'empréstimo rápido'));
    exit;
}

$prontoEmprestar = $modo === 'emprestar' && $aluno && $exemplar && !$problema;
$prontoDevolver = $modo === 'devolver' && $aberto && !$problema;
$prevista = $servico->prevista();
// Foco: o primeiro campo vazio; na conferência, o botão Confirmar (Enter confirma).
$foco = $prontoEmprestar || $prontoDevolver ? 'confirmar' : ($modo === 'emprestar' && ($matricula === '' || ($problema && !$aluno)) ? 'matricula' : 'codigo');

admin_page_start($modo === 'devolver' ? 'devolucao-rapida' : 'emprestimo-rapido', $modo === 'devolver' ? 'Devolução rápida' : 'Empréstimo rápido', 'Empréstimos', 'Circulação do acervo',
    ['assets/css/acervo.css?v=20261115mob', 'assets/css/emprestimos.css?v=20261209rap']);
?>

<?= acervo_breadcrumb([['Administração', admin_url('dashboard')], ['Empréstimos', admin_url('emprestimos')], [$modo === 'devolver' ? 'Devolução rápida' : 'Empréstimo rápido']]) ?>

<section class="adm-page-head">
    <div>
        <h1><?= $modo === 'devolver' ? 'Devolução rápida' : 'Empréstimo rápido' ?></h1>
        <p><?= $modo === 'devolver'
            ? 'Digite o código BDP do livro devolvido (ou só o número, ex.: 12), confira o empréstimo e confirme.'
            : 'Digite a matrícula do aluno e o código BDP do livro (ou só o número, ex.: 12), confira o nome, o título e o prazo e confirme.' ?></p>
    </div>
    <div class="adm-page-head__actions">
        <a class="adm-button adm-button--ghost" href="<?= e(admin_url('emprestimos')) ?>"><?= icon('arrow-left') ?> Empréstimos</a>
    </div>
</section>

<nav class="adm-tabs adm-tabs--links er-abas" aria-label="Tipo de atendimento">
    <a href="<?= e($urlEmprestar) ?>"<?= $modo === 'emprestar' ? ' aria-current="page"' : '' ?>><?= icon('book-open-check') ?> Emprestar</a>
    <a href="<?= e($urlDevolver) ?>"<?= $modo === 'devolver' ? ' aria-current="page"' : '' ?>><?= icon('rotate-ccw') ?> Devolver</a>
</nav>

<?php if ($feito && $modo === 'emprestar'): ?>
    <div class="adm-notice adm-notice--green er-feito" role="status">
        <?= icon('circle-check') ?>
        <div>
            <strong>Empréstimo registrado.</strong>
            <p><?= e($feito['titulo']) ?> (<span class="adm-mono"><?= e($feito['codigo_individual']) ?></span>) emprestado a <?= e($feito['aluno_nome']) ?>. Devolução até <strong><?= e(rapido_data_semana($feito['data_prevista'])) ?></strong>: avise o aluno.</p>
            <p class="er-feito__acoes">
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros($urlEmprestar, ['matricula' => $feito['matricula']])) ?>"><?= icon('plus') ?> Outro livro para <?= e(explode(' ', (string)$feito['aluno_nome'])[0]) ?></a>
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('emprestimo') . '?id=' . (int)$feito['id']) ?>"><?= icon('eye') ?> Ver empréstimo</a>
            </p>
        </div>
    </div>
<?php elseif ($feito && $modo === 'devolver'): ?>
    <?php $atrasoFeito = (int)$feito['dias_atraso']; ?>
    <div class="adm-notice adm-notice--green er-feito" role="status">
        <?= icon('circle-check') ?>
        <div>
            <strong>Devolução registrada.</strong>
            <p><?= e($feito['titulo']) ?> (<span class="adm-mono"><?= e($feito['codigo_individual']) ?></span>), de <?= e($feito['aluno_nome']) ?>, <?= ($feito['situacao_exemplar'] ?? '') === 'disponivel' ? 'já está disponível para novo empréstimo' : 'foi devolvido' ?>.<?= $atrasoFeito > 0 ? ' Devolvido com ' . $atrasoFeito . ' dia' . ($atrasoFeito > 1 ? 's' : '') . ' de atraso.' : '' ?></p>
            <p class="er-feito__acoes">
                <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('emprestimo') . '?id=' . (int)$feito['id']) ?>"><?= icon('eye') ?> Ver empréstimo</a>
            </p>
        </div>
    </div>
<?php endif; ?>

<?php if ($erro): ?><?= admin_aviso('erro', $modo === 'devolver' ? 'A devolução não foi registrada.' : 'O empréstimo não foi registrado.', $erro) ?><?php endif; ?>

<div class="er-layout">
    <section class="adm-card adm-panel er-form" aria-labelledby="er-titulo-form">
        <h2 id="er-titulo-form" class="adm-visually-hidden"><?= $modo === 'devolver' ? 'Código do livro devolvido' : 'Aluno e livro' ?></h2>
        <form method="get" action="<?= e($base) ?>" class="er-campos" id="er-campos">
            <?php if ($modo === 'emprestar'): ?>
                <label class="adm-field">
                    <span class="adm-field__label"><?= icon('graduation-cap') ?> Matrícula do aluno</span>
                    <input class="adm-input er-input" type="text" name="matricula" value="<?= e($matricula) ?>" placeholder="Ex.: 2026001" autocomplete="off" spellcheck="false" required<?= $foco === 'matricula' ? ' autofocus' : '' ?>>
                </label>
            <?php endif; ?>
            <label class="adm-field">
                <span class="adm-field__label"><?= icon('book-copy') ?> Código BDP do livro</span>
                <input class="adm-input er-input adm-mono" type="text" name="codigo" value="<?= e($codigoTexto) ?>" placeholder="BDP-000123 ou só 123" autocomplete="off" autocapitalize="characters" spellcheck="false" required<?= $foco === 'codigo' ? ' autofocus' : '' ?>>
            </label>
            <button type="submit" class="adm-button adm-button--primary er-conferir"><?= icon('search') ?> Conferir</button>
        </form>
        <p class="adm-field__hint er-dica">
            <?php if ($modo === 'emprestar'): ?>
                Não sabe a matrícula? <a class="adm-link" href="<?= e(admin_url('novo-emprestimo')) ?>">Pesquise o aluno pelo nome no Novo empréstimo</a>.
            <?php else: ?>
                Sem a etiqueta? <a class="adm-link" href="<?= e(admin_url('devolucoes')) ?>">Pesquise pelo aluno ou pelo título em Devoluções</a>.
            <?php endif; ?>
        </p>
    </section>

    <section class="adm-card adm-panel er-conferencia<?= $prontoEmprestar || $prontoDevolver ? ' is-pronto' : '' ?>" aria-labelledby="er-titulo-conferir" aria-live="polite">
        <h2 id="er-titulo-conferir" class="er-conferencia__titulo"><?= icon('clipboard-check') ?> Confira antes de confirmar</h2>

        <?php if ($problema): ?>
            <?= admin_aviso('erro', $problema[0], $problema[1]) ?>
            <p class="er-feito__acoes">
                <?php if ($modo === 'emprestar' && $matricula !== '' && !$aluno): ?>
                    <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros(admin_url('novo-emprestimo'), ['qa' => $matricula])) ?>"><?= icon('search') ?> Pesquisar o aluno</a>
                <?php endif; ?>
                <?php if ($modo === 'emprestar' && $exemplar && $exemplar['emprestimo_aberto']): ?>
                    <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros($urlDevolver, ['codigo' => $exemplar['codigo_individual']])) ?>"><?= icon('rotate-ccw') ?> O livro voltou? Registrar a devolução</a>
                <?php endif; ?>
                <?php if ($modo === 'emprestar' && $codigo && !$exemplar && auth_pode('exemplares.gerenciar')): ?>
                    <a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url_filtros(admin_url('cadastrar-exemplar'), ['codigo' => $codigo, 'aluno' => $aluno['id'] ?? null])) ?>"><?= icon('book-plus') ?> Cadastrar exemplar com o código <?= e($codigo) ?></a>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <?php if ($prontoEmprestar): ?>
            <dl class="er-dados">
                <div class="er-dado er-dado--aluno">
                    <dt>Aluno</dt>
                    <dd><strong><?= e($aluno['nome']) ?></strong>
                        <small>Matrícula <?= e($aluno['matricula']) ?><?= $aluno['turma'] ? ' · Turma ' . e($aluno['turma']) : '' ?><?= (int)$aluno['em_aberto'] > 0 ? ' · já está com ' . (int)$aluno['em_aberto'] . ' livro' . ((int)$aluno['em_aberto'] > 1 ? 's' : '') : '' ?></small></dd>
                </div>
                <div class="er-dado er-dado--livro">
                    <dt>Livro</dt>
                    <dd><strong><?= e($exemplar['titulo']) ?></strong>
                        <small><span class="adm-mono"><?= e($exemplar['codigo_individual']) ?></span><?= $exemplar['autores'] ? ' · ' . e($exemplar['autores']) : '' ?></small></dd>
                </div>
                <div class="er-dado er-dado--prazo">
                    <dt>Devolver até</dt>
                    <dd><strong><?= e(rapido_data_semana($prevista)) ?></strong>
                        <small>Prazo padrão de <?= (int)emprestimos_regras()->prazoDias ?> dia<?= emprestimos_regras()->prazoDias > 1 ? 's' : '' ?></small></dd>
                </div>
            </dl>
            <form method="post" action="<?= e($urlEmprestar) ?>" class="er-confirmar" data-loading-form>
                <?= csrf_campo() ?>
                <input type="hidden" name="aluno" value="<?= (int)$aluno['id'] ?>">
                <input type="hidden" name="exemplar" value="<?= (int)$exemplar['id'] ?>">
                <input type="hidden" name="matricula" value="<?= e($matricula) ?>">
                <input type="hidden" name="codigo" value="<?= e($codigoTexto) ?>">
                <button type="submit" class="adm-button adm-button--primary adm-button--block er-botao"<?= $foco === 'confirmar' ? ' autofocus' : '' ?>><?= icon('book-open-check') ?> Confirmar empréstimo</button>
                <a class="adm-button adm-button--ghost adm-button--block" href="<?= e($urlEmprestar) ?>"><?= icon('x') ?> Cancelar</a>
            </form>
            <p class="adm-field__hint">Precisa de outro prazo ou de uma observação? <a class="adm-link" href="<?= e(admin_url_filtros(admin_url('novo-emprestimo'), ['aluno' => $aluno['id'], 'exemplar' => $exemplar['id']])) ?>">Abrir no Novo empréstimo</a>.</p>
        <?php elseif ($prontoDevolver): ?>
            <?php [$rotuloSit, $tomSit] = emprestimos_situacao($aberto, $hoje); ?>
            <dl class="er-dados">
                <div class="er-dado er-dado--livro">
                    <dt>Livro</dt>
                    <dd><strong><?= e($aberto['titulo']) ?></strong>
                        <small><span class="adm-mono"><?= e($aberto['codigo_individual']) ?></span></small></dd>
                </div>
                <div class="er-dado er-dado--aluno">
                    <dt>Emprestado a</dt>
                    <dd><strong><?= e($aberto['aluno_nome']) ?></strong>
                        <small>Matrícula <?= e($aberto['matricula']) ?><?= $aberto['turma'] ? ' · Turma ' . e($aberto['turma']) : '' ?> · retirado em <?= e(emprestimos_data($aberto['data_emprestimo'])) ?></small></dd>
                </div>
                <div class="er-dado er-dado--prazo<?= $tomSit === 'red' ? ' is-atraso' : '' ?>">
                    <dt>Prazo</dt>
                    <dd><strong><?= e(rapido_data_semana($aberto['data_prevista'])) ?></strong>
                        <small><span class="adm-status adm-tone--<?= $tomSit ?>"><?= e($rotuloSit) ?></span></small></dd>
                </div>
            </dl>
            <form method="post" action="<?= e($urlDevolver) ?>" class="er-confirmar" data-loading-form>
                <?= csrf_campo() ?>
                <input type="hidden" name="emprestimo" value="<?= (int)$aberto['id'] ?>">
                <input type="hidden" name="codigo" value="<?= e($codigoTexto) ?>">
                <button type="submit" class="adm-button adm-button--primary adm-button--block er-botao"<?= $foco === 'confirmar' ? ' autofocus' : '' ?>><?= icon('rotate-ccw') ?> Confirmar devolução</button>
                <a class="adm-button adm-button--ghost adm-button--block" href="<?= e($urlDevolver) ?>"><?= icon('x') ?> Cancelar</a>
            </form>
            <p class="adm-field__hint">O livro voltou com algum dano ou quer avaliar a conservação? <a class="adm-link" href="<?= e(admin_url('devolver-emprestimo') . '?id=' . (int)$aberto['id']) ?>">Abrir a devolução completa</a>.</p>
        <?php elseif (!$problema): ?>
            <p class="er-vazio"><?= icon('info') ?> <?= $modo === 'devolver'
                ? 'Digite o código e clique em Conferir (ou aperte Enter). O livro e o aluno aparecem aqui. Nada é gravado antes de você confirmar.'
                : 'Preencha os dois campos e clique em Conferir (ou aperte Enter). O nome do aluno, o livro e o prazo aparecem aqui. Nada é gravado antes de você confirmar.' ?></p>
        <?php endif; ?>
    </section>
</div>

<p class="adm-panel__footnote"><?= icon('info') ?> <?= e(emprestimos_regras_texto()) ?></p>

<?php
admin_page_end();
