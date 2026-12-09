<?php

namespace Biblioteca\Services;

use Biblioteca\Support\CodigoBdp;
use Biblioteca\Support\ConsultasPdo;
use PDO;

/**
 * Cadastro e manutenção dos exemplares físicos (uma unidade real de um livro).
 *
 * Regras:
 *   * Um exemplar só nasce por uma ação explícita de quem está com o livro em mãos
 *     (cadastro manual ou conferência do inventário). Nada aqui olha a quantidade das planilhas.
 *   * O código BDP-000000 vem da sequência exemplar_codigo_seq, com a linha bloqueada
 *     (SELECT ... FOR UPDATE): dois cadastros ao mesmo tempo recebem códigos diferentes, e o
 *     índice único do código é a segunda barreira. A sequência nunca volta, então o código de
 *     um exemplar baixado não é reaproveitado (migração 070).
 *   * Cada alteração grava uma linha em movimentacoes (histórico do exemplar) e uma ação
 *     administrativa, na mesma transação.
 *   * Exemplar emprestado (ou com empréstimo aberto) não muda de situação, não é baixado e não
 *     é marcado como extraviado: a devolução é registrada no módulo de empréstimos.
 *   * A situação "emprestado" só é definida pelo módulo de empréstimos.
 *   * Baixa é definitiva; não há exclusão de exemplares.
 *   * Preparo (migração 150): todo exemplar novo nasce "Aguardando carimbo" (código gerado pelo
 *     sistema) ou "Carimbado" (código digitado do carimbo do livro), entra no lote de cadastramento
 *     aberto de quem registrou (com a ordem dentro do lote) e, se ainda falta carimbo ou localização
 *     definitiva, fica "Aguardando liberação" até o preparo terminar (regras em Configurações).
 *   * Lotes gerenciados (migração 160): o exemplar entra no LOTE ATIVO de quem registra (escolhido em
 *     "Meus lotes"), só se a pessoa participa do lote, o lote está "Em cadastro" e ainda tem vaga.
 *     A vaga é contada por exemplar físico, com a linha do lote bloqueada (cadastros simultâneos não
 *     ultrapassam a capacidade) e o lote fecha sozinho ao ficar cheio. O lote é OPCIONAL: sem lote
 *     ativo, o administrador registra fora dos lotes (lote_id NULL), com as mesmas regras de código BDP,
 *     duplicidade e preparo, e nenhum lote é criado para isso. Exemplar de lote gerenciado só fica
 *     disponível para empréstimo depois de carimbado E guardado na estante, qualquer que seja a
 *     configuração. Cada passo vai também para lote_eventos (histórico permanente do lote).
 *   * Carimbo e estante confirmados fora das equipes avisam os ouvintes (aoAlterar): a organização por
 *     equipes usa isso para refletir o trabalho do administrador no andamento do lote.
 *   * Operação atual (definirOperacao): cada movimentação gravada leva o número da operação, para
 *     que "Desfazer ações recentes" saiba exatamente o que foi alterado.
 */
final class ExemplarService
{
    use ConsultasPdo;

    /**
     * Estados de conservação aceitos. "nao_avaliado" é o inicial (ninguém avaliou ainda); os demais
     * são avaliações feitas por uma pessoa (gravam conservacao_avaliada_em/por, migração 140).
     * "danificado" e "necessita_reparo" continuam aceitos para os dados antigos.
     */
    public const CONSERVACAO = ['nao_avaliado', 'excelente', 'bom', 'regular', 'ruim', 'danificado', 'necessita_reparo'];

    /** Opções oferecidas nos formulários (as antigas só aparecem quando já estão gravadas). */
    public const CONSERVACAO_OPCOES = ['nao_avaliado', 'excelente', 'bom', 'regular', 'ruim'];

    public const NAO_AVALIADO = 'nao_avaliado';

    /** Situações que podem ser escolhidas no cadastro e na alteração manual. */
    public const SITUACOES_MANUAIS = ['disponivel', 'aguardando', 'manutencao', 'danificado'];

    public const LIMITE_POR_CADASTRO = 20;

    private const CODIGO_MAXIMO = 999999;

    public const CARIMBO = ['aguardando' => 'Aguardando carimbo', 'carimbado' => 'Carimbado'];

    /**
     * Regras de liberação (Configurações → Preparo dos exemplares). O serviço sozinho não segura nada
     * (compatível com quem o usa direto, como scripts e testes antigos); o painel SEMPRE aplica a
     * regra configurada por exemplares_servico(), cujo padrão é só liberar o exemplar carimbado e
     * com estante definitiva.
     */
    private bool $emprestarSemCarimbo = true;
    private bool $emprestarSemOrganizacao = true;

    /** O último registro fechou o lote (ficou cheio)? */
    private bool $loteFechou = false;

    /** Operação em andamento (OperacaoService): gravada em cada movimentação. */
    private ?int $operacaoId = null;

    /** @var list<callable(string, array): void> Ouvintes das alterações (aoAlterar). */
    private array $ouvintes = [];

    public function __construct(private PDO $pdo)
    {
    }

    public function definirRegrasPreparo(bool $emprestarSemCarimbo, bool $emprestarSemOrganizacao): void
    {
        $this->emprestarSemCarimbo = $emprestarSemCarimbo;
        $this->emprestarSemOrganizacao = $emprestarSemOrganizacao;
    }

    /**
     * Ouvinte das alterações de preparo feitas por este serviço, chamado DENTRO da transação:
     *   carimbado          [exemplar_id, codigo, lote_id, responsavel_id]
     *   carimbo_desfeito   [exemplar_id, codigo, lote_id, responsavel_id]
     *   localizacao        [exemplar_id, codigo, lote_id, responsavel_id, de, para]
     * Um erro do ouvinte vai para o log e não desfaz a operação permanente.
     */
    public function aoAlterar(callable $ouvinte): void
    {
        $this->ouvintes[] = $ouvinte;
    }

    private function avisar(string $evento, array $dados): void
    {
        foreach ($this->ouvintes as $ouvinte) {
            try {
                $ouvinte($evento, $dados);
            } catch (\Throwable $e) {
                error_log('[biblioteca] Ouvinte de exemplares (' . $evento . '): ' . $e->getMessage());
            }
        }
    }

    public function definirOperacao(?int $id): void
    {
        $this->operacaoId = $id;
    }

    public function operacaoAtual(): ?int
    {
        return $this->operacaoId;
    }

