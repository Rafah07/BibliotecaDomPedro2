<?php

namespace Biblioteca\Services;

use Biblioteca\Support\ConsultasPdo;
use PDO;
use PDOException;
use Throwable;

/**
 * Exclusão DEFINITIVA de um exemplar ou de uma obra cadastrados por engano (migração 300).
 *
 * Arquivar continua sendo o caminho normal (reversível). Excluir de vez apaga o registro do banco e só é
 * permitido quando isso não perde história de verdade. A prévia (previaExemplar / previaObra) diz o que
 * vai junto e, quando não dá, o motivo em linguagem simples; excluir* repete a mesma checagem dentro da
 * transação, com as linhas bloqueadas, antes de apagar.
 *
 * Exemplar: recusado com empréstimo (mesmo devolvido), baixa, ocorrências, inventário, linha da planilha
 *   com vínculo de obra corrigido, ou histórico do antigo levantamento (lotes/coleta/reorganização).
 *   Vão junto as movimentações do próprio exemplar; a reserva do código BDP fica (o número continua
 *   "gasto" no gerador), só sem apontar para o exemplar; uma linha da planilha ligada a ele é desligada.
 * Obra: recusada se veio da planilha importada, se foi unificada/corrigida, se tem histórico antigo ou se
 *   algum exemplar dela não puder ser excluído. Vão junto: os exemplares (pelas regras acima), autores e
 *   categorias ligados (os cadastros de autor e categoria ficam), histórico de alterações dos dados e a
 *   classificação CDD dela. A capa enviada é apagada da pasta de uploads.
 *
 * Fica registrado em acoes_administrativas ('exemplar.excluir' / 'livro.excluir') quem excluiu, quando,
 * o motivo e uma cópia dos dados principais.
 */
final class ExclusaoAcervoService
{
    use ConsultasPdo;

    public const MIGRACAO = '300_excluir_definitivo.sql';

    /** Tabelas com histórico que impede excluir o exemplar: tabela => [coluna, texto do motivo]. */
    private const BLOQUEIOS_EXEMPLAR = [
        'emprestimos' => ['exemplar_id', '%d empréstimo(s) no histórico (mesmo já devolvido). Um exemplar que já circulou não é apagado.'],
        'exemplar_ocorrencias' => ['exemplar_id', '%d ocorrência(s) de conservação registrada(s).'],
        'inventario_itens' => ['exemplar_id', 'Aparece em %d conferência(s) de inventário.'],
        'exemplar_obra_correcoes' => ['exemplar_id', 'Teve a obra corrigida %d vez(es) na comparação com a planilha.'],
        'registro_vinculos' => ['exemplar_id', 'Tem %d vínculo(s) registrado(s) com linhas da planilha.'],
        'lote_eventos' => ['exemplar_id', 'Tem %d registro(s) no histórico dos antigos lotes.'],
        'conferencia_duvidas' => ['exemplar_id', 'Tem %d dúvida(s) registrada(s) na antiga conferência.'],
        'coleta_carimbos' => ['exemplar_id', 'Tem %d registro(s) da antiga coleta/carimbagem.'],
        'reorg_registro_exemplares' => ['exemplar_id', 'Tem %d registro(s) da antiga reorganização do acervo.'],
    ];

