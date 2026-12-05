# Gêneros da planilha Catalogar (migração 290)

## O que é categoria (gênero)

No sistema, **gênero e categoria são a mesma coisa**: a lista fica em **Acervo → Gêneros e categorias**.
Cada obra pode ter uma categoria principal (e outras, se quiser). A categoria:

- aparece na ficha da obra no site e no painel;
- monta a página **Categorias** do site (só aparecem as que têm pelo menos uma obra visível);
- serve de filtro no catálogo, na lista do Acervo e nos relatórios.

Não confundir com:

- **Assunto**: o texto livre que veio da coluna "Assunto" da planilha. Fica guardado como estava
  (histórico) e não vira filtro sozinho.
- **CDD**: o número de classificação da biblioteca (ex.: 869.3), usado para organizar as estantes.

Categoria nunca é apagada: quando não serve mais, é **desativada** e as obras continuam com o histórico.

## O que a migração 290 faz

A coluna Assunto da planilha Catalogar tinha cerca de 800 grafias diferentes ("POESIA", "POESIAS",
"PEOEMAS", "LITERATURA INFANTO-JUVENIL", "INFANTO JUVENIL"...). Elas foram reunidas em **41 gêneros**.
A migração cadastra os 41 como categorias, com uma descrição curta. Um gênero que já existe como
categoria ativa (mesmo nome, sem diferença de maiúsculas ou acentos) é pulado. Nenhuma obra muda.

A lista e as regras que levam cada grafia ao gênero estão em `database/dados/generos-planilha.json`.

## Ligar as obras aos gêneros (opcional)

```
php database/vincular-generos.php             # só mostra o que faria
php database/vincular-generos.php --aplicar   # cópia de segurança conferida e, se der certo, liga
```

- Só mexe em obras **sem nenhuma categoria ativa**; quem já tem categoria fica como está.
- Usa o Assunto da obra (com as correções feitas no sistema) e, se estiver vazio, o da planilha original.
- Só acrescenta o vínculo obra–categoria. Nada é apagado; Assunto, CDD e códigos BDP não mudam.
- Obras com Assunto vazio ou não reconhecido ficam sem categoria e aparecem no relatório
  (`storage/logs/vincular-generos.md`) para a biblioteca escolher à mão.
- Pode rodar de novo: o que já foi ligado não é repetido.

Teste: `php admin/tests/generos-planilha-teste.php`.
