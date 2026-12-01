# Administrador fora dos lotes

O lote é **opcional** para o administrador. O inventário (lotes e equipes) é uma ferramenta de
organização coletiva e temporária; a biblioteca funciona normalmente sem nenhum lote ativo.

## O que muda

| Antes | Agora |
|---|---|
| Depois do primeiro lote gerenciado, ninguém registrava exemplar sem lote ativo. | Sem lote ativo, o registro é feito **fora dos lotes** (`exemplares.lote_id` vazio). |
| Sem lote gerenciado, o primeiro registro abria sozinho um "lote automático". | Nenhum lote é criado para isso. O lote pessoal só existe se a pessoa clicar em **Abrir lote** (Planilha BDP), enquanto não houver lote gerenciado. |
| Código já escrito no carimbo só podia ser informado na conferência do inventário. | **Registrar exemplar** (área de Exemplares) tem "O livro já tem código BDP no carimbo". |
| Carimbo ou estante confirmados pelo painel não apareciam nas etapas das equipes. | Refletem sozinhos no andamento do lote das equipes (Grupo 3 e Grupo 4). |

## Onde o administrador trabalha (sem passar pelo Inventário)

- **Acervo → Cadastrar livro / Editar livro**: obra nova, dados bibliográficos, "Salvar e marcar dados como verificados".
- **Detalhes do livro → Registrar exemplar / Registrar vários exemplares**: um ou vários exemplares, código gerado
  pelo servidor ou o código do carimbo. Quadro **Lote (opcional)**: escolher um lote seu ou **Fora dos lotes (sem lote)**.
- **Exemplares → Planilha de Códigos BDP**: marcar como carimbado.
- **Organização Física → Movimentação em lote**, **Detalhes do exemplar → Transferir de localização**: estante definitiva
  (é o "Colocado na estante").
- **Acervo → Qualidade do acervo**, **Ocorrências**, **Ações recentes (desfazer)**: pendências e inconsistências.
- **Importar Excel**: importação e revisão dos registros importados.
- **Empréstimos / Devoluções**: não dependem de lote.

Na **Conferência do inventário**, quem tem lote ativo vê **Trabalhar fora dos lotes**.

## Regras que continuam iguais

- Mesmo banco e mesmas validações: sequência BDP travada, código único (o índice único é a última barreira),
  reserva de código por pessoa e formulário, obra arquivada recusada, exemplar emprestado protegido.
- Com lote ativo, as vagas do lote são respeitadas (nunca divide entre lotes sozinho).
- Histórico: cada registro grava a ação administrativa com o administrador, o lote (`lote_id`) e
  `fora_dos_lotes`; trocar para "Fora dos lotes" grava `lote.fora`. O histórico das equipes (`reorg_historico`)
  identifica o administrador (`administrador_id`) quando ele carimba ou guarda um exemplar do lote.
- Colaboradores temporários (Central de Equipes) continuam presos à equipe escolhida e aos lotes atribuídos.
- Nenhum lote fictício é criado.

## Reflexo no lote das equipes

`ExemplarService::aoAlterar` avisa, dentro da mesma transação, quando o painel confirma um carimbo,
desfaz um carimbo ou muda a localização. O painel repassa como o evento `exemplar.alterado`
(`admin/includes/inventario-integracao.php`), e o módulo de reorganização (`Etapas::refletirPainel`):

- **carimbado** → o exemplar sai da lista do Grupo 3 ("carimbado por NOME (administrador)");
- **carimbo desfeito** → volta para o Grupo 3, se ainda não foi encaminhado ao Grupo 4;
- **estante definida** → "Colocado na estante" no Grupo 4 (com a conferência junto, se faltava);
- **voltou para a triagem** → o "Colocado na estante" é desfeito.

O que a equipe já marcou nunca é sobrescrito. Os lotes permanentes (`cadastro_lotes`) já contavam pelos
próprios exemplares, então o progresso deles muda sozinho.

## Migração

Nenhuma. Não há mudança de esquema nem de dados.

## Teste

`php modulos/reorganizacao/tests/administrador-fora-dos-lotes-teste.php` (43 verificações).
