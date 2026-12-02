<?php
/**
 * Base das páginas administrativas da organização por equipes (Grupo 2).
 * Usa o layout, o login e o CSRF do painel; só administradores autenticados chegam aqui.
 *
 * Navegação: as páginas ficam DENTRO do Inventário (abas do inventário, admin/includes/inventario-integracao.php):
 * Visão geral · Lotes · Equipes e participantes · Conferência · Pendências e solicitações · Histórico ·
 * Configurações. Cada lote com equipes tem abas internas (includes/lote-abas.php). Não há mais item
 * próprio no menu principal.
 */
require_once __DIR__ . '/../../../admin/includes/layout.php'; // exige login (auth_exigir)
require_once __DIR__ . '/../../../admin/includes/acervo-fisico.php'; // abas do inventário, lotes
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/cdd.php';
require_once __DIR__ . '/lote-abas.php';

use Biblioteca\Reorganizacao\Reorganizacao;
use Biblioteca\Services\AcervoException;

/** Aba do inventário correspondente a cada página do módulo. */
const REORG_ABA_INVENTARIO = [
    'inicio' => 'visao', 'lotes' => 'lotes', 'participantes' => 'equipes', 'solicitacoes' => 'pendencias', 'historico' => 'historico', 'configuracoes' => 'configuracoes',
    'trabalhar' => 'trabalhar',
];
const REORG_TITULO_ABA = [
    'inicio' => 'Visão geral', 'lotes' => 'Lotes', 'participantes' => 'Equipes e participantes', 'solicitacoes' => 'Pendências e solicitações', 'historico' => 'Histórico', 'configuracoes' => 'Configurações das equipes',
    'trabalhar' => 'Trabalhar nas etapas',
];

/** Inventário das páginas do módulo: o do endereço (?inventario=) ou o das equipes ativas. */
function reorg_admin_inventario(?int $id = null): ?array
{
    $id ??= (int)($_GET['inventario'] ?? $_POST['inventario'] ?? 0) ?: (int)(reorg()->periodoAtivo()['inventario_id'] ?? 0);
    return $id ? (inventario_repo()->buscar($id) ?: null) : null;
}

function reorg_admin_usuario(): array
{
    return auth_exigir('painel.ver');
}

/** Módulo desligado ou sem as migrações: página explicativa (o resto do sistema continua normal). */
function reorg_admin_exigir_modulo(bool $json = false): void
{
    if (reorg_modulo_ativo()) {
        return;
    }
    $msg = 'O módulo de reorganização do acervo está desativado (config.php ou REORGANIZACAO_MODULO_ATIVO) ou as migrações 220 e 230 não foram aplicadas (php database/migrar.php).';
    if ($json) {
        api_resposta(['ok' => false, 'erro' => $msg], 404);
    }
    http_response_code(404);
    admin_pagina_erro('Reorganização do acervo indisponível', $msg, 'archive');
    exit;
}

/**
 * Abre a página dentro do Inventário: caminho, faixa das equipes (sino de notificações) e abas do
 * inventário. $caminho: lista de [rótulo, endereço|null] depois da aba. $inventarioId: inventário da
 * página (padrão: o do endereço ou o das equipes ativas).
 */
