<?php
/**
 * Devolução rápida: só o código BDP (aceita só o número: 12 = BDP-000012). Mostra o empréstimo em
 * aberto (livro, aluno e prazo) para conferir; "Confirmar devolução" grava pelo
 * EmprestimoService::devolver (agora, sem avaliar conservação). Para avaliar a conservação ou
 * registrar dano, o link abre a devolução completa (devolver-emprestimo.php).
 *
 * Nada é gravado sem o clique em Confirmar (POST com CSRF). Depois de gravar, a tela volta vazia
 * para o próximo livro e mostra o que acabou de ser feito.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/emprestimos.php';

use Biblioteca\Services\CirculacaoException;
use Biblioteca\Support\CodigoBdp;

$usuario = emprestimos_iniciar('emprestimos.registrar');
$repo = emprestimos_repo();
$servico = emprestimos_servico();
$hoje = emprestimos_hoje();
$urlDevolver = admin_url('devolucao-rapida');

$codigoTexto = mb_substr(trim(admin_param($_POST, 'codigo', admin_param($_GET, 'codigo'))), 0, 30);
$feitoId = (int)($_GET['feito'] ?? 0);

$erro = null;          // devolução recusada ao confirmar
$problema = null;      // [titulo, mensagem] do que impede a conferência
$exemplar = null;
$aberto = null;        // empréstimo em aberto do exemplar
$feito = null;         // devolução que acabou de ser gravada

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
            $emprestimoId = (int)($_POST['emprestimo'] ?? 0);
            if ($emprestimoId <= 0) {
                throw new CirculacaoException('Digite o código BDP e confira antes de confirmar.');
            }
            $servico->devolver($emprestimoId, (int)$usuario['id']);
            admin_redirecionar(admin_url_filtros($urlDevolver, ['feito' => $emprestimoId]));
        } catch (CirculacaoException $e) {
            $erro = $e->getMessage();
        }
    }

    // A devolução que acabou de ser feita (depois do redirecionamento): a tela volta vazia para o próximo.
    if ($feitoId > 0 && $codigoTexto === '') {
        $feito = $repo->buscar($feitoId, $hoje);
        if ($feito && $feito['data_devolucao'] === null) {
            $feito = null;
        }
    }

    // Conferência: localiza o exemplar e o empréstimo em aberto sem gravar nada.
    if ($codigoTexto !== '') {
        $codigo = CodigoBdp::normalizar($codigoTexto);
        if ($codigo === null) {
            $problema = ['Código inválido.', CodigoBdp::mensagemInvalido($codigoTexto)];
        } else {
            $exemplar = $repo->exemplarPorCodigo($codigo);
            if (!$exemplar) {
                $problema = ['O código ' . $codigo . ' não existe.', 'Nenhum exemplar tem este código. Confira o número escrito na etiqueta.'];
            } elseif ($exemplar['emprestimo_aberto']) {
                $aberto = $repo->buscar((int)$exemplar['emprestimo_aberto'], $hoje);
            } else {
                $problema = ['O exemplar ' . $exemplar['codigo_individual'] . ' não está emprestado.', 'Situação atual: ' . mb_strtolower(emprestimos_situacao_exemplar($exemplar['situacao'])) . '. Não há devolução para registrar.'];
            }
        }
    }
} catch (PDOException $e) {
    http_response_code(500);
    admin_pagina_erro('Não foi possível carregar a devolução rápida', emprestimos_erro_tecnico($e, 'devolução rápida'));
    exit;
}

$pronto = $aberto && !$problema;

admin_page_start('devolucao-rapida', 'Devolução rápida', 'Empréstimos', 'Circulação do acervo',
    ['assets/css/acervo.css?v=20261115mob', 'assets/css/emprestimos.css?v=20261209rap']);
?>

<?= acervo_breadcrumb([['Administração', admin_url('dashboard')], ['Empréstimos', admin_url('emprestimos')], ['Devolução rápida']]) ?>

<section class="adm-page-head">
    <div>
        <h1>Devolução rápida</h1>
        <p>Digite o código BDP do livro devolvido (ou só o número, ex.: 12), confira o empréstimo e confirme.</p>
    </div>
    <div class="adm-page-head__actions">
        <a class="adm-button adm-button--ghost" href="<?= e(admin_url('emprestimos')) ?>"><?= icon('arrow-left') ?> Empréstimos</a>
    </div>
</section>

<?php if ($feito): ?>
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

<?php if ($erro): ?><?= admin_aviso('erro', 'A devolução não foi registrada.', $erro) ?><?php endif; ?>

<div class="er-layout">
    <section class="adm-card adm-panel er-form" aria-labelledby="er-titulo-form">
        <h2 id="er-titulo-form" class="adm-visually-hidden">Código do livro devolvido</h2>
        <form method="get" action="<?= e($urlDevolver) ?>" class="er-campos">
            <label class="adm-field">
                <span class="adm-field__label"><?= icon('book-copy') ?> Código BDP do livro</span>
                <input class="adm-input er-input adm-mono" type="text" name="codigo" value="<?= e($codigoTexto) ?>" placeholder="BDP-000123 ou só 123" autocomplete="off" autocapitalize="characters" spellcheck="false" required<?= $pronto ? '' : ' autofocus' ?>>
            </label>
            <button type="submit" class="adm-button adm-button--primary er-conferir"><?= icon('search') ?> Conferir</button>
        </form>
        <p class="adm-field__hint er-dica">Sem a etiqueta? <a class="adm-link" href="<?= e(admin_url('devolucoes')) ?>">Pesquise pelo aluno ou pelo título em Devoluções</a>.</p>
    </section>

    <section class="adm-card adm-panel er-conferencia<?= $pronto ? ' is-pronto' : '' ?>" aria-labelledby="er-titulo-conferir" aria-live="polite">
        <h2 id="er-titulo-conferir" class="er-conferencia__titulo"><?= icon('clipboard-check') ?> Confira antes de confirmar</h2>

        <?php if ($problema): ?>
            <?= admin_aviso('erro', $problema[0], $problema[1]) ?>
        <?php elseif ($pronto): ?>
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
                <button type="submit" class="adm-button adm-button--primary adm-button--block er-botao" autofocus><?= icon('rotate-ccw') ?> Confirmar devolução</button>
                <a class="adm-button adm-button--ghost adm-button--block" href="<?= e($urlDevolver) ?>"><?= icon('x') ?> Cancelar</a>
            </form>
            <p class="adm-field__hint">O livro voltou com algum dano ou quer avaliar a conservação? <a class="adm-link" href="<?= e(admin_url('devolver-emprestimo') . '?id=' . (int)$aberto['id']) ?>">Abrir a devolução completa</a>.</p>
        <?php else: ?>
            <p class="er-vazio"><?= icon('info') ?> Digite o código e clique em Conferir (ou aperte Enter). O livro e o aluno aparecem aqui. Nada é gravado antes de você confirmar.</p>
        <?php endif; ?>
    </section>
</div>

<?php
admin_page_end();
