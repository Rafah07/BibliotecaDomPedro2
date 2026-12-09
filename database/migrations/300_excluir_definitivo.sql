-- =========================================================
-- 300 · Excluir de vez um exemplar ou uma obra cadastrados por engano — MySQL 8.0+ / MariaDB 10.4+
-- Biblioteca Dom Pedro II
--
-- Até aqui o painel só arquivava. Agora a bibliotecária também pode EXCLUIR DE VEZ um registro feito
-- por engano (ex.: o mesmo exemplar cadastrado duas vezes, uma obra criada em duplicidade).
--
-- A exclusão só é permitida quando não apaga história de verdade. Quem decide é
-- ExclusaoAcervoService (src/Services), que recusa, com o motivo, quando o registro tem:
--   * empréstimos (mesmo já devolvidos), baixa, ocorrências ou inventários;
--   * vínculo com a planilha importada ou com o antigo levantamento (lotes, coleta, reorganização).
-- Nesses casos continua valendo o "Arquivar".
--
-- Os gatilhos abaixo continuam impedindo qualquer exclusão, EXCETO a do registro que está sendo
-- excluído dentro do serviço (variáveis de sessão @bdp_excluir_exemplar = id do exemplar e
-- @bdp_excluir_obra = id da obra, definidas e limpas só dentro de ExclusaoAcervoService). Junto com o
-- exemplar vai só o histórico dele mesmo (movimentações); junto com a obra vão os autores/categorias
-- ligados, o histórico de alterações dos dados e a classificação CDD daquela obra.
--
-- Só troca gatilhos: nenhum dado existente muda ao aplicar. Idempotente.
-- Aplicar com: php database/migrar.php (a cópia de segurança é feita antes).
-- =========================================================

DROP TRIGGER IF EXISTS exemplares_sem_exclusao;

CREATE TRIGGER exemplares_sem_exclusao
BEFORE DELETE ON exemplares
FOR EACH ROW
BEGIN
    IF NOT (@bdp_excluir_exemplar <=> OLD.id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Exemplares só são excluídos pelo botão "Excluir de vez" do painel. Para tirar de circulação, arquive ou registre a baixa.';
    END IF;
END;

DROP TRIGGER IF EXISTS movimentacoes_sem_exclusao;

CREATE TRIGGER movimentacoes_sem_exclusao
BEFORE DELETE ON movimentacoes
FOR EACH ROW
BEGIN
    IF NOT (@bdp_excluir_exemplar <=> OLD.exemplar_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O histórico dos exemplares não pode ser excluído.';
    END IF;
END;

DROP TRIGGER IF EXISTS livro_verificacoes_sem_exclusao;

CREATE TRIGGER livro_verificacoes_sem_exclusao
BEFORE DELETE ON livro_verificacoes
FOR EACH ROW
BEGIN
    IF NOT (@bdp_excluir_obra <=> OLD.livro_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O histórico de verificação das obras não é apagado.';
    END IF;
END;

DROP TRIGGER IF EXISTS classificacoes_cdd_impedir_exclusao;

CREATE TRIGGER classificacoes_cdd_impedir_exclusao
BEFORE DELETE ON classificacoes_cdd
FOR EACH ROW
BEGIN
    IF NOT (@bdp_excluir_obra <=> OLD.livro_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Classificações não podem ser excluídas.';
    END IF;
END;

DROP TRIGGER IF EXISTS cdd_historico_impedir_exclusao;

CREATE TRIGGER cdd_historico_impedir_exclusao
BEFORE DELETE ON classificacoes_cdd_historico
FOR EACH ROW
BEGIN
    IF NOT (@bdp_excluir_obra <=> OLD.livro_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'O histórico de classificação não pode ser excluído.';
    END IF;
END;