function reorg_admin_inicio(string $aba, string $titulo, array $caminho = [], ?int $inventarioId = null): void
{
    admin_page_start('inventario', $titulo, 'Inventário', 'Organização por equipes', array_merge(FISICO_CSS, ['assets/css/coleta.css?v=20261126']));
    echo '<link rel="stylesheet" href="' . e(reorg_asset('reorg.css')) . '">';
    $GLOBALS['reorg_inventario_css'] = true;
    $usuario = auth_usuario();
    $naoLidas = $usuario ? reorg()->naoLidasAdmin((int)$usuario['id']) : 0;
    $periodo = reorg()->periodoAtivo();
    $inv = reorg_admin_inventario($inventarioId);
    $GLOBALS['reorg_inventario'] = $inv;
    $abaInv = REORG_ABA_INVENTARIO[$aba] ?? 'lotes';
    $trilha = [['Administração', admin_url('dashboard')], ['Inventário', admin_url('inventario')]];
    if ($inv) {
        $trilha[] = [$inv['titulo'], admin_url('inventario-detalhes') . '?id=' . (int)$inv['id']];
    }
    $rotAba = REORG_TITULO_ABA[$aba] ?? 'Equipes';
    $urlAba = $inv ? (inventario_abas($inv)[$abaInv][2] ?? null) : null;
    $trilha[] = $caminho ? [$rotAba, $urlAba] : [$rotAba];
    foreach ($caminho as $i => [$rot, $url]) {
        $trilha[] = $i === count($caminho) - 1 ? [$rot] : [$rot, $url];
    }
    echo '<div class="reorg-adm" data-reorg-admin data-api="' . e(reorg_url('admin/api.php')) . '" data-csrf="' . e(csrf_token()) . '">';
    echo acervo_breadcrumb($trilha);
    $ativoAqui = $periodo && $inv && (int)$periodo['inventario_id'] === (int)$inv['id'];
    echo '<div class="reorg-faixa ' . ($ativoAqui ? 'is-ativo' : 'is-inativo') . '"><span>' . icon($ativoAqui ? 'play' : 'pause') . ' '
        . ($ativoAqui ? 'Organização por equipes ativa' . ' · o botão “Equipe de organização” aparece na tela de login.'
            : ($inv ? 'Organização por equipes desativada neste inventário. <a href="' . e(admin_url('inventario-editar') . '?id=' . (int)$inv['id']) . '#equipes">Ativar na configuração do inventário</a>'
                : 'Nenhum inventário com organização por equipes. Ative em Inventário → Configurações.'))
        . '</span><a href="' . e(reorg_url('admin/notificacoes.php' . ($inv ? '?inventario=' . (int)$inv['id'] : ''))) . '" class="reorg-sino" title="Notificações" aria-label="Notificações (' . $naoLidas . ' não lidas)">' . icon('bell')
        . '<span data-reorg-naolidas' . ($naoLidas ? '' : ' hidden') . '>' . $naoLidas . '</span></a></div>';
    if ($inv) {
        echo inventario_abas_html($inv, $abaInv);
    }
    echo admin_flash_html();
}

function reorg_admin_fim(): void
{
    echo '</div><script src="' . e(reorg_asset('admin.js')) . '" defer></script>';
    admin_page_end();
}

/** Executa a ação do formulário com CSRF; erro de regra vira aviso (nada foi gravado). */
function reorg_admin_acao(callable $fn, string $sucesso, ?string $destino = null): void
{
    admin_exigir_csrf();
    try {
        $msg = $fn();
        if ($msg !== false) {
            admin_flash('sucesso', is_string($msg) && $msg !== '' ? $msg : $sucesso);
        }
    } catch (AcervoException $e) {
        admin_flash('erro', 'Não foi possível concluir', $e->getMessage());
    }
    admin_redirecionar($destino ?? ($_SERVER['REQUEST_URI'] ?? reorg_url('admin/')));
}

function reorg_status_lote(array $l): string
{
    return match ($l['status']) {
        'em_andamento' => reorg_status_badge('Em andamento', 'blue'),
        'pausado' => reorg_status_badge('Pausado', 'amber'),
        'concluido' => reorg_status_badge('Concluído', 'green'),
        default => reorg_status_badge($l['status'], 'muted'),
    };
}

function reorg_estado_badge(string $estado): string
{
    [$r, $t] = Reorganizacao::ESTADOS_CONEXAO[$estado] ?? [$estado, 'muted'];
    return reorg_status_badge($r, $t);
}


/** Rótulos curtos das etapas. */
const REORG_ETAPAS = [
    'grupo1' => ['G1', 'Levantamento'],
    'grupo2' => ['G2', 'Revisão'],
    'grupo3' => ['G3', 'Carimbação'],
    'grupo4' => ['G4', 'Conferência e organização'],
];

function reorg_etapas_html(array $etapas): string
{
    if (!$etapas) {
        return '<span class="adm-table__muted">—</span>';
    }
    $h = '';
    foreach ($etapas as $eq => $n) {
        $h .= '<span class="reorg-etapa-chip" title="' . e(REORG_ETAPAS[$eq][1] . ': ' . $n . ' exemplar(es) esperando') . '">' . e(REORG_ETAPAS[$eq][0]) . ' <b>' . (int)$n . '</b></span>';
    }
    return $h;
}

/** Administradores ativos (para responsável/autorizados). */
function reorg_administradores(): array
{
    return db_query('SELECT id, nome FROM administradores WHERE ativo = 1 ORDER BY nome')->fetchAll();
}

function reorg_categorias(): array
{
    return db_query('SELECT id, nome FROM categorias WHERE arquivado_em IS NULL ORDER BY nome')->fetchAll();
}


