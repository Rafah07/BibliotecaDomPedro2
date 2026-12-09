<?php
/**
 * Dados do dashboard. Com o MySQL configurado, todos os números vêm do banco
 * (mesmo que estejam zerados); sem banco, vêm de dados-demo.php e a tela avisa
 * que são fictícios. Os dois nunca são misturados.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/dados-demo.php';

/** Descrição das ações registradas em acoes_administrativas (as demais usam o nome técnico). */
const DASHBOARD_ACOES = [
    'livro.cadastrar' => 'Livro cadastrado',
    'livro.editar' => 'Livro editado',
    'livro.complementar' => 'Livro complementado pela planilha',
    'livro.arquivar' => 'Livro arquivado',
    'livro.excluir' => 'Obra excluída de vez',
    'exemplar.excluir' => 'Exemplar excluído de vez',
    'novidade.vista' => 'Aviso de novidade visto',
    'livro.restaurar' => 'Livro restaurado',
    'usuario.cadastrar' => 'Conta de acesso criada',
    'usuario.editar' => 'Conta de acesso editada',
    'usuario.ativar' => 'Conta de acesso ativada',
    'usuario.desativar' => 'Conta de acesso desativada',
    'usuario.excluir' => 'Conta de acesso excluída',
    'usuario.redefinir_senha' => 'Senha redefinida',
    'usuario.trocar_senha' => 'Senha trocada pelo próprio usuário',
    'emprestimo.registrar' => 'Empréstimo registrado',
    'emprestimo.renovar' => 'Empréstimo renovado',
    'devolucao.registrar' => 'Devolução registrada',
    'exemplar.cadastrar' => 'Exemplar físico cadastrado',
    'exemplar.editar' => 'Exemplar editado',
    'exemplar.transferir' => 'Exemplar transferido de localização',
    'exemplar.situacao' => 'Situação do exemplar alterada',
    'exemplar.extravio' => 'Exemplar registrado como extraviado',
    'exemplar.baixar' => 'Baixa de exemplar',
    'etiqueta.gerar' => 'Etiquetas geradas',
    'etiqueta.modelo' => 'Modelo de etiqueta salvo',
    'aluno.cadastrar' => 'Aluno cadastrado individualmente',
    'aluno.editar' => 'Cadastro de aluno corrigido',
    'aluno.inativar' => 'Cadastro de aluno inativado',
    'aluno.reativar' => 'Cadastro de aluno reativado',
    'categoria.cadastrar' => 'Categoria cadastrada',
    'categoria.editar' => 'Categoria editada',
    'categoria.desativar' => 'Categoria desativada',
    'categoria.reativar' => 'Categoria reativada',
    'localizacao.cadastrar' => 'Localização cadastrada',
    'localizacao.editar' => 'Localização editada',
    'localizacao.ativar' => 'Localização reativada',
    'localizacao.desativar' => 'Localização desativada',
    'inventario.criar' => 'Inventário criado',
    'inventario.editar' => 'Inventário editado',
    'inventario.iniciar' => 'Conferência do inventário iniciada',
    'inventario.pausar' => 'Inventário pausado',
    'inventario.retomar' => 'Inventário retomado',
    'inventario.concluir' => 'Inventário concluído',
    'inventario.cancelar' => 'Inventário cancelado',
    'inventario.decidir' => 'Decisão de inventário registrada',
    'inventario.corrigir' => 'Conferência corrigida',
    'inventario.manter_ausentes' => 'Não localizados mantidos sem alteração',
    'inventario.exportar' => 'Relatório de inventário exportado',
    'relatorio.exportar' => 'Relatório exportado',
    'site.editar' => 'Textos do site público editados',
    'configuracao.editar' => 'Configurações do sistema alteradas',
    'sistema.backup' => 'Cópia de segurança do banco gerada',
    'sistema.limpeza' => 'Limpeza de manutenção executada',
];

