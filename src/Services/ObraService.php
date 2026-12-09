<?php

namespace Biblioteca\Services;

use Biblioteca\Repositories\LivroRepository;
use Biblioteca\Support\ConsultasPdo;
use Biblioteca\Support\Isbn;
use Biblioteca\Support\Texto;
use PDO;

/**
 * Gestão permanente das OBRAS (registros bibliográficos), sem inventário, lotes ou equipes (migração 270).
 *
 * Quatro informações independentes de cada obra (nunca um único "status"):
 *   * Conferência bibliográfica  livros.dados_verificados_em/por   Conferida | Não conferida
 *   * Localização física         livros.nao_localizada_em/por/obs  Localizada | Não localizada
 *   * Visibilidade no catálogo   livros.oculto_catalogo...          Visível | Oculta
 *   * Arquivamento               livros.arquivado_em...             Ativa | Arquivada
 * A disponibilidade para empréstimo é calculada a partir dos exemplares reais (nunca das planilhas).
 *
 * Regras:
 *   * Obra cadastrada pelo painel já nasce Conferida (quem cadastrou digitou e conferiu os dados).
 *   * Conferir = uma confirmação, com ou sem correções. Não há segunda aprovação.
 *   * Editar uma obra conferida mantém a conferência; voltar para "Não conferida" é uma ação explícita.
 *   * Conferir a obra NÃO significa que os exemplares foram localizados.
 *   * Marcar "Não localizada" tira a obra do catálogo público, mas não mexe em exemplares nem empréstimos.
 *   * Toda ação fica no histórico (livro_verificacoes para os dados; acoes_administrativas para as situações).
 */
final class ObraService
{
    use ConsultasPdo;

    private LivroRepository $livros;

    public function __construct(private PDO $pdo)
    {
        $this->livros = new LivroRepository($pdo);
    }

    public function livros(): LivroRepository
    {
        return $this->livros;
    }

    // ---------------------------------------------------------------
    // Cadastro
    // ---------------------------------------------------------------

