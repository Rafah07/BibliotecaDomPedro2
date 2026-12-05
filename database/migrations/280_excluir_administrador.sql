-- =========================================================
-- 280 · Excluir administrador — MySQL 8.0+ / MariaDB 10.4+
-- Biblioteca Dom Pedro II
--
-- Uma conta de administrador pode ser EXCLUÍDA pelo painel. A linha continua na tabela porque o
-- histórico (empréstimos, conferências, cadastros, ações) aponta para ela e mostra o nome de quem
-- fez cada coisa. A conta excluída:
--   · some da lista de administradores e não entra mais no painel (ativo = 0, senha apagada);
--   · libera o e-mail para uma conta nova (o e-mail vira excluido-ID@conta-excluida.invalid);
--   · guarda quem excluiu e quando.
-- Só acrescenta colunas. Aplicar com: php database/migrar.php
-- =========================================================

ALTER TABLE administradores
    ADD COLUMN excluido_em  DATETIME NULL AFTER ativo,
    ADD COLUMN excluido_por BIGINT NULL AFTER excluido_em;