/** Destaques do registro na revisão: campos vazios, ISBN/CDD não encontrados, conservação ruim, obra existente. */
function reorg_destaques_registro(array $g): string
{
    $h = '';
    if (!(int)$g['completo'] && in_array($g['status'], ['rascunho', 'correcao'], true)) {
        $h .= reorg_status_badge('Incompleto', 'amber');
    }
    if ((int)$g['isbn_nao_encontrado'] && !$g['isbn']) {
        $h .= reorg_status_badge('ISBN não encontrado', 'amber');
    }
    if ((int)$g['cdd_nao_encontrada'] && !$g['cdd']) {
        $h .= reorg_status_badge('CDD não encontrada', 'amber');
    }
    if (str_contains((string)$g['estados'], 'ruim')) {
        $h .= reorg_status_badge('Conservação ruim', 'red');
    }
    if ($g['livro_sugerido_id']) {
        $h .= reorg_status_badge('Obra existente', 'indigo');
    }
    if ($g['status'] === 'correcao' && $g['correcao_motivo']) {
        $h .= '<small class="reorg-motivo" title="' . e($g['correcao_motivo']) . '">Devolvido: ' . e(mb_strimwidth((string)$g['correcao_motivo'], 0, 60, '…')) . '</small>';
    }
    return $h;
}

/** Tabela de registros do levantamento (abas G1 e G2 do lote). $volta: endereço da aba/filtro atual. */
function reorg_tabela_registros(array $regs, string $volta, bool $selecao): string
{
    ob_start(); ?>
    <div class="adm-table-wrap adm-table-wrap--flush"><table class="adm-table adm-table--compact reorg-tabela-registros">
        <thead><tr><?php if ($selecao): ?><th><input type="checkbox" data-reorg-todos aria-label="Marcar todos"></th><?php endif; ?><th>Nº</th><th>Título / autor</th><th>Editora · edição</th><th>ISBN</th><th>CDD</th><th class="reorg-num">Qtd.</th><th>Conservação</th><th>Situação</th><th>Por</th><th><span class="adm-visually-hidden">Apagar</span></th></tr></thead>
        <tbody>
        <?php if (!$regs): ?><tr><td colspan="<?= $selecao ? 11 : 10 ?>" class="adm-table__muted">Nenhum registro neste filtro.</td></tr><?php endif; ?>
        <?php foreach ($regs as $g): [$st, $tom] = Biblioteca\Reorganizacao\Levantamento::STATUS[$g['status']]; $url = reorg_url('admin/registro.php?id=' . $g['id'] . '&volta=' . rawurlencode($volta)); ?>
            <tr>
                <?php if ($selecao): ?><td><input type="checkbox" name="ids[]" value="<?= (int)$g['id'] ?>" aria-label="Marcar registro <?= (int)$g['numero'] ?>"></td><?php endif; ?>
                <td><a href="<?= e($url) ?>" class="adm-table__strong"><?= (int)$g['numero'] ?></a></td>
                <td><a href="<?= e($url) ?>"><?= e($g['titulo'] ?: '(sem título)') ?></a><br><small><?= e($g['autores'] ?: '—') ?></small><div class="reorg-destaques"><?= reorg_destaques_registro($g) ?></div></td>
                <td><?= e(($g['editora'] ?: '—') . ($g['edicao'] ? ' · ' . $g['edicao'] : '')) ?></td>
                <td class="adm-mono"><?= $g['isbn'] ? e($g['isbn']) : ((int)$g['isbn_nao_encontrado'] ? '<small>não encontrado</small>' : '<span class="reorg-vazio-campo">vazio</span>') ?></td>
                <td class="adm-mono"><?= $g['cdd'] ? e($g['cdd']) : ((int)$g['cdd_nao_encontrada'] ? '<small>não encontrada</small>' : '<span class="reorg-vazio-campo">vazio</span>') ?></td>
                <td class="reorg-num"><?= (int)$g['quantidade'] ?></td>
                <td><small><?= e(implode(', ', array_map(fn ($v) => explode(' — ', Reorganizacao::CONSERVACAO[$v] ?? '?')[0], array_filter(explode(',', (string)$g['estados']))))) ?></small></td>
                <td><?= reorg_status_badge($st, $tom) ?><?= $g['editando_ate'] && strtotime($g['editando_ate']) > time() ? '<br><small>Em edição: ' . e($g['editando_nome'] ?? $g['editando_admin_nome'] ?? '') . '</small>' : '' ?></td>
                <td><small><?= e($g['criado_nome'] ?? '—') ?></small></td>
                <td><?= $g['status'] !== 'descartado' ? reorg_link_apagar_registro((int)$g['id'], $volta) : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php return (string)ob_get_clean();
}