const DASHBOARD_ENTIDADES = ['importacao' => 'importação', 'importacao_item' => 'linha da importação', 'importacao_mapeamento' => 'mapeamento', 'livro' => 'livro', 'administrador' => 'conta', 'emprestimo' => 'empréstimo',
    'exemplar' => 'exemplar', 'localizacao' => 'localização', 'inventario' => 'inventário', 'etiqueta_modelo' => 'modelo de etiqueta', 'relatorio' => 'relatório',
    'configuracao' => 'configuração', 'sistema' => 'sistema', 'site' => 'site público', 'aluno' => 'aluno', 'categoria' => 'categoria'];

const DASHBOARD_CORES = ['#123D73', '#2457C5', '#2E73FF', '#7FA6F5', '#0EA5A4', '#CBD5E1'];

/** Data de hoje na escola (APP_TIMEZONE): o atraso não depende do fuso do servidor MySQL. */
function dashboard_hoje(): string
{
    return Biblioteca\Support\RegrasCirculacao::doAmbiente('config_valor')->hoje();
}

/**
 * Resumo do dia no Início: livros que devolvem hoje, atrasados e empréstimos/devoluções de hoje e da
 * semana (de segunda-feira até hoje), com os links para as listas já filtradas. Usa as mesmas
 * consultas dos relatórios (RelatorioRepository), então os números batem com a Circulação.
 * Só com o banco configurado; quem chama confere a permissão emprestimos.ver.
 */
function dashboard_resumo_dia(): array
{
    $regras = Biblioteca\Support\RegrasCirculacao::doAmbiente('config_valor');
    $hoje = $regras->hoje();
    $d = new DateTimeImmutable($hoje);
    $segunda = $d->modify('-' . ((int)$d->format('N') - 1) . ' days')->format('Y-m-d');
    $rel = new Biblioteca\Repositories\RelatorioRepository(db());
    $circ = $rel->resumoCirculacao($hoje);
    $periodo = fn (string $de) => Biblioteca\Support\PeriodoRelatorio::deParametros(['periodo' => 'personalizado', 'de' => $de, 'ate' => $hoje], $regras->fuso);
    $dia = $rel->resumoCirculacaoPeriodo($periodo($hoje));
    $semana = $rel->resumoCirculacaoPeriodo($periodo($segunda));
    return [
        'hoje' => $hoje,
        'segunda' => $segunda,
        'vencem_hoje' => (int)$circ['vencem_hoje'],
        'atrasados' => (int)$circ['atrasados'],
        'emprestimos_hoje' => $dia['emprestimos'],
        'devolucoes_hoje' => $dia['devolucoes'],
        'emprestimos_semana' => $semana['emprestimos'],
        'devolucoes_semana' => $semana['devolucoes'],
    ];
}

function dashboard_dados(): array
{
    if (db_modo() === 'mysql') {
        return dashboard_dados_mysql();
    }
    return [
        'demo' => true,
        'indicadores' => demo_indicadores(),
        'secundarios' => demo_indicadores_secundarios(),
        'emprestimos' => demo_emprestimos_por_mes(),
        'categorias' => demo_acervo_por_categoria(),
        'atividades' => demo_atividades_recentes(),
        'alertas' => demo_alertas(),
        'conferencia' => ['total' => demo_inventario()['esperado'], 'conferidas' => demo_inventario()['encontrados']],
        'emprestimos_recentes' => [],
    ];
}

/**
 * Pendências da importação: linhas aguardando decisão + linhas com erro ainda não resolvidas
 * (mesma conta da página de importação, ImportacaoRepository::estatisticas).
 */
