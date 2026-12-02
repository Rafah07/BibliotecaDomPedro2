# Finalizar o lote antes de atingir a quantidade prevista

Às vezes a estante tem menos livros do que o previsto quando o lote foi criado. Nesse caso, o
administrador pode terminar o lote com os livros que já foram registrados.

## Onde fica

Atalho: na lista de lotes do inventário (Inventário → Lotes), logo abaixo do nome do lote, clique em
**Finalizar lote** (ou **Apagar lote**). No topo da página do lote também há o botão **Finalizar lote**.

O botão fica na **Visão geral** do lote, no quadro **Concluir ou finalizar o lote** →
**Finalizar o lote agora** → botão **Finalizar com N livro(s)** (o motivo é opcional).

O botão aparece enquanto o lote não foi concluído e já tem pelo menos um livro registrado. Um lote
sem nenhum livro não é finalizado: para desistir dele, use **Apagar lote**.

## O que acontece

- A quantidade final do lote passa a ser o número de livros já registrados pelo Grupo 1. A
  quantidade prevista inicial continua guardada e aparece no resumo da conclusão.
- Não entram mais livros no levantamento desse lote.
- Nada é apagado. Os livros que já estão no lote continuam nas etapas (revisão, cadastro,
  carimbação e estante) normalmente.
- O lote do inventário acompanha: a capacidade passa a ser a mesma, e ele fecha para novos
  cadastros assim que todos os livros registrados tiverem código BDP.
- Se todos os livros já passaram por todas as etapas, o lote é **concluído na hora**. Senão, a
  mensagem diz o que falta; quando terminar, clique em **Concluir lote**.
- O histórico das equipes guarda quem finalizou, a quantidade prevista e a final, e o motivo.

Sem migração de banco. Código: `Reorganizacao::finalizarAntes` e `admin/lote.php` (ação
`finalizar_antes`) do módulo. Teste: `php modulos/reorganizacao/tests/finalizar-lote-teste.php`.

Lotes gerenciados sem equipes já tinham **Fechar lote antecipadamente** na página do lote.
