<?php

namespace Biblioteca\Repositories;

use PDO;

/**
 * Consultas do catálogo público no MySQL (somente leitura: nada aqui grava no banco).
 *
 * Só devolve campos bibliográficos públicos. Observações internas, situação de validação,
 * CDD antiga ou em revisão, dados das planilhas (registros_legados), códigos dos exemplares,
 * empréstimos individuais e dados de alunos nunca saem daqui. A exceção são os rankings "Mais
 * lidos": contagens agregadas por livro, autor e turma e, para o ranking de leitores, só o nome
 * e a turma de alunos ATIVOS (o serviço abrevia o nome antes de mostrar).
 *
 * Disponibilidade: vem só da tabela "exemplares" (unidades físicas com código BDP), nunca da
 * quantidade informada nas planilhas antigas. Exemplares baixados ou extraviados não contam.
 *
 * Busca sem acentos: as comparações usam a collation utf8mb4_unicode_ci, que ignora acentos e
 * maiúsculas ("principe" encontra "Príncipe", "coracao" encontra "Coração"). Funciona no
 * MySQL e no MariaDB do XAMPP sem depender da extensão intl do PHP.
 */
final class CatalogoRepository
{
    /** Exemplares que existem fisicamente no acervo (identificados). */
    private const IDENTIFICADO = "e.arquivado_em IS NULL AND e.situacao NOT IN ('baixado', 'extraviado')";
    /** Exemplar que pode ser emprestado agora (arquivados nunca contam). */
    private const DISPONIVEL = "e.arquivado_em IS NULL AND e.situacao = 'disponivel'";
    private const EMPRESTADO = "e.arquivado_em IS NULL AND e.situacao = 'emprestado'";
    /**
     * Obra visível no catálogo público (migração 270): ativa, com título, não ocultada e não marcada como
     * não localizada. A conferência NÃO conta: obra não conferida também aparece.
     */
    public const VISIVEL = 'l.arquivado_em IS NULL AND l.titulo IS NOT NULL AND l.oculto_catalogo = 0 AND l.nao_localizada_em IS NULL';

    public const ORDENS = [
        'titulo' => 'l.titulo ASC, l.id ASC',
        'titulo_desc' => 'l.titulo DESC, l.id DESC',
        'autor' => 'primeiro_autor IS NULL, primeiro_autor ASC, l.titulo ASC, l.id ASC',
        'ano_desc' => 'l.ano_publicacao IS NULL, l.ano_publicacao DESC, l.titulo ASC, l.id ASC',
        'ano_asc' => 'l.ano_publicacao IS NULL, l.ano_publicacao ASC, l.titulo ASC, l.id ASC',
        'recentes' => 'l.criado_em DESC, l.id DESC',
    ];

    private int $marcador = 0;

    public function __construct(private PDO $pdo)
    {
    }

    public function totalLivros(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM livros l WHERE ' . self::VISIVEL)->fetchColumn();
    }

    /** Números gerais do acervo para a página inicial. */
    public function estatisticas(): array
    {
        $identificado = self::IDENTIFICADO;
        $visivel = self::VISIVEL;
        $disponivel = self::DISPONIVEL;
        return $this->pdo->query(
            "SELECT (SELECT COUNT(*) FROM livros l WHERE $visivel) AS titulos,
                    (SELECT COUNT(*) FROM exemplares e JOIN livros l ON l.id = e.livro_id AND $visivel WHERE $identificado) AS exemplares,
                    (SELECT COUNT(*) FROM exemplares e JOIN livros l ON l.id = e.livro_id AND $visivel WHERE $disponivel) AS disponiveis"
        )->fetch();
    }

