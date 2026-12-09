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
