<?php
/**
 * CADASTRAR OBRA (migração 270). A obra cadastrada aqui já nasce Conferida (com data e responsável).
 *
 * - Aviso de obras parecidas (título, autor, ISBN, edição): nunca impede, só pede confirmação.
 * - Depois de salvar: Cadastrar exemplar / Cadastrar vários exemplares / Cadastrar outra obra / Concluir.
 * - destino=exemplar (veio do "Criar obra" do cadastro de exemplar ou do empréstimo): ao salvar, segue
 *   direto para o cadastro do exemplar, mantendo o aluno escolhido (aluno=).
 * - aquisicao= (migração 190): ao salvar, abre o registro dos exemplares recebidos.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/livros.php';

$usuario = auth_exigir('livros.editar');
$modo = 'cadastrar';
$livroForm = null;
$erros = [];
$duplicados = [];
$valores = ['idioma' => 'Português', 'status_validacao' => 'validado'];
$simulado = false;
$falha = null;

$aquisicaoId = (int)($_POST['aquisicao'] ?? $_GET['aquisicao'] ?? 0) ?: null;
$destino = admin_param($_POST + $_GET, 'destino') === 'exemplar' ? 'exemplar' : '';
$alunoId = (int)($_POST['aluno'] ?? $_GET['aluno'] ?? 0) ?: null;
$codigoPre = Biblioteca\Support\CodigoBdp::normalizar((string)($_POST['codigo'] ?? $_GET['codigo'] ?? '')) ?? '';
$camposOcultos = array_filter(['aquisicao' => $aquisicaoId ? (string)$aquisicaoId : '', 'destino' => $destino, 'aluno' => $alunoId ? (string)$alunoId : '', 'codigo' => $codigoPre]);
$passar = array_filter(['aluno' => $alunoId, 'codigo' => $codigoPre]);
$retornoExemplar = '&' . http_build_query($passar + ['x' => 1]);
$urlExemplar = fn (int $id, array $extra = []) => admin_url_filtros(admin_url('cadastrar-exemplar'), ['livro' => $id] + $passar + $extra);
$rotuloCadastrar = $destino === 'exemplar' ? 'Cadastrar obra e continuar' : 'Cadastrar obra';
$urlCancelar = $destino === 'exemplar' ? admin_url_filtros(admin_url('cadastrar-exemplar'), $passar) : acervo_voltar_url();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['titulo'])) {
    $valores['titulo'] = mb_substr(trim((string)$_GET['titulo']), 0, 255);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    admin_exigir_csrf();
    [$dados, $erros] = livros_validar($_POST, true);
    $valores = $dados;
    if (!livros_persistem()) {
        $simulado = !$erros; // modo demonstrativo: valida, mas não grava nada
    } elseif (!$erros) {
        try {
            $parecidas = obras_servico()->parecidas($dados);
            if ($parecidas && admin_param($_POST, 'confirmar_duplicidade') !== '1') {
                $duplicados = $parecidas;
            } else {
                $r = livros_cadastrar($dados, $usuario);
                if ($r['cdd']) {
                    admin_flash('aviso', 'CDD não registrada', $r['cdd']);
                }
                if ($aquisicaoId) {
                    admin_flash('sucesso', 'Obra cadastrada.', 'Agora registre os exemplares recebidos.');
                    admin_redirecionar($urlExemplar($r['id'], ['aquisicao' => $aquisicaoId]));
                }
                if ($destino === 'exemplar') {
                    admin_flash('sucesso', 'Obra cadastrada e conferida.', 'Agora cadastre o exemplar.');
                    admin_redirecionar($urlExemplar($r['id']));
                }
                admin_redirecionar(admin_url('cadastrar-livro') . '?criada=' . $r['id']);
            }
        } catch (PDOException $e) {
            $id = Biblioteca\Support\RegistroErros::registrar($e, 'cadastro de obra', ['usuario_id' => $usuario['id'] ?? null]);
            $falha = Biblioteca\Support\RegistroErros::mensagemUsuario($e, $id);
        }
    }
}

// Obra recém-cadastrada: próximos passos.
$criada = isset($_GET['criada']) && livros_persistem() ? livros_repo()->buscar((int)$_GET['criada']) : null;

admin_page_start('acervo', $criada ? 'Obra cadastrada' : 'Cadastrar obra', 'Acervo', 'Obras, exemplares e códigos BDP', ACERVO_CSS);
?>

<?= acervo_breadcrumb([['Início', admin_url('dashboard')], ['Acervo', acervo_voltar_url()], [$criada ? 'Obra cadastrada' : 'Cadastrar obra']]) ?>

<?php if ($criada): ?>
    <section class="adm-page-head">
        <div>
            <h1>Obra cadastrada</h1>
            <p><strong><?= e($criada['titulo']) ?></strong><?= $criada['autores'] ? ' · ' . e(implode(', ', $criada['autores'])) : '' ?></p>
        </div>
    </section>
    <?= admin_flash_html() ?>
    <?= admin_aviso('sucesso', 'A obra foi salva e já está conferida.', 'Ela aparece no catálogo público como "Consultar biblioteca" até ter exemplares cadastrados.') ?>
    <section class="adm-card adm-panel ag-largura" aria-labelledby="titulo-proximos">
        <div class="adm-panel__header"><div><h2 id="titulo-proximos">O que deseja fazer agora?</h2></div></div>
        <div class="ag-proximos">
            <a class="ag-proximo ag-proximo--destaque" href="<?= e($urlExemplar((int)$criada['id'])) ?>"><?= icon('book-plus') ?><strong>Cadastrar exemplar</strong><span>Um livro físico desta obra, com código BDP.</span></a>
            <a class="ag-proximo" href="<?= e($urlExemplar((int)$criada['id'], ['quantidade' => 2])) ?>"><?= icon('book-copy') ?><strong>Cadastrar vários exemplares</strong><span>Vários livros iguais de uma vez, cada um com o seu código.</span></a>
            <a class="ag-proximo" href="<?= e(admin_url('cadastrar-livro')) ?>"><?= icon('plus') ?><strong>Cadastrar outra obra</strong><span>Começar um cadastro novo.</span></a>
            <a class="ag-proximo" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$criada['id']) ?>"><?= icon('check') ?><strong>Concluir</strong><span>Abrir a página da obra.</span></a>
        </div>
    </section>
<?php else: ?>
    <section class="adm-page-head">
        <div>
            <h1>Cadastrar obra</h1>
            <p>Preencha os dados do livro. A obra já fica conferida; os exemplares (livros físicos) são cadastrados em seguida.</p>
        </div>
        <div class="adm-page-head__actions">
            <a class="adm-button adm-button--ghost" href="<?= e($urlCancelar) ?>"><?= icon('arrow-left') ?> Voltar</a>
        </div>
    </section>

    <?= admin_flash_html() ?>
    <?php if ($falha): ?><?= admin_aviso('erro', 'A obra não foi salva.', $falha) ?><?php endif; ?>
    <?php if ($simulado): ?><?= admin_aviso('sucesso', 'Os dados estão corretos.', 'Simulação: a obra não foi gravada, pois o banco de dados ainda não está conectado.') ?><?php endif; ?>

    <p class="adm-form-legend">Campos com <span class="adm-required">*</span> são obrigatórios. Na dúvida, deixe ISBN ou CDD em branco: podem ser completados depois.</p>

    <?php
    include __DIR__ . '/includes/form-livro.php';
    if (!livros_persistem()) {
        include __DIR__ . '/includes/modal-exemplares.php';
    }
    echo acervo_json_script();
endif;
admin_page_end(array_merge(['assets/js/acervo.js?v=20261205'], ACERVO_JS));
