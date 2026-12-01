# Administrador com as funções das equipes

O administrador faz o trabalho das **quatro equipes de organização** pelo próprio painel, sem sair da
conta, sem entrar na Central de Equipes, sem criar conta de colaborador, sem mudar de perfil e sem
ser atribuído a uma equipe ou a um lote.

## Onde

**Inventário → aba “Trabalhar nas etapas”** (`modulos/reorganizacao/admin/etapas.php`).

1. Escolha a **etapa**: G1 Levantamento · G2 Revisão e cadastro · G3 Carimbação · G4 Organização nas estantes
   (o número ao lado é o que espera nessa etapa no lote escolhido).
2. Escolha o **lote**: qualquer lote das equipes ainda não concluído, ou **Fora dos lotes**.
3. Trabalhe. A etapa e o lote ficam lembrados na sessão do painel, então dá para alternar livremente.

| Etapa | Num lote | Fora dos lotes |
|---|---|---|
| G1 Levantamento | A mesma tela do Grupo 1 (Novo registro, salvamento automático, Confirmar e avançar, Encaminhar) | Cadastrar livro · Detalhes do livro → Registrar exemplar · Conferência do inventário |
| G2 Revisão e cadastro | A revisão do lote (aba G2 do lote) | Qualidade do acervo · Revisão de CDD · Registrar exemplar (código gerado ou do carimbo) |
| G3 Carimbação | A mesma planilha do Grupo 3 (Carimbado, Encaminhar ao Grupo 4) | Planilha de Códigos BDP · Exemplares |
| G4 Organização | A mesma lista do Grupo 4 (Colocado na estante, prateleira, Desfazer, conferir pelo código) | Movimentação em lote · Organização Física · Detalhes do exemplar |

Atalhos no topo: **Visão geral do lote (concluir)**, **Pendências do lote** e **Histórico do lote**.

## Como funciona (sem sistema paralelo)

- As telas são os **mesmos arquivos** dos participantes (`includes/equipe-grupo1.php`, `equipe-grupo3.php`,
  `equipe-grupo4.php`, `assets/equipe.js`, `assets/registro.js`).
- As ações são **uma lista só** (`includes/equipe-acoes.php`), usada pela Central de Equipes
  (`equipe/api.php`, sessão temporária) e pelo painel (`admin/etapas-api.php`, login e CSRF do painel).
- Os serviços (`Levantamento`, `Etapas`) recebem um **ator**: a sessão do participante ou o
  administrador (`Reorganizacao::atorAdministrador`), com `id = null`, `administrador_id` e o nome
  “Fulano (administrador)”.

## Regras

- **Participantes**: nada muda. Continuam presos à equipe escolhida e aos lotes atribuídos (`exigirAcesso`).
- **Administrador**: qualquer lote das equipes que **não esteja concluído**; pode trabalhar mesmo com o lote
  ou a etapa **pausados para as equipes** (a pausa é ferramenta dele). Lote concluído é só consulta
  (reabra na Visão geral do lote).
- Validações iguais: capacidade do lote, campos obrigatórios, versão do registro (conflito), código BDP,
  livro já carimbado/colocado, exemplar com outra pessoa (a reserva de um participante é respeitada; o
  administrador não precisa reservar).
- G2 continua com a regra do lote: aprovar e cadastrar ficam com o responsável e os administradores
  autorizados (aba Participantes do lote).
- **Progresso em tempo real**: as ações gravam nas mesmas tabelas (`reorg_registros`,
  `reorg_registro_exemplares`) e no exemplar permanente, então os contadores do lote mudam na hora.
- **Histórico**: `reorg_historico.administrador_id` + nome “(administrador)”; nos registros,
  `atualizado_admin_id`/`editando_admin_id`; nas movimentações do exemplar, o próprio administrador como
  responsável.

## Migração

Nenhuma. Não há mudança de esquema nem de dados.

## Teste

`php modulos/reorganizacao/tests/administrador-etapas-teste.php` (48 verificações).