    /**
     * Cadastra $quantidade exemplares físicos do livro, todos com os mesmos dados.
     * Dados: estado_conservacao, situacao, localizacao_id (ou null), observacoes.
     * @return list<array{id: int, codigo: string}>
     */
    public function cadastrar(int $livroId, array $dados, int $responsavelId, int $quantidade = 1, ?int $inventarioId = null): array
    {
        if ($quantidade < 1 || $quantidade > self::LIMITE_POR_CADASTRO) {
            throw new AcervoException('Informe de 1 a ' . self::LIMITE_POR_CADASTRO . ' exemplares por cadastro.');
        }
        $estado = (string)($dados['estado_conservacao'] ?? '') ?: self::NAO_AVALIADO; // sem avaliação: "Não avaliado"
        $situacao = (string)($dados['situacao'] ?? '');
        if (!in_array($estado, self::CONSERVACAO, true)) {
            throw new AcervoException('Escolha o estado de conservação do exemplar.');
        }
        if (!in_array($situacao, self::SITUACOES_MANUAIS, true)) {
            throw new AcervoException('Escolha a situação inicial do exemplar (disponível, aguardando, em manutenção ou danificado).');
        }
        $obs = self::textoLimpo($dados['observacoes'] ?? null);
        $localId = $this->localizacaoValida($dados['localizacao_id'] ?? null);
        $carimbo = self::carimboValido($dados['carimbo'] ?? null) ?? 'aguardando'; // código gerado agora: ainda não está no carimbo

        return $this->transacao(function () use ($livroId, $estado, $situacao, $obs, $localId, $responsavelId, $quantidade, $inventarioId, $carimbo) {
            $livro = $this->linha('SELECT id, titulo, arquivado_em FROM livros WHERE id = ? LOCK IN SHARE MODE', [$livroId]);
            if (!$livro) {
                throw new AcervoException('Livro não encontrado.');
            }
            if ($livro['arquivado_em'] !== null) {
                throw new AcervoException('Este livro está arquivado. Restaure o cadastro antes de registrar exemplares.');
            }
            // Bloqueia a sequência até o fim da transação: cadastros simultâneos esperam aqui.
            $ultimo = (int)$this->valor('SELECT ultimo FROM exemplar_codigo_seq WHERE id = 1 FOR UPDATE');
            if ($ultimo + $quantidade > self::CODIGO_MAXIMO) {
                throw new AcervoException('A numeração BDP chegou ao limite de ' . self::CODIGO_MAXIMO . ' exemplares.');
            }
            $this->executar('UPDATE exemplar_codigo_seq SET ultimo = ? WHERE id = 1', [$ultimo + $quantidade]);
            [$loteId, $ordem, $gerenciado] = $this->reservarOrdemNoLote($responsavelId, $quantidade);
            [$situacaoFinal, $pendente] = $this->situacaoInicial($situacao, $carimbo, $localId, $gerenciado);

            $criados = [];
            for ($i = 1; $i <= $quantidade; $i++) {
                $codigo = CodigoBdp::formatar($ultimo + $i);
                $id = $this->inserir($livroId, $codigo, $localId, $estado, $responsavelId, $situacaoFinal, $pendente, $obs, $inventarioId, $carimbo, $loteId, $ordem + $i);
                $this->movimentacao($id, 'cadastro', ($inventarioId ? 'Exemplar cadastrado durante a conferência do inventário nº ' . $inventarioId : 'Exemplar físico cadastrado')
                    . ' · ' . self::CARIMBO[$carimbo] . ($pendente ? ' · aguardando liberação para empréstimo' : ''),
                    $responsavelId, $inventarioId, ['estado' => $estado, 'situacao' => $situacaoFinal, 'localizacao_id' => $localId, 'carimbo' => $carimbo, 'lote_id' => $loteId]);
                $criados[] = ['id' => $id, 'codigo' => $codigo, 'carimbo' => $carimbo, 'situacao' => $situacaoFinal, 'lote_id' => $loteId, 'lote_ordem' => $loteId !== null ? $ordem + $i : null, 'lote_fechou' => $this->loteFechou];
            }
            $this->lembrarLocal($responsavelId, $localId);
            $this->registrarAcao($responsavelId, 'exemplar.cadastrar', 'livro', $livroId, [
                'titulo' => $livro['titulo'], 'lote_id' => $loteId, 'fora_dos_lotes' => $loteId === null, 'codigos' => array_column($criados, 'codigo'), 'inventario_id' => $inventarioId,
            ]);
            return $criados;
        });
    }

    /** Máximo de cópias físicas num único "Registrar vários exemplares". */
    public const LIMITE_EM_QUANTIDADE = 50;

    /**
     * "Registrar vários exemplares" (migração 190): cria $copias exemplares físicos INDIVIDUAIS da mesma
     * obra, cada um com o próprio código BDP gerado pelo servidor, numa ÚNICA transação: ou todos são
     * gravados, ou nenhum (falha no meio não deixa parte gravada).
     *
     * $comuns: situacao ('disponivel' | 'aguardando'), localizacao_id (sugerida a todos), observacoes,
     *          estado_conservacao (só quando a pessoa conferiu todas as cópias e escolheu aplicar a mesma
     *          avaliação; senão cada cópia nasce "Não avaliado" ou com a avaliação própria).
     * $copias: uma entrada por cópia física: [estado_conservacao?, observacoes?, localizacao_id?] — o que
     *          vier preenchido vale só para aquela cópia.
     * $chave:  identificador único do envio do formulário (gerado pelo servidor ao abrir a página). É
     *          gravado na mesma transação: se o mesmo envio chegar de novo (clique duplo, conexão perdida,
     *          página recarregada), nada é criado outra vez e OperacaoJaConcluidaException devolve os
     *          códigos já atribuídos. Dois envios simultâneos com a mesma chave: o segundo espera o
     *          primeiro e recebe o resultado dele.
     * $entrada: aquisicao_id e data_entrada (Aquisições), opcionais.
     *
     * A vaga no lote ativo é conferida com a linha do lote bloqueada (LoteCapacidadeException quando não
     * cabem todos — nunca distribui entre lotes sozinho) e a sequência BDP é a mesma de todos os cadastros.
     * @return list<array{id: int, codigo: string, carimbo: string, situacao: string, lote_id: ?int, lote_ordem: ?int, lote_fechou: bool}>
     */
    public function cadastrarEmQuantidade(int $livroId, array $comuns, array $copias, int $responsavelId, ?string $chave = null, array $entrada = []): array
    {
        $quantidade = count($copias);
        if ($quantidade < 1 || $quantidade > self::LIMITE_EM_QUANTIDADE) {
            throw new AcervoException('Informe de 1 a ' . self::LIMITE_EM_QUANTIDADE . ' exemplares por registro.');
        }
        $situacao = (string)($comuns['situacao'] ?? 'disponivel');
        if (!in_array($situacao, self::SITUACOES_MANUAIS, true)) {
            throw new AcervoException('Escolha a situação inicial dos exemplares.');
        }
        $estadoComum = (string)($comuns['estado_conservacao'] ?? '');
        if ($estadoComum !== '' && !in_array($estadoComum, self::CONSERVACAO, true)) {
            throw new AcervoException('Escolha um estado de conservação válido.');
        }
        $obsComum = self::textoLimpo($comuns['observacoes'] ?? null);
        $localComum = $this->localizacaoValida($comuns['localizacao_id'] ?? null);
        $linhas = [];
        foreach (array_values($copias) as $i => $c) {
            $estado = (string)($c['estado_conservacao'] ?? '') ?: ($estadoComum ?: self::NAO_AVALIADO);
            if (!in_array($estado, self::CONSERVACAO, true)) {
                throw new AcervoException('Cópia ' . ($i + 1) . ': escolha um estado de conservação válido.');
            }
            $obs = self::textoLimpo($c['observacoes'] ?? null);
            $linhas[] = [
                'estado' => $estado,
                'obs' => $obs !== null && $obsComum !== null ? mb_substr($obsComum . ' · ' . $obs, 0, 500) : ($obs ?? $obsComum),
                'local' => isset($c['localizacao_id']) && (string)$c['localizacao_id'] !== '' ? $this->localizacaoValida($c['localizacao_id']) : $localComum,
            ];
        }
        $chave = $chave !== null && preg_match('/^[a-f0-9]{32}$/', $chave) ? $chave : null;
        $aquisicaoId = !empty($entrada['aquisicao_id']) ? (int)$entrada['aquisicao_id'] : null;
        $dataEntrada = !empty($entrada['data_entrada']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$entrada['data_entrada']) ? (string)$entrada['data_entrada'] : null;

        try {
            return $this->transacao(function () use ($livroId, $situacao, $linhas, $responsavelId, $quantidade, $chave, $aquisicaoId, $dataEntrada) {
                if ($chave !== null) {
                    $feito = $this->valor('SELECT resultado FROM requisicoes_idempotentes WHERE chave = ?', [$chave]);
                    if ($feito !== false) {
                        throw new OperacaoJaConcluidaException(json_decode((string)$feito, true) ?: []);
                    }
                    // Gravada junto com os exemplares: some se a transação for desfeita. Um envio repetido ao
                    // mesmo tempo espera neste INSERT (mesma chave) e recebe 1062 quando este terminar.
                    $this->executar('INSERT INTO requisicoes_idempotentes (chave, administrador_id, operacao) VALUES (?, ?, ?)', [$chave, $responsavelId, 'exemplares_quantidade']);
                }
                $livro = $this->linha('SELECT id, titulo, arquivado_em FROM livros WHERE id = ? LOCK IN SHARE MODE', [$livroId]);
                if (!$livro) {
                    throw new AcervoException('Livro não encontrado.');
                }
                if ($livro['arquivado_em'] !== null) {
                    throw new AcervoException('Este livro está arquivado. Restaure o cadastro antes de registrar exemplares.');
                }
                if ($aquisicaoId !== null && !$this->valor('SELECT 1 FROM aquisicoes WHERE id = ?', [$aquisicaoId])) {
                    throw new AcervoException('Aquisição não encontrada.');
                }
                $ultimo = (int)$this->valor('SELECT ultimo FROM exemplar_codigo_seq WHERE id = 1 FOR UPDATE');
                if ($ultimo + $quantidade > self::CODIGO_MAXIMO) {
                    throw new AcervoException('A numeração BDP chegou ao limite de ' . self::CODIGO_MAXIMO . ' exemplares.');
                }
                $this->executar('UPDATE exemplar_codigo_seq SET ultimo = ? WHERE id = 1', [$ultimo + $quantidade]);
                [$loteId, $ordem, $gerenciado] = $this->reservarOrdemNoLote($responsavelId, $quantidade);

                $criados = [];
                foreach ($linhas as $i => $l) {
                    $n = $i + 1;
                    [$situacaoFinal, $pendente] = $this->situacaoInicial($situacao, 'aguardando', $l['local'], $gerenciado);
                    $codigo = CodigoBdp::formatar($ultimo + $n);
                    $id = $this->inserir($livroId, $codigo, $l['local'], $l['estado'], $responsavelId, $situacaoFinal, $pendente, $l['obs'], null, 'aguardando', $loteId, $ordem + $n);
                    if ($aquisicaoId !== null || $dataEntrada !== null) {
                        $this->executar('UPDATE exemplares SET aquisicao_id = ?, data_entrada = ? WHERE id = ?', [$aquisicaoId, $dataEntrada, $id]);
                    }
                    $this->movimentacao($id, 'cadastro', 'Exemplar físico cadastrado (registro de ' . $quantidade . ' cópia(s) de uma vez' . ($aquisicaoId ? ', aquisição nº ' . $aquisicaoId : '') . ') · '
                        . self::CARIMBO['aguardando'] . ($pendente ? ' · aguardando liberação para empréstimo' : ''), $responsavelId, null,
                        ['estado' => $l['estado'], 'situacao' => $situacaoFinal, 'localizacao_id' => $l['local'], 'carimbo' => 'aguardando', 'lote_id' => $loteId, 'aquisicao_id' => $aquisicaoId]);
                    $criados[] = ['id' => $id, 'codigo' => $codigo, 'carimbo' => 'aguardando', 'situacao' => $situacaoFinal, 'lote_id' => $loteId, 'lote_ordem' => $loteId !== null ? $ordem + $n : null, 'lote_fechou' => $this->loteFechou];
                }
                $this->lembrarLocal($responsavelId, $linhas[0]['local']);
                $this->registrarAcao($responsavelId, 'exemplar.cadastrar', 'livro', $livroId, [
                    'titulo' => $livro['titulo'], 'lote_id' => $loteId, 'fora_dos_lotes' => $loteId === null, 'codigos' => array_column($criados, 'codigo'), 'em_quantidade' => true, 'aquisicao_id' => $aquisicaoId,
                ]);
                if ($chave !== null) {
                    $this->executar('UPDATE requisicoes_idempotentes SET resultado = ? WHERE chave = ?', [json_encode($criados, JSON_UNESCAPED_UNICODE), $chave]);
                }
                return $criados;
            });
        } catch (\PDOException $e) {
            // Mesmo envio chegando ao mesmo tempo: o outro terminou primeiro. Devolve o resultado dele.
            if ($chave !== null && (int)($e->errorInfo[1] ?? 0) === 1062) {
                $feito = $this->valor('SELECT resultado FROM requisicoes_idempotentes WHERE chave = ?', [$chave]);
                if ($feito !== false) {
                    throw new OperacaoJaConcluidaException(json_decode((string)$feito, true) ?: []);
                }
            }
            throw $e;
        }
    }

