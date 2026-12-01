<?php
/**
 * "Trabalhar nas etapas": o administrador executa as funções das quatro equipes pelo próprio painel,
 * dentro do Inventário, sem sair da conta, sem entrar na Central de Equipes, sem criar conta de
 * colaborador e sem ser atribuído a uma equipe ou lote.
 *
 *  - Escolhe a etapa (G1 Levantamento · G2 Revisão · G3 Carimbação · G4 Organização) e o lote: qualquer
 *    lote das equipes ainda não concluído, ou "Fora dos lotes".
 *  - Num lote, G1, G3 e G4 usam AS MESMAS telas e ações dos participantes (includes/equipe-grupo*.php,
 *    includes/equipe-acoes.php, equipe.js e registro.js), com o "ator" do administrador
 *    (Reorganizacao::atorAdministrador). O progresso do lote muda na hora e o histórico grava o
 *    administrador. G2 é a revisão do próprio lote (admin/lote.php, aba G2).
 *  - Fora dos lotes, as mesmas funções são as páginas permanentes do painel (cadastro, Planilha BDP,
 *    Movimentação em lote...), que já funcionam sem lote ativo.
 * A etapa e o lote escolhidos ficam na sessão do painel, para alternar livremente entre as etapas.
 */
require __DIR__ . '/../includes/admin.php';

use Biblioteca\Reorganizacao\Reorganizacao;

reorg_admin_exigir_modulo();
$usuario = reorg_admin_usuario();
$r = reorg();

const REORG_ETAPAS_ADMIN = [
    'grupo1' => ['G1', 'Levantamento', 'clipboard-list'],
    'grupo2' => ['G2', 'Revisão e cadastro', 'list-checks'],
    'grupo3' => ['G3', 'Carimbação', 'stamp'],
    'grupo4' => ['G4', 'Organização nas estantes', 'library'],
];

$etapa = (string)($_GET['etapa'] ?? $_SESSION['reorg_admin_etapa'] ?? 'grupo1');
$etapa = isset(REORG_ETAPAS_ADMIN[$etapa]) ? $etapa : 'grupo1';
$_SESSION['reorg_admin_etapa'] = $etapa;

// Lote escolhido: um lote das equipes ou "fora" (fora dos lotes). Lembrado entre as etapas.
$pedido = (string)($_GET['lote'] ?? $_SESSION['reorg_admin_lote'] ?? '');
$lote = ctype_digit($pedido) && (int)$pedido > 0 ? $r->lote((int)$pedido) : null;
$inv = reorg_admin_inventario($lote ? ((int)$lote['inventario_id'] ?: null) : null);

// Lotes em que o administrador pode trabalhar: todos os do inventário (ou do período ativo) ainda não concluídos.
$periodo = $r->periodoAtivo();
$lotes = $inv
    ? db_query("SELECT l.id, l.nome, l.status, c.numero FROM reorg_lotes l JOIN cadastro_lotes c ON c.id = l.cadastro_lote_id WHERE c.inventario_id = ? AND l.status <> 'concluido' ORDER BY c.numero, l.id", [(int)$inv['id']])->fetchAll()
    : ($periodo ? db_query("SELECT l.id, l.nome, l.status, c.numero FROM reorg_lotes l JOIN cadastro_lotes c ON c.id = l.cadastro_lote_id WHERE l.periodo_id = ? AND l.status <> 'concluido' ORDER BY c.numero, l.id", [(int)$periodo['id']])->fetchAll() : []);
$esperando = [];
foreach ($lotes as $l) {
    $esperando[(int)$l['id']] = Reorganizacao::etapasEmAndamento($r->contadores((int)$l['id']));
}
if (!$lote && $pedido !== 'fora' && $lotes) {
    // Sem escolha ainda: o primeiro lote com trabalho esperando nesta etapa (ou o primeiro).
    $alvo = $lotes[0];
    foreach ($lotes as $l) {
        if (!empty($esperando[(int)$l['id']][$etapa])) {
            $alvo = $l;
            break;
        }
    }
    $lote = $r->lote((int)$alvo['id']);
}
$_SESSION['reorg_admin_lote'] = $lote ? (string)$lote['id'] : 'fora';

