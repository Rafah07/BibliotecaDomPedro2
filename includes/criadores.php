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

    // Frase abaixo do título "Criadores".
    'pessoas_descricao' => 'Alunos do 3º A de 2026 do curso técnico de Design e Desenvolvimento de Websites, Aplicativos e Mobile, oferecido pelo Senac.',

    // Quem criou o site. Para outra pessoa, copie o bloco inteiro.
    'pessoas' => [
        [
            'nome' => 'Rafaella Gomes',
            'foto' => '',       // arquivo em assets/img/criadoras/ (quadrado, ~400 px)
            'papel' => 'Desenvolvedora do site',
            'bio' => '',
            'links' => [
                'linkedin' => 'https://www.linkedin.com/in/rafaellagomes-dev',
                'github' => 'https://github.com/Rafah07',
                'site' => '',
            ],
        ],
        [
            'nome' => 'Kezia Azevedo',
            'foto' => 'assets/img/criadoras/kezia.jpg',
            'papel' => 'Apoio técnico',
            'bio' => '',
            'links' => ['linkedin' => 'https://www.linkedin.com/in/kezia-azevedo-4aaa92345', 'github' => '', 'site' => ''],
        ],
        [
            'nome' => 'Taynã Vitória Prudêncio',
            'foto' => 'assets/img/criadoras/tayna.jpg',
            'papel' => 'Apoio técnico',
            'bio' => '',
            'links' => ['linkedin' => '', 'github' => '', 'site' => ''],
        ],
        [
            'nome' => 'Maria Cecília de Sá',
            'foto' => 'assets/img/criadoras/maria-cecilia.jpg',
            'papel' => 'Apoio técnico',
            'bio' => '',
            'links' => ['linkedin' => '', 'github' => 'https://github.com/Ceciliyn', 'site' => ''],
        ],
        [
            'nome' => 'Ralley Conceição',
            'foto' => 'assets/img/criadoras/ralley.jpg',
            'papel' => 'Apoio técnico',
            'bio' => '',
            'links' => ['linkedin' => 'https://www.linkedin.com/in/ralleycomceicao-concei%C3%A7%C3%A3o-980176423', 'github' => 'https://github.com/Ryan-ralley', 'site' => ''],
        ],
    ],

    // Quem orientou e apoiou o projeto (mesmo formato de 'pessoas').
    'orientacao' => [
        [
            'nome' => 'Higor Lourenço',
            'foto' => 'assets/img/criadoras/higor.jpg',
            'papel' => 'Orientador',
            'bio' => 'Professor do Senac no curso técnico de Design e Desenvolvimento de Websites, Aplicativos e Mobile. Deu apoio e ajudou as alunas durante a criação do site.',
            'links' => ['linkedin' => '', 'github' => '', 'site' => ''],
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
