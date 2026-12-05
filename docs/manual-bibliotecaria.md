# Manual da bibliotecária — Biblioteca Dom Pedro II

Guia do dia a dia no painel administrativo. Os exemplos usam **dados fictícios**.

> O painel abre em `https://bibliotecadompedro.com.br/admin/` (no computador local com XAMPP: `http://localhost/BibliotecaDomPedro2/admin/`).
>
> **Passo a passo dentro do painel:** menu **Manual e ajuda**, ou o botão **Como usar esta página?** no alto de cada tela. Este manual é o resumo para imprimir.

**Lembrete:** cada livro físico é identificado **somente pelo código escrito no carimbo**, como `BDP-000123`. Não há código de barras. Você lê o código e digita.

---

## 1. Como o sistema está organizado

O menu lateral tem seis áreas (o botão ☰ recolhe e abre o menu):

| Área | Para que serve |
| --- | --- |
| **Início** | Números reais do acervo e atalhos: obras, exemplares, não conferidas, empréstimos e atrasos. |
| **Acervo** | O centro do sistema: obras, exemplares e códigos BDP, conferência, estantes, etiquetas, CDD e categorias. |
| **Empréstimos e devoluções** | Novo empréstimo, devoluções, renovações e atrasados. |
| **Alunos** | Cadastro, pesquisa e histórico de cada aluno. |
| **Relatórios** | Acervo, circulação e histórico de ações, com exportação em CSV, XLSX e PDF. |
| **Configurações** | Regras de empréstimo, site público, importação de planilhas, administradores e backup. |

**Obra e exemplar são coisas diferentes:**
- a **obra** é o registro bibliográfico (título, autor, editora, ano...);
- o **exemplar** é o livro físico, com o seu código BDP. Uma obra pode ter vários exemplares.

As quantidades que vinham nas planilhas antigas **não contam mais**: o sistema só conta os exemplares realmente cadastrados.

## 2. Entrar e sair

1. Abra o endereço do painel, digite o **e-mail** e a **senha** e clique em **Entrar**.
2. Cada pessoa usa a própria conta. Errou a senha várias vezes? O acesso fica bloqueado por 15 minutos.
3. Trocar a senha: menu do seu nome → **Meu perfil**.
4. Para sair: menu do seu nome → **Sair**. Em computador compartilhado, sempre saia.

## 3. Pesquisar no acervo

1. Clique em **Acervo**.
2. Digite parte do título, autor, editora, ISBN ou código BDP. **Maiúsculas e acentos não importam**: `coracao` encontra "CORAÇÃO".
3. Use os filtros: **Conferência** (conferidas / não conferidas), **Localização e catálogo** (não localizadas, ocultas), **Exemplares** (com / sem exemplar), categoria, CDD, origem.
4. A lista é paginada; escolha quantas obras mostrar por página no rodapé.
5. As abas no alto separam **Obras**, **Exemplares**, **Pendências** (central de qualidade) e **Arquivadas**.

## 4. Conferir uma obra

Obras importadas das planilhas começam como **Não conferidas**. Elas já aparecem no catálogo público; conferir é só confirmar que os dados estão certos.

1. Na lista do Acervo, clique em **Conferir obra** (ou abra a obra e clique no mesmo botão).
2. Corrija o que for preciso (título, autor, editora, ano, ISBN, CDD...).
3. Clique em **Confirmar conferência**. Pronto: o sistema grava a data e o seu nome. **Não existe segunda aprovação.**

- Corrigir depois uma obra já conferida **não** tira a conferência.
- Para desfazer de propósito, abra a obra e use **Voltar para não conferida**.
- Texto em minúsculas é gravado em MAIÚSCULAS automaticamente.

### Conferir várias obras em sequência

1. No Acervo, marque as obras (caixinhas à esquerda) e clique em **Conferir obras selecionadas**, ou filtre e clique em **Conferir todas as N filtradas**.
2. A tela mostra o progresso (“1 de 20”). Confirme cada obra, ou use **Pular**.
3. **Sair** interrompe a qualquer momento: o que já foi confirmado fica salvo, uma obra de cada vez.

## 5. Cadastrar uma obra nova

1. **Acervo → Cadastrar obra.**
2. Preencha o **título** (obrigatório) e o que souber.
3. Se existir uma obra parecida, o sistema **avisa** e mostra as parecidas. Se for mesmo outra obra (outra edição, por exemplo), confirme e siga. O aviso não impede o cadastro.
4. A obra nova já entra **conferida** (quem cadastrou digitou e conferiu os dados).
5. Depois de salvar, escolha: **Cadastrar exemplar**, **Cadastrar vários exemplares**, **Cadastrar outra obra** ou **Concluir**.

## 6. Cadastrar exemplares e códigos BDP

1. **Acervo → Cadastrar exemplar** (ou o botão na página da obra).
2. Escolha a obra. Se ela não existir, clique em **Criar obra** e volte direto para o exemplar.
3. Escolha o código:
   - **Gerar novo código**: o sistema dá o próximo número da sequência (ex.: `BDP-001234`). Os números nunca se repetem e nunca são reaproveitados.
   - **Utilizar código existente**: para um livro que já tem código escrito. O sistema confere o formato e **bloqueia** um código que já pertença a outro exemplar.
