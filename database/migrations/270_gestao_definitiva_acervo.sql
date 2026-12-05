-- =========================================================
-- 270 · Gestão definitiva do acervo (entrega à escola) — MySQL 8.0+ / MariaDB 10.4+
-- Biblioteca Dom Pedro II
--
-- O sistema deixa de depender da reorganização coletiva (equipes, lotes, inventários, vistorias) e
-- passa a ser a ferramenta permanente da bibliotecária. Esta migração só ACRESCENTA colunas e
-- ajusta situações que dependiam do processo antigo. Nada é apagado:
--
--  1. Obras (livros): quatro informações SEPARADAS, cada uma com quem e quando:
--       · conferência bibliográfica  → continua em dados_verificados_em/por (já existia);
--       · localização física          → nao_localizada_em/por/obs (obra não encontrada na biblioteca);
--       · visibilidade no catálogo    → oculto_catalogo, oculto_em/por/motivo;
--       · arquivamento                → arquivado_em (já existia) + arquivado_por/motivo.
--     cadastrado_por guarda quem cadastrou a obra pelo painel.
--  2. Exemplares: arquivamento reversível (arquivado_em/por/motivo). A baixa continua definitiva.
--  3. Histórico da obra (livro_verificacoes): novas ações "cadastrada" e "restaurada"
--     (recuperação de informações bibliográficas anteriores).
--  4. Exemplares retidos SOMENTE pelo antigo preparo (carimbo/estante obrigatórios) passam a
--     "Disponível". Cada um ganha uma linha no histórico explicando a mudança. Não muda exemplar
--     emprestado, em manutenção, danificado, extraviado, baixado, nem com ocorrência que bloqueia o
--     empréstimo. Códigos BDP, carimbos e localizações ficam exatamente como estão.
--  5. Ninguém fica mais "dentro" de um lote: administradores.lote_ativo_id volta a vazio. Os lotes,
--     eventos, inventários e registros das equipes continuam no banco como histórico.
--  6. Obras cadastradas manualmente por um administrador (origem "manual") que ainda não estavam
--     conferidas passam a "Conferida": quem cadastrou digitou e conferiu os dados. As obras
--     importadas das planilhas continuam como estavam (não conferidas, se ninguém as conferiu).
--
-- As quantidades das planilhas antigas (registros_legados.quantidade_informada) continuam guardadas
-- como registro histórico, mas o sistema não as usa mais em nenhum cálculo.
--
-- Incremental e seguro: pode ser aplicada no banco em produção. Faça o backup antes
-- (o migrar.php faz um automaticamente). Aplicar com: php database/migrar.php
-- =========================================================

-- ---------------------------------------------------------
-- 1. Obras: situações separadas
-- ---------------------------------------------------------
ALTER TABLE livros
    ADD COLUMN cadastrado_por     BIGINT NULL AFTER origem_cadastro,
    ADD COLUMN oculto_catalogo    TINYINT(1) NOT NULL DEFAULT 0 AFTER arquivado_em,
    ADD COLUMN oculto_em          DATETIME NULL AFTER oculto_catalogo,
    ADD COLUMN oculto_por         BIGINT NULL AFTER oculto_em,
    ADD COLUMN oculto_motivo      VARCHAR(500) NULL AFTER oculto_por,
    ADD COLUMN nao_localizada_em  DATETIME NULL AFTER oculto_motivo,
    ADD COLUMN nao_localizada_por BIGINT NULL AFTER nao_localizada_em,
    ADD COLUMN nao_localizada_obs VARCHAR(500) NULL AFTER nao_localizada_por,
    ADD COLUMN arquivado_por      BIGINT NULL AFTER nao_localizada_obs,
    ADD COLUMN arquivado_motivo   VARCHAR(500) NULL AFTER arquivado_por,
    ADD KEY livros_visibilidade_idx (arquivado_em, oculto_catalogo, nao_localizada_em),
    ADD KEY livros_nao_localizada_idx (nao_localizada_em),
    ADD CONSTRAINT fk_livros_cadastrado_por FOREIGN KEY (cadastrado_por) REFERENCES administradores (id),
    ADD CONSTRAINT fk_livros_oculto_por FOREIGN KEY (oculto_por) REFERENCES administradores (id),
    ADD CONSTRAINT fk_livros_nao_localizada_por FOREIGN KEY (nao_localizada_por) REFERENCES administradores (id),
    ADD CONSTRAINT fk_livros_arquivado_por FOREIGN KEY (arquivado_por) REFERENCES administradores (id);

-- ---------------------------------------------------------
-- 2. Exemplares: arquivamento reversível
-- ---------------------------------------------------------
ALTER TABLE exemplares
    ADD COLUMN arquivado_em     DATETIME NULL AFTER baixa_observacao,
    ADD COLUMN arquivado_por    BIGINT NULL AFTER arquivado_em,
    ADD COLUMN arquivado_motivo VARCHAR(500) NULL AFTER arquivado_por,
    ADD KEY exemplares_arquivado_idx (arquivado_em),
    ADD CONSTRAINT fk_exemplares_arquivado_por FOREIGN KEY (arquivado_por) REFERENCES administradores (id);

