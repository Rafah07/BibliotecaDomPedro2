# Entrega do sistema à escola — Biblioteca Dom Pedro II

Documento para a direção da escola e para quem assumir a responsabilidade técnica pelo sistema. **Não
contém senhas.** As credenciais são entregues pessoalmente, em separado, e devem ser trocadas logo depois
da entrega.

## 1. O que está sendo entregue

| Item | Onde está |
| --- | --- |
| Site público e painel | `https://bibliotecadompedro.com.br` e `https://bibliotecadompedro.com.br/admin/` |
| Código-fonte | Repositório GitHub `Rafah07/BibliotecaDomPedro2` (branch `main`) |
| Hospedagem | Hostinger (hPanel), com SSL ativo; a hospedagem puxa o código do GitHub automaticamente |
| Banco de dados | MySQL/MariaDB da Hostinger (nome e usuário no `.env` do servidor) |
| Manual da bibliotecária | [manual-bibliotecaria.md](manual-bibliotecaria.md) e, dentro do painel, **Manual e ajuda** |
| Manual técnico | [manual-tecnico.md](manual-tecnico.md) |
| Backup e recuperação | [backup-recuperacao.md](backup-recuperacao.md) |
| Proteção de dados | [seguranca-lgpd.md](seguranca-lgpd.md) |

## 2. Acessos que precisam mudar de dono

Nada disso é feito automaticamente pelo sistema. Cada passo depende de decisão da escola e de quem hoje é
dono da conta. **Não desvincule nada antes de o novo responsável confirmar que já tem acesso.**

1. **Contas do painel** (Configurações → Administradores):
   - criar a conta de cada pessoa da escola que vai usar o sistema (uma por pessoa);
   - escolher o nível: **Administrador** para quem cuida das contas e do backup, **Bibliotecária
     (operacional)** para o uso diário;
   - pedir que cada pessoa troque a senha no primeiro acesso (menu do nome → Meu perfil);
   - desativar (bloqueio reversível) ou excluir as contas de quem não vai mais usar; mesmo excluída, o nome continua no histórico.
2. **Hostinger**: transferir o plano/domínio para uma conta da escola ou adicionar o responsável da escola
   como usuário com acesso ao hPanel. Conferir a data de renovação do plano e do domínio.
3. **GitHub**: transferir o repositório para uma conta ou organização da escola, ou adicionar o responsável
   como colaborador. Se o repositório mudar de dono, refazer a ligação de implantação automática na
   Hostinger (hPanel → Avançado → Git) apontando para o novo endereço.
4. **Senha do banco**: depois da transferência, gerar uma nova senha do usuário do banco no hPanel e
   atualizar `DB_PASSWORD` no `.env` do servidor.

## 3. Rotina recomendada

| Frequência | O quê |
| --- | --- |
| Diária | Empréstimos, devoluções e cadastro de exemplares conforme os livros forem chegando ao balcão. |
| Semanal | Ver **Atrasados**; olhar **Acervo → Pendências**. |
| Mensal | Baixar uma cópia de segurança (Configurações → Backup e manutenção) e guardar fora do servidor. |
| Semestral | Testar a recuperação de uma cópia ([backup-recuperacao.md](backup-recuperacao.md)); revisar contas ativas. |
| Ao atualizar o sistema | Seguir a seção 5 do [manual técnico](manual-tecnico.md). |

## 4. Situação do acervo na entrega

- As obras das planilhas antigas estão no sistema como **Não conferidas** e já aparecem no catálogo
  público como **Consultar biblioteca** até receberem exemplares.
- Os exemplares são cadastrados à medida que os livros forem manuseados, com código BDP gerado ou com o
  código que já estiver escrito no livro.
- As quantidades das planilhas antigas ficam guardadas apenas como registro histórico.

## 5. Decisões que cabem à escola

- Prazo de empréstimo, número de renovações e limite de livros por aluno (Configurações → Empréstimos). Hoje
  o prazo de 14 dias é provisório.
- Textos do site público (Sobre, Regras, horários e contatos).
- Política de guarda dos dados dos alunos (ver [seguranca-lgpd.md](seguranca-lgpd.md)).
- Quem guarda as cópias de segurança fora do servidor e por quanto tempo.