4. **Quantidade**: para várias cópias iguais, informe quantas. Cada uma recebe o seu código.
5. Estado de conservação, estante e observações são opcionais.
6. Depois de salvar: **Realizar empréstimo** (exemplar já escolhido), **Cadastrar outro**, **Copiar código** ou **Concluir**.

**Carimbo e estante não impedem o empréstimo.** São só acompanhamento: na lista de exemplares você pode marcar como carimbado ou guardar na estante quando quiser.

Se a obra ainda não estava conferida, o formulário oferece conferi-la ali mesmo (opcional).

## 7. Empréstimo (tudo numa tela)

1. **Empréstimos e devoluções → Novo empréstimo.**
2. Pesquise o aluno por **nome, e-mail, matrícula ou turma** e escolha-o (o sistema nunca escolhe sozinho).
3. Digite o **código BDP** do livro ou pesquise pelo **título**. Com o código completo, o exemplar já é escolhido.
4. Confira o prazo, marque a confirmação e clique em **Registrar empréstimo**.

**O livro não está cadastrado?** Na mesma tela, clique em **Cadastrar exemplar agora**. O aluno continua escolhido: cadastre (criando a obra, se preciso) e clique em **Realizar empréstimo**.

- Um exemplar emprestado não pode ser emprestado de novo até a devolução.
- Livro fora de circulação (manutenção, extraviado, baixado, arquivado) não pode ser emprestado.

## 8. Devolução, renovação e atrasos

- **Devolução:** Empréstimos e devoluções → **Devoluções**, digite o código BDP, confira e confirme. O exemplar volta a ficar disponível no catálogo na hora.
- **Renovação:** abra o empréstimo e clique em **Renovar**.
- **Atrasados:** a lista mostra quem está com livro vencido e há quantos dias.

## 9. Obra não localizada, ocultar e arquivar

São três coisas diferentes, todas reversíveis:

| Ação | Quando usar | O que acontece |
| --- | --- | --- |
| **Marcar como não localizada** | Procurou e não achou a obra na biblioteca | Sai do catálogo público; grava quem, quando e a observação. Filtro “Não localizadas” no Acervo. **Restaurar localização** desfaz. |
| **Ocultar do catálogo** | A obra existe, mas não deve aparecer no site (ex.: só para consulta interna) | Sai do catálogo, continua no acervo e pode ser emprestada. **Mostrar no catálogo** desfaz. |
| **Arquivar** | Registro que não deve mais ficar no acervo | Sai do acervo e do catálogo com todo o histórico. **Bloqueado** enquanto houver empréstimo em aberto. Restaure em Acervo → **Arquivadas**. |

Se a obra marcada como não localizada tiver exemplar disponível ou emprestado, o sistema **avisa** a inconsistência e pergunta se você quer seguir. Ele **nunca cancela** empréstimos nem altera exemplares sozinho.

Exemplares também podem ser **arquivados e restaurados**; o código BDP continua reservado.

## 10. Catálogo público

O site mostra **todas as obras ativas**, conferidas ou não (menos as não localizadas, ocultas e arquivadas). Cada obra aparece com um destes estados:

| Estado | Quando |
| --- | --- |
| **Disponível (n)** | n exemplares disponíveis para empréstimo. |
| **Consultar biblioteca** | Nenhum exemplar cadastrado ainda. Mensagem: “A disponibilidade desta obra ainda não foi confirmada. Consulte a biblioteca.” |
| **Emprestado** | Todos os exemplares estão emprestados. |
| **Indisponível** | Há exemplares, mas nenhum disponível nem emprestado (manutenção, por exemplo). |

O site nunca mostra nome, e-mail ou turma de alunos.

## 11. Histórico e restauração

- Na página da obra, o **Histórico** mostra cada mudança com **antes e depois**, quem fez e quando. Use **Restaurar** para voltar os dados de uma versão anterior (a restauração também fica no histórico).
- Cada exemplar tem o seu histórico (cadastro, empréstimos, devoluções, estante, carimbo).
- **Relatórios → Histórico de ações** lista tudo o que foi feito no painel.

## 12. Central de qualidade

**Acervo → Pendências** reúne o que precisa de atenção: obras sem autor, sem ISBN, sem exemplar, não localizadas com exemplar em uso, possíveis duplicadas etc. Clique em cada grupo para ver as obras.

## 13. Relatórios

**Relatórios** mostra números calculados na hora a partir dos registros reais (nunca das quantidades antigas das planilhas). Escolha a seção e o período e exporte em **CSV, XLSX ou PDF**. Relatórios com dados de alunos só são exportados por quem tem permissão.

## 14. Níveis de acesso

| Nível | Pode |
| --- | --- |
| **Administrador** | Tudo, incluindo administradores, configurações, backup e diagnóstico. |
| **Bibliotecária (operacional)** | Todo o trabalho do dia a dia: acervo, conferência, exemplares, empréstimos, alunos, relatórios. Vê as configurações, mas não altera; não gerencia contas nem backup. |

## 15. Backup

O administrador gera a cópia em **Configurações → Backup e manutenção**. O sistema também faz uma cópia automática antes de cada atualização do banco. Detalhes em [backup-recuperacao.md](backup-recuperacao.md).
