# Biblioteca Dom Pedro II

Sistema da biblioteca escolar Dom Pedro II, em PHP tradicional e MySQL.

- **Site público** (sem login): página inicial, catálogo com busca e filtros, página de cada livro com a disponibilidade física, categorias, autores, Sobre a biblioteca e Regras e funcionamento. Os alunos usam apenas esta área. Veja [`docs/site-publico.md`](docs/site-publico.md).
- **Painel administrativo** (`/admin/`, com login), a ferramenta permanente da bibliotecária: Início, Acervo (obras, conferência, exemplares e códigos BDP, estantes, etiquetas, CDD), Empréstimos e devoluções, Alunos, Relatórios (PDF, CSV e XLSX) e Configurações. Sem equipes, lotes nem inventários desde a migração 270. Veja [`docs/manual-bibliotecaria.md`](docs/manual-bibliotecaria.md) e [`docs/manual-tecnico.md`](docs/manual-tecnico.md).

## Tecnologias e requisitos

| Item | Versão |
| --- | --- |
| PHP | 8.2 ou superior, com as extensões `pdo_mysql`, `mbstring`, `zip` e `curl` (`gd` recomendada para as capas; `intl` **não** é necessária) |
| MySQL / MariaDB | MySQL 8.0+ ou MariaDB 10.4+ (charset `utf8mb4`; o XAMPP traz MariaDB) |
| Composer | 2.x, opcional (instala o PhpSpreadsheet, usado só para gerar a planilha-modelo da importação em `.xlsx`) |

Não há framework nem etapa de build: o CSS e o JavaScript são arquivos simples. O painel usa o Chart.js 4.4.1 guardado no próprio projeto (`admin/assets/lib/chartjs/`, licença MIT): nenhuma página carrega scripts ou fontes de servidores externos, e o sistema funciona sem internet (só a pesquisa de CDD em fontes públicas precisa dela).

## Instalação

### 1. PHP e MySQL

