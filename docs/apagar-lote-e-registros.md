# Apagar um lote já iniciado e apagar registros em qualquer etapa

## Apagar lote (migração 260)

Página do lote → **Apagar este lote** (também pelo botão **Apagar lote** no topo do lote das equipes).
Só para administradores (`lotes.gerenciar`), em qualquer etapa antes do encerramento.

- Confirmação forte: digitar a identificação do lote (ex.: `Lote 003`) e confirmar a pergunta.
- O aviso mostra o que está ligado ao lote: exemplares (carimbados, com estante), participantes,
  links de equipe, dúvidas, versões da Planilha BDP e registros das equipes ainda sem código BDP.
- Nada do trabalho se perde: os exemplares continuam no acervo com o mesmo código BDP, carimbo,
  estante e obra, e passam a ficar **fora dos lotes**. O histórico do lote guarda de onde cada um saiu.
- O lote fica no banco com status `excluido` (quem apagou, quando e o motivo) e some das listas.
  Ele aparece no Histórico de Lotes só pelo filtro **Lote apagado**, para consulta.
- Equipes: o lote das equipes é encerrado e os participantes são avisados. Registros do levantamento
  que ainda não viraram exemplares ficam guardados como estavam (não são apagados nem cadastrados).
- Lote encerrado não pode ser apagado (continua preservado).

Sem a migração 260 aplicada, a página só avisa que é preciso aplicá-la (`php database/migrar.php`).

## Apagar registro do levantamento (sem migração)

Em qualquer lista do lote das equipes (Grupos 1 a 4) há o ícone de lixeira em cada linha; ele abre
**Apagar este registro** na página do registro, com a etapa atual e o que vai acontecer.
Vale para qualquer administrador, mesmo com registro incompleto, em edição ou feito por outra pessoa.

- O registro vira **Descartado** (continua guardado e aparece no filtro "Descartados"), deixa de
  contar no lote e não trava mais o avanço.
- Se ele já tinha gerado exemplares (códigos BDP), cada um recebe **baixa** do acervo com o motivo
  "Registro nº N apagado do levantamento" (o código não é reaproveitado). Exemplar emprestado impede.
- Pendências abertas do registro são resolvidas; o histórico das equipes guarda quem apagou.

Teste: `php modulos/reorganizacao/tests/apagar-lote-registro-teste.php` (57 verificações).