/** Link "Apagar" de um registro (abre a confirmação na página do registro, com o que acontece). */
function reorg_link_apagar_registro(int $registroId, string $volta): string
{
    if (!auth_pode('exemplares.baixar')) {
        return '';
    }
    return '<a class="adm-link reorg-apagar-link" href="' . e(reorg_url('admin/registro.php?id=' . $registroId . '&volta=' . rawurlencode($volta) . '&apagar=1') . '#apagar') . '" title="Apagar este registro (em qualquer etapa)">'
        . icon('trash-2') . '<span class="adm-visually-hidden"> Apagar</span></a>';
}

/** Tabela de pendências com resolução no próprio lugar. $campos: campos ocultos do formulário (aba, filtros). */
function reorg_tabela_pendencias(array $lista, bool $mostrarLote, array $campos = []): string
{
    $ocultos = '';
    foreach ($campos as $k => $v) {
        $ocultos .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    }
    ob_start(); ?>
    <div class="adm-table-wrap adm-table-wrap--flush"><table class="adm-table adm-table--compact">
        <thead><tr><th>Nº</th><?php if ($mostrarLote): ?><th>Lote</th><?php endif; ?><th>Tipo</th><th>Descrição</th><th>Exemplar / registro</th><th>Informado por</th><th>Situação</th><th>Ação</th></tr></thead>
        <tbody>
        <?php if (!$lista): ?><tr><td colspan="<?= $mostrarLote ? 8 : 7 ?>" class="adm-table__muted">Nenhuma pendência.</td></tr><?php endif; ?>
        <?php foreach ($lista as $p): ?>
            <tr><td><?= (int)$p['id'] ?></td>
                <?php if ($mostrarLote): ?><td><a href="<?= e(reorg_url('admin/lote.php?id=' . $p['lote_id'] . '&aba=pendencias')) ?>"><?= e($p['lote_nome']) ?></a></td><?php endif; ?>
                <td><?= e(Reorganizacao::TIPOS_PENDENCIA[$p['tipo']] ?? $p['tipo']) ?><br><small><?= e(Reorganizacao::EQUIPES[$p['grupo']] ?? $p['grupo']) ?></small></td>
                <td><?= e($p['descricao']) ?><?= $p['resolucao'] ? '<br><small><strong>Resolução:</strong> ' . e($p['resolucao']) . '</small>' : '' ?></td>
                <td class="adm-mono"><?= e($p['codigo_individual'] ?? '') ?><?= $p['registro_numero'] ? ' <a href="' . e(reorg_url('admin/registro.php?id=' . $p['registro_id'])) . '">reg. ' . (int)$p['registro_numero'] . '</a>' : '' ?></td>
                <td><small><?= e($p['nome'] ?? $p['admin_nome'] ?? '') ?><br><?= e(admin_data_hora($p['criado_em'])) ?></small></td>
                <td><?= reorg_status_badge(['aberta' => 'Aberta', 'em_analise' => 'Em análise', 'resolvida' => 'Resolvida'][$p['status']] ?? $p['status'], ['aberta' => 'red', 'em_analise' => 'amber', 'resolvida' => 'green'][$p['status']] ?? 'muted') ?>
                    <?= $p['resolvida_por_nome'] ? '<br><small>' . e($p['resolvida_por_nome']) . '</small>' : '' ?></td>
                <td><form method="post" class="reorg-mini-form"><?= csrf_campo() ?><?= $ocultos ?><input type="hidden" name="acao" value="pendencia_status"><input type="hidden" name="pendencia_id" value="<?= (int)$p['id'] ?>">
                    <?php if ($p['status'] !== 'resolvida'): ?>
                        <input class="adm-input" name="resolucao" placeholder="Como foi resolvido" maxlength="1000" aria-label="Resolução da pendência <?= (int)$p['id'] ?>">
                        <button class="adm-button adm-button--sm adm-button--primary" name="status" value="resolvida">Resolver</button>
                        <?php if ($p['status'] === 'aberta'): ?><button class="adm-button adm-button--sm" name="status" value="em_analise">Em análise</button><?php endif; ?>
                    <?php else: ?><button class="adm-button adm-button--sm" name="status" value="aberta">Reabrir</button><?php endif; ?>
                </form></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php return (string)ob_get_clean();
}
