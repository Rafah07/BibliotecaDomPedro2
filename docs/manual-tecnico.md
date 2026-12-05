# Manual técnico — Biblioteca Dom Pedro II

Para quem for manter o sistema depois da entrega à escola. Complementa o [README](../README.md),
[publicacao-hostinger.md](publicacao-hostinger.md), [backup-recuperacao.md](backup-recuperacao.md) e
[testes.md](testes.md). **Nenhuma senha, token ou credencial real aparece aqui**: elas ficam só no `.env`
do servidor e com a direção da escola.

## 1. Visão geral

- PHP 8.2+ sem framework, MySQL 8.0+ ou MariaDB 10.4+ (`utf8mb4`, collation `utf8mb4_unicode_ci`).
- Site público (`index.php`, `biblioteca_php/`) sem login; painel em `admin/` com login.
- Classes em `src/` (namespace `Biblioteca\`): `Repositories/` (SQL), `Services/` (regras), `Support/`.
- Configuração no `.env` (modelo em `.env.example`), lido por `config/app.php`. Valores editáveis no painel
  ficam em `configuracoes_sistema` e valem mais que o `.env`.

## 2. Modelo do acervo (desde a migração 270)

| Conceito | Onde fica | Observação |
| --- | --- | --- |
| Obra | `livros` (+ `livro_autores`, `autores`, `categorias`) | Registro bibliográfico. Campos em maiúsculas, padronizados no servidor. |
| Conferência da obra | `livros.dados_verificados_em/por` | Uma confirmação só. Histórico em `livro_verificacoes` (antes/depois, ações `verificado`, `alterado`, `verificacao_retirada`, `cadastrada`, `restaurada`). |
| Não localizada | `livros.nao_localizada_em/por/obs` | Tira do catálogo. Nunca mexe em exemplares nem empréstimos. |
| Oculta do catálogo | `livros.oculto_catalogo`, `oculto_em/por/motivo` | Independente da localização. |
| Arquivada | `livros.arquivado_em/por/motivo` | Reversível; bloqueado com empréstimo aberto. |
| Exemplar | `exemplares` | Livro físico. `codigo_individual` único (BDP-000000). Arquivamento reversível (`arquivado_em/por/motivo`); baixa continua definitiva. |
| Sequência BDP | `exemplar_codigo_seq` | Lida com `SELECT … FOR UPDATE`: dois cadastros simultâneos nunca recebem o mesmo número. Nunca volta. |
| Carimbo e estante | `exemplares.carimbo_status`, `localizacao_id` | Só acompanhamento: não seguram mais o empréstimo. |
| Quantidade antiga das planilhas | `registros_legados.quantidade_informada` | Guardada como histórico; **não entra em nenhum cálculo**. |

Disponibilidade no catálogo (`CatalogoService::disponibilidade`): `disponivel` (n exemplares disponíveis),
`consultar` (nenhum exemplar), `emprestado` (nenhum disponível e algum emprestado), `indisponivel` (demais).

### O que saiu e o que ficou no banco

Equipes, lotes, inventários, vistorias, coleta por link, Planilha BDP e reorganização **saíram das telas**.
As páginas antigas (`lotes.php`, `inventario*.php`, `coleta.php`, `planilha-bdp*.php`, `duvidas.php`…)
redirecionam (303) para o Acervo via `admin/includes/pagina-removida.php`. As **tabelas** (`cadastro_lotes`,
`lote_eventos`, `inventarios`, `inventario_conferencias`, `reorg_*`, `formulario_rascunhos`…) continuam no
banco como histórico e não são mais gravadas. Os endpoints `admin/api/inventario/*` e
`admin/api/rascunhos/*` continuam no código, mas nenhuma tela os chama (candidatos a remoção futura).

## 3. Permissões

`admin/includes/auth.php`:

- **Administrador**: todas as permissões.
- **Bibliotecária (operacional)**: tudo menos `AUTH_SO_ADMINISTRADOR` = `usuarios.gerenciar`,
  `configuracoes.editar`, `sistema.manutencao` (contas, alteração de configurações, backup e diagnóstico).
  Configurações abrem só para leitura.

Toda página confere a permissão no servidor; formulários exigem CSRF; ações que mudam dados aceitam só POST.

## 4. Migrações

- Arquivos `database/migrations/NNN_nome.sql`, aplicados em ordem por `php database/migrar.php`.
- `migrar.php` faz **backup automático** em `storage/backups/` antes de aplicar (use `--sem-backup` só se
  já tiver uma cópia), registra cada comando e **retoma** uma migração interrompida sem repetir o que já foi
  feito. `--status` lista; `--verificar` só confere.
- Nunca edite uma migração já aplicada: crie outra.
- A **270** (`270_gestao_definitiva_acervo.sql`) só acrescenta colunas, libera exemplares retidos apenas pelo
  preparo antigo (com linha em `movimentacoes`), tira `lote_ativo_id` dos administradores, marca como
  conferidas as obras cadastradas à mão que não vieram de planilha e refaz a view `livros_resumo` sem a
  quantidade antiga. Não apaga dados nem muda códigos BDP. Rodar de novo não muda nada.

## 5. Atualizar a Hostinger

A Hostinger puxa o código do GitHub (`Rafah07/BibliotecaDomPedro2`, branch `main`) sozinha depois do merge.
O banco **não** é atualizado sozinho:

1. Confirme que o código novo chegou (abra o painel e veja se o menu mudou).
2. Gere uma cópia de segurança (Configurações → Backup e manutenção) ou confie no backup automático do
   `migrar.php` — ele grava em `storage/backups/`, pasta bloqueada para a web.
3. Rode a migração:
   - com SSH: `cd ~/public_html && php database/migrar.php --verificar && php database/migrar.php`;
   - sem SSH: crie no hPanel (Avançado → Cron Jobs) uma tarefa única com
     `cd /home/USUARIO/public_html && php database/migrar.php >> storage/logs/migrar.log 2>&1`, espere ela
     rodar, confira o log e **apague a tarefa**.
4. Confira: Configurações → Diagnóstico do sistema mostra a versão do banco (última migração: 270).

## 6. Backup e reversão

- Backup: [backup-recuperacao.md](backup-recuperacao.md). Os arquivos ficam em `storage/backups/` (bloqueado
  por `.htaccess`) e devem ser copiados para fora do servidor.
- Reverter **o código**: o estado anterior à reformulação está no branch
  `backup-antes-reformulacao-2026-12-05` no GitHub. Reverter o merge na `main` faz a Hostinger puxar o
  código antigo.
- Reverter **o banco**: a 270 só acrescenta colunas, então o código antigo funciona com o banco novo. Só
  se for indispensável voltar o banco, restaure o backup feito antes da migração **num banco novo**, confira
  e só então troque o `DB_NAME` no `.env` (passo a passo em backup-recuperacao.md).

## 7. Testes

`php admin/tests/<nome>-teste.php`. Cada teste cria um banco temporário `bdp_teste_*`, aplica as migrações,
usa só dados fictícios e apaga o banco no final; o banco do `.env` nunca é usado. O teste da entrega é
`reformulacao-teste.php` (33 cenários). Detalhes em [testes.md](testes.md).

## 8. Regras para quem mantém o código

- Includes com `__DIR__`; links com `url()`, `asset()` e `admin_url()`.
- Saída sempre escapada com `e()`; SQL sempre preparado; SQL nos Repositories/Services.
- Depois de mudar CSS do painel, rode `php ferramentas/gerar-tema-escuro.php` (modo escuro).
- A Central de Ajuda fica em `admin/includes/ajuda/`; o `ajuda-teste.php` confere que cada tutorial cita
  textos que existem nas páginas.