    /**
     * Página de livros ativos conforme os filtros.
     * @param array{q: string, campo: string, categoria: int, autor: int, ano_de: ?int, ano_ate: ?int, disponibilidade: string, ordem: string} $f
     * @return array{itens: list<array>, total: int}
     */
    public function buscar(array $f, int $limite, int $deslocamento): array
    {
        $this->marcador = 0;
        [$where, $params] = $this->filtros($f);

        $total = $this->pdo->prepare("SELECT COUNT(*) FROM livros l WHERE $where");
        $total->execute($params);
        $quantidade = (int)$total->fetchColumn();
        if ($quantidade === 0 || $deslocamento >= $quantidade) {
            return ['itens' => [], 'total' => $quantidade];
        }

        $ordem = self::ORDENS[$f['ordem']] ?? self::ORDENS['titulo'];
        $sql = $this->selectLivros() . " WHERE $where ORDER BY $ordem LIMIT :limite OFFSET :deslocamento";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $nome => $valor) {
            $stmt->bindValue($nome, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->bindValue(':deslocamento', $deslocamento, PDO::PARAM_INT);
        $stmt->execute();
        return ['itens' => $stmt->fetchAll(), 'total' => $quantidade];
    }

    /** Últimos livros cadastrados (página inicial). */
    public function recentes(int $limite): array
    {
        $stmt = $this->pdo->prepare($this->selectLivros() . ' WHERE ' . self::VISIVEL . ' ORDER BY l.criado_em DESC, l.id DESC LIMIT :limite');
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // ---------- Mais lidos (rankings públicos) ----------

    /** Empréstimos (retiradas) desde a data, contando só livros visíveis no catálogo. */
    public function totalEmprestimosDesde(?string $desde): array
    {
        [$cond, $p] = self::desde($desde);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS emprestimos, COUNT(DISTINCT l.id) AS livros FROM emprestimos m
                                       JOIN exemplares e ON e.id = m.exemplar_id JOIN livros l ON l.id = e.livro_id AND ' . self::VISIVEL . " WHERE $cond");
        $stmt->execute($p);
        $r = $stmt->fetch() ?: [];
        return ['emprestimos' => (int)($r['emprestimos'] ?? 0), 'livros' => (int)($r['livros'] ?? 0)];
    }

    /** Livros mais emprestados desde a data (mesmos campos dos cards do catálogo + "vezes"). */
    public function maisEmprestados(?string $desde, int $limite): array
    {
        [$cond, $p] = self::desde($desde);
        $sql = $this->selectLivros();
        $pos = strrpos($sql, 'FROM livros l');
        $sql = substr($sql, 0, $pos) . ', r.vezes FROM livros l
                JOIN (SELECT e.livro_id, COUNT(*) AS vezes FROM emprestimos m JOIN exemplares e ON e.id = m.exemplar_id
                       WHERE ' . $cond . ' GROUP BY e.livro_id) r ON r.livro_id = l.id
               WHERE ' . self::VISIVEL . ' ORDER BY r.vezes DESC, l.titulo, l.id LIMIT ' . max(1, min(50, $limite));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($p);
        return $stmt->fetchAll();
    }

    /** Autores mais lidos desde a data (empréstimos dos livros visíveis de cada autor). */
    public function autoresMaisLidos(?string $desde, int $limite): array
    {
        [$cond, $p] = self::desde($desde);
        $stmt = $this->pdo->prepare('SELECT a.id, a.nome, COUNT(DISTINCT m.id) AS vezes, COUNT(DISTINCT l.id) AS obras FROM emprestimos m
                                       JOIN exemplares e ON e.id = m.exemplar_id JOIN livros l ON l.id = e.livro_id AND ' . self::VISIVEL . '
                                       JOIN livro_autores la ON la.livro_id = l.id JOIN autores a ON a.id = la.autor_id
                                      WHERE ' . $cond . ' GROUP BY a.id, a.nome ORDER BY vezes DESC, obras DESC, a.nome LIMIT ' . max(1, min(50, $limite)));
        $stmt->execute($p);
        return $stmt->fetchAll();
    }

    /** Turmas que mais leram desde a data (só números; alunos sem turma ficam de fora). */
    public function turmasMaisLeitoras(?string $desde, int $limite): array
    {
        [$cond, $p] = self::desde($desde);
        $stmt = $this->pdo->prepare("SELECT TRIM(a.turma) AS turma, COUNT(*) AS vezes, COUNT(DISTINCT a.id) AS leitores FROM emprestimos m
                                       JOIN alunos a ON a.id = m.aluno_id AND a.ativo = 1 AND a.turma IS NOT NULL AND TRIM(a.turma) <> ''
                                      WHERE $cond GROUP BY TRIM(a.turma) ORDER BY vezes DESC, leitores DESC, turma LIMIT " . max(1, min(50, $limite)));
        $stmt->execute($p);
        return $stmt->fetchAll();
    }

    /**
     * Alunos ATIVOS que mais leram desde a data. Devolve nome e turma só para o serviço abreviar
     * (o nome completo nunca é mostrado no site). Empate: mais livros diferentes primeiro.
     */
    public function leitoresDestaque(?string $desde, int $limite): array
    {
        [$cond, $p] = self::desde($desde);
        $stmt = $this->pdo->prepare("SELECT a.nome, a.turma, COUNT(*) AS vezes, COUNT(DISTINCT e.livro_id) AS livros FROM emprestimos m
                                       JOIN alunos a ON a.id = m.aluno_id AND a.ativo = 1
                                       JOIN exemplares e ON e.id = m.exemplar_id
                                      WHERE $cond GROUP BY a.id, a.nome, a.turma ORDER BY vezes DESC, livros DESC, a.nome, a.id LIMIT " . max(1, min(50, $limite)));
        $stmt->execute($p);
        return $stmt->fetchAll();
    }

    /** @return array{0: string, 1: list<string>} condição de data de retirada */
    private static function desde(?string $desde): array
    {
        return $desde === null ? ['1 = 1', []] : ['m.data_emprestimo >= ?', [$desde]];
    }

    /**
     * Um livro ativo com tudo o que a página de detalhes pode mostrar, ou null se não existir
     * ou estiver arquivado.
     */
    public function livro(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.titulo, l.subtitulo, l.isbn, l.editora, l.ano_publicacao, l.edicao, l.idioma,
                    l.numero_paginas, l.sinopse, l.palavras_chave, l.assunto, l.capa, l.criado_em
               FROM livros l WHERE l.id = ? AND ' . self::VISIVEL
        );
        $stmt->execute([$id]);
        $livro = $stmt->fetch();
        if (!$livro) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT a.id, a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = ? ORDER BY la.ordem, a.nome');
        $stmt->execute([$id]);
        $livro['autores'] = $stmt->fetchAll();

        $stmt = $this->pdo->prepare('SELECT c.id, c.nome FROM livro_categorias lc JOIN categorias c ON c.id = lc.categoria_id
                                      WHERE lc.livro_id = ? AND c.arquivado_em IS NULL ORDER BY lc.principal DESC, c.nome');
        $stmt->execute([$id]);
        $livro['categorias'] = $stmt->fetchAll();

        // Somente a CDD aprovada por um responsável. A CDD antiga das planilhas e as propostas não aparecem.
        $stmt = $this->pdo->prepare('SELECT cdd_aprovada, descricao FROM classificacoes_cdd
                                      WHERE livro_id = ? AND cdd_aprovada IS NOT NULL AND aprovado_em IS NOT NULL');
        $stmt->execute([$id]);
        $livro['cdd'] = $stmt->fetch() ?: null;

        $stmt = $this->pdo->prepare('SELECT e.situacao, COUNT(*) AS total FROM exemplares e WHERE e.livro_id = ? AND ' . self::IDENTIFICADO . ' GROUP BY e.situacao');
        $stmt->execute([$id]);
        $livro['situacoes'] = array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));

        return $livro;
    }

    /** Outros livros ativos de algum dos autores informados. */
    public function doMesmoAutor(int $livroId, array $autorIds, int $limite): array
    {
        return $this->relacionados($livroId, $autorIds, 'livro_autores', 'autor_id', $limite);
    }

    /** Outros livros ativos de alguma das categorias informadas. */
    public function daMesmaCategoria(int $livroId, array $categoriaIds, int $limite): array
    {
        return $this->relacionados($livroId, $categoriaIds, 'livro_categorias', 'categoria_id', $limite);
    }

    /** Categorias ativas com o número de títulos ativos em cada uma. */
    public function categorias(): array
    {
        return $this->pdo->query(
            'SELECT c.id, c.nome, c.descricao, COUNT(DISTINCT l.id) AS total
             FROM categorias c
             LEFT JOIN livro_categorias lc ON lc.categoria_id = c.id
             LEFT JOIN livros l ON l.id = lc.livro_id AND ' . self::VISIVEL . '
             WHERE c.arquivado_em IS NULL
             GROUP BY c.id, c.nome, c.descricao
             ORDER BY c.nome'
        )->fetchAll();
    }

    /** Autores com pelo menos um título ativo, dos que têm mais títulos para os que têm menos. */
    public function autores(string $busca, int $limite): array
    {
        $sql = 'SELECT a.id, a.nome, COUNT(DISTINCT l.id) AS total
                FROM autores a
                JOIN livro_autores la ON la.autor_id = a.id
                JOIN livros l ON l.id = la.livro_id AND ' . self::VISIVEL;
        $params = [];
        if ($busca !== '') {
            $sql .= ' WHERE a.nome LIKE CONVERT(:busca USING utf8mb4) COLLATE utf8mb4_unicode_ci';
            $params[':busca'] = '%' . self::escaparLike($busca) . '%';
        }
        $sql .= ' GROUP BY a.id, a.nome ORDER BY total DESC, a.nome LIMIT :limite';
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $nome => $valor) {
            $stmt->bindValue($nome, $valor);
        }
        $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Nome de um autor que tenha algum livro ativo (para mostrar o filtro aplicado). */
    public function nomeAutor(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT a.nome FROM autores a WHERE a.id = ?
                                       AND EXISTS (SELECT 1 FROM livro_autores la JOIN livros l ON l.id = la.livro_id AND ' . self::VISIVEL . ' WHERE la.autor_id = a.id)');
        $stmt->execute([$id]);
        $nome = $stmt->fetchColumn();
        return $nome === false ? null : (string)$nome;
    }

    private function relacionados(int $livroId, array $ids, string $tabela, string $coluna, int $limite): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $marcas = implode(', ', array_fill(0, count($ids), '?'));
        $sql = $this->selectLivros() . " WHERE " . self::VISIVEL . " AND l.id <> ?
                 AND EXISTS (SELECT 1 FROM $tabela r WHERE r.livro_id = l.id AND r.$coluna IN ($marcas))
               ORDER BY l.titulo, l.id LIMIT " . max(1, min(24, $limite));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$livroId], $ids));
        return $stmt->fetchAll();
    }

    private function selectLivros(): string
    {
        $identificado = self::IDENTIFICADO;
        return "SELECT l.id, l.titulo, l.subtitulo, l.isbn, l.capa, l.editora, l.ano_publicacao, l.edicao, l.assunto,
                    (SELECT GROUP_CONCAT(a.nome ORDER BY la.ordem, a.nome SEPARATOR ', ')
                       FROM livro_autores la JOIN autores a ON a.id = la.autor_id
                      WHERE la.livro_id = l.id) AS autores,
                    (SELECT a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id
                      WHERE la.livro_id = l.id ORDER BY la.ordem, a.nome LIMIT 1) AS primeiro_autor,
                    (SELECT c.nome FROM livro_categorias lc
                       JOIN categorias c ON c.id = lc.categoria_id AND c.arquivado_em IS NULL
                      WHERE lc.livro_id = l.id ORDER BY lc.principal DESC, c.nome LIMIT 1) AS categoria,
                    (SELECT COUNT(*) FROM exemplares e WHERE e.livro_id = l.id AND $identificado) AS exemplares,
                    (SELECT COUNT(*) FROM exemplares e WHERE e.livro_id = l.id AND " . self::DISPONIVEL . ") AS disponiveis,
                    (SELECT COUNT(*) FROM exemplares e WHERE e.livro_id = l.id AND " . self::EMPRESTADO . ") AS emprestados
                FROM livros l";
    }

    /** @return array{0: string, 1: array<string, string|int>} */
    private function filtros(array $f): array
    {
        $where = [self::VISIVEL];
        $params = [];

        // Cada palavra pesquisada precisa aparecer em algum dos campos escolhidos (em qualquer ordem).
        foreach (self::palavras($f['q']) as $palavra) {
            $termo = '%' . self::escaparLike($palavra) . '%';
            $digitos = preg_replace('/[^0-9Xx]/', '', $palavra);
            $ou = [];
            $campo = $f['campo'];
            if ($campo === 'tudo' || $campo === 'titulo') {
                $ou[] = 'l.titulo LIKE ' . $this->param($params, $termo, true);
                $ou[] = 'l.subtitulo LIKE ' . $this->param($params, $termo, true);
            }
            if ($campo === 'tudo' || $campo === 'autor') {
                $ou[] = 'EXISTS (SELECT 1 FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = l.id AND a.nome LIKE ' . $this->param($params, $termo, true) . ')';
            }
            if (($campo === 'tudo' || $campo === 'isbn') && strlen($digitos) >= 3) {
                $ou[] = 'l.isbn LIKE ' . $this->param($params, '%' . strtoupper($digitos) . '%');
            }
            if ($campo === 'tudo' || $campo === 'assunto') {
                $ou[] = 'l.assunto LIKE ' . $this->param($params, $termo, true);
                $ou[] = 'l.palavras_chave LIKE ' . $this->param($params, $termo, true);
                $ou[] = 'EXISTS (SELECT 1 FROM livro_categorias lc JOIN categorias c ON c.id = lc.categoria_id
                                  WHERE lc.livro_id = l.id AND c.arquivado_em IS NULL AND c.nome LIKE ' . $this->param($params, $termo, true) . ')';
            }
            // ISBN pesquisado com poucos dígitos: nenhuma condição possível, nada é encontrado.
            $where[] = $ou ? '(' . implode(' OR ', $ou) . ')' : '1 = 0';
        }
        if ($f['categoria'] > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM livro_categorias lc JOIN categorias c ON c.id = lc.categoria_id
                                WHERE lc.livro_id = l.id AND c.arquivado_em IS NULL AND c.id = ' . $this->param($params, $f['categoria']) . ')';
        }
        if ($f['autor'] > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM livro_autores la WHERE la.livro_id = l.id AND la.autor_id = ' . $this->param($params, $f['autor']) . ')';
        }
        if ($f['ano_de'] !== null) {
            $where[] = 'l.ano_publicacao >= ' . $this->param($params, $f['ano_de']);
        }
        if ($f['ano_ate'] !== null) {
            $where[] = 'l.ano_publicacao <= ' . $this->param($params, $f['ano_ate']);
        }
        if ($f['disponibilidade'] === 'disponivel') {
            $where[] = 'EXISTS (SELECT 1 FROM exemplares e WHERE e.livro_id = l.id AND ' . self::DISPONIVEL . ')';
        } elseif ($f['disponibilidade'] === 'identificado') {
            $where[] = 'EXISTS (SELECT 1 FROM exemplares e WHERE e.livro_id = l.id AND ' . self::IDENTIFICADO . ')';
        }
        return [implode(' AND ', $where), $params];
    }

    /** Cria um marcador com nome próprio (prepares nativos não aceitam nomes repetidos). */
    private function param(array &$params, string|int $valor, bool $semAcento = false): string
    {
        $nome = ':p' . (++$this->marcador);
        $params[$nome] = $valor;
        return $semAcento ? "CONVERT($nome USING utf8mb4) COLLATE utf8mb4_unicode_ci" : $nome;
    }

    /** Palavras da pesquisa (no máximo 8), sem pontuação solta. */
    public static function palavras(string $busca): array
    {
        $palavras = preg_split('/\s+/u', trim($busca), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $palavras = array_filter(array_map(static fn ($p) => trim($p, " \t\"'`´“”‘’.,;:!?()[]{}"), $palavras), static fn ($p) => $p !== '');
        return array_slice(array_values(array_unique($palavras)), 0, 8);
    }

    private static function escaparLike(string $texto): string
    {
        return addcslashes($texto, '\\%_');
    }
}