-- O histórico do exemplar ganha os tipos "arquivamento" e "restauracao".
ALTER TABLE movimentacoes
    MODIFY tipo ENUM('cadastro', 'emprestimo', 'devolucao', 'manutencao', 'localizacao', 'inventario', 'extravio', 'baixa', 'renovacao',
                     'conservacao', 'situacao', 'carimbo', 'ocorrencia', 'obra', 'arquivamento', 'restauracao') NOT NULL;

-- ---------------------------------------------------------
-- 3. Histórico da obra: cadastro e restauração de dados anteriores
-- ---------------------------------------------------------
ALTER TABLE livro_verificacoes
    MODIFY acao ENUM('verificado', 'alterado', 'verificacao_retirada', 'cadastrada', 'restaurada') NOT NULL;

-- ---------------------------------------------------------
-- 4. Exemplares retidos só pelo antigo preparo → Disponível
-- ---------------------------------------------------------
INSERT INTO movimentacoes (exemplar_id, tipo, descricao, detalhes)
SELECT e.id, 'situacao',
       'Situação: Aguardando liberação → Disponível · o carimbo e a estante deixaram de ser obrigatórios para emprestar (atualização do sistema, migração 270)',
       JSON_OBJECT('de', 'aguardando', 'para', 'disponivel', 'liberacao', TRUE, 'migracao', 270)
FROM exemplares e
WHERE e.situacao = 'aguardando' AND e.liberacao_pendente = 1
  AND NOT EXISTS (SELECT 1 FROM emprestimos m WHERE m.exemplar_id = e.id AND m.data_devolucao IS NULL)
  AND NOT EXISTS (SELECT 1 FROM exemplar_ocorrencias o WHERE o.exemplar_id = e.id AND o.status = 'aberta' AND o.bloqueia_emprestimo = 1);

UPDATE exemplares e
SET e.situacao = 'disponivel', e.liberacao_pendente = 0
WHERE e.situacao = 'aguardando' AND e.liberacao_pendente = 1
  AND NOT EXISTS (SELECT 1 FROM emprestimos m WHERE m.exemplar_id = e.id AND m.data_devolucao IS NULL)
  AND NOT EXISTS (SELECT 1 FROM exemplar_ocorrencias o WHERE o.exemplar_id = e.id AND o.status = 'aberta' AND o.bloqueia_emprestimo = 1);

-- Exemplares que continuam com liberacao_pendente (ocorrência aberta): a marca do preparo não vale mais.
UPDATE exemplares SET liberacao_pendente = 0 WHERE liberacao_pendente = 1;

-- ---------------------------------------------------------
-- 5. Ninguém trabalha mais dentro de um lote
-- ---------------------------------------------------------
UPDATE administradores SET lote_ativo_id = NULL WHERE lote_ativo_id IS NOT NULL;

-- ---------------------------------------------------------
-- 6. Obras cadastradas manualmente pelo painel → Conferida
-- ---------------------------------------------------------
INSERT INTO livro_verificacoes (livro_id, acao, status_anterior, status_novo, alteracoes, origem, administrador_id)
SELECT l.id, 'verificado', 'nao_verificado', 'verificado', NULL, 'migracao_270', NULL
FROM livros l
WHERE l.origem_cadastro = 'manual' AND l.dados_verificados_em IS NULL AND l.arquivado_em IS NULL
  AND NOT EXISTS (SELECT 1 FROM registros_legados r WHERE r.livro_id = l.id);

UPDATE livros l
SET l.dados_verificados_em = l.criado_em
WHERE l.origem_cadastro = 'manual' AND l.dados_verificados_em IS NULL AND l.arquivado_em IS NULL
  AND NOT EXISTS (SELECT 1 FROM registros_legados r WHERE r.livro_id = l.id);

-- ---------------------------------------------------------
-- 7. Resumo sem a quantidade das planilhas antigas
-- ---------------------------------------------------------
CREATE OR REPLACE VIEW livros_resumo AS
SELECT l.id, l.titulo, l.status_validacao,
       COUNT(e.id) AS total_exemplares,
       COALESCE(SUM(e.situacao = 'disponivel'), 0) AS disponiveis,
       COALESCE(SUM(e.situacao = 'emprestado'), 0) AS emprestados,
       COALESCE(SUM(e.situacao = 'manutencao'), 0) AS em_manutencao
FROM livros l
LEFT JOIN exemplares e ON e.livro_id = l.id AND e.arquivado_em IS NULL AND e.situacao NOT IN ('baixado', 'extraviado')
WHERE l.arquivado_em IS NULL
GROUP BY l.id, l.titulo, l.status_validacao;
