# Autores na ordem natural

O nome do autor é gravado na ordem natural, em maiúsculas: **CECÍLIA MEIRELES**, e não
"MEIRELES, Cecília".

- **Dados novos:** se alguém digitar "Cunha, Cecília", o sistema grava "CECÍLIA CUNHA". Isso vale
  para o levantamento das equipes, a coleta, o cadastro e a edição de obras e a importação de
  planilhas (`Texto::nomeAutor`). Os campos de autor agora mostram o exemplo "Nome Sobrenome".
- **Só nomes de pessoa são invertidos:** o nome precisa ter exatamente uma vírgula, nenhum número,
  poucas palavras de cada lado e nenhuma palavra de entidade. Por isso "BRASIL, MINISTÉRIO DA
  EDUCAÇÃO" fica como está. Um complemento entre parênteses continua no fim:
  "SOUZA, Maria (org.)" vira "MARIA SOUZA (ORG.)".
- **Dados antigos:** `php database/autores-ordem-natural.php` só mostra o que mudaria. Com
  `--aplicar`, ele faz uma cópia de segurança conferida e depois arruma os autores cadastrados, o
  texto do levantamento das equipes (`reorg_registros.autores`) e o da coleta
  (`coleta_itens.autor`). Se o nome certo já existir, as obras passam para ele e o cadastro repetido
  sai. Nenhuma obra perde autor. O relatório também fica em
  `storage/logs/autores-ordem-natural.md`.

Teste: `php admin/tests/autores-ordem-teste.php`.