$base = reorg_url('admin/etapas.php');
$urlEtapa = fn (string $eq) => $base . '?etapa=' . $eq . ($lote ? '&lote=' . (int)$lote['id'] : '&lote=fora');
$urlLote = fn (string $id) => $base . '?etapa=' . $etapa . '&lote=' . $id;
$nomeLote = $lote ? 'Lote ' . str_pad((string)$lote['cadastro_numero'], 3, '0', STR_PAD_LEFT) . ' · ' . $lote['nome'] : 'Fora dos lotes';

reorg_admin_inicio('trabalhar', 'Trabalhar nas etapas', [[REORG_ETAPAS_ADMIN[$etapa][0] . ' ' . REORG_ETAPAS_ADMIN[$etapa][1] . ' · ' . $nomeLote, null]], $inv ? (int)$inv['id'] : null);
?>
<section class="adm-card adm-panel reorg-trabalhar">
    <div class="adm-panel__header">
        <h1><?= icon('wrench') ?> Trabalhar nas etapas</h1>
        <span class="adm-status adm-tone--indigo" title="As ações ficam no histórico com o seu nome e “(administrador)”"><?= icon('shield-check') ?> <?= e($usuario['nome']) ?> · administrador</span>
    </div>
    <p class="adm-field__hint">Faça o trabalho de qualquer equipe sem sair do painel e sem precisar ser atribuído. As telas e as regras são as mesmas dos participantes; o progresso do lote muda na hora e o histórico registra que foi um administrador.</p>
    <nav class="adm-tabs adm-tabs--links reorg-filtros" aria-label="Etapa">
        <?php foreach (REORG_ETAPAS_ADMIN as $eq => [$sigla, $rot, $ic]): $n = $lote ? (int)($esperando[(int)$lote['id']][$eq] ?? 0) : 0; ?>
            <a class="adm-tab<?= $etapa === $eq ? ' is-active' : '' ?>" href="<?= e($urlEtapa($eq)) ?>"<?= $etapa === $eq ? ' aria-current="page"' : '' ?>><?= icon($ic) ?> <?= e($sigla . ' ' . $rot) ?><?= $n ? ' <span class="adm-tabs__count">' . $n . '</span>' : '' ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="reorg-barra-participante__lotes reorg-trabalhar__lotes" role="group" aria-label="Lote">
        <span class="adm-field__label">Lote:</span>
        <?php foreach ($lotes as $l): $ativo = $lote && (int)$lote['id'] === (int)$l['id']; $n = (int)($esperando[(int)$l['id']][$etapa] ?? 0); ?>
            <a class="reorg-chip-lote<?= $ativo ? ' is-ativo' : '' ?>" href="<?= e($urlLote((string)$l['id'])) ?>"<?= $ativo ? ' aria-current="page"' : '' ?>
               title="<?= e($n . ' exemplar(es) esperando nesta etapa') ?>"><?= e('Lote ' . str_pad((string)$l['numero'], 3, '0', STR_PAD_LEFT) . ' · ' . $l['nome']) ?><?= $l['status'] === 'pausado' ? ' (pausado)' : '' ?><?= $n ? ' · ' . $n : '' ?></a>
        <?php endforeach; ?>
        <?php if ($lote && $lote['status'] === 'concluido'): ?><span class="reorg-chip-lote is-ativo" aria-current="page"><?= e($nomeLote) ?> (concluído)</span><?php endif; ?>
        <a class="reorg-chip-lote<?= $lote ? '' : ' is-ativo' ?>" href="<?= e($urlLote('fora')) ?>"<?= $lote ? '' : ' aria-current="page"' ?>>Fora dos lotes</a>
    </div>
    <?php if ($lote): ?>
        <p class="reorg-linha reorg-trabalhar__atalhos">
            <a class="adm-link" href="<?= e(reorg_url('admin/lote.php?id=' . (int)$lote['id'])) ?>"><?= icon('layout-dashboard') ?> Visão geral do lote (concluir)</a>
            <a class="adm-link" href="<?= e(reorg_url('admin/lote.php?id=' . (int)$lote['id'] . '&aba=pendencias')) ?>"><?= icon('triangle-alert') ?> Pendências do lote</a>
            <a class="adm-link" href="<?= e(reorg_url('admin/lote.php?id=' . (int)$lote['id'] . '&aba=historico')) ?>"><?= icon('history') ?> Histórico do lote</a>
        </p>
    <?php endif; ?>
