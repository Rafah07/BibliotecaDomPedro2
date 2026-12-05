<?php

namespace Biblioteca\Services;

use Biblioteca\Support\ConsultasPdo;
use PDO;

/**
 * Status de verificação dos dados bibliográficos de uma OBRA (tabela livros).
 *
 *   Dados não verificados  livros.dados_verificados_em vazio (todos os registros importados começam assim)
 *   Dados verificados      alguém da equipe confirmou explicitamente que conferiu as informações
 *
 * Regras:
 *   * O status só vira "Dados verificados" pela ação explícita "Salvar e marcar dados como
 *     verificados". Campos ausentes (ISBN, editora...) podem continuar vazios depois da verificação.
 *   * Uma obra verificada pode ser editada depois. Toda alteração fica no histórico
 *     (livro_verificacoes, com o valor antes e depois). Desde a migração 270 a edição mantém a
 *     situação "Conferida"; só a ação explícita retirar() devolve a obra para "Não conferida".
 *   * A verificação é da obra, nunca do exemplar: o código BDP e a situação no inventário
 *     pertencem a cada exemplar físico.
 */
final class ObraVerificacaoService
{
    use ConsultasPdo;

    /** Campos cuja alteração exige uma nova verificação. */
    public const CAMPOS_RELEVANTES = ['titulo', 'subtitulo', 'autores', 'isbn', 'isbn_original', 'editora', 'ano_publicacao', 'edicao'];

    public const ROTULOS = [
        'titulo' => 'Título', 'subtitulo' => 'Subtítulo', 'autores' => 'Autor(es)', 'isbn' => 'ISBN', 'isbn_original' => 'ISBN informado',
        'editora' => 'Editora', 'ano_publicacao' => 'Ano', 'edicao' => 'Edição', 'idioma' => 'Idioma', 'assunto' => 'Assunto',
        'categoria' => 'Categoria', 'numero_paginas' => 'Páginas', 'sinopse' => 'Sinopse', 'palavras_chave' => 'Palavras-chave',
        'observacoes_internas' => 'Observações internas', 'status_validacao' => 'Situação do cadastro',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** Rótulo do status para a interface. */
    public static function rotulo(?string $verificadoEm): string
    {
        return $verificadoEm !== null && $verificadoEm !== '' ? 'Conferida' : 'Não conferida';
    }

    /**
     * Registra uma gravação dos dados da obra (deve ser chamado DENTRO da transação que gravou).
     * $alteracoes: [campo => [antes, depois]]. $marcarVerificado: a pessoa clicou em
     * "Salvar e marcar dados como verificados".
     * @return string status final: 'verificado' | 'nao_verificado'
     */
    public function registrar(int $livroId, array $alteracoes, ?int $responsavelId, bool $marcarVerificado, string $origem = 'inventario', ?int $inventarioId = null, bool $manterVerificacao = false): string
    {
        $atual = $this->linha('SELECT dados_verificados_em FROM livros WHERE id = ? FOR UPDATE', [$livroId]);
        if (!$atual) {
            throw new AcervoException('Obra não encontrada.');
        }
        $antes = $atual['dados_verificados_em'] !== null ? 'verificado' : 'nao_verificado';
        unset($manterVerificacao); // a edição sempre mantém a conferência (migração 270)
        if ($alteracoes || $marcarVerificado) {
            // Nova versão do registro bibliográfico (migração 190): formulários abertos antes desta
            // gravação recebem o aviso de conflito em vez de sobrescrever. Os exemplares leem os dados
            // da obra pelo vínculo exemplares.livro_id, então a correção aparece em todos eles.
            self::novaVersao($this->pdo, $livroId);
        }
        $json = $alteracoes ? json_encode(array_map(fn ($p) => ['antes' => $p[0] ?? null, 'depois' => $p[1] ?? null], $alteracoes), JSON_UNESCAPED_UNICODE) : null;
        $historico = 'INSERT INTO livro_verificacoes (livro_id, acao, status_anterior, status_novo, alteracoes, origem, inventario_id, administrador_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';

        if ($marcarVerificado) {
            $this->executar('UPDATE livros SET dados_verificados_em = NOW(), dados_verificados_por = ? WHERE id = ?', [$responsavelId, $livroId]);
            $this->executar($historico, [$livroId, 'verificado', $antes, 'verificado', $json, $origem, $inventarioId, $responsavelId]);
            $this->registrarAcao($responsavelId, 'livro.verificar', 'livro', $livroId, ['origem' => $origem, 'campos' => array_keys($alteracoes)]);
            return 'verificado';
        }
        if (!$alteracoes) {
            return $antes;
        }
        // Gestão definitiva (migração 270): editar uma obra conferida NÃO retira a conferência. Para voltar a
        // "Não conferida" existe a ação explícita retirar() ("Voltar para não conferida").
        $this->executar($historico, [$livroId, 'alterado', $antes, $antes, $json, $origem, $inventarioId, $responsavelId]);
        return $antes;
    }

    /**
     * "Voltar para não conferida" (ação explícita da bibliotecária). Deve ser chamado dentro de uma transação.
     * @return bool false quando a obra já não estava conferida
     */
    public function retirar(int $livroId, ?int $responsavelId, string $motivo = ''): bool
    {
        $atual = $this->linha('SELECT dados_verificados_em FROM livros WHERE id = ? FOR UPDATE', [$livroId]);
        if (!$atual) {
            throw new AcervoException('Obra não encontrada.');
        }
        if ($atual['dados_verificados_em'] === null) {
            return false;
        }
        $this->executar('UPDATE livros SET dados_verificados_em = NULL, dados_verificados_por = NULL WHERE id = ?', [$livroId]);
        $json = $motivo !== '' ? json_encode(['motivo' => ['antes' => null, 'depois' => mb_substr($motivo, 0, 300)]], JSON_UNESCAPED_UNICODE) : null;
        $this->executar('INSERT INTO livro_verificacoes (livro_id, acao, status_anterior, status_novo, alteracoes, origem, administrador_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$livroId, 'verificacao_retirada', 'verificado', 'nao_verificado', $json, 'manual', $responsavelId]);
        $this->registrarAcao($responsavelId, 'livro.conferencia_retirada', 'livro', $livroId, $motivo !== '' ? ['motivo' => mb_substr($motivo, 0, 300)] : []);
        return true;
    }

    /** Soma 1 à versão da obra (ignorado antes da migração 190, quando a coluna ainda não existe). */
    public static function novaVersao(PDO $pdo, int $livroId): void
    {
        try {
            $pdo->prepare('UPDATE livros SET versao = versao + 1 WHERE id = ?')->execute([$livroId]);
        } catch (\PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) !== 1054) {
                throw $e;
            }
        }
    }

