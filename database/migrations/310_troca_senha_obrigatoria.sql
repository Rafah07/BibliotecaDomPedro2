-- =========================================================
-- 310 · Troca de senha obrigatória no próximo acesso e conta protegida — MySQL 8.0+ / MariaDB 10.4+
-- Biblioteca Dom Pedro II
--
-- Quem esquece a senha (ou o e-mail) procura outro administrador. Ele acha a conta em
-- Administradores, redefine com uma SENHA PROVISÓRIA e a entrega pessoalmente. Com esta coluna marcada,
-- a pessoa entra com a provisória e o painel só abre depois que ela cria uma senha só dela
-- (página admin/trocar-senha.php). O mesmo vale para a senha inicial de uma conta nova.
-- Não existe envio de e-mail nem código de recuperação (decisão do projeto).
--
-- Só acrescenta duas colunas (0 para todas as contas existentes): nenhum dado muda.
-- Aplicar com: php database/migrar.php
-- =========================================================

ALTER TABLE administradores
    ADD COLUMN trocar_senha TINYINT(1) NOT NULL DEFAULT 0 AFTER senha_hash;

-- Conta PROTEGIDA: a conta da criadora do sistema, para apoio técnico (ex.: quando ninguém mais consegue
-- entrar). Não aparece em Administradores nem nos totais e não pode ser desativada nem excluída pelo
-- painel. Só é criada pela linha de comando (php database/criar-admin.php ... --protegida).
ALTER TABLE administradores
    ADD COLUMN protegida TINYINT(1) NOT NULL DEFAULT 0 AFTER trocar_senha;