</section>

<?php
// =====================================================================
// Fora dos lotes: as funções das equipes nas páginas permanentes do painel
// =====================================================================
if (!$lote):
    $invQ = $inv ? '?id=' . (int)$inv['id'] : '';
    $atalhos = [
        'grupo1' => [
            ['Cadastrar livro', 'Obra nova com os dados lidos no livro (título, autor, editora, ISBN, CDD).', admin_url('cadastrar-livro'), 'book-plus'],
            ['Acervo → Detalhes do livro', 'Obra existente: “Registrar exemplar” ou “Registrar vários exemplares”, com o estado de conservação.', admin_url('livros'), 'book-open'],
            ['Conferência do inventário', 'Conferir o acervo livro a livro e cadastrar o que faltar.', $inv ? admin_url('inventario-conferencia') . $invQ : admin_url('inventario'), 'keyboard'],
        ],
        'grupo2' => [
            ['Qualidade do acervo', 'Revisar e completar os dados das obras (ISBN, CDD, autor, editora).', admin_url('qualidade'), 'list-checks'],
            ['Revisão de CDD', 'Aprovar ou corrigir as classificações sugeridas.', admin_url('revisao-cdd'), 'tags'],
            ['Registrar exemplar', 'Em Detalhes do livro: código BDP gerado pelo servidor ou o código já escrito no carimbo, com “Lote (opcional)” → Fora dos lotes.', admin_url('livros'), 'book-copy'],
        ],
        'grupo3' => [
            ['Planilha de Códigos BDP', 'Marcar os exemplares como carimbados (sem lote: aba “Todos”).', admin_url('planilha-bdp'), 'stamp'],
            ['Exemplares', 'Detalhes do exemplar → confirmar ou desfazer o carimbo.', admin_url('exemplares'), 'barcode'],
        ],
        'grupo4' => [
            ['Movimentação em lote', 'Colocar vários exemplares na estante de uma vez (é o “Colocado na estante”).', admin_url('movimentacao-lote'), 'move'],
            ['Organização Física', 'Estantes, prateleiras e o mapa do acervo.', admin_url('organizacao-fisica'), 'map'],
            ['Detalhes do exemplar', '“Transferir de localização” para um exemplar só.', admin_url('exemplares'), 'map-pin'],
        ],
    ];
?>
<section class="adm-card adm-panel">
    <div class="adm-panel__header"><h2><?= e(REORG_ETAPAS_ADMIN[$etapa][0] . ' ' . REORG_ETAPAS_ADMIN[$etapa][1]) ?> fora dos lotes</h2></div>
    <p class="adm-field__hint">Sem lote, o trabalho desta etapa é feito nas páginas de sempre do painel (o registro fica “fora dos lotes”). Se o exemplar pertencer a um lote das equipes, o carimbo e a estante confirmados por lá também aparecem no andamento do lote.</p>
    <div class="reorg-cartoes">
        <?php foreach ($atalhos[$etapa] as [$titulo, $texto, $url, $ic]): ?>
            <a class="reorg-cartao reorg-cartao--link" href="<?= e($url) ?>"><span class="adm-icon-box adm-tone--blue"><?= icon($ic) ?></span><h3><?= e($titulo) ?></h3><p><?= e($texto) ?></p></a>
        <?php endforeach; ?>
        <a class="reorg-cartao reorg-cartao--link" href="<?= e(admin_url('ocorrencias')) ?>"><span class="adm-icon-box adm-tone--amber"><?= icon('triangle-alert') ?></span><h3>Ocorrências e pendências</h3><p>Resolver problemas informados em qualquer etapa.</p></a>
    </div>
    <?php if (!$lotes): ?><p class="adm-table__muted">Nenhum lote das equipes em andamento<?= $inv ? ' neste inventário' : '' ?>.</p><?php endif; ?>
</section>

<?php
// =====================================================================
// Grupo 2 num lote: a revisão do próprio lote
// =====================================================================
elseif ($etapa === 'grupo2'):
    $c = $r->contadores((int)$lote['id']);