    /** Histórico de verificação da obra (mais recente primeiro). */
    public function historico(int $livroId, int $limite = 30): array
    {
        $linhas = $this->todas('SELECT v.*, a.nome AS administrador_nome FROM livro_verificacoes v LEFT JOIN administradores a ON a.id = v.administrador_id
                                WHERE v.livro_id = ? ORDER BY v.criado_em DESC, v.id DESC LIMIT ' . max(1, $limite), [$livroId]);
        foreach ($linhas as &$l) {
            $l['alteracoes'] = json_decode((string)$l['alteracoes'], true) ?: [];
        }
        unset($l);
        return $linhas;
    }

    /** Texto curto de uma linha do histórico. */
    public static function descrever(array $h): string
    {
        $campos = implode(', ', array_map(fn ($c) => self::ROTULOS[$c] ?? $c, array_keys($h['alteracoes'] ?? [])));
        return match ($h['acao']) {
            'verificado' => $h['status_anterior'] === 'verificado' ? 'Conferida de novo' . ($campos ? ' (alterado: ' . $campos . ')' : '') : 'Conferência confirmada' . ($campos ? ' (alterado: ' . $campos . ')' : ''),
            'verificacao_retirada' => ($h['origem'] ?? '') === 'manual'
                ? 'Voltou para "Não conferida"' . (!empty($h['alteracoes']['motivo']['depois']) ? ' · ' . $h['alteracoes']['motivo']['depois'] : '')
                : 'Alterada depois da conferência (' . $campos . '): voltou para "Não conferida"',
            'cadastrada' => 'Obra cadastrada (já conferida)',
            'restaurada' => 'Informações anteriores restauradas' . ($campos ? ': ' . $campos : ''),
            default => 'Alterada' . ($campos ? ': ' . $campos : '') . ($h['status_novo'] === 'verificado' ? ' (continua verificada)' : ''),
        };
    }
}