    /**
     * Cadastra uma obra nova, já Conferida, com o responsável e a data. $dados no formato de livros_validar().
     * $origem: texto curto gravado no histórico (painel, atendimento, emprestimo...).
     */
    public function cadastrar(array $dados, int $responsavelId, string $origem = 'painel'): int
    {
        $dados['status_validacao'] = 'validado';
        return $this->transacao(function () use ($dados, $responsavelId, $origem) {
            $id = $this->livros->criar($dados);
            $this->executar('UPDATE livros SET cadastrado_por = ?, dados_verificados_em = NOW(), dados_verificados_por = ? WHERE id = ?', [$responsavelId, $responsavelId, $id]);
            $this->executar('INSERT INTO livro_verificacoes (livro_id, acao, status_anterior, status_novo, alteracoes, origem, administrador_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, 'cadastrada', 'nao_verificado', 'verificado', null, mb_substr($origem, 0, 30), $responsavelId]);
            $this->registrarAcao($responsavelId, 'livro.cadastrar', 'livro', $id, ['titulo' => Texto::maiusculas((string)$dados['titulo']), 'isbn' => $dados['isbn'] ?? null, 'origem' => $origem]);
            return $id;
        });
    }

    /**
     * Obras parecidas com os dados digitados (aviso antes de concluir o cadastro; nunca impede).
     * Compara ISBN, título (sem acentos e sem diferenciar maiúsculas), autor e edição.
     * @return list<array{id: int, titulo: string, autores: ?string, editora: ?string, ano_publicacao: ?int, edicao: ?string, isbn: ?string, motivos: list<string>, exemplares: int}>
     */
    public function parecidas(array $dados, ?int $ignorarId = null, int $limite = 8): array
    {
        $titulo = trim((string)($dados['titulo'] ?? ''));
        $isbn = !empty($dados['isbn']) ? Isbn::normalizar((string)$dados['isbn']) : '';
        $autores = array_values(array_filter(array_map(fn ($a) => trim((string)$a), (array)($dados['autores'] ?? []))));
        $cond = [];
        $params = [];
        if ($isbn !== '') {
            $cond[] = 'l.isbn IN (?, ?)';
            array_push($params, $isbn, Isbn::para13($isbn) ?: $isbn);
        }
        if ($titulo !== '') {
            // A collation utf8mb4_unicode_ci ignora acentos e maiúsculas: "pequeno principe" = "O PEQUENO PRÍNCIPE".
            $semArtigo = preg_replace('/^(O|A|OS|AS|UM|UMA|THE)\s+/iu', '', $titulo);
            $cond[] = '(l.titulo = ? OR l.titulo LIKE ? OR l.titulo LIKE ?)';
            array_push($params, $titulo, '%' . addcslashes($semArtigo, '%_\\') . '%', '%' . addcslashes($titulo, '%_\\') . '%');
        }
        if (!$cond) {
            return [];
        }
        $sql = "SELECT l.id, l.titulo, l.editora, l.ano_publicacao, l.edicao, l.isbn,
                       (SELECT GROUP_CONCAT(a.nome ORDER BY la.ordem SEPARATOR '; ') FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = l.id) AS autores,
                       (SELECT COUNT(*) FROM exemplares e WHERE e.livro_id = l.id AND e.arquivado_em IS NULL AND e.situacao NOT IN ('baixado', 'extraviado')) AS exemplares
                FROM livros l WHERE l.arquivado_em IS NULL AND l.id <> ? AND (" . implode(' OR ', $cond) . ') ORDER BY l.titulo LIMIT 40';
        $linhas = $this->todas($sql, array_merge([$ignorarId ?? 0], $params));
        $chave = fn (?string $t) => Texto::chave((string)$t);
        $tituloChave = $chave($titulo);
        $autoresChave = array_map($chave, $autores);
        $edicao = $chave((string)($dados['edicao'] ?? ''));
        $saida = [];
        foreach ($linhas as $l) {
            $motivos = [];
            if ($isbn !== '' && $l['isbn'] !== null && in_array($l['isbn'], [$isbn, Isbn::para13($isbn)], true)) {
                $motivos[] = 'mesmo ISBN';
            }
            if ($tituloChave !== '' && $chave($l['titulo']) === $tituloChave) {
                $motivos[] = 'mesmo título';
            } elseif ($tituloChave !== '') {
                $motivos[] = 'título parecido';
            }
            $autoresObra = array_map($chave, array_filter(array_map('trim', explode(';', (string)$l['autores']))));
            if ($autoresChave && array_intersect($autoresChave, $autoresObra)) {
                $motivos[] = 'mesmo autor';
            }
            if ($edicao !== '' && $chave($l['edicao']) === $edicao) {
                $motivos[] = 'mesma edição';
            } elseif ($edicao !== '' && $l['edicao'] !== null && $l['edicao'] !== '') {
                $motivos[] = 'edição diferente';
            }
            // Só título parecido, sem autor nem ISBN em comum, é fraco demais: aparece só se o título é igual.
            $forte = in_array('mesmo ISBN', $motivos, true) || in_array('mesmo título', $motivos, true) || in_array('mesmo autor', $motivos, true);
            if (!$forte) {
                continue;
            }
            $l['id'] = (int)$l['id'];
            $l['exemplares'] = (int)$l['exemplares'];
            $l['motivos'] = $motivos;
            $l['peso'] = (in_array('mesmo ISBN', $motivos, true) ? 4 : 0) + (in_array('mesmo título', $motivos, true) ? 2 : 0) + (in_array('mesmo autor', $motivos, true) ? 2 : 0);
            $saida[] = $l;
        }
        usort($saida, fn ($a, $b) => $b['peso'] <=> $a['peso'] ?: strcmp((string)$a['titulo'], (string)$b['titulo']));
        return array_slice($saida, 0, $limite);
    }

    // ---------------------------------------------------------------
    // Conferência
    // ---------------------------------------------------------------

    /**
     * "Confirmar conferência": grava as correções (se houver) e marca a obra como Conferida, com data e
     * responsável, numa única transação. $dados null = confirmar sem alterar nada.
     * @return array<string, array{0: mixed, 1: mixed}> campos alterados
     */
    public function conferir(int $id, ?array $dados, int $responsavelId, ?string $versao = null, string $origem = 'conferencia'): array
    {
        return $this->transacao(function () use ($id, $dados, $responsavelId, $versao, $origem) {
            $this->obraAtiva($id);
            if ($dados !== null) {
                return $this->livros->atualizar($id, $dados, $versao, $responsavelId, true, $origem);
            }
            (new ObraVerificacaoService($this->pdo))->registrar($id, [], $responsavelId, true, $origem);
            return [];
        });
    }

    /** "Voltar para não conferida" (ação explícita). */
    public function retirarConferencia(int $id, int $responsavelId, string $motivo = ''): bool
    {
        return $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $this->obraAtiva($id);
            return (new ObraVerificacaoService($this->pdo))->retirar($id, $responsavelId, trim($motivo));
        });
    }