    /**
     * Resultado de um envio anterior com esta chave (null = nunca foi concluído). Usado quando a
     * resposta se perdeu: "verificar se o registro anterior chegou a ser concluído".
     */
    public function resultadoAnterior(string $chave): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $chave)) {
            return null;
        }
        $r = $this->valor('SELECT resultado FROM requisicoes_idempotentes WHERE chave = ?', [$chave]);
        return $r === false || $r === null ? null : (json_decode((string)$r, true) ?: []);
    }

    /**
     * Cadastra UM exemplar com o código BDP já carimbado no livro (conferência do inventário).
     * Código vazio = próximo número livre da sequência. O código precisa estar completo
     * (BDP-000000) e não pode pertencer a outro exemplar, mesmo baixado: a checagem dá uma
     * mensagem clara, e o índice único do código continua sendo a última barreira.
     * O gatilho exemplares_codigo_novo avança a sequência quando o número digitado é maior.
     * @return array{id: int, codigo: string}
     */
    public function cadastrarComCodigo(int $livroId, ?string $codigo, array $dados, int $responsavelId, ?int $inventarioId = null): array
    {
        $texto = trim((string)$codigo);
        if ($texto === '') {
            return $this->cadastrar($livroId, $dados, $responsavelId, 1, $inventarioId)[0];
        }
        $normal = CodigoBdp::normalizar($texto);
        if ($normal === null) {
            throw new AcervoException(CodigoBdp::mensagemInvalido($texto));
        }
        $estado = (string)($dados['estado_conservacao'] ?? '') ?: self::NAO_AVALIADO;
        $situacao = (string)($dados['situacao'] ?? 'disponivel');
        if (!in_array($estado, self::CONSERVACAO, true)) {
            throw new AcervoException('Escolha o estado de conservação do exemplar.');
        }
        if (!in_array($situacao, self::SITUACOES_MANUAIS, true)) {
            throw new AcervoException('Escolha a situação inicial do exemplar.');
        }
        $obs = self::textoLimpo($dados['observacoes'] ?? null);
        $localId = $this->localizacaoValida($dados['localizacao_id'] ?? null);
        $processo = isset($dados['processo_bdp']) ? (string)$dados['processo_bdp'] : null;
        $carimboPedido = self::carimboValido($dados['carimbo'] ?? null);

        return $this->transacao(function () use ($livroId, $normal, $estado, $situacao, $obs, $localId, $responsavelId, $inventarioId, $processo, $carimboPedido) {
            $livro = $this->linha('SELECT id, titulo, arquivado_em FROM livros WHERE id = ? LOCK IN SHARE MODE', [$livroId]);
            if (!$livro) {
                throw new AcervoException('Livro não encontrado.');
            }
            if ($livro['arquivado_em'] !== null) {
                throw new AcervoException('Este livro está arquivado. Restaure o cadastro antes de registrar exemplares.');
            }
            // Mesma ordem de travas do cadastro automático (sequência primeiro): evita impasse.
            $this->valor('SELECT ultimo FROM exemplar_codigo_seq WHERE id = 1 FOR UPDATE');
            $existente = $this->linha('SELECT e.id, e.situacao, l.titulo FROM exemplares e JOIN livros l ON l.id = e.livro_id WHERE e.codigo_individual = ?', [$normal]);
            if ($existente) {
                throw new AcervoException('O código ' . $normal . ' já pertence a outro exemplar ("'
                    . ($existente['titulo'] ?? 'Sem título') . '"' . ($existente['situacao'] === 'baixado' ? ', já baixado' : '')
                    . '). Confira o carimbo: cada código BDP é único e não é reaproveitado.');
            }
            // Código gerado ("Gerar código BDP"): só para quem gerou, no formulário que gerou, e não cancelado
            // (CodigoBdpService::motivoRecusa). A linha da reserva fica bloqueada até o fim da transação.
            $reserva = $this->linha('SELECT r.*, a.nome FROM exemplar_codigo_reservas r LEFT JOIN administradores a ON a.id = r.reservado_por WHERE r.codigo = ? AND r.usado_em IS NULL FOR UPDATE', [$normal]);
            if ($reserva && ($motivo = CodigoBdpService::motivoRecusa($reserva, $responsavelId, $processo)) !== null) {
                throw new AcervoException($motivo);
            }
            // Código gerado pelo sistema ("Gerar código BDP"): ainda não está no carimbo. Código digitado sem
            // reserva: veio do carimbo que o livro já tem. O formulário pode dizer explicitamente qual é o caso.
            $carimbo = $carimboPedido ?? ($reserva ? 'aguardando' : 'carimbado');
            [$loteId, $ordem, $gerenciado] = $this->reservarOrdemNoLote($responsavelId, 1);
            [$situacaoFinal, $pendente] = $this->situacaoInicial($situacao, $carimbo, $localId, $gerenciado);
            try {
                $id = $this->inserir($livroId, $normal, $localId, $estado, $responsavelId, $situacaoFinal, $pendente, $obs, $inventarioId, $carimbo, $loteId, $ordem + 1);
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? 0) === 1062) {
                    throw new AcervoException('O código ' . $normal . ' acabou de ser usado em outro exemplar. Confira o carimbo.');
                }
                throw $e;
            }
            $this->executar('UPDATE exemplar_codigo_reservas SET usado_em = NOW(), exemplar_id = ? WHERE codigo = ? AND usado_em IS NULL', [$id, $normal]);
            $this->movimentacao($id, 'cadastro', ($inventarioId ? 'Exemplar cadastrado na conferência do inventário nº ' . $inventarioId : 'Exemplar físico cadastrado')
                . ' com o código ' . $normal . ' · ' . self::CARIMBO[$carimbo] . ($pendente ? ' · aguardando liberação para empréstimo' : ''), $responsavelId, $inventarioId,
                ['estado' => $estado, 'situacao' => $situacaoFinal, 'localizacao_id' => $localId, 'codigo_informado' => !$reserva, 'carimbo' => $carimbo, 'lote_id' => $loteId]);
            $this->lembrarLocal($responsavelId, $localId);
            $this->registrarAcao($responsavelId, 'exemplar.cadastrar', 'livro', $livroId, [
                'titulo' => $livro['titulo'], 'lote_id' => $loteId, 'fora_dos_lotes' => $loteId === null, 'codigos' => [$normal], 'inventario_id' => $inventarioId, 'codigo_informado' => true,
            ]);
            return ['id' => $id, 'codigo' => $normal, 'carimbo' => $carimbo, 'situacao' => $situacaoFinal, 'lote_id' => $loteId, 'lote_ordem' => $loteId !== null ? $ordem + 1 : null, 'lote_fechou' => $this->loteFechou];
        });
    }

    /** Altera o estado de conservação e as observações. */
    public function editar(int $id, array $dados, int $responsavelId): void
    {
        $estado = (string)($dados['estado_conservacao'] ?? '');
        if (!in_array($estado, self::CONSERVACAO, true)) {
            throw new AcervoException('Escolha o estado de conservação do exemplar.');
        }
        $obs = self::textoLimpo($dados['observacoes'] ?? null);
        $this->transacao(function () use ($id, $estado, $obs, $responsavelId) {
            $ex = $this->bloquear($id);
            if ($ex['situacao'] === 'baixado') {
                throw new AcervoException('Exemplares baixados não podem ser alterados.');
            }
            if ($ex['estado_conservacao'] === $estado && (string)$ex['observacoes'] === (string)$obs) {
                return;
            }
            $this->executar('UPDATE exemplares SET estado_conservacao = ?, observacoes = ? WHERE id = ?', [$estado, $obs, $id]);
            if ($ex['estado_conservacao'] !== $estado) {
                $this->marcarAvaliacao($id, $estado, $responsavelId);
            }
            if ($ex['estado_conservacao'] !== $estado) {
                $this->movimentacao($id, 'conservacao', 'Estado de conservação: ' . self::rotuloConservacao($ex['estado_conservacao']) . ' → ' . self::rotuloConservacao($estado),
                    $responsavelId, null, ['de' => $ex['estado_conservacao'], 'para' => $estado]);
            }
            $this->registrarAcao($responsavelId, 'exemplar.editar', 'exemplar', $id, ['codigo' => $ex['codigo_individual'], 'estado' => $estado]);
        });
    }

    /** Só o estado de conservação (usado nas decisões do inventário). */
    public function alterarConservacao(int $id, string $estado, int $responsavelId, ?int $inventarioId = null): void
    {
        if (!in_array($estado, self::CONSERVACAO, true)) {
            throw new AcervoException('Estado de conservação inválido.');
        }
        $this->transacao(function () use ($id, $estado, $responsavelId, $inventarioId) {
            $ex = $this->bloquear($id);
            if ($ex['situacao'] === 'baixado') {
                return;
            }
            if ($ex['estado_conservacao'] === $estado) {
                // Mesma classificação, mas avaliada agora por uma pessoa: fica registrada a avaliação.
                if ($estado !== self::NAO_AVALIADO && $ex['conservacao_avaliada_em'] === null) {
                    $this->marcarAvaliacao($id, $estado, $responsavelId);
                    $this->movimentacao($id, 'conservacao', 'Conservação avaliada: ' . self::rotuloConservacao($estado), $responsavelId, $inventarioId, ['de' => $estado, 'para' => $estado]);
                }
                return;
            }
            $this->executar('UPDATE exemplares SET estado_conservacao = ? WHERE id = ?', [$estado, $id]);
            $this->marcarAvaliacao($id, $estado, $responsavelId);
            $this->movimentacao($id, 'conservacao', 'Estado de conservação: ' . self::rotuloConservacao($ex['estado_conservacao']) . ' → ' . self::rotuloConservacao($estado),
                $responsavelId, $inventarioId, ['de' => $ex['estado_conservacao'], 'para' => $estado]);
        });
    }

    /**
     * Transfere o exemplar para outra localização (ou deixa sem localização, com null).
     * Só este exemplar muda: os outros exemplares do livro continuam onde estão.
     */
    public function transferir(int $id, ?int $localizacaoId, int $responsavelId, string $motivo = '', ?int $inventarioId = null): bool
    {
        $localId = $this->localizacaoValida($localizacaoId);
        $motivo = self::textoLimpo($motivo);
        return $this->transacao(function () use ($id, $localId, $responsavelId, $motivo, $inventarioId) {
            $ex = $this->bloquear($id);
            if ($ex['situacao'] === 'baixado') {
                throw new AcervoException('Exemplares baixados não mudam de localização.');
            }
            $anterior = $ex['localizacao_id'] !== null ? (int)$ex['localizacao_id'] : null;
            if ($anterior === $localId) {
                return false;
            }
            $this->executar('UPDATE exemplares SET localizacao_id = ? WHERE id = ?', [$localId, $id]);
            if ($localId !== null && $ex['organizado_em'] === null) {
                // Primeira vez na estante: quem organizou fica guardado (movimentações depois não apagam).
                $this->executar('UPDATE exemplares SET organizado_em = NOW(), organizado_por = ?, organizado_localizacao_id = ? WHERE id = ?', [$responsavelId, $localId, $id]);
                if ($ex['lote_id'] !== null) {
                    $this->eventoLote((int)$ex['lote_id'], $id, 'exemplar_organizado', $ex['codigo_individual'] . ' guardado em ' . $this->localTexto($localId), $responsavelId, ['localizacao_id' => $localId]);
                }
            }
            $texto = ($anterior === null ? 'Organizado: ' : ($localId === null ? 'Voltou para a área de triagem: ' : 'Localização: '))
                . $this->localTexto($anterior) . ' → ' . $this->localTexto($localId) . ($motivo ? ' · ' . $motivo : '');
            $this->movimentacao($id, 'localizacao', $texto, $responsavelId, $inventarioId, ['de' => $anterior, 'para' => $localId]);
            $this->avisar('localizacao', ['exemplar_id' => $id, 'codigo' => $ex['codigo_individual'], 'lote_id' => $ex['lote_id'] !== null ? (int)$ex['lote_id'] : null,
                'responsavel_id' => $responsavelId, 'de' => $anterior, 'para' => $localId]);
            $this->registrarAcao($responsavelId, 'exemplar.transferir', 'exemplar', $id, ['codigo' => $ex['codigo_individual'], 'de' => $anterior, 'para' => $localId, 'operacao_id' => $this->operacaoId]);
            $this->lembrarLocal($responsavelId, $localId);
            if ($localId !== null) {
                $this->concluirPreparo($id, $responsavelId, $inventarioId);
            }
            return true;
        });
    }

    /**
     * "Marcar como carimbado": a equipe escreveu o código BDP no carimbo do livro. Exemplares já
     * carimbados ou baixados são ignorados. Se o preparo terminou, o exemplar é liberado.
     * @param list<int> $ids
     * @return list<string> códigos marcados agora
     */
    public function marcarCarimbado(array $ids, int $responsavelId, string $observacao = ''): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        if (!$ids) {
            throw new AcervoException('Selecione pelo menos um exemplar.');
        }
        if (count($ids) > 1000) {
            throw new AcervoException('Marque no máximo 1.000 exemplares de cada vez.');
        }
        $obs = self::textoLimpo($observacao, 255);
        return $this->transacao(function () use ($ids, $responsavelId, $obs) {
            $marcados = [];
            $lotes = [];
            sort($ids); // mesma ordem de travas em operações simultâneas
            foreach ($ids as $id) {
                $ex = $this->bloquear($id);
                if ($ex['carimbo_status'] === 'carimbado' || $ex['situacao'] === 'baixado') {
                    continue;
                }
                $this->executar("UPDATE exemplares SET carimbo_status = 'carimbado', carimbado_em = NOW(), carimbado_por = ?" . ($obs !== null ? ', carimbo_observacao = ?' : '') . ' WHERE id = ?',
                    $obs !== null ? [$responsavelId, $obs, $id] : [$responsavelId, $id]);
                $this->movimentacao($id, 'carimbo', 'Carimbo confirmado: o código ' . $ex['codigo_individual'] . ' foi escrito no livro', $responsavelId, null, ['de' => 'aguardando', 'para' => 'carimbado']);
                $this->concluirPreparo($id, $responsavelId, null);
                $marcados[] = $ex['codigo_individual'];
                $this->avisar('carimbado', ['exemplar_id' => $id, 'codigo' => $ex['codigo_individual'], 'lote_id' => $ex['lote_id'] !== null ? (int)$ex['lote_id'] : null, 'responsavel_id' => $responsavelId]);
                if ($ex['lote_id'] !== null) {
                    $lotes[(int)$ex['lote_id']] = true;
                    $this->eventoLote((int)$ex['lote_id'], $id, 'exemplar_carimbado', 'Carimbo confirmado: ' . $ex['codigo_individual'], $responsavelId);
                }
            }
            foreach (array_keys($lotes) as $loteId) {
                // Primeiro carimbo de um lote fechado: o lote passa para "Em carimbagem".
                $lote = $this->linha('SELECT id, numero, status FROM cadastro_lotes WHERE id = ? FOR UPDATE', [$loteId]);
                if ($lote && $lote['status'] === 'fechado') {
                    $this->executar("UPDATE cadastro_lotes SET status = 'em_carimbagem', carimbagem_iniciada_em = NOW(), carimbagem_iniciada_por = ? WHERE id = ?", [$responsavelId, $loteId]);
                    $this->eventoLote($loteId, null, 'carimbagem_iniciada', 'Lote ' . self::numeroLote($lote['numero']) . ': carimbagem iniciada', $responsavelId);
                }
            }
            if ($marcados) {
                $this->registrarAcao($responsavelId, 'exemplar.carimbo', 'exemplar', count($marcados) === 1 ? $ids[0] : null, ['total' => count($marcados), 'codigos' => array_slice($marcados, 0, 200), 'operacao_id' => $this->operacaoId]);
            }
            return $marcados;
        });
    }

    /** Volta para "Aguardando carimbo" (marcado por engano). Usado pelo "Desfazer". */
    public function voltarAguardandoCarimbo(int $id, int $responsavelId, string $motivo = ''): void
    {
        $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $ex = $this->bloquear($id);
            if ($ex['carimbo_status'] !== 'carimbado') {
                return;
            }
            if ($ex['lote_id'] !== null) {
                $lote = $this->linha('SELECT numero, status FROM cadastro_lotes WHERE id = ? FOR UPDATE', [$ex['lote_id']]);
                if ($lote && in_array($lote['status'], ['aguardando_organizacao', 'encerrado'], true)) {
                    throw new AcervoException('A carimbagem do Lote ' . self::numeroLote($lote['numero']) . ' já foi confirmada. O carimbo de ' . $ex['codigo_individual']
                        . ' não volta para "Aguardando carimbo"; registre uma correção administrativa no lote, se for o caso.');
                }
                $this->eventoLote((int)$ex['lote_id'], $id, 'carimbo_desfeito', 'Carimbo de ' . $ex['codigo_individual'] . ' voltou para Aguardando carimbo' . ($motivo !== '' ? ' · ' . $motivo : ''), $responsavelId);
            }
            $this->executar("UPDATE exemplares SET carimbo_status = 'aguardando', carimbado_em = NULL, carimbado_por = NULL WHERE id = ?", [$id]);
            $this->movimentacao($id, 'carimbo', 'Voltou para Aguardando carimbo' . ($motivo !== '' ? ' · ' . $motivo : ''), $responsavelId, null, ['de' => 'carimbado', 'para' => 'aguardando']);
            $this->avisar('carimbo_desfeito', ['exemplar_id' => $id, 'codigo' => $ex['codigo_individual'], 'lote_id' => $ex['lote_id'] !== null ? (int)$ex['lote_id'] : null, 'responsavel_id' => $responsavelId]);
        });
    }

    /** Observação da Planilha de Códigos BDP (ex.: "carimbo borrado, refazer"). */
    public function observacaoCarimbo(int $id, string $texto, int $responsavelId): void
    {
        $obs = self::textoLimpo($texto, 255);
        $this->transacao(function () use ($id, $obs, $responsavelId) {
            $ex = $this->bloquear($id);
            $this->executar('UPDATE exemplares SET carimbo_observacao = ? WHERE id = ?', [$obs, $id]);
            $this->registrarAcao($responsavelId, 'exemplar.observacao_carimbo', 'exemplar', $id, ['codigo' => $ex['codigo_individual']]);
        });
    }

    /**
     * Preparo concluído? (carimbado e com localização definitiva, conforme as regras). Se sim e o
     * exemplar estava retido só pelo preparo, ele é liberado para empréstimo. Uma ocorrência que
     * bloqueia o empréstimo continua valendo: a liberação fica para a resolução da ocorrência.
     * Dentro de uma transação, com o exemplar já bloqueado.
     */
    public function concluirPreparo(int $id, int $responsavelId, ?int $inventarioId): bool
    {
        $ex = $this->linha("SELECT e.id, e.situacao, e.liberacao_pendente, e.carimbo_status, e.localizacao_id, (lt.modo = 'gerenciado') AS lote_gerenciado
                            FROM exemplares e LEFT JOIN cadastro_lotes lt ON lt.id = e.lote_id WHERE e.id = ? FOR UPDATE", [$id]);
        if (!$ex || !(int)$ex['liberacao_pendente'] || !$this->preparoCompleto($ex)) {
            return false;
        }
        $bloqueio = (int)$this->valor("SELECT COUNT(*) FROM exemplar_ocorrencias WHERE exemplar_id = ? AND status = 'aberta' AND bloqueia_emprestimo = 1", [$id]);
        if ($ex['situacao'] !== 'aguardando' || $bloqueio > 0) {
            $this->executar('UPDATE exemplares SET liberacao_pendente = 0 WHERE id = ?', [$id]);
            return false;
        }
        $this->executar("UPDATE exemplares SET situacao = 'disponivel', liberacao_pendente = 0 WHERE id = ?", [$id]);
        $this->movimentacao($id, 'situacao', 'Situação: Aguardando liberação → Disponível · preparo concluído (carimbo e localização)', $responsavelId, $inventarioId,
            ['de' => 'aguardando', 'para' => 'disponivel', 'liberacao' => true]);
        return true;
    }

    /** Volta a reter o exemplar pelo preparo (usado só pelo "Desfazer" de uma liberação automática). */
    public function voltarAguardandoLiberacao(int $id, int $responsavelId, string $motivo): void
    {
        $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $ex = $this->bloquear($id);
            $this->recusarSeEmprestado($ex);
            if ($ex['situacao'] !== 'disponivel') {
                return;
            }
            $this->executar("UPDATE exemplares SET situacao = 'aguardando', liberacao_pendente = 1 WHERE id = ?", [$id]);
            $this->movimentacao($id, 'situacao', 'Situação: Disponível → Aguardando liberação · ' . $motivo, $responsavelId, null, ['de' => 'disponivel', 'para' => 'aguardando', 'liberacao' => true]);
        });
    }

    /** O preparo (carimbo e localização) está completo, segundo as regras de liberação? */
    public function preparoCompleto(array $ex): bool
    {
        // Migração 270: o carimbo e a estante não retêm mais o exemplar (acompanhamento auxiliar).
        unset($ex);
        return true;
    }

    /**
     * Conferência do exemplar (página Conferir exemplares): confirma que o livro físico confere com o cadastro
     * (código BDP na etiqueta, obra, conservação e estante). Grava a data em exemplares.conferido_em e, no
     * histórico do exemplar, quem conferiu e a observação. Pode ser repetida (vale a data mais recente).
     * Não muda situação nem empréstimo.
     */
    public function conferir(int $id, int $responsavelId, string $observacao = ''): void
    {
        $obs = self::textoLimpo($observacao, 500);
        $this->transacao(function () use ($id, $responsavelId, $obs) {
            $ex = $this->bloquear($id);
            if ($ex['situacao'] === 'baixado') {
                throw new AcervoException('O exemplar ' . $ex['codigo_individual'] . ' recebeu baixa e não entra na conferência.');
            }
            $this->executar('UPDATE exemplares SET conferido_em = NOW() WHERE id = ?', [$id]);
            $this->movimentacao($id, 'inventario', 'Exemplar conferido' . ($obs ? ' · ' . $obs : ''), $responsavelId, null, ['conferencia' => 'conferido', 'observacao' => $obs]);
            $this->registrarAcao($responsavelId, 'exemplar.conferir', 'exemplar', $id, ['codigo' => $ex['codigo_individual']] + ($obs ? ['observacao' => $obs] : []));
        });
    }

    /** Volta o exemplar para "Não conferido" (ação explícita, fica no histórico). */
    public function retirarConferencia(int $id, int $responsavelId, string $motivo = ''): void
    {
        $motivo = self::textoLimpo($motivo, 500);
        $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $ex = $this->bloquear($id);
            if ($ex['conferido_em'] === null) {
                return;
            }
            $this->executar('UPDATE exemplares SET conferido_em = NULL WHERE id = ?', [$id]);
            $this->movimentacao($id, 'inventario', 'Exemplar voltou para "Não conferido"' . ($motivo ? ' · ' . $motivo : ''), $responsavelId, null, ['conferencia' => 'retirada']);
        });
    }

    /**
     * Arquiva o exemplar (some das listas operacionais, do catálogo e da contagem de exemplares, mas fica no
     * banco com o código BDP e todo o histórico). Recusado com empréstimo ativo. Reversível por restaurar().
     */
    public function arquivar(int $id, int $responsavelId, string $motivo = ''): void
    {
        $motivo = self::textoLimpo($motivo, 500);
        $this->transacao(function () use ($id, $responsavelId, $motivo) {
            $ex = $this->bloquear($id);
            $this->recusarSeEmprestado($ex);
            if ($ex['arquivado_em'] !== null) {
                throw new AcervoException('Este exemplar já está arquivado.');
            }
            $this->executar('UPDATE exemplares SET arquivado_em = NOW(), arquivado_por = ?, arquivado_motivo = ? WHERE id = ?', [$responsavelId, $motivo, $id]);
            $this->movimentacao($id, 'arquivamento', 'Exemplar arquivado' . ($motivo ? ' · ' . $motivo : ''), $responsavelId, null, ['situacao' => $ex['situacao']]);
            $this->registrarAcao($responsavelId, 'exemplar.arquivar', 'exemplar', $id, ['codigo' => $ex['codigo_individual'], 'motivo' => $motivo]);
        });
    }

    /** Restaura um exemplar arquivado (volta às listas com a mesma situação e o mesmo código). */
    public function restaurar(int $id, int $responsavelId): void
    {
        $this->transacao(function () use ($id, $responsavelId) {
            $ex = $this->bloquear($id);
            if ($ex['arquivado_em'] === null) {
                throw new AcervoException('Este exemplar não está arquivado.');
            }
            $livroArquivado = $this->valor('SELECT arquivado_em IS NOT NULL FROM livros WHERE id = ?', [$ex['livro_id']]);
            if ((int)$livroArquivado === 1) {
                throw new AcervoException('A obra deste exemplar está arquivada. Restaure a obra primeiro.');
            }
            $this->executar('UPDATE exemplares SET arquivado_em = NULL, arquivado_por = NULL, arquivado_motivo = NULL WHERE id = ?', [$id]);
            $this->movimentacao($id, 'restauracao', 'Exemplar restaurado do arquivo', $responsavelId);
            $this->registrarAcao($responsavelId, 'exemplar.restaurar', 'exemplar', $id, ['codigo' => $ex['codigo_individual']]);
        });
    }

    /**
     * Muda a situação para disponível, aguardando, em manutenção ou danificado.
     * Exemplar extraviado volta ao acervo por aqui (quando reencontrado); baixado, nunca.
     */
    public function alterarSituacao(int $id, string $nova, int $responsavelId, string $motivo = '', ?int $inventarioId = null): void
    {
        if (!in_array($nova, self::SITUACOES_MANUAIS, true)) {
            throw new AcervoException('Situação inválida. Empréstimos, baixas e extravios têm fluxos próprios.');
        }
        $motivo = self::textoLimpo($motivo);
        $this->transacao(function () use ($id, $nova, $responsavelId, $motivo, $inventarioId) {
            $ex = $this->bloquear($id);
            $this->recusarSeEmprestado($ex);
            if ($ex['situacao'] === 'baixado') {
                throw new AcervoException('Exemplares baixados não voltam ao acervo.');
            }
            if ($ex['situacao'] === $nova) {
                return;
            }
            // Escolha manual da situação substitui a retenção automática do preparo.
            $this->executar('UPDATE exemplares SET situacao = ?, liberacao_pendente = 0 WHERE id = ?', [$nova, $id]);
            $tipo = $nova === 'manutencao' ? 'manutencao' : 'situacao';
            $texto = 'Situação: ' . self::rotuloSituacao($ex['situacao']) . ' → ' . self::rotuloSituacao($nova) . ($motivo ? ' · ' . $motivo : '');
            $this->movimentacao($id, $tipo, $texto, $responsavelId, $inventarioId, ['de' => $ex['situacao'], 'para' => $nova]);
            $this->registrarAcao($responsavelId, 'exemplar.situacao', 'exemplar', $id, ['codigo' => $ex['codigo_individual'], 'de' => $ex['situacao'], 'para' => $nova]);
        });
    }

    /** Registra o extravio (exemplar não encontrado). Pode ser revertido com alterarSituacao(). */
    public function registrarExtravio(int $id, int $responsavelId, string $motivo, ?int $inventarioId = null): void
    {
        $motivo = self::textoLimpo($motivo);
        if ($motivo === null) {
            throw new AcervoException('Informe o motivo do extravio.');
        }
        $this->transacao(function () use ($id, $responsavelId, $motivo, $inventarioId) {
            $ex = $this->bloquear($id);
            $this->recusarSeEmprestado($ex);
            if (in_array($ex['situacao'], ['baixado', 'extraviado'], true)) {
                throw new AcervoException('Este exemplar já está ' . ($ex['situacao'] === 'baixado' ? 'baixado.' : 'registrado como extraviado.'));
            }
            $this->executar("UPDATE exemplares SET situacao = 'extraviado' WHERE id = ?", [$id]);
            $this->movimentacao($id, 'extravio', 'Registrado como extraviado · ' . $motivo, $responsavelId, $inventarioId, ['de' => $ex['situacao']]);
            $this->registrarAcao($responsavelId, 'exemplar.extravio', 'exemplar', $id, ['codigo' => $ex['codigo_individual'], 'inventario_id' => $inventarioId]);
        });
    }

    /** Motivos da baixa administrativa (migração 190). */
    public const BAIXA_TIPOS = ['extravio', 'dano', 'descarte', 'doacao', 'substituicao', 'outro'];

    /**
     * Baixa administrativa definitiva: o exemplar sai do acervo ativo e da disponibilidade para
     * empréstimo, mas o cadastro, o código BDP (nunca reaproveitado) e todo o histórico ficam.
     * Recusada com empréstimo ativo (registre a devolução ou o extravio pelo empréstimo antes).
     * Uma ausência no inventário NÃO gera baixa sozinha: só esta ação explícita.
     * $tipo: extravio | dano | descarte | doacao | substituicao | outro (null = baixa antiga, só com motivo).
     */
    public function baixar(int $id, int $responsavelId, string $motivo, ?string $tipo = null, ?string $observacao = null): void
    {
        $motivo = self::textoLimpo($motivo, 255);
        if ($motivo === null) {
            throw new AcervoException('Informe o motivo da baixa.');
        }
        if ($tipo !== null && !in_array($tipo, self::BAIXA_TIPOS, true)) {
            throw new AcervoException('Escolha o motivo da baixa.');
        }
        $obs = self::textoLimpo($observacao, 1000);
        $this->transacao(function () use ($id, $responsavelId, $motivo, $tipo, $obs) {
            $ex = $this->bloquear($id);
            $this->recusarSeEmprestado($ex);
            if ($ex['situacao'] === 'baixado') {
                throw new AcervoException('Este exemplar já foi baixado.');
            }
            if ($tipo !== null) {
                $this->executar("UPDATE exemplares SET situacao = 'baixado', liberacao_pendente = 0, baixado_em = NOW(), motivo_baixa = ?, baixa_tipo = ?, baixado_por = ?, baixa_observacao = ? WHERE id = ?",
                    [$motivo, $tipo, $responsavelId, $obs, $id]);
            } else {
                $this->executar("UPDATE exemplares SET situacao = 'baixado', baixado_em = NOW(), motivo_baixa = ? WHERE id = ?", [$motivo, $id]);
            }
            $this->movimentacao($id, 'baixa', 'Baixa do acervo · ' . $motivo . ($obs ? ' · ' . $obs : ''), $responsavelId, null, ['de' => $ex['situacao'], 'tipo' => $tipo]);
            $this->registrarAcao($responsavelId, 'exemplar.baixar', 'exemplar', $id, ['codigo' => $ex['codigo_individual'], 'motivo' => $motivo, 'tipo' => $tipo]);
        });
    }

    /** Marca a data em que as etiquetas destes exemplares foram geradas. */
    public function marcarEtiquetas(array $ids, int $responsavelId, string $modelo): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        if (!$ids) {
            return;
        }
        $this->transacao(function () use ($ids, $responsavelId, $modelo) {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $this->executar("UPDATE exemplares SET etiqueta_gerada_em = NOW() WHERE id IN ($marcas)", $ids);
            $codigos = $this->todas("SELECT codigo_individual FROM exemplares WHERE id IN ($marcas) ORDER BY codigo_individual", $ids);
            $this->registrarAcao($responsavelId, 'etiqueta.gerar', 'exemplar', count($ids) === 1 ? $ids[0] : null, [
                'modelo' => $modelo, 'total' => count($ids), 'codigos' => array_slice(array_column($codigos, 'codigo_individual'), 0, 200),
            ]);
        });
    }

    // ---------------------------------------------------------------

    /** Exemplar com a linha bloqueada até o fim da transação. */
    public function bloquear(int $id): array
    {
        $ex = $this->linha("SELECT e.*, (SELECT m.id FROM emprestimos m WHERE m.exemplar_id = e.id AND m.data_devolucao IS NULL LIMIT 1) AS emprestimo_aberto,
                                   (SELECT lt.modo = 'gerenciado' FROM cadastro_lotes lt WHERE lt.id = e.lote_id) AS lote_gerenciado
                            FROM exemplares e WHERE e.id = ? FOR UPDATE", [$id]);
        if (!$ex) {
            throw new AcervoException('Exemplar não encontrado.');
        }
        return $ex;
    }

    private function recusarSeEmprestado(array $ex): void
    {
        if ($ex['situacao'] === 'emprestado' || $ex['emprestimo_aberto'] !== null) {
            throw new AcervoException('O exemplar ' . $ex['codigo_individual'] . ' possui empréstimo ativo. Registre a devolução no módulo de empréstimos primeiro.');
        }
    }

    /** 'aguardando' | 'carimbado' | null (não informado). */
    public static function carimboValido(mixed $valor): ?string
    {
        $valor = (string)($valor ?? '');
        return isset(self::CARIMBO[$valor]) ? $valor : null;
    }

    /**
     * Situação gravada no cadastro. Quem escolhe "Disponível" para um exemplar ainda sem carimbo ou
     * sem localização definitiva (e as regras não permitem emprestar assim) recebe "Aguardando
     * liberação", com liberacao_pendente = 1: a liberação acontece sozinha ao concluir o preparo.
     * @return array{0: string, 1: bool}
     */
    private function situacaoInicial(string $situacao, string $carimbo, ?int $localId, bool $loteGerenciado = false): array
    {
        // Migração 270: carimbo e estante são acompanhamento auxiliar, não impedem o empréstimo.
        unset($carimbo, $localId, $loteGerenciado);
        return [$situacao, false];
    }

    private function inserir(int $livroId, string $codigo, ?int $localId, string $estado, int $responsavelId, string $situacao, bool $pendente, ?string $obs, ?int $inventarioId, string $carimbo, ?int $loteId, ?int $ordem): int
    {
        $this->executar('INSERT INTO exemplares (livro_id, codigo_individual, carimbo_status, carimbado_em, carimbado_por, lote_id, lote_ordem, localizacao_id, estado_conservacao,
                                                 conservacao_avaliada_em, conservacao_avaliada_por, situacao, liberacao_pendente, observacoes, cadastrado_por, inventario_id)
                         VALUES (?, ?, ?, ' . ($carimbo === 'carimbado' ? 'NOW(), ?' : 'NULL, NULL') . ', ?, ?, ?, ?, ' . ($estado === self::NAO_AVALIADO ? 'NULL, NULL' : 'NOW(), ?') . ', ?, ?, ?, ?, ?)',
            array_merge([$livroId, $codigo, $carimbo], $carimbo === 'carimbado' ? [$responsavelId] : [], [$loteId, $loteId !== null ? $ordem : null, $localId, $estado],
                $estado === self::NAO_AVALIADO ? [] : [$responsavelId], [$situacao, $pendente ? 1 : 0, $obs, $responsavelId, $inventarioId]));
        $id = (int)$this->pdo->lastInsertId();
        if ($localId !== null) {
            // Registrado já na estante definitiva: quem registrou também organizou.
            $this->executar('UPDATE exemplares SET organizado_em = NOW(), organizado_por = ?, organizado_localizacao_id = ? WHERE id = ?', [$responsavelId, $localId, $id]);
        }
        if ($loteId !== null) {
            $this->eventoLote($loteId, $id, 'exemplar_cadastrado', $codigo . ' cadastrado (nº ' . $ordem . ' do lote)', $responsavelId, ['ordem' => $ordem, 'carimbo' => $carimbo, 'localizacao_id' => $localId]);
        }
        return $id;
    }

    /**
     * Lote em que o exemplar entra e $quantidade posições seguidas nele. Chamado com a sequência BDP
     * já travada (todos os cadastros passam por ela, um de cada vez) e com a linha do lote bloqueada:
     * dois cadastros simultâneos recebem ordens diferentes e a capacidade nunca é ultrapassada.
     *   * Lote ativo gerenciado (migração 160): precisa estar "Em cadastro", a pessoa precisa participar
     *     dele e ter vaga. A última vaga fecha o lote: "Lote fechado — Aguardando carimbagem".
     *   * Sem lote ativo: trabalho administrativo FORA DOS LOTES. O exemplar fica sem lote (lote_id NULL)
     *     e nenhum lote é criado para isso. A única exceção é o lote pessoal que a própria pessoa abriu
     *     ("Abrir lote" na Planilha BDP, migração 150), enquanto nenhum lote gerenciado existir.
     * @return array{0: ?int, 1: int, 2: bool} id do lote (null = fora dos lotes), última ordem usada antes desta reserva, lote gerenciado?
     */
    private function reservarOrdemNoLote(int $responsavelId, int $quantidade): array
    {
        // Gestão definitiva (migração 270): não há mais lotes de cadastramento. Todo exemplar novo nasce
        // fora de lote; os lotes antigos e a ordem dos exemplares já gravados continuam como histórico.
        $this->loteFechou = false;
        unset($responsavelId, $quantidade);
        return [null, 0, false];
    }

    /** Ocupa vagas no lote gerenciado (linha já bloqueada) e fecha o lote quando ficar cheio. */
    private function ocuparVagas(array $lote, int $responsavelId, int $quantidade): array
    {
        $nome = 'Lote ' . self::numeroLote($lote['numero']);
        if ($lote['status'] === 'fechado' && $lote['capacidade'] !== null && (int)$lote['total'] >= (int)$lote['capacidade']) {
            // Outra pessoa ocupou as últimas vagas (o lote fechou sozinho): mesma resposta de "sem vagas".
            throw new LoteCapacidadeException($nome . ' já está completo (fechado ao atingir ' . (int)$lote['capacidade'] . ' exemplares). Nada foi gravado. Escolha outro lote em “Meus lotes” ou “Fora dos lotes”.', (int)$lote['id'], 0);
        }
        if ($lote['status'] !== 'aberto') {
            throw new AcervoException($nome . ' não recebe novos exemplares (' . self::rotuloStatusLote($lote['status']) . '). Escolha outro lote em “Meus lotes” ou “Fora dos lotes”. Nada foi gravado.');
        }
        $participa = $this->valor('SELECT 1 FROM cadastro_lote_usuarios WHERE lote_id = ? AND administrador_id = ? AND removido_em IS NULL', [$lote['id'], $responsavelId]);
        if (!$participa) {
            throw new AcervoException('Você não está atribuído ao ' . $nome . '. Só os usuários do lote podem registrar exemplares nele; escolha “Fora dos lotes” para registrar sem lote. Nada foi gravado.');
        }
        $total = (int)$lote['total'];
        if ($lote['capacidade'] !== null) {
            $restam = (int)$lote['capacidade'] - $total;
            if ($quantidade > $restam) {
                throw new LoteCapacidadeException($restam <= 0
                    ? $nome . ' já está completo. Nada foi gravado. Escolha outro lote em “Meus lotes” ou “Fora dos lotes”.'
                    : $nome . ' tem só ' . $restam . ' vaga(s). Registre no máximo ' . $restam . ' exemplar(es) aqui ou escolha outro lote. Nada foi gravado.', (int)$lote['id'], max(0, $restam));
            }
        }
        $this->executar('UPDATE cadastro_lotes SET total = total + ? WHERE id = ?', [$quantidade, $lote['id']]);
        if ($lote['capacidade'] !== null && $total + $quantidade >= (int)$lote['capacidade']) {
            $this->executar("UPDATE cadastro_lotes SET status = 'fechado', fechado_em = NOW(), fechado_por = ?, fechamento_tipo = 'automatico' WHERE id = ?", [$responsavelId, $lote['id']]);
            $this->eventoLote((int)$lote['id'], null, 'lote_fechado', $nome . ' completo (' . (int)$lote['capacidade'] . ' exemplares): fechado automaticamente — aguardando carimbagem', $responsavelId,
                ['tipo' => 'automatico', 'total' => $total + $quantidade]);
            $this->loteFechou = true;
        }
        return [(int)$lote['id'], $total, true];
    }

    /** Linha do histórico permanente do lote (dentro da transação de quem chama). */
    public function eventoLote(int $loteId, ?int $exemplarId, string $tipo, string $descricao, ?int $administradorId, array $detalhes = [], ?string $chave = null): void
    {
        $this->executar('INSERT INTO lote_eventos (lote_id, exemplar_id, tipo, descricao, detalhes, chave, administrador_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $loteId, $exemplarId, $tipo, mb_substr($descricao, 0, 500), $detalhes ? json_encode($detalhes, JSON_UNESCAPED_UNICODE) : null, $chave, $administradorId,
        ]);
    }

    /** "001". */
    public static function numeroLote(int|string|null $numero): string
    {
        return str_pad((string)(int)$numero, 3, '0', STR_PAD_LEFT);
    }

    public const STATUS_LOTE = [
        'aberto' => 'Em cadastro',
        'fechado' => 'Lote fechado — Aguardando carimbagem',
        'em_carimbagem' => 'Em carimbagem',
        'aguardando_organizacao' => 'Aguardando organização nas estantes',
        'encerrado' => 'Lote encerrado',
        'excluido' => 'Lote apagado', // migração 260: some das listas; o trabalho fica fora dos lotes
    ];

    public static function rotuloStatusLote(string $status): string
    {
        return self::STATUS_LOTE[$status] ?? $status;
    }

    /** Guarda a última prateleira usada por quem registrou ou moveu (sugestão do próximo registro). */
    private function lembrarLocal(int $responsavelId, ?int $localId): void
    {
        if ($localId !== null) {
            $this->executar('UPDATE administradores SET ultima_localizacao_id = ? WHERE id = ?', [$localId, $responsavelId]);
        }
    }

    /** Confere se a localização existe e está ativa (a prateleira, a estante e o setor dela). Vazio = sem localização. */
    public function localizacaoValida(mixed $id): ?int
    {
        if ($id === null || $id === '' || (int)$id === 0) {
            return null;
        }
        $local = $this->linha('SELECT l.id, l.ativa, l.estante_id, e.ativa AS estante_ativa, s.ativo AS setor_ativo
                               FROM localizacoes l LEFT JOIN estantes e ON e.id = l.estante_id LEFT JOIN setores s ON s.id = e.setor_id WHERE l.id = ?', [(int)$id]);
        if (!$local) {
            throw new AcervoException('Localização não encontrada.');
        }
        if (!(int)$local['ativa']) {
            throw new AcervoException('Esta prateleira (localização) está desativada. Escolha outra ou reative-a em Organização Física.');
        }
        if ($local['estante_id'] !== null && (!(int)$local['estante_ativa'] || ($local['setor_ativo'] !== null && !(int)$local['setor_ativo']))) {
            throw new AcervoException('Esta estante (ou o setor dela) está desativada. Escolha outra prateleira ou reative-a em Organização Física.');
        }
        return (int)$local['id'];
    }

    /** Registra quem avaliou a conservação e quando ("Não avaliado" apaga a avaliação). Dentro de uma transação. */
    private function marcarAvaliacao(int $id, string $estado, int $responsavelId): void
    {
        if ($estado === self::NAO_AVALIADO) {
            $this->executar('UPDATE exemplares SET conservacao_avaliada_em = NULL, conservacao_avaliada_por = NULL WHERE id = ?', [$id]);
        } else {
            $this->executar('UPDATE exemplares SET conservacao_avaliada_em = NOW(), conservacao_avaliada_por = ? WHERE id = ?', [$responsavelId, $id]);
        }
    }

    public function movimentacao(int $exemplarId, string $tipo, string $descricao, ?int $responsavelId, ?int $inventarioId = null, array $detalhes = []): void
    {
        $this->executar('INSERT INTO movimentacoes (exemplar_id, inventario_id, operacao_id, tipo, descricao, detalhes, responsavel_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $exemplarId, $inventarioId, $this->operacaoId, $tipo, mb_substr($descricao, 0, 1000), $detalhes ? json_encode($detalhes, JSON_UNESCAPED_UNICODE) : null, $responsavelId,
        ]);
    }

    private function localTexto(?int $id): string
    {
        if ($id === null) {
            return 'sem localização';
        }
        $l = $this->linha('SELECT setor, estante, prateleira, complemento FROM localizacoes WHERE id = ?', [$id]);
        return $l ? self::localizacaoTexto($l) : 'localização nº ' . $id;
    }

    /** "Literatura · Estante E03 · Prateleira P02 · Complemento". */
    public static function localizacaoTexto(?array $l): string
    {
        if (!$l || ($l['setor'] ?? null) === null) {
            return 'Sem localização';
        }
        // Prateleiras da Organização Física sem setor guardam setor vazio.
        $partes = $l['setor'] !== '' ? [$l['setor']] : [];
        if (($l['estante'] ?? '') !== '') {
            $partes[] = 'Estante ' . $l['estante'];
        }
        if (($l['prateleira'] ?? '') !== '') {
            $partes[] = 'Prateleira ' . $l['prateleira'];
        }
        if (($l['complemento'] ?? '') !== '') {
            $partes[] = $l['complemento'];
        }
        return implode(' · ', $partes);
    }

    public static function rotuloSituacao(string $s): string
    {
        return [
            'disponivel' => 'Disponível', 'emprestado' => 'Emprestado', 'manutencao' => 'Em manutenção', 'extraviado' => 'Extraviado',
            'baixado' => 'Baixado', 'aguardando' => 'Fora de circulação', 'danificado' => 'Danificado',
        ][$s] ?? $s;
    }

    public static function rotuloConservacao(string $e): string
    {
        return ['nao_avaliado' => 'Não avaliado', 'excelente' => 'Excelente', 'bom' => 'Bom', 'regular' => 'Regular', 'ruim' => 'Ruim',
            'danificado' => 'Danificado', 'necessita_reparo' => 'Necessita reparo'][$e] ?? $e;
    }
}
