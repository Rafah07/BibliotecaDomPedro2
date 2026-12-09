<?php
/**
 * Conteúdo da página "Criadores do site" (biblioteca_php/criadores.php).
 *
 * Por decisão da Rafaella, esta página NÃO é editável pelo painel, nem por administradores:
 * o texto fica fixo aqui, no código, e só muda por uma alteração no repositório (GitHub).
 *
 * Campos vazios ('') simplesmente não aparecem na página. Links só são exibidos quando
 * começam com https:// (veja criadores_link_seguro()).
 */

return [
    'apresentacao' => 'Este site e o sistema da Biblioteca Dom Pedro II foram criados para organizar o acervo da biblioteca escolar, facilitar a consulta dos livros pelos alunos e simplificar o trabalho da equipe com empréstimos, devoluções e a organização das estantes.',

    // Quem criou o site. Para outra pessoa, copie o bloco inteiro.
    'pessoas' => [
        [
            'nome' => 'Rafaella',
            'papel' => '',          // ex.: 'Idealizadora e desenvolvedora'
            'bio' => '',            // texto livre; linha em branco separa parágrafos
            'links' => [
                'linkedin' => '',   // ex.: 'https://www.linkedin.com/in/seu-perfil'
                'github' => 'https://github.com/Rafah07',
                'site' => '',       // portfólio, Lattes etc.
            ],
        ],
    ],

    // Números do projeto (até dezembro de 2026).
    'numeros' => [
        ['valor' => '60 mil+', 'rotulo' => 'linhas de código'],
        ['valor' => '68', 'rotulo' => 'entregas revisadas (pull requests)'],
        ['valor' => '30', 'rotulo' => 'atualizações do banco de dados'],
    ],

    // Linha do tempo do processo de criação.
    'processo' => [
        ['quando' => 'Setembro de 2026', 'titulo' => 'A ideia e o primeiro protótipo', 'icone' => 'lightbulb',
            'texto' => 'O projeto começou como um protótipo visual do site, com o catálogo e as páginas da biblioteca, para mostrar como seria a consulta dos livros pela internet.'],
        ['quando' => 'Outubro de 2026', 'titulo' => 'Painel da equipe e banco de dados', 'icone' => 'database-backup',
            'texto' => 'Veio a área restrita com login, o banco de dados MySQL, o cadastro de livros, a classificação CDD e a importação da planilha com o acervo real da biblioteca.'],
        ['quando' => 'Outubro de 2026', 'titulo' => 'Empréstimos, alunos e exemplares', 'icone' => 'book-open-check',
            'texto' => 'O sistema passou a registrar empréstimos, devoluções, renovações e atrasos, a importar os alunos e a identificar cada exemplar pelo código BDP, com etiquetas e localização nas estantes.'],
        ['quando' => 'Novembro de 2026', 'titulo' => 'Site público, relatórios e ajuda', 'icone' => 'globe',
            'texto' => 'O catálogo público ganhou busca, filtros e a disponibilidade de cada livro. O painel ganhou relatórios em PDF, CSV e Excel e uma Central de Ajuda com tutoriais.'],
        ['quando' => 'Novembro de 2026', 'titulo' => 'Segurança, visual e publicação', 'icone' => 'shield-check',
            'texto' => 'Depois de uma auditoria de segurança e de testes automáticos, o visual foi modernizado, com versão para celular e modo escuro, e o site foi publicado em bibliotecadompedro.com.br.'],
        ['quando' => 'Dezembro de 2026', 'titulo' => 'Melhorias contínuas', 'icone' => 'sparkles',
            'texto' => 'O sistema segue sendo ajustado com o uso real da biblioteca: organização do acervo, gêneros da planilha, conferência das obras e novos detalhes pedidos pela equipe.'],
    ],

    // Ferramentas usadas na criação.
    'tecnologias' => [
        ['nome' => 'PHP', 'descricao' => 'a linguagem do site e do painel'],
        ['nome' => 'MySQL', 'descricao' => 'o banco de dados do acervo'],
        ['nome' => 'HTML, CSS e JavaScript', 'descricao' => 'as telas, sem frameworks'],
        ['nome' => 'Git e GitHub', 'descricao' => 'o histórico de cada mudança'],
        ['nome' => 'Hostinger', 'descricao' => 'a hospedagem do site'],
        ['nome' => 'Claude (Anthropic)', 'descricao' => 'assistente de inteligência artificial usado no desenvolvimento'],
    ],

    // Agradecimentos (opcional; vazio = a seção não aparece).
    'agradecimentos' => '',
];
