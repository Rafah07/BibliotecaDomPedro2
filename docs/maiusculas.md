# Dados dos livros em LETRAS MAIÚSCULAS

Desde dezembro de 2026, o sistema grava os dados bibliográficos em maiúsculas, não importa como
forem digitados (`O pequeno príncipe` → `O PEQUENO PRÍNCIPE`). A conversão é feita no servidor
(`Texto::maiusculas`, com `mb_strtoupper` em UTF-8), então acentos e cedilha são preservados.

## O que é convertido

| Onde | Campos |
|---|---|
| Obras (`livros`) | título, subtítulo, editora, edição, assunto, palavras-chave, observações internas |
| Autores | nome |
| Categorias (gênero) | nome |

Não mudam: ISBN, código BDP, CDD, idioma, sinopse, ano, ids e vínculos.

Vale para: cadastrar livro, editar livro, "Verificar e corrigir dados" e "+ Adicionar obra" na
conferência do Inventário, padronização da Central de Qualidade, categorias, importação de planilhas
(pelo painel e por `database/seeds/importar-acervo.php`) e as obras criadas pelas equipes da
reorganização (Grupo 2).

## Pesquisa

As colunas usam o agrupamento `utf8mb4_unicode_ci`, que não diferencia maiúsculas, minúsculas nem
acentos. Por isso `pequeno príncipe`, `PEQUENO PRÍNCIPE`, `peQUeno prÍncipe` e `pequeno principe`
encontram a mesma obra, no catálogo público, no painel e no Inventário, com dados novos (maiúsculas)
ou antigos (ainda em minúsculas). As buscas feitas na própria página (Grupo 3 e Grupo 4 das equipes)
também ignoram maiúsculas e acentos.

## Dados que já estavam no banco

Os registros antigos **não são convertidos sozinhos**. Uma obra antiga passa a ficar em maiúsculas
quando alguém a edita. Para converter todos de uma vez, existe um script separado (fora do
`migrar.php`, para só rodar quando alguém decidir):

```
php database/padronizar-maiusculas.php            # só mostra quantos registros mudariam (não altera nada)
php database/padronizar-maiusculas.php --aplicar  # cópia de segurança conferida e, depois, a conversão
```

No XAMPP: `C:\xampp\php\php.exe database/padronizar-maiusculas.php`.

O script só troca o texto dos campos acima: não apaga nem cria registros, não muda vínculos entre
obras, autores, categorias e exemplares, mantém a data da última edição e pode ser rodado de novo.
A cópia de segurança fica em `storage/backups` (ou `BACKUP_DIR`) e aparece em Manutenção.

Teste: `php admin/tests/maiusculas-teste.php`.