?>
<section class="adm-card adm-panel">
    <div class="adm-panel__header"><h2>Revisão e cadastro · <?= e($nomeLote) ?></h2></div>
    <dl class="reorg-numeros reorg-numeros--linha">
        <div><dt>Aguardando revisão</dt><dd><?= $c['aguardando_revisao'] ?></dd></div>
        <div><dt>Aprovados sem cadastro</dt><dd><?= $c['aprovados_sem_cadastro'] ?></dd></div>
        <div><dt>Com código BDP</dt><dd><?= $c['codigos'] ?></dd></div>
    </dl>
    <p class="adm-field__hint">A revisão (Grupo 2) é a etapa da administração: abra o registro, confira campo a campo, aprove e cadastre (gera os códigos BDP e libera ao Grupo 3).</p>
    <p class="reorg-linha">
        <a class="adm-button adm-button--primary" href="<?= e(reorg_url('admin/lote.php?id=' . (int)$lote['id'] . '&aba=g2')) ?>"><?= icon('list-checks') ?> Abrir a revisão do lote</a>
        <a class="adm-button" href="<?= e(reorg_url('admin/lote.php?id=' . (int)$lote['id'] . '&aba=g2&f=aprovados')) ?>"><?= icon('stamp') ?> Aprovados sem cadastro</a>
    </p>
</section>

<?php
// =====================================================================
// Grupo 1, 3 ou 4 num lote: a mesma área de trabalho dos participantes
// =====================================================================
else:
    $sessao = Reorganizacao::atorAdministrador($usuario, $etapa, (int)$lote['periodo_id']);
    $c = $r->contadores((int)$lote['id']);
    $equipe = $etapa;
    // O administrador trabalha mesmo com o lote ou a etapa pausados para as equipes; só o lote concluído é consulta.
    $etapaPausada = $lote['status'] === 'concluido';
    $pausadaParaEquipes = $lote['status'] === 'pausado' || in_array($etapa, explode(',', (string)$lote['etapas_pausadas']), true);
    $api = reorg_url('admin/etapas-api.php?equipe=' . $etapa);
?>
<div class="reorg-etapa-admin" data-reorg-equipe data-administrativo="1" data-api="<?= e($api) ?>" data-csrf="<?= e(csrf_token()) ?>" data-base="<?= e($base) ?>"
     data-lote="<?= (int)$lote['id'] ?>" data-equipe="<?= e($etapa) ?>" data-sessao="adm-<?= (int)$usuario['id'] ?>" data-intervalo="<?= (int)reorg_config('intervalo_sinal') ?>">
    <?php if ($etapaPausada): ?>
        <?= admin_aviso('aviso', 'Lote concluído', 'Você pode consultar. Para alterar, reabra o lote na Visão geral do lote.') ?>
    <?php elseif ($pausadaParaEquipes): ?>
        <?= admin_aviso('aviso', 'Esta etapa está pausada para os participantes', 'Como administrador, você pode continuar trabalhando nela.') ?>
    <?php endif; ?>
    <?php if ($lote['instrucoes']): ?><details class="adm-card reorg-instrucoes-lote"><summary><?= icon('info') ?> Instruções deste lote</summary><div class="reorg-instrucoes"><?= nl2br(e($lote['instrucoes'])) ?></div></details><?php endif; ?>
    <?php require __DIR__ . '/../includes/equipe-' . ($etapa === 'grupo1' ? 'grupo1' : ($etapa === 'grupo3' ? 'grupo3' : 'grupo4')) . '.php'; ?>
    <template data-reorg-tpl="problema"><h2>Registrar pendência</h2>
        <label class="adm-field"><span class="adm-field__label">Tipo</span><select class="adm-select" name="tipo"><?php foreach (Reorganizacao::TIPOS_PENDENCIA as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="adm-field"><span class="adm-field__label">Descrição</span><textarea class="adm-textarea" name="descricao" rows="3" maxlength="1000"></textarea></label></template>
    <div class="reorg-notifs" data-reorg-notifs aria-live="polite"></div>
    <div class="reorg-modal" data-reorg-modal hidden><div class="reorg-modal__caixa" role="dialog" aria-modal="true"><div data-reorg-modal-conteudo></div>
        <button type="button" class="adm-button adm-button--sm reorg-modal__fechar" data-reorg-fechar>Fechar</button></div></div>
</div>
<script src="<?= e(reorg_asset('registro.js')) ?>" defer></script>
<script src="<?= e(reorg_asset('equipe.js')) ?>" defer></script>
<?php endif; ?>
<?php reorg_admin_fim();
