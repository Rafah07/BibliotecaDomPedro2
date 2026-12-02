-- =========================================================
-- 260 · Apagar um lote já iniciado — MySQL 8.0+ / MariaDB 10.4+
-- Biblioteca Dom Pedro II
--
-- O administrador pode apagar um lote que já começou (em cadastro, fechado, em carimbagem ou
-- aguardando organização). "Apagar" tira o lote de todas as listas e do trabalho, mas NÃO perde nada:
--
--   * o lote continua no banco com status 'excluido' (quem apagou, quando e o motivo), e o histórico
--     dele (lote_eventos) e as versões da Planilha BDP continuam guardados;
--   * os exemplares que já tinham código BDP continuam no acervo como estavam (código, carimbo,
--     estante, obra) e passam a ficar "fora dos lotes" (lote_id e lote_ordem vazios). Para cada um, o
--     histórico do lote guarda de qual lote e em que ordem ele estava.
--
--   cadastro_lotes.status            ganha 'excluido' (Apagado)
--   cadastro_lotes.excluido_em / excluido_por / exclusao_motivo
--
-- Gatilhos: o lote e a ordem de um exemplar continuam sem mudar, exceto quando o próprio lote está
-- sendo apagado (@bdp_excluir_lote = id do lote, só dentro de LoteService::excluir). Um lote apagado
-- não volta a nenhuma etapa; um lote encerrado continua sem poder ser apagado.
--
-- Só acrescenta: nenhum lote, exemplar ou código BDP existente muda ao aplicar.
-- Aplicar com: php database/migrar.php (a cópia de segurança é feita antes).
-- =========================================================

ALTER TABLE cadastro_lotes
    MODIFY COLUMN status ENUM('aberto', 'fechado', 'em_carimbagem', 'aguardando_organizacao', 'encerrado', 'excluido') NOT NULL DEFAULT 'aberto',
    ADD COLUMN excluido_em     DATETIME NULL,
    ADD COLUMN excluido_por    BIGINT NULL,
    ADD COLUMN exclusao_motivo VARCHAR(500) NULL,
    ADD CONSTRAINT fk_lotes_excluido_por FOREIGN KEY (excluido_por) REFERENCES administradores (id);

DROP TRIGGER IF EXISTS cadastro_lotes_preservar;

CREATE TRIGGER cadastro_lotes_preservar
BEFORE UPDATE ON cadastro_lotes
FOR EACH ROW
BEGIN
    IF NEW.numero <> OLD.numero THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O número de um lote não muda.';
    END IF;
    IF OLD.encerrado_em IS NOT NULL AND NOT (NEW.encerrado_em <=> OLD.encerrado_em AND NEW.encerrado_por <=> OLD.encerrado_por) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O encerramento de um lote não é apagado nem alterado.';
    END IF;
    IF OLD.status = 'encerrado' AND NEW.status <> 'encerrado' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Um lote encerrado não volta para etapas anteriores. Registre uma correção administrativa.';
    END IF;
    IF OLD.status = 'excluido' AND NEW.status <> 'excluido' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Um lote apagado não volta a nenhuma etapa.';
    END IF;
    IF OLD.excluido_em IS NOT NULL AND NOT (NEW.excluido_em <=> OLD.excluido_em AND NEW.excluido_por <=> OLD.excluido_por) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O registro de quem apagou o lote não é alterado.';
    END IF;
END;

DROP TRIGGER IF EXISTS exemplares_preservar_identidade;

CREATE TRIGGER exemplares_preservar_identidade
BEFORE UPDATE ON exemplares
FOR EACH ROW
BEGIN
    IF NEW.codigo_individual <> OLD.codigo_individual THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O código de um exemplar não pode ser alterado.';
    END IF;
    IF NEW.livro_id <> OLD.livro_id AND NOT (@bdp_corrigir_obra_exemplar <=> OLD.id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O livro de um exemplar não pode ser trocado. Use "Corrigir a obra associada" na comparação com a planilha.';
    END IF;
    IF OLD.situacao = 'baixado' AND NEW.situacao <> 'baixado' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Exemplares baixados não voltam ao acervo. O código não é reaproveitado.';
    END IF;
    IF ((OLD.lote_id IS NOT NULL AND NOT (NEW.lote_id <=> OLD.lote_id)) OR (OLD.lote_ordem IS NOT NULL AND NOT (NEW.lote_ordem <=> OLD.lote_ordem)))
       AND NOT (@bdp_excluir_lote <=> OLD.lote_id AND NEW.lote_id IS NULL AND NEW.lote_ordem IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O lote e a ordem de cadastramento de um exemplar não mudam.';
    END IF;
END;