    /** Tabelas com histórico que impede excluir a obra: tabela => [condição SQL, texto do motivo]. */
    private const BLOQUEIOS_OBRA = [
        'registros_legados' => ['livro_id = ? OR livro_original_id = ?', 'Veio da planilha original importada (%d linha(s) ligada(s)). Para não perder esse registro, ela só pode ser arquivada.'],
        'importacao_itens' => ['livro_resultante_id = ? OR livro_vinculado_id = ? OR livro_sugerido_id = ?', 'Está ligada a %d linha(s) de importação de planilha.'],
        'livro_pendencias' => ['livro_id = ?', 'Tem %d pendência(s) da importação.'],
        'obra_unificacoes' => ['livro_mantido_id = ? OR livro_unificado_id = ?', 'Participou de %d unificação(ões) de obras.'],
        'livros' => ['unificado_em_id = ?', '%d outra(s) obra(s) foram unificadas nesta.'],
        'exemplar_obra_correcoes' => ['livro_anterior_id = ? OR livro_novo_id = ?', 'Aparece em %d correção(ões) de obra de exemplar.'],
        'registro_vinculos' => ['livro_anterior_id = ? OR livro_novo_id = ?', 'Aparece em %d vínculo(s) com linhas da planilha.'],
        'inventario_conferencias' => ['livro_id = ?', 'Tem %d conferência(s) de inventário antigas.'],
        'inventario_itens' => ['livro_id = ?', 'Aparece em %d item(ns) de inventário.'],
        'cdd_lote_itens' => ['livro_id = ?', 'Está em %d lote(s) de classificação CDD.'],
        'coleta_itens' => ['livro_id = ?', 'Tem %d registro(s) da antiga coleta.'],
        'conferencia_duvidas' => ['livro_id = ?', 'Tem %d dúvida(s) da antiga conferência.'],
        'reorg_registros' => ['livro_id = ? OR livro_sugerido_id = ?', 'Tem %d registro(s) da antiga reorganização do acervo.'],
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** A migração 300 (gatilhos que permitem a exclusão) já foi aplicada neste banco? */
    public function disponivel(): bool
    {
        try {
            return (bool)$this->valor('SELECT 1 FROM schema_migracoes WHERE arquivo = ?', [self::MIGRACAO]);
        } catch (Throwable $e) {
            return false;
        }
    }

    // ---------------------------------------------------------------
    // Exemplar
    // ---------------------------------------------------------------

    /**
     * O que acontece ao excluir o exemplar.
     * @return array{exemplar: array, bloqueios: list<string>, movimentacoes: int, linhas_planilha: int}
     */
    public function previaExemplar(int $id): array
    {
        $ex = $this->linha('SELECT e.*, l.titulo FROM exemplares e JOIN livros l ON l.id = e.livro_id WHERE e.id = ?', [$id]);
        if (!$ex) {
            throw new AcervoException('Exemplar não encontrado.');
        }
        return $this->analisarExemplar($ex);
    }

    /**
     * Exclui o exemplar de vez. Recusa (AcervoException com os motivos) quando não é seguro.
     * @return array{codigo: string, livro_id: int}
     */
    public function excluirExemplar(int $id, int $responsavelId, string $motivo): array
    {
        $motivo = (string)self::textoLimpo($motivo, 500);
        return $this->comGatilhos(function () use ($id, $responsavelId, $motivo) {
            $ex = $this->linha('SELECT e.*, l.titulo FROM exemplares e JOIN livros l ON l.id = e.livro_id WHERE e.id = ? FOR UPDATE', [$id]);
            if (!$ex) {
                throw new AcervoException('Exemplar não encontrado (talvez já tenha sido excluído).');
            }
            $p = $this->analisarExemplar($ex);
            if ($p['bloqueios']) {
                throw new AcervoException('O exemplar ' . $ex['codigo_individual'] . ' não pode ser excluído de vez: ' . implode(' ', $p['bloqueios']));
            }
            $this->apagarExemplar($ex);
            $this->registrarAcao($responsavelId, 'exemplar.excluir', 'livro', (int)$ex['livro_id'], [
                'exemplar_id' => (int)$ex['id'], 'codigo' => $ex['codigo_individual'], 'titulo' => $ex['titulo'],
                'situacao' => $ex['situacao'], 'cadastrado_em' => $ex['criado_em'] ?? null, 'motivo' => $motivo,
            ]);
            return ['codigo' => (string)$ex['codigo_individual'], 'livro_id' => (int)$ex['livro_id']];
        });
    }

    private function analisarExemplar(array $ex): array
    {
        $id = (int)$ex['id'];
        $bloqueios = [];
        if (($ex['situacao'] ?? '') === 'baixado') {
            $bloqueios[] = 'Já recebeu baixa, que é um registro definitivo do acervo.';
        }
        if (($ex['situacao'] ?? '') === 'emprestado') {
            $bloqueios[] = 'Está emprestado agora.';
        }
        foreach (self::BLOQUEIOS_EXEMPLAR as $tabela => [$coluna, $texto]) {
            $n = $this->contar("SELECT COUNT(*) FROM `$tabela` WHERE `$coluna` = ?", [$id]);
            if ($n > 0) {
                $bloqueios[] = sprintf($texto, $n);
            }
        }
        return [
            'exemplar' => $ex,
            'bloqueios' => $bloqueios,
            'movimentacoes' => $this->contar('SELECT COUNT(*) FROM movimentacoes WHERE exemplar_id = ?', [$id]),
            'linhas_planilha' => $this->contar('SELECT COUNT(*) FROM registros_legados WHERE exemplar_id = ?', [$id]),
        ];
    }

    /** Apaga o exemplar e o histórico dele (dentro de comGatilhos, já conferido). */
    private function apagarExemplar(array $ex): void
    {
        $id = (int)$ex['id'];
        $this->pdo->exec('SET @bdp_excluir_exemplar = ' . $id);
        $this->executar('UPDATE registros_legados SET exemplar_id = NULL, vinculado_em = NULL, vinculado_por = NULL WHERE exemplar_id = ?', [$id]);
        $this->executar('UPDATE exemplar_codigo_reservas SET exemplar_id = NULL WHERE exemplar_id = ?', [$id]);
        $this->executar('DELETE FROM movimentacoes WHERE exemplar_id = ?', [$id]);
        $this->executar('DELETE FROM exemplares WHERE id = ?', [$id]);
        $this->pdo->exec('SET @bdp_excluir_exemplar = NULL');
    }

    // ---------------------------------------------------------------
    // Obra
    // ---------------------------------------------------------------

    /**
     * O que acontece ao excluir a obra.
     * @return array{obra: array, bloqueios: list<string>, exemplares: list<array>, vai_junto: array<string, int>}
     */
    public function previaObra(int $id): array
    {
        $obra = $this->linha('SELECT * FROM livros WHERE id = ?', [$id]);
        if (!$obra) {
            throw new AcervoException('Obra não encontrada.');
        }
        return $this->analisarObra($obra);
    }

    /**
     * Exclui a obra de vez, com os exemplares dela. Recusa (AcervoException) quando não é seguro.
     * @return array{titulo: string, exemplares: list<string>}
     */
    public function excluirObra(int $id, int $responsavelId, string $motivo): array
    {
        $motivo = (string)self::textoLimpo($motivo, 500);
        $r = $this->comGatilhos(function () use ($id, $responsavelId, $motivo) {
            $obra = $this->linha('SELECT * FROM livros WHERE id = ? FOR UPDATE', [$id]);
            if (!$obra) {
                throw new AcervoException('Obra não encontrada (talvez já tenha sido excluída).');
            }
            $this->todas('SELECT id FROM exemplares WHERE livro_id = ? FOR UPDATE', [$id]);
            $p = $this->analisarObra($obra);
            if ($p['bloqueios']) {
                throw new AcervoException('A obra não pode ser excluída de vez: ' . implode(' ', $p['bloqueios']));
            }
            $codigos = [];
            foreach ($p['exemplares'] as $ex) {
                $this->apagarExemplar($ex);
                $codigos[] = (string)$ex['codigo_individual'];
            }
            $autores = array_column($this->todas('SELECT a.nome FROM livro_autores la JOIN autores a ON a.id = la.autor_id WHERE la.livro_id = ? ORDER BY la.ordem', [$id]), 'nome');
            $this->pdo->exec('SET @bdp_excluir_obra = ' . (int)$id);
            // Ordem das chaves: histórico → classificação → consultas → pesquisas.
            $this->executar('DELETE FROM classificacoes_cdd_historico WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM classificacoes_cdd WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM cdd_consultas WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM cdd_pesquisas WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM livro_verificacoes WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM obra_edicoes WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM livro_autores WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM livro_categorias WHERE livro_id = ?', [$id]);
            $this->executar('UPDATE exemplar_codigo_reservas SET livro_id = NULL WHERE livro_id = ?', [$id]);
            $this->executar('DELETE FROM livros WHERE id = ?', [$id]);
            $this->pdo->exec('SET @bdp_excluir_obra = NULL');
            $this->registrarAcao($responsavelId, 'livro.excluir', 'livro', $id, [
                'titulo' => $obra['titulo'], 'autores' => $autores, 'isbn' => $obra['isbn'] ?? null, 'editora' => $obra['editora'] ?? null,
                'exemplares' => $codigos, 'motivo' => $motivo,
            ]);
            return ['titulo' => (string)$obra['titulo'], 'exemplares' => $codigos, 'capa' => $obra['capa'] ?? null];
        });
        $this->apagarCapa($r['capa']);
        unset($r['capa']);
        return $r;
    }

    private function analisarObra(array $obra): array
    {
        $id = (int)$obra['id'];
        $bloqueios = [];
        foreach (self::BLOQUEIOS_OBRA as $tabela => [$condicao, $texto]) {
            $n = $this->contar("SELECT COUNT(*) FROM `$tabela` WHERE $condicao", array_fill(0, substr_count($condicao, '?'), $id));
            if ($n > 0) {
                $bloqueios[] = sprintf($texto, $n);
            }
        }
        if (!empty($obra['unificado_em_id'])) {
            $bloqueios[] = 'Foi unificada em outra obra e fica guardada como histórico.';
        }
        $exemplares = [];
        foreach ($this->todas('SELECT e.*, ? AS titulo FROM exemplares e WHERE e.livro_id = ? ORDER BY e.codigo_individual', [$obra['titulo'], $id]) as $ex) {
            $p = $this->analisarExemplar($ex);
            foreach ($p['bloqueios'] as $b) {
                $bloqueios[] = 'Exemplar ' . $ex['codigo_individual'] . ': ' . $b;
            }
            $exemplares[] = $ex;
        }
        return [
            'obra' => $obra,
            'bloqueios' => $bloqueios,
            'exemplares' => $exemplares,
            'vai_junto' => [
                'Exemplares (com o histórico de cada um)' => count($exemplares),
                'Autores ligados (o cadastro do autor fica)' => $this->contar('SELECT COUNT(*) FROM livro_autores WHERE livro_id = ?', [$id]),
                'Categorias ligadas (a categoria fica)' => $this->contar('SELECT COUNT(*) FROM livro_categorias WHERE livro_id = ?', [$id]),
                'Histórico de alterações dos dados' => $this->contar('SELECT COUNT(*) FROM livro_verificacoes WHERE livro_id = ?', [$id]),
                'Classificação CDD' => $this->contar('SELECT COUNT(*) FROM classificacoes_cdd WHERE livro_id = ?', [$id]),
            ],
        ];
    }

    // ---------------------------------------------------------------

    /**
     * Roda $fn numa transação e garante que as variáveis de sessão que liberam os gatilhos sejam limpas
     * no fim, deu certo ou não. Gatilho antigo (migração 300 não aplicada) vira mensagem clara.
     */
    private function comGatilhos(callable $fn): mixed
    {
        if (!$this->disponivel()) {
            throw new AcervoException('A exclusão definitiva precisa da atualização do banco (migração 300). Peça para aplicar "php database/migrar.php" e tente de novo. Enquanto isso, use "Arquivar".');
        }
        try {
            return $this->transacao($fn);
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? '') === '45000' || (int)($e->errorInfo[1] ?? 0) === 1451) {
                error_log('[biblioteca] exclusão definitiva recusada pelo banco: ' . $e->getMessage());
                throw new AcervoException('O banco recusou a exclusão porque ainda há registros ligados. Nada foi apagado. Use "Arquivar".', 0, $e);
            }
            throw $e;
        } finally {
            $this->pdo->exec('SET @bdp_excluir_exemplar = NULL, @bdp_excluir_obra = NULL');
        }
    }

    private function contar(string $sql, array $params): int
    {
        return (int)$this->valor($sql, $params);
    }

    /** Apaga o arquivo da capa enviada (só dentro de uploads/capas/ e se nenhuma outra obra usa o mesmo arquivo). */
    private function apagarCapa(?string $capa): void
    {
        $capa = CatalogoService::capaSegura((string)$capa);
        if ($capa === null || !str_starts_with($capa, 'uploads/capas/')) {
            return;
        }
        try {
            if ((int)$this->valor('SELECT COUNT(*) FROM livros WHERE capa = ?', [$capa]) === 0 && defined('APP_RAIZ')) {
                @unlink(APP_RAIZ . '/' . $capa);
            }
        } catch (Throwable $e) {
            error_log('[biblioteca] capa da obra excluída não apagada: ' . $e->getMessage());
        }
    }
}