    // ---------------------------------------------------------------
    // Localização física
    // ---------------------------------------------------------------

    /**
     * O que existe antes de marcar a obra como não localizada (para o aviso de inconsistência).
     * @return array{exemplares: int, disponiveis: int, emprestimos: int}
     */
    public function vinculosLocalizacao(int $id): array
    {
        $l = $this->linha("SELECT
                (SELECT COUNT(*) FROM exemplares e WHERE e.livro_id = ? AND e.arquivado_em IS NULL AND e.situacao NOT IN ('baixado', 'extraviado')) AS exemplares,
                (SELECT COUNT(*) FROM exemplares e WHERE e.livro_id = ? AND e.arquivado_em IS NULL AND e.situacao = 'disponivel') AS disponiveis,
                (SELECT COUNT(*) FROM emprestimos m JOIN exemplares e ON e.id = m.exemplar_id WHERE e.livro_id = ? AND m.data_devolucao IS NULL) AS emprestimos", [$id, $id, $id]);
        return array_map('intval', $l ?: ['exemplares' => 0, 'disponiveis' => 0, 'emprestimos' => 0]);
    }

    /**
     * Marca a obra como Não localizada (some do catálogo público). Exemplares, empréstimos e históricos não
     * são alterados. Com exemplares disponíveis ou empréstimos ativos, só grava se $confirmarInconsistencia
     * (a bibliotecária viu o aviso e decidiu seguir).
     */
    public function marcarNaoLocalizada(int $id, int $responsavelId, string $observacao = '', bool $confirmarInconsistencia = false): void
    {
        $obs = self::textoLimpo($observacao, 500);
        $this->transacao(function () use ($id, $responsavelId, $obs, $confirmarInconsistencia) {
            $obra = $this->obraAtiva($id);
            if ($obra['nao_localizada_em'] !== null) {
                throw new AcervoException('Esta obra já está marcada como não localizada.');
            }
            $v = $this->vinculosLocalizacao($id);
            if (($v['disponiveis'] > 0 || $v['emprestimos'] > 0) && !$confirmarInconsistencia) {
                throw new AcervoException(self::avisoInconsistencia($v));
            }
            $this->executar('UPDATE livros SET nao_localizada_em = NOW(), nao_localizada_por = ?, nao_localizada_obs = ? WHERE id = ?', [$responsavelId, $obs, $id]);
            $this->registrarAcao($responsavelId, 'livro.nao_localizada', 'livro', $id, ['titulo' => $obra['titulo'], 'observacao' => $obs] + $v);
        });
    }

    /** Texto do aviso quando a obra tem exemplares disponíveis ou emprestados. */
    public static function avisoInconsistencia(array $v): string
    {
        $partes = [];
        if ($v['disponiveis'] > 0) {
            $partes[] = $v['disponiveis'] . ' exemplar(es) registrado(s) como disponível(is)';
        }
        if ($v['emprestimos'] > 0) {
            $partes[] = $v['emprestimos'] . ' empréstimo(s) ativo(s)';
        }
        return 'Esta obra tem ' . implode(' e ', $partes) . '. Confira os exemplares antes de marcá-la como não localizada: '
            . 'registre o extravio de cada exemplar que não foi encontrado ou a devolução dos empréstimos. Nenhum exemplar ou empréstimo é alterado automaticamente.';
    }

    /** Restaura a localização (a obra foi encontrada): volta ao catálogo, se não estiver oculta. */
    public function restaurarLocalizacao(int $id, int $responsavelId): void
    {
        $this->transacao(function () use ($id, $responsavelId) {
            $obra = $this->obraAtiva($id);
            if ($obra['nao_localizada_em'] === null) {
                throw new AcervoException('Esta obra não está marcada como não localizada.');
            }
            $this->executar('UPDATE livros SET nao_localizada_em = NULL, nao_localizada_por = NULL, nao_localizada_obs = NULL WHERE id = ?', [$id]);
            $this->registrarAcao($responsavelId, 'livro.localizada', 'livro', $id, ['titulo' => $obra['titulo'], 'desde' => $obra['nao_localizada_em']]);
        });
    }

    // ---------------------------------------------------------------
    // Visibilidade no catálogo público
    // ---------------------------------------------------------------

    public function ocultar(int $id, int $responsavelId, string $motivo = ''): void
    {
        $motivo = self::textoLimpo($motivo, 500);
        $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $obra = $this->obraAtiva($id);
            if ((int)$obra['oculto_catalogo'] === 1) {
                throw new AcervoException('Esta obra já está oculta do catálogo público.');
            }
            $this->executar('UPDATE livros SET oculto_catalogo = 1, oculto_em = NOW(), oculto_por = ?, oculto_motivo = ? WHERE id = ?', [$responsavelId, $motivo, $id]);
            $this->registrarAcao($responsavelId, 'livro.ocultar', 'livro', $id, ['titulo' => $obra['titulo'], 'motivo' => $motivo]);
        });
    }

    public function mostrar(int $id, int $responsavelId): void
    {
        $this->transacao(function () use ($id, $responsavelId) {
            $obra = $this->obraAtiva($id);
            if ((int)$obra['oculto_catalogo'] === 0) {
                throw new AcervoException('Esta obra já aparece no catálogo público.');
            }
            $this->executar('UPDATE livros SET oculto_catalogo = 0, oculto_em = NULL, oculto_por = NULL, oculto_motivo = NULL WHERE id = ?', [$id]);
            $this->registrarAcao($responsavelId, 'livro.mostrar', 'livro', $id, ['titulo' => $obra['titulo']]);
        });
    }

    // ---------------------------------------------------------------
    // Arquivamento
    // ---------------------------------------------------------------

    /**
     * Arquiva a obra. Recusa com empréstimo ativo. Exemplares ainda ativos são arquivados junto (podem ser
     * restaurados), nunca baixados nem apagados.
     * @return array{exemplares: int} exemplares arquivados junto
     */
    public function arquivar(int $id, int $responsavelId, string $motivo = ''): array
    {
        $motivo = self::textoLimpo($motivo, 500);
        return $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $obra = $this->obraAtiva($id);
            $v = $this->vinculosLocalizacao($id);
            if ($v['emprestimos'] > 0) {
                throw new AcervoException('Há empréstimo ativo para um exemplar desta obra. Registre a devolução antes de arquivar.');
            }
            $ids = array_map('intval', array_column($this->todas('SELECT id FROM exemplares WHERE livro_id = ? AND arquivado_em IS NULL AND situacao <> \'baixado\'', [$id]), 'id'));
            $ex = new ExemplarService($this->pdo);
            foreach ($ids as $exId) {
                $ex->arquivar($exId, $responsavelId, 'Arquivado junto com a obra' . ($motivo ? ' · ' . $motivo : ''));
            }
            $this->executar('UPDATE livros SET arquivado_em = NOW(), arquivado_por = ?, arquivado_motivo = ? WHERE id = ?', [$responsavelId, $motivo, $id]);
            $this->registrarAcao($responsavelId, 'livro.arquivar', 'livro', $id, ['titulo' => $obra['titulo'], 'motivo' => $motivo, 'exemplares' => count($ids)]);
            return ['exemplares' => count($ids)];
        });
    }

    /**
     * Restaura a obra arquivada. Os exemplares arquivados JUNTO com ela também voltam.
     * @return array{exemplares: int}
     */
    public function restaurar(int $id, int $responsavelId): array
    {
        return $this->transacao(function () use ($id, $responsavelId) {
            $obra = $this->linha('SELECT id, titulo, arquivado_em, arquivado_em AS quando FROM livros WHERE id = ? FOR UPDATE', [$id]);
            if (!$obra || $obra['arquivado_em'] === null) {
                throw new AcervoException('Esta obra não está arquivada.');
            }
            $this->executar('UPDATE livros SET arquivado_em = NULL, arquivado_por = NULL, arquivado_motivo = NULL WHERE id = ?', [$id]);
            $ids = array_map('intval', array_column($this->todas("SELECT id FROM exemplares WHERE livro_id = ? AND arquivado_em IS NOT NULL AND arquivado_motivo LIKE 'Arquivado junto com a obra%'", [$id]), 'id'));
            $ex = new ExemplarService($this->pdo);
            foreach ($ids as $exId) {
                $ex->restaurar($exId, $responsavelId);
            }
            $this->registrarAcao($responsavelId, 'livro.restaurar', 'livro', $id, ['titulo' => $obra['titulo'], 'exemplares' => count($ids)]);
            return ['exemplares' => count($ids)];
        });
    }

    // ---------------------------------------------------------------
    // Histórico e recuperação
    // ---------------------------------------------------------------

    /** Ações de situação registradas em acoes_administrativas (as alterações de dados vêm de livro_verificacoes). */
    private const ACOES_HISTORICO = [
        'livro.cadastrar' => null, // já aparece como "cadastrada" quando há linha em livro_verificacoes
        'livro.nao_localizada' => 'Marcada como não localizada',
        'livro.localizada' => 'Localização restaurada (obra encontrada)',
        'livro.ocultar' => 'Ocultada do catálogo público',
        'livro.mostrar' => 'Voltou a aparecer no catálogo público',
        'livro.arquivar' => 'Obra arquivada',
        'livro.restaurar' => 'Obra restaurada do arquivo',
        'exemplar.cadastrar' => 'Exemplar(es) cadastrado(s)',
        'exemplar.excluir' => 'Exemplar excluído de vez',
    ];

    /**
     * Histórico completo da obra, do mais recente para o mais antigo.
     * @return list<array{quando: string, quem: ?string, descricao: string, alteracoes: array, verificacao_id: ?int, restauravel: bool}>
     */
    public function historico(int $id, int $limite = 100): array
    {
        $itens = [];
        $temCadastro = false;
        foreach ((new ObraVerificacaoService($this->pdo))->historico($id, $limite) as $h) {
            $temCadastro = $temCadastro || $h['acao'] === 'cadastrada';
            $restauravel = in_array($h['acao'], ['alterado', 'verificado', 'verificacao_retirada', 'restaurada'], true)
                && array_filter($h['alteracoes'], fn ($c) => $c !== 'motivo', ARRAY_FILTER_USE_KEY) !== [];
            $desc = ($h['origem'] ?? '') === 'restauracao' ? 'Informações anteriores restauradas' : ObraVerificacaoService::descrever($h);
            if (($h['origem'] ?? '') === 'migracao_270') {
                $desc = 'Marcada como conferida na atualização do sistema (obra cadastrada manualmente)';
            }
            $itens[] = ['quando' => $h['criado_em'], 'quem' => $h['administrador_nome'], 'descricao' => $desc,
                'alteracoes' => array_filter($h['alteracoes'], fn ($c) => $c !== 'motivo', ARRAY_FILTER_USE_KEY), 'verificacao_id' => (int)$h['id'], 'restauravel' => $restauravel];
        }
        $acoes = $this->todas("SELECT a.acao, a.detalhes, a.criado_em, u.nome FROM acoes_administrativas a LEFT JOIN administradores u ON u.id = a.usuario_id
                               WHERE a.entidade = 'livro' AND a.entidade_id = ? AND a.acao IN ('" . implode("','", array_keys(self::ACOES_HISTORICO)) . "')
                               ORDER BY a.id DESC LIMIT " . max(1, $limite), [$id]);
        foreach ($acoes as $a) {
            $det = json_decode((string)$a['detalhes'], true) ?: [];
            $texto = self::ACOES_HISTORICO[$a['acao']];
            if ($texto === null) {
                if ($temCadastro) {
                    continue;
                }
                $texto = 'Obra cadastrada';
            }
            if ($a['acao'] === 'exemplar.cadastrar' && !empty($det['codigos'])) {
                $texto = (count($det['codigos']) === 1 ? 'Exemplar cadastrado: ' : count($det['codigos']) . ' exemplares cadastrados: ') . implode(', ', array_slice($det['codigos'], 0, 12)) . (count($det['codigos']) > 12 ? '…' : '');
            }
            if ($a['acao'] === 'exemplar.excluir' && !empty($det['codigo'])) {
                $texto = 'Exemplar ' . $det['codigo'] . ' excluído de vez (cadastro feito por engano)';
            }
            foreach (['observacao' => 'Observação', 'motivo' => 'Motivo'] as $k => $r) {
                if (!empty($det[$k])) {
                    $texto .= ' · ' . $r . ': ' . $det[$k];
                }
            }
            $itens[] = ['quando' => $a['criado_em'], 'quem' => $a['nome'], 'descricao' => $texto, 'alteracoes' => [], 'verificacao_id' => null, 'restauravel' => false];
        }
        usort($itens, fn ($a, $b) => strcmp($b['quando'], $a['quando']));
        return array_slice($itens, 0, $limite);
    }

    /**
     * Recupera as informações bibliográficas ANTERIORES a uma alteração do histórico (livro_verificacoes.id):
     * os campos daquela alteração voltam ao valor "antes". A restauração é gravada como nova alteração
     * (o histórico não é apagado) e mantém a situação de conferência.
     * @return array<string, array{0: mixed, 1: mixed}> campos alterados
     */
    public function restaurarDados(int $id, int $verificacaoId, int $responsavelId): array
    {
        return $this->transacao(function () use ($id, $verificacaoId, $responsavelId) {
            $this->obraAtiva($id);
            $h = $this->linha('SELECT alteracoes FROM livro_verificacoes WHERE id = ? AND livro_id = ?', [$verificacaoId, $id]);
            $alteracoes = $h ? (json_decode((string)$h['alteracoes'], true) ?: []) : [];
            unset($alteracoes['motivo']);
            if (!$alteracoes) {
                throw new AcervoException('Esta linha do histórico não tem informações para restaurar.');
            }
            $atual = $this->livros->buscar($id);
            $dados = $atual + ['categoria' => $atual['categorias'][0] ?? null];
            foreach ($alteracoes as $campo => $par) {
                $antes = $par['antes'] ?? null;
                if ($campo === 'autores') {
                    $dados['autores'] = array_values(array_filter(array_map('trim', explode(';', (string)$antes))));
                } elseif ($campo === 'categoria') {
                    $dados['categoria'] = $antes ? (int)$antes : null;
                } elseif (array_key_exists($campo, $dados)) {
                    $dados[$campo] = $antes;
                }
            }
            $mudou = $this->livros->atualizar($id, $dados, null, $responsavelId, false, 'restauracao');
            $this->registrarAcao($responsavelId, 'livro.restaurar_dados', 'livro', $id, ['historico_id' => $verificacaoId, 'campos' => array_keys($mudou)]);
            return $mudou;
        });
    }

    // ---------------------------------------------------------------

    /** Obra ativa (não arquivada), com a linha bloqueada. */
    private function obraAtiva(int $id): array
    {
        $obra = $this->linha('SELECT id, titulo, arquivado_em, oculto_catalogo, nao_localizada_em, dados_verificados_em FROM livros WHERE id = ? FOR UPDATE', [$id]);
        if (!$obra) {
            throw new AcervoException('Obra não encontrada.');
        }
        if ($obra['arquivado_em'] !== null) {
            throw new AcervoException('Esta obra está arquivada. Restaure-a antes de fazer alterações.');
        }
        return $obra;
    }
}