function dashboard_pendencias_importacao(): int
{
    return (int)db_query("SELECT COALESCE(SUM(it.processado_em IS NULL AND (it.acao_importacao IS NULL OR it.acao_importacao = 'revisar_depois') AND it.status_validacao <> 'erro'), 0)
                                + COALESCE(SUM((it.status_validacao = 'erro' AND it.processado_em IS NULL AND COALESCE(it.acao_importacao, '') <> 'ignorar')
                                               OR it.resultado_importacao = 'falhou'), 0)
                         FROM importacao_itens it JOIN importacoes i ON i.id = it.importacao_id
                         WHERE i.status NOT IN ('cancelada', 'falhou')")->fetchColumn();
}

/** Livros ativos sem classificação CDD aprovada (pendentes, sugeridos, em revisão ou em conflito). */
function dashboard_aguardando_cdd(): int
{
    return (int)db_query("SELECT COUNT(*) FROM livros l LEFT JOIN classificacoes_cdd cc ON cc.livro_id = l.id
                         WHERE l.arquivado_em IS NULL AND (cc.status IS NULL OR cc.status <> 'aprovada')")->fetchColumn();
}

function dashboard_dados_mysql(): array
{
    $um = fn (string $sql): int => (int)db_query($sql)->fetchColumn();

    $titulos = $um('SELECT COUNT(*) FROM livros WHERE arquivado_em IS NULL');
    // Números comuns ao dashboard e à central de relatórios: as mesmas consultas (RelatorioRepository),
    // para que os dois mostrem sempre o mesmo valor no mesmo momento.
    $relatorios = new Biblioteca\Repositories\RelatorioRepository(db());
    // Exemplares de livros arquivados não entram nas contas do acervo ativo; baixados e extraviados também não.
    $fisico = $relatorios->resumoExemplares();
    $ex = ['total' => $fisico['no_acervo'], 'disponiveis' => $fisico['disponivel'], 'emprestados' => $fisico['emprestado'],
           'manutencao' => $fisico['manutencao'], 'aguardando' => $fisico['aguardando']];
    $pct = fn (int $n): string => $ex['total'] > 0 ? round($n / $ex['total'] * 100) . '% dos exemplares' : 'Nenhum exemplar registrado';
    $hoje = dashboard_hoje();
    $circ = $relatorios->resumoCirculacao($hoje);
    $circ['devolvidos'] = $circ['concluidos'];
    [$ativos, $atrasados, $devolvidos] = [(int)$circ['ativos'], (int)$circ['atrasados'], (int)$circ['devolvidos']];
    // Obras (migração 270): conferência, localização e catálogo; exemplares arquivados não contam.
    $obras = db_query("SELECT COUNT(*) AS ativas, COALESCE(SUM(dados_verificados_em IS NOT NULL), 0) AS conferidas,
                              COALESCE(SUM(nao_localizada_em IS NOT NULL), 0) AS nao_localizadas,
                              COALESCE(SUM(oculto_catalogo = 1), 0) AS ocultas
                       FROM livros WHERE arquivado_em IS NULL")->fetch();
    $obras = array_map('intval', $obras);
    $semConferencia = $obras['ativas'] - $obras['conferidas'];
    $aguardandoCdd = dashboard_aguardando_cdd();
    $livrosSemExemplar = $um("SELECT COUNT(*) FROM livros l WHERE l.arquivado_em IS NULL
                              AND NOT EXISTS (SELECT 1 FROM exemplares e WHERE e.livro_id = l.id AND e.arquivado_em IS NULL AND e.situacao NOT IN ('baixado', 'extraviado'))");
    $semCarimbo = $um("SELECT COUNT(*) FROM exemplares e JOIN livros l ON l.id = e.livro_id AND l.arquivado_em IS NULL
                       WHERE e.arquivado_em IS NULL AND e.situacao NOT IN ('baixado', 'extraviado') AND e.carimbo_status = 'aguardando'");
    $cadastradosMes = $um("SELECT COUNT(*) FROM exemplares WHERE criado_em >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
    $indisponiveis = max(0, $ex['total'] - $ex['disponiveis'] - $ex['emprestados']);

    // Últimos empréstimos registrados (abertos ou devolvidos).
    $recentes = db_query("SELECT m.id, m.data_emprestimo, m.data_prevista, m.data_devolucao, e.codigo_individual, l.id AS livro_id, l.titulo, a.nome AS aluno, a.turma
                          FROM emprestimos m
                          JOIN exemplares e ON e.id = m.exemplar_id
                          JOIN livros l ON l.id = e.livro_id
                          JOIN alunos a ON a.id = m.aluno_id
                          ORDER BY m.data_emprestimo DESC, m.id DESC LIMIT 6")->fetchAll();

    // Empréstimos dos últimos 12 meses (meses sem empréstimo aparecem com zero).
    $porMes = [];
    // Início do mês de 11 meses atrás, pelo calendário da escola (não pelo fuso do servidor MySQL).
    $inicio12 = (new DateTimeImmutable($hoje))->modify('first day of this month')->modify('-11 month')->format('Y-m-d');
    foreach (db_query("SELECT DATE_FORMAT(data_emprestimo, '%Y-%m') AS mes, COUNT(*) AS total FROM emprestimos
                       WHERE data_emprestimo >= ? GROUP BY mes", [$inicio12])->fetchAll() as $r) {
        $porMes[$r['mes']] = (int)$r['total'];
    }
    $nomes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    $meses = [];
    $inicio = (new DateTimeImmutable($hoje))->modify('first day of this month');
    for ($i = 11; $i >= 0; $i--) {
        $d = $inicio->modify("-$i month");
        $meses[] = ['mes' => $nomes[(int)$d->format('n') - 1] . '/' . $d->format('y'), 'total' => $porMes[$d->format('Y-m')] ?? 0];
    }

    // Títulos por categoria: as 5 maiores e "Outros".
    $cats = db_query('SELECT c.nome, COUNT(DISTINCT l.id) AS total FROM categorias c
                      JOIN livro_categorias lc ON lc.categoria_id = c.id
                      JOIN livros l ON l.id = lc.livro_id AND l.arquivado_em IS NULL
                      WHERE c.arquivado_em IS NULL GROUP BY c.id, c.nome ORDER BY total DESC, c.nome')->fetchAll();
    $somaCats = array_sum(array_column($cats, 'total'));
    $categorias = [];
    foreach (array_slice($cats, 0, 5) as $i => $c) {
        $categorias[] = ['categoria' => $c['nome'], 'percentual' => (int)round($c['total'] / $somaCats * 100), 'cor' => DASHBOARD_CORES[$i]];
    }
    $outros = array_sum(array_column(array_slice($cats, 5), 'total'));
    if ($outros > 0) {
        $categorias[] = ['categoria' => 'Outros', 'percentual' => (int)round($outros / $somaCats * 100), 'cor' => DASHBOARD_CORES[5]];
    }

    // Últimas ações registradas pelos módulos (importação etc.).
    $atividades = [];
    foreach (db_query('SELECT a.acao, a.entidade, a.entidade_id, a.detalhes, a.criado_em, u.nome FROM acoes_administrativas a
                       LEFT JOIN administradores u ON u.id = a.usuario_id ORDER BY a.criado_em DESC, a.id DESC LIMIT 5')->fetchAll() as $a) {
        [$modulo, $verbo] = explode('.', $a['acao'], 2) + [1 => ''];
        $det = json_decode((string)$a['detalhes'], true) ?: [];
        $texto = DASHBOARD_ACOES[$a['acao']] ?? ucfirst(str_replace('_', ' ', $verbo)) . ($a['entidade'] ? ' · ' . (DASHBOARD_ENTIDADES[$a['entidade']] ?? str_replace('_', ' ', $a['entidade'])) . ' nº ' . (int)$a['entidade_id'] : '');
        if (is_string($det['titulo'] ?? null)) {
            $texto .= ': ' . $det['titulo'];
        } elseif (is_string($det['email'] ?? null)) {
            $texto .= ': ' . $det['email'];
        }
        $atividades[] = [
            'tipo' => $modulo,
            'descricao' => $texto,
            'responsavel' => $a['nome'] ?? '—',
            'data' => (new DateTimeImmutable($a['criado_em']))->format('d/m/Y H:i'),
            'situacao' => 'concluido',
        ];
    }

    $alertas = dashboard_alertas();

    return [
        'demo' => false,
        'indicadores' => [
            ['titulo' => 'Obras no acervo', 'valor' => $obras['ativas'], 'descricao' => 'Obras ativas (títulos e edições)', 'icone' => 'library-big', 'tom' => 'blue', 'estado' => $obras['conferidas'] . ' conferidas', 'href' => 'acervo'],
            ['titulo' => 'Exemplares', 'valor' => $ex['total'], 'descricao' => 'Livros físicos com código BDP', 'icone' => 'book-copy', 'tom' => 'blue', 'estado' => $cadastradosMes . ' cadastrados neste mês', 'href' => 'exemplares'],
            ['titulo' => 'Disponíveis', 'valor' => $ex['disponiveis'], 'descricao' => 'Prontos para empréstimo', 'icone' => 'circle-check', 'tom' => 'green', 'estado' => $pct($ex['disponiveis']), 'href' => 'exemplares?situacao=disponivel'],
            ['titulo' => 'Emprestados', 'valor' => $ex['emprestados'], 'descricao' => 'Com empréstimo ativo', 'icone' => 'book-open-check', 'tom' => 'indigo', 'estado' => $atrasados . ' atrasado(s)', 'href' => 'emprestimos'],
        ],
        'secundarios' => array_values(array_filter([
            ['titulo' => 'Obras não conferidas', 'valor' => $semConferencia, 'icone' => 'hourglass', 'tom' => 'amber', 'href' => 'acervo?conferencia=nao_conferidas'],
            ['titulo' => 'Empréstimos atrasados', 'valor' => $atrasados, 'icone' => 'clock-alert', 'tom' => 'red', 'href' => 'atrasos'],
            ['titulo' => 'Obras sem exemplar', 'valor' => $livrosSemExemplar, 'icone' => 'book-x', 'tom' => 'amber', 'href' => 'acervo?exemplares=sem'],
            ['titulo' => 'Não localizadas', 'valor' => $obras['nao_localizadas'], 'icone' => 'map-pin-off', 'tom' => 'red', 'href' => 'acervo?local=nao_localizadas'],
            ['titulo' => 'Exemplares indisponíveis', 'valor' => $indisponiveis, 'icone' => 'circle-alert', 'tom' => 'amber', 'href' => 'exemplares?situacao=indisponiveis'],
            ['titulo' => 'Ainda não carimbados', 'valor' => $semCarimbo, 'icone' => 'stamp', 'tom' => 'muted', 'href' => 'exemplares?carimbo=aguardando'],
            ['titulo' => 'Devoluções realizadas', 'valor' => $devolvidos, 'icone' => 'rotate-ccw', 'tom' => 'green', 'href' => 'devolucoes'],
            $aguardandoCdd > 0 ? ['titulo' => 'Aguardando classificação CDD', 'valor' => $aguardandoCdd, 'icone' => 'list-tree', 'tom' => 'muted', 'href' => 'classificacao'] : null,
        ])),
        'emprestimos_recentes' => $recentes,
        'emprestimos' => ['meses12' => $meses],
        'categorias' => $categorias,
        'atividades' => $atividades,
        'alertas' => $alertas,
        // Progresso da conferência das obras (informação secundária: nada depende dele).
        'conferencia' => ['total' => $obras['ativas'], 'conferidas' => $obras['conferidas']],
        // Organização Física (migração 140): exemplares numa prateleira de estante × sem localização definida.
        'organizacao' => (function () use ($um) {
            try {
                return [
                    'estantes' => $um('SELECT COUNT(*) FROM estantes WHERE ativa = 1'),
                    'com_localizacao' => $um("SELECT COUNT(*) FROM exemplares e JOIN localizacoes lo ON lo.id = e.localizacao_id WHERE lo.estante_id IS NOT NULL AND e.situacao <> 'baixado'"),
                    'total' => $um("SELECT COUNT(*) FROM exemplares WHERE situacao <> 'baixado'"),
                ];
            } catch (PDOException $e) {
                return null; // banco ainda sem a migração 140
            }
        })(),
    ];
}

/** Pendências da seção "Atenção necessária" e do sino de notificações do cabeçalho. */
function dashboard_alertas(): array
{
    if (db_modo() !== 'mysql') {
        return demo_alertas();
    }
    static $alertas = null;
    if ($alertas !== null) {
        return $alertas;
    }
    $alertas = [];
    try {
        $c = db_query("SELECT
                (SELECT COUNT(*) FROM emprestimos WHERE data_devolucao IS NULL AND data_prevista < ?) AS atrasados,
                (SELECT COUNT(*) FROM exemplares WHERE situacao = 'manutencao' AND arquivado_em IS NULL) AS manutencao", [dashboard_hoje()])->fetch();
        $c['importacao'] = dashboard_pendencias_importacao();
    } catch (Throwable $e) {
        error_log('[biblioteca] Falha ao carregar alertas: ' . $e->getMessage());
        return $alertas;
    }
    // Quem não vê a circulação (perfil consulta) não recebe o alerta: a página de atrasos é bloqueada para ele.
    if ($c['atrasados'] > 0 && (!function_exists('auth_pode') || auth_pode('emprestimos.ver'))) {
        $alertas[] = ['titulo' => 'Empréstimos atrasados', 'mensagem' => "{$c['atrasados']} empréstimo(s) com o prazo de devolução vencido.", 'botao' => 'Ver atrasos', 'href' => 'atrasos', 'icone' => 'clock-alert', 'gravidade' => 'alta'];
    }
    if ($c['importacao'] > 0) {
        $alertas[] = ['titulo' => 'Importação com pendências', 'mensagem' => "{$c['importacao']} linha(s) de planilha aguardam decisão ou correção.", 'botao' => 'Revisar importações', 'href' => 'historico-importacoes', 'icone' => 'file-spreadsheet', 'gravidade' => 'media'];
    }
    if ($c['manutencao'] > 0) {
        $alertas[] = ['titulo' => 'Exemplares em manutenção', 'mensagem' => "{$c['manutencao']} exemplar(es) indisponível(is) por manutenção.", 'botao' => 'Consultar exemplares', 'href' => 'exemplares', 'icone' => 'wrench', 'gravidade' => 'media'];
    }
    // Central de Qualidade (migração 190): só lê o resultado da última análise (uma consulta pequena).
    if (function_exists('auth_pode') && auth_pode('qualidade.ver')) {
        try {
            $q = db_query("SELECT SUM(gravidade = 'critico') AS criticas, SUM(gravidade = 'atencao') AS atencao FROM qualidade_pendencias WHERE situacao = 'aberta'")->fetch();
            if ((int)($q['criticas'] ?? 0) > 0 || (int)($q['atencao'] ?? 0) > 0) {
                $alertas[] = ['titulo' => 'Qualidade do acervo', 'mensagem' => (int)$q['criticas'] . ' pendência(s) crítica(s) e ' . (int)$q['atencao'] . ' de atenção na última análise.',
                    'botao' => 'Abrir a Central de Qualidade', 'href' => 'qualidade', 'icone' => 'sparkles', 'gravidade' => (int)$q['criticas'] > 0 ? 'alta' : 'media'];
            }
        } catch (Throwable) {
            // Migração 190 ainda não aplicada.
        }
    }
    return $alertas;
}