- **Windows**: instale o [XAMPP](https://www.apachefriends.org/) ou o [Laragon](https://laragon.org/), que já trazem PHP, MySQL ou MariaDB (ambos funcionam: MySQL 8.0+ ou MariaDB 10.4+) e Apache. Copie a pasta do projeto para `htdocs` (XAMPP) ou `www` (Laragon).
- **Linux (Ubuntu/Debian)**: `sudo apt install php php-mysql php-mbstring php-zip php-curl mysql-server`
- **macOS**: `brew install php mysql`

Confira com `php -v` (8.2+) e `mysql --version` (8.0+).

### 2. Dependências do Composer

Instale o [Composer](https://getcomposer.org/download/) e, na pasta do projeto:

```bash
composer install
```

Sem o Composer o sistema funciona, inclusive a importação de `.xlsx` e `.csv`: a leitura das planilhas é feita pelo próprio sistema (`src/Support/LeitorXlsx.php`), e funciona até com a extensão `zip` desligada no `php.ini` do XAMPP. Sem o Composer, só a planilha-modelo da importação do acervo é baixada em `.csv` em vez de `.xlsx`.

### 3. Banco de dados

Entre no MySQL como administrador (`mysql -u root -p`) e crie o banco e um usuário próprio:

```sql
CREATE DATABASE biblioteca_dom_pedro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'usuario_biblioteca'@'localhost' IDENTIFIED BY 'troque-esta-senha';
GRANT ALL PRIVILEGES ON biblioteca_dom_pedro.* TO 'usuario_biblioteca'@'localhost';
-- As migrações criam triggers e um procedimento. Com o log binário ligado
-- (padrão do MySQL 8), um usuário comum só consegue criá-los com esta opção:
SET GLOBAL log_bin_trust_function_creators = 1;
```

> Para que a opção acima continue valendo depois de reiniciar o MySQL, acrescente `log_bin_trust_function_creators = 1` na seção `[mysqld]` do `my.cnf`/`my.ini`. Outra possibilidade é rodar as migrações com o usuário `root`.

### 4. Arquivo `.env`

Copie o modelo e preencha os dados do banco:

```bash
cp .env.example .env
```

| Variável | Para que serve |
| --- | --- |
| `APP_ENV` | `development` (padrão) ou `production`. Em produção, as contas demonstrativas (`Bibliotecaria@demo` / `demo123`) ficam desligadas. |
| `APP_BASE_PATH` | Caminho do site no navegador. Deixe vazio para descobrir sozinho; use `/BibliotecaDomPedro2` se a detecção falhar em uma subpasta. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Conexão com o MySQL. |
| `CDD_CONTATO`, `CDD_FONTE_*` | Fontes consultadas pela classificação CDD. |
| `STORAGE_IMPORTACOES` | Pasta privada das planilhas enviadas (padrão `storage/importacoes`). |
| `APP_TIMEZONE` | Fuso da escola, usado nas datas dos empréstimos e no cálculo de atrasos (padrão `America/Sao_Paulo`). |
| `ETIQUETA_BIBLIOTECA` | Nome impresso nas etiquetas dos exemplares (vazio: Biblioteca Dom Pedro II). Veja [`docs/inventario-exemplares-etiquetas.md`](docs/inventario-exemplares-etiquetas.md). |
| `EMPRESTIMO_PRAZO_DIAS`, `EMPRESTIMO_RENOVACAO_DIAS`, `EMPRESTIMO_MAX_RENOVACOES`, `EMPRESTIMO_RENOVAR_ATRASADO`, `EMPRESTIMO_PRAZO_MAXIMO_DIAS`, `EMPRESTIMO_LIMITE_ALUNO`, `EMPRESTIMO_BLOQUEAR_ATRASO` | Regras de empréstimo. Vazias, valem os padrões **provisórios** (14 dias, sem limite de renovações, renovação de atrasados permitida, sem limite de livros por aluno). Veja [`docs/emprestimos.md`](docs/emprestimos.md). |
| `ALUNOS_EMAIL_DOMINIO`, `PAINEL_INATIVIDADE_MINUTOS`, `LOGIN_MAX_TENTATIVAS`, `SITE_MANUTENCAO`, `SITE_MANUTENCAO_MENSAGEM` | Domínio do e-mail dos alunos, segurança do painel e site em manutenção. |

As variáveis da identificação, das regras de empréstimo, dos alunos, da segurança e da manutenção também podem ser alteradas no painel em **Sistema → Configurações**: o valor salvo lá vale mais que o `.env`, e um campo vazio volta a usar o `.env`. Banco, ambiente, fuso, pastas e fontes CDD ficam só no `.env`. Veja [`docs/configuracoes.md`](docs/configuracoes.md).

O `.env` está no `.gitignore` e **nunca** deve ser enviado ao GitHub. Variáveis definidas no próprio servidor têm prioridade sobre o arquivo.

### 5. Migrações

```bash
php database/migrar.php           # aplica as migrações pendentes
php database/migrar.php --status  # mostra o que já foi aplicado
```

Cada arquivo de `database/migrations/` roda uma única vez e fica registrado na tabela `schema_migracoes`. As migrações só criam ou acrescentam estruturas: nenhuma apaga dados.

### 6. Primeiro usuário do painel

```bash
php database/criar-admin.php "Nome Completo" email@escola.com.br "Bibliotecária"
```

A senha (mínimo de 10 caracteres) é pedida no terminal. O terceiro argumento (opcional) é só a função da pessoa: desde a migração 200 toda conta é de administrador, com acesso total ([`docs/administradores.md`](docs/administradores.md)).
Depois do primeiro administrador, as demais contas são criadas pelo painel, no cadastro rápido de **Sistema → Administradores** ou de **Meu perfil**.

Opcional, **somente em um banco de testes**: `php database/seeds/popular-demo.php` copia os livros fictícios para um banco vazio (recusa rodar com `APP_ENV=production` ou com livros já cadastrados).

### 6.1 Acervo real (planilha da biblioteca)

A aba **Catalogar** da planilha *DOM PEDRO BIBLIOTECA* (5.687 linhas) está em `database/seeds/dados/acervo-catalogar.csv`, só com os dados dos livros (sem as abas de alunos e empréstimos). Para carregá-la no banco:

```bash
php database/seeds/importar-acervo.php --apagar-demo
```

No XAMPP (Windows): `C:\xampp\php\php.exe database\seeds\importar-acervo.php --apagar-demo`, dentro da pasta do projeto.

- `--apagar-demo` esvazia antes o acervo, os exemplares, os empréstimos, a CDD, os inventários e as importações (pede para digitar APAGAR). Administradores e alunos ficam.
- A importação usa o mesmo fluxo da tela *Importações*: a CDD, o código de autor, a localização e a quantidade antigos ficam em `registros_legados`, e nenhum exemplar ou código BDP é criado.
- Linhas repetidas (idênticas, mesmo ISBN, ou mesmo título/autor da mesma editora, ano e edição) viram "outro exemplar" do mesmo livro. As linhas com erro ficam pendentes em *Importações → detalhes* para revisão.
- Se uma tentativa parar antes de gravar livros, basta rodar o comando de novo, **sem** `--apagar-demo`: a tentativa anterior é cancelada e a importação recomeça. Se parar no meio da gravação, ela continua de onde parou.
- O mesmo arquivo não é importado duas vezes. Para uma versão nova da planilha, passe o `.xlsx`: `php database/seeds/importar-acervo.php planilha.xlsx --aba=Catalogar`.

#### Aba ENTRADA OBRAS (livros que ainda não estavam no banco)

A aba **Catalogar** da planilha atualizada é igual à que já foi importada. As informações novas estão na aba **ENTRADA OBRAS** (2.384 linhas), copiada para `database/seeds/dados/entrada-obras.csv` só com os dados das obras. Na cópia, os autores separados por "/" passaram a ser separados por ";", o "-" usado como vazio virou campo vazio, e os códigos CDD/CDU anotados na coluna ISBN foram para as observações (a CDD do sistema não muda). A linha original da aba fica na coluna *Linha na aba ENTRADA OBRAS*.

Com o acervo já carregado (**sem** `--apagar-demo`):

```bash
php database/seeds/importar-acervo.php database/seeds/dados/entrada-obras.csv --complementar
```

No XAMPP: `C:\xampp\php\php.exe database\seeds\importar-acervo.php database\seeds\dados\entrada-obras.csv --complementar`, dentro da pasta do projeto.

- Livros que não estão no acervo são criados, como na importação normal (sem exemplares nem código BDP; a quantidade fica em `registros_legados`).
- Linha de um livro que **já está** no acervo (mesmo ISBN, ou mesmo título e autor sem ano diferente): nada é criado. O script só preenche o ISBN, a editora e o ano quando esses campos estão **vazios** no livro, anota isso nas observações internas e no registro de ações (`livro.complementar`). Nenhum valor que já existe é trocado. A linha fica como "ignorada" na importação.
- Mesmo título de um livro do acervo, mas com outro autor: fica como **revisar depois** em *Importações → detalhes* (pode ser o mesmo livro com o autor escrito de outro jeito, ou outro livro com o mesmo nome).
- Mesmo título e autor com ano diferente (talvez outra edição) e ISBNs inválidos ficam pendentes, para a revisão normal e para a tela de ISBNs inválidos.
- O mesmo arquivo não é importado duas vezes; rodar de novo não duplica nada.

Resultado no banco de teste (acervo da aba Catalogar já importado): 1.642 livros novos, 44 outros exemplares, 231 linhas de livros que já estavam no acervo (111 livros ganharam ISBN, editora ou ano que faltavam), 224 para revisar depois, 67 duplicidades e 176 ISBNs inválidos pendentes.

#### ISBNs inválidos

Em *Importações → detalhes*, o botão **Tratar ISBNs inválidos em lote** (`admin/isbn-invalidos.php?id=N`) lista as linhas pendentes por causa do ISBN, explica o problema (dígito verificador, quantidade de dígitos, caracteres, prefixo) e sugere correções só quando os dígitos da edição não mudam. A bibliotecária (ou um administrador) pode importar em lote, sem ISBN, as linhas em que o ISBN é o **único** problema, depois de confirmar a lista de livros afetados. O ISBN da planilha continua nos dados originais da importação, em `registros_legados` e nas observações internas do livro. Linhas com outros erros ou com possível duplicidade ficam para a revisão individual; nenhum exemplar ou CDD é criado e os livros existentes não mudam. Repetir a operação não duplica nada.

### 7. Servidor local

Na pasta do projeto:

```bash
php -S localhost:8000
```

- Site público: <http://localhost:8000/>
- Painel administrativo: <http://localhost:8000/admin/>

No XAMPP/Laragon, com o Apache ligado: <http://localhost/BibliotecaDomPedro2/> e <http://localhost/BibliotecaDomPedro2/admin/>. Os endereços são gerados a partir da raiz da aplicação, então o sistema funciona tanto na raiz de um domínio quanto em uma subpasta.

### Sem banco (modo demonstrativo)

Quando o site não está com o MySQL interligado, ele continua acessível em modo demonstrativo. Isso vale em dois casos:

- sem `.env` (ou sem `DB_NAME`/`DB_USER`);
- com `.env` preenchido, mas sem conexão com o MySQL (por exemplo, o MySQL do XAMPP desligado ou a senha errada).

Nesse modo:

- **Acesso do administrador:** entre em `/admin/` com o e-mail **`Bibliotecaria@demo`** e a senha **`demo123`**. Também existe `auxiliar@demo` (mesma senha); as duas contas são de administrador. A tela de login mostra esse aviso.
- As contas demonstrativas funcionam **apenas** quando `APP_ENV` não é `production`, e **nunca** quando o MySQL está conectado (aí só valem as contas cadastradas no banco).
- O painel mostra dados fictícios; a importação de planilhas e todas as gravações reais ficam bloqueadas.
- O site público não mostra livros (nem fictícios): exibe o aviso de que o catálogo ainda não está disponível.
- Assim que o MySQL volta a responder, a sessão demonstrativa é encerrada e é preciso entrar com uma conta real.

## Estrutura

```
BibliotecaDomPedro2/
├── index.php                  página inicial (única)
├── biblioteca_php/            páginas públicas: catalogo, livro, generos, autores, sobre, regras
│                              (horarios e contato redirecionam para sobre)
├── includes/                  layout, menu lateral e acesso aos dados do site público
│   ├── layout.php             page_start(), page_end() (rodapé), book_card(), book_cover()
│   ├── sidebar.php            menu lateral expansível
│   └── catalogo.php           catalogo(), site_conteudo() e formatação dos textos institucionais
├── uploads/capas/             capas enviadas pelo painel (fora do Git; não executa scripts)
├── admin/                     painel administrativo (todas as páginas exigem login)
│   ├── index.php              dashboard
│   ├── login.php, logout.php
│   ├── livros.php, exemplares.php, categorias.php, categoria.php, cadastrar/editar/detalhes-*.php
│   ├── alunos.php, aluno.php, aluno-editar.php (consulta, cadastro e correção de alunos)
│   ├── classificacao.php, classificar-livro.php, revisao-cdd.php, historico-cdd.php, relatorio-cdd.php
│   ├── importacao.php, detalhes-importacao.php, historico-importacoes.php
│   ├── emprestimos.php, novo-emprestimo.php, emprestimo.php, devolver-/renovar-emprestimo.php
│   ├── devolucoes.php, atrasos.php, historico-aluno.php, historico-exemplar.php
│   ├── em-desenvolvimento.php tela das páginas ainda não criadas (inventário, etiquetas...)
│   ├── api/                   endpoints JSON (login + token CSRF)
│   ├── includes/              layout, menu, autenticação, módulos
│   ├── assets/                CSS e JS do painel
│   └── tests/                 testes de linha de comando
├── config/
│   ├── app.php                .env, carregamento das classes, url() e asset()
│   └── database.php           conexão PDO com o MySQL
├── src/                       classes (namespace Biblioteca\)
│   ├── Repositories/          consultas ao banco (CatalogoRepository, ImportacaoRepository)
│   ├── Services/              regras de negócio (CatalogoService, importação)
│   └── Support/               ISBN e normalização de texto
├── database/
│   ├── migrations/            NNN_nome.sql
│   ├── seeds/                 dados fictícios (popular-demo) e acervo real (importar-acervo)
│   ├── migrar.php
│   └── criar-admin.php
├── assets/                    CSS, JS e imagens do site público
├── storage/importacoes/       planilhas enviadas (privado)
├── composer.json
└── .env.example
```

### Regras para quem for manter o código

- Includes PHP sempre com `__DIR__`: `require_once __DIR__ . '/../includes/layout.php';`
- Links e arquivos públicos com `url()` e `asset()`: `url('biblioteca_php/catalogo.php')`, `asset('css/style.css')`. No painel, `admin_url('id-do-menu')`.
- Textos exibidos sempre escapados (`e()` ou `htmlspecialchars`), consultas sempre preparadas (`db_query($sql, [$valor])`).
- SQL fica nos Repositories (ou nos arquivos de módulo do painel), não no meio do HTML.
- Mudanças no banco: crie um novo arquivo em `database/migrations/` (nunca edite um que já foi aplicado). Prefixos: `001–002` base, `010` alunos e empréstimos, `030` importação, `040` CDD, `050` inventário, `060` circulação (renovações).

## Banco de dados

| Entidade | Tabelas | Migração |
| --- | --- | --- |
| Livros (cadastro bibliográfico) | `livros`, `livro_autores`, `livro_categorias`, view `livros_resumo` | 001 |
| Autores | `autores` | 001 |
| Categorias | `categorias` | 001 |
| Exemplares (unidade física, código BDP) | `exemplares`, `exemplar_codigo_seq`, procedimento `gerar_exemplares` | 001 |
| Localizações | `localizacoes` | 001 |
| Histórico de cada exemplar | `movimentacoes` | 001 |
| Administradores | `administradores`, `login_tentativas` | 002 |
| Alunos (sem login) | `alunos` | 010 |
| Empréstimos | `emprestimos` | 010 + 060 |
| Renovações de empréstimos | `emprestimo_renovacoes` (imutável) | 060 |
| Importações | `importacoes`, `importacao_itens`, `importacao_mapeamentos` | 030 |
| Dados antigos das planilhas | `registros_legados` (imutável) | 030 |
| Histórico de atividades | `acoes_administrativas` | 030 |
| Classificações CDD | `classificacoes_cdd`, `classificacoes_cdd_historico`, `cdd_*` | 040 |
| Inventários | `inventarios`, `inventario_conferencias` | 001 + 050 |
| Textos do site público | `site_configuracoes` | 080 |
| Configurações gerais | `configuracoes_sistema`, `configuracoes_historico` (imutável) | 090 |
| Modelos de etiqueta só com texto (50 × 20 mm), sem código de barras | `etiqueta_modelos` (dados) | 070 + 100 |

Regras garantidas no banco: um livro tem vários exemplares e cada exemplar pertence a um livro; o código BDP é único; o ISBN identifica a edição, não o exemplar; a quantidade antiga das planilhas fica em `registros_legados` e **nunca** vira exemplar disponível; a CDD fica em `classificacoes_cdd` com histórico que não pode ser alterado; um exemplar só pode ter um empréstimo em aberto; empréstimos, renovações e registros legados não podem ser apagados; um empréstimo devolvido não pode ser alterado, e o aluno, o exemplar e a data de retirada de um empréstimo nunca mudam.

## Segurança do painel

- Todas as páginas de `admin/` exigem login; as APIs respondem 401/403 sem sessão ou sem permissão.
- Senhas com `password_hash`/`password_verify`, sessão com cookie `HttpOnly` e `SameSite=Lax`, ID regenerado no login, bloqueio após 5 tentativas em 15 minutos (número ajustável em Sistema → Configurações).
- Formulários e APIs que alteram dados exigem token CSRF; o logout é feito por POST.
- Dois níveis: **Administrador** (tudo) e **Bibliotecária (operacional)** (todo o trabalho diário, sem contas, alteração de configurações, backup e diagnóstico). As permissões de `admin/includes/auth.php` (`AUTH_PERMISSOES`) continuam conferidas no servidor em cada página e ação; sem login nada abre. Ninguém desativa a própria conta e a última conta ativa não pode ser desativada.
- Sessão encerrada após 2 horas sem uso (ajustável em Sistema → Configurações); redefinir a senha de alguém encerra as sessões abertas com a senha antiga.
- Cadastros, edições, arquivamentos e mudanças de contas ficam em `acoes_administrativas` (quem, quando, o quê). Senhas nunca são registradas.
- Livros não são excluídos: são **arquivados** (com motivo e confirmação) e podem ser restaurados. O arquivamento é recusado enquanto houver exemplares em uso ou empréstimos em aberto.
- Erros de banco aparecem para o usuário como mensagem genérica; o detalhe vai para o log do servidor.
- No Apache, arquivos `.htaccess` bloqueiam o acesso direto a `config/`, `database/`, `src/`, `admin/includes/`, `admin/tests/`, `storage/`, `vendor/` e ao `.env`. Em outros servidores (Nginx, IIS), configure o mesmo bloqueio: veja [`docs/publicacao.md`](docs/publicacao.md).
- Em produção (`APP_ENV=production`), erros inesperados mostram uma página genérica e vão só para o log; com HTTPS, o cookie da sessão é `Secure` e o cabeçalho HSTS é enviado (use `APP_HTTPS=true` se o HTTPS terminar num proxy).

## Testes

```bash
php admin/tests/importacao-teste.php   # leitura de planilhas e validações (sem banco)
php admin/tests/cdd-teste.php          # regras da CDD; com o servidor MySQL do .env, testa também o fluxo num banco temporário (não usa o DB_NAME)
php admin/tests/isbn-lote-teste.php    # ISBNs inválidos em lote; cria e apaga um banco temporário (não usa o DB_NAME do .env)
php admin/tests/painel-teste.php       # livros, contas, permissões, CSRF, XSS e SQL; banco temporário com 3.000 livros fictícios
php admin/tests/alunos-importacao-teste.php  # importação de alunos; banco temporário e planilhas só com alunos fictícios
php admin/tests/emprestimos-teste.php  # empréstimos, devoluções, renovações, atrasos, concorrência e permissões; banco temporário, só dados fictícios
php admin/tests/site-publico-teste.php # site público: busca, filtros, paginação, disponibilidade, privacidade, SQL/XSS, .htaccess e responsividade; banco temporário
php admin/tests/relatorios-teste.php   # relatórios: contas, períodos, gráficos, PDF/CSV/XLSX, permissões, privacidade e integridade; banco temporário, só dados fictícios
php admin/tests/configuracoes-teste.php # configurações (painel → .env → padrão), regras novas, permissões, manutenção, cópia de segurança restaurada; banco temporário
php admin/tests/codigos-etiquetas-teste.php # códigos BDP digitados (empréstimo, devolução, inventário), etiquetas só com texto, lombada provisória, PDFs sem código de barras; banco temporário
php admin/tests/reformulacao-teste.php       # entrega à escola: os 33 cenários obrigatórios (conferência, cadastro no balcão, códigos BDP, concorrência, migração 270...)
php admin/tests/fluxo-integracao-teste.php   # fluxo completo pelas páginas: livro → exemplar/BDP → localização → etiqueta → aluno → empréstimo → devolução → relatórios → históricos
php admin/tests/auditoria-seguranca-teste.php # acesso direto a todas as páginas (com e sem login), formulários forçados, sessão, login, parâmetros maliciosos, privacidade
                                               # (com TESTE_URL_APACHE=http://localhost/BibliotecaDomPedro2/ confere também os arquivos protegidos no Apache)
php admin/tests/backup-restauracao-teste.php # cópia de segurança restaurada em outro banco temporário e comparada (estrutura, dados, gatilhos, regras)
php admin/tests/desempenho-teste.php         # tempos das páginas com 10.000 livros fictícios (--livros=N, --manter)
```

Todos os testes com banco criam e apagam bancos temporários `bdp_teste_*`: o banco do `.env` nunca é usado. Veja [`docs/testes.md`](docs/testes.md) (comandos no XAMPP, resultados e limitações).

## Publicação, manual e auditoria

- [`docs/publicacao.md`](docs/publicacao.md): requisitos de hospedagem e checklist de produção (HTTPS, permissões, Nginx/IIS, migrações, logs, atualização).
- [`docs/backup-recuperacao.md`](docs/backup-recuperacao.md): cópia de segurança e recuperação no XAMPP.
- [`docs/manual-tecnico.md`](docs/manual-tecnico.md): modelo do acervo, permissões, migrações, atualização da Hostinger, backup e reversão.
- [`docs/transferencia-escola.md`](docs/transferencia-escola.md): entrega do sistema à escola (acessos, rotina, decisões).
- [`docs/administradores.md`](docs/administradores.md): cadastro rápido de administradores.
- [`docs/seguranca-lgpd.md`](docs/seguranca-lgpd.md): medidas técnicas de proteção de dados e decisões que cabem à escola.
- [`docs/manual-bibliotecaria.md`](docs/manual-bibliotecaria.md): manual de uso do painel.
- [`docs/relatorio-etapa-7-auditoria.md`](docs/relatorio-etapa-7-auditoria.md): relatório da auditoria final.

## Situação das funcionalidades

**Prontas**

- Gestão definitiva do acervo (migração 270): conferência com uma confirmação, obra nova já conferida, aviso de duplicidade sem bloquear, códigos BDP gerados ou existentes (com bloqueio de duplicados e sequência segura), vários exemplares de uma vez, conferência sequencial, obra não localizada / oculta / arquivada (tudo reversível), catálogo em quatro estados, empréstimo com cadastro do exemplar na hora, histórico com restauração e dois níveis de acesso.

- Site público finalizado: página inicial com livros reais, catálogo com busca com/sem acentos, filtros, ordenação e paginação no servidor, página de cada livro, Sobre e Regras com textos editáveis no painel (Sistema → Site público), capas enviadas pelo painel. Veja [`docs/site-publico.md`](docs/site-publico.md).
- Disponibilidade no catálogo calculada só pelos exemplares físicos (nunca pela quantidade das planilhas).
- Login, permissões, CSRF e logout do painel.
- Dashboard com números reais do MySQL (títulos × exemplares, empréstimos ativos e atrasados, obras não conferidas, não localizadas, CDD pendente).
- Gerenciamento de livros: listagem com pesquisa (com ou sem acentos), filtros, ordenação e paginação no servidor; cadastro, edição, arquivamento e restauração gravados no banco; consulta dos dados originais da importação.
- Gerenciamento de administradores (cadastro rápido com senha gerada, edição, ativação, redefinição de senha) e página "Meu perfil" (troca da própria senha e cadastro rápido de administradores). Um único perfil de acesso desde a migração 200.
- Classificação CDD (pesquisa nas fontes, revisão, aprovação, histórico, relatórios).
- Importação de planilhas `.xlsx`/`.csv` com revisão, preservação dos dados antigos e prevenção de duplicidades.
- Importação local de alunos (`.xlsx`/`.csv`) com mapeamento de colunas, prévia, prevenção de duplicidades pela matrícula e atualização separada com confirmação. O arquivo não é guardado no servidor. Veja [`docs/importacao-alunos.md`](docs/importacao-alunos.md).
- Acervo físico: cadastro manual de exemplares (código BDP gerado na confirmação), localizações (setor, estante, prateleira) opcionais, identificação só pelo código BDP escrito (sem código de barras, QR Code, RFID ou NFC) e etiquetas em PDF no tamanho real, só com texto (patrimonial "BIBLIOTECA DOM PEDRO II / BDP-000001" e lombada com CDD aprovada ou provisória). Veja [`docs/inventario-exemplares-etiquetas.md`](docs/inventario-exemplares-etiquetas.md).
- Relatórios administrativos (menu **Relatórios**): acervo, exemplares físicos, empréstimos e devoluções, atrasos, alunos, inventários, classificação CDD e atividades administrativas, com filtros de período, gráficos com tabela de dados e exportação em PDF (A4), CSV e XLSX. Veja [`docs/relatorios.md`](docs/relatorios.md).
- Configurações gerais (Sistema → Configurações): identificação, regras de empréstimo (incluindo limite de livros por aluno e bloqueio por atraso, desligados por padrão), domínio do e-mail dos alunos, segurança do painel e site em manutenção, com histórico imutável; página Perfis e permissões; página Manutenção com diagnóstico, cópia de segurança `.sql` e limpeza de tentativas de login. Veja [`docs/configuracoes.md`](docs/configuracoes.md).
- Circulação: empréstimos (só de exemplares físicos disponíveis, para alunos cadastrados e ativos), devoluções, renovações com regras configuráveis, atrasos, histórico por aluno e por exemplar, e indicadores no dashboard. Veja [`docs/emprestimos.md`](docs/emprestimos.md).
- Alunos (Gerenciamento → Alunos): listagem com pesquisa por nome, matrícula ou e-mail (com ou sem acentos), filtros, ordenação e paginação no servidor; detalhes com empréstimos ativos, atrasados e devoluções; cadastro individual e correção com as mesmas regras da importação; inativação e reativação; histórico de alterações. Categorias reais (Acervo → Categorias): cadastro, edição, prevenção de nomes repetidos (sem diferenciar maiúsculas, acentos e pontuação), desativação bloqueada para categorias em uso e consulta das categorias das planilhas antigas. Veja [`docs/alunos-categorias.md`](docs/alunos-categorias.md).

**Pendentes**

- Distribuição física por CDD (a ser definida com a bibliotecária) e código de autor (Cutter) validado para a lombada.
- Reservas de livros (a renovação já tem o ponto de verificação preparado) e avisos de atraso por e-mail (exigem autorização da escola).
- Formulário de contato (não envia mensagens) e horários/contatos oficiais, que dependem da escola.
- Pesquisas das fontes CDD nunca foram testadas com internet neste ambiente de desenvolvimento.

O relatório da Etapa 3.5 (problemas encontrados e correções) está em [`docs/relatorio-etapa-3.5.md`](docs/relatorio-etapa-3.5.md).
O relatório da finalização do painel administrativo está em [`docs/relatorio-etapa-1-painel.md`](docs/relatorio-etapa-1-painel.md).
