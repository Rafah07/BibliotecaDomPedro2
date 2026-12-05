-- =========================================================
-- 290 · Gêneros da planilha Catalogar — MySQL 8.0+ / MariaDB 10.4+
-- Biblioteca Dom Pedro II
--
-- Cadastra como CATEGORIA ("Gêneros e categorias" no painel) os 41 gêneros tirados da coluna
-- Assunto da planilha Catalogar. A coluna tinha cerca de 800 grafias diferentes (erros de digitação,
-- maiúsculas, plural); elas foram reunidas nesta lista limpa.
--
-- Só ACRESCENTA categorias. Um gênero que já existe como categoria ativa (mesmo nome, sem diferença
-- de maiúsculas ou acentos) é pulado. Nenhuma obra é ligada aqui: isso é feito, se a biblioteca
-- quiser, por database/vincular-generos.php (mostra antes o que faria). Pode rodar de novo sem problema.
-- Aplicar com: php database/migrar.php
-- =========================================================

INSERT INTO categorias (nome, descricao)
    SELECT 'Administração e economia', 'Administração, economia, gestão e marketing.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Administração e economia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Artes', 'Artes, música, cinema, fotografia e arquitetura.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Artes' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Biografias e memórias', 'Biografias, autobiografias, memórias e cartas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Biografias e memórias' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Ciências', 'Ciências naturais: biologia, física, química e astronomia.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Ciências' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Clássicos da literatura', 'Obras clássicas, brasileiras e estrangeiras.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Clássicos da literatura' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Comunicação e jornalismo', 'Comunicação e jornalismo.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Comunicação e jornalismo' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Contos', 'Livros de contos.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Contos' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Crônicas', 'Livros de crônicas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Crônicas' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Didáticos e materiais do professor', 'Livros didáticos, cadernos de atividades e manuais do professor.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Didáticos e materiais do professor' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Direito e legislação', 'Direito, Constituição, leis e estatutos.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Direito e legislação' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Educação e pedagogia', 'Educação, pedagogia, alfabetização e formação de professores.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Educação e pedagogia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Enciclopédias, dicionários e atlas', 'Obras de consulta: enciclopédias, dicionários e atlas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Enciclopédias, dicionários e atlas' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Esportes e educação física', 'Esportes, jogos e educação física.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Esportes e educação física' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Ficção', 'Ficção, aventura, mistério e histórias policiais.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Ficção' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Filosofia', 'Filosofia e ética.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Filosofia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Folclore, lendas e fábulas', 'Folclore, lendas, fábulas e mitologia.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Folclore, lendas e fábulas' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Geografia', 'Geografia, regiões e cidades.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Geografia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'História', 'História geral e de outros países.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'História' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'História de Mato Grosso', 'História, cultura e cidades de Mato Grosso.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'História de Mato Grosso' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'História do Brasil', 'História e formação do Brasil.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'História do Brasil' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Histórias em quadrinhos', 'Histórias em quadrinhos e literatura em quadrinhos.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Histórias em quadrinhos' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Informativos e revistas', 'Revistas, informativos e publicações em série.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Informativos e revistas' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Informática', 'Informática e computação.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Informática' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Literatura', 'Obras literárias em geral, antologias e estudos sobre literatura.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Literatura' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Literatura brasileira', 'Obras de autores brasileiros e ensaios sobre a literatura do Brasil.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Literatura brasileira' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Literatura estrangeira', 'Obras de autores de outros países (portuguesa, inglesa, francesa, russa e outras).' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Literatura estrangeira' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Literatura infantil', 'Livros para crianças pequenas: histórias ilustradas, contos e poesias infantis.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Literatura infantil' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Literatura infantojuvenil', 'Histórias e livros para crianças maiores e adolescentes.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Literatura infantojuvenil' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Língua portuguesa e linguística', 'Gramática, redação, ortografia e linguística.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Língua portuguesa e linguística' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Línguas estrangeiras', 'Inglês, espanhol e outras línguas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Línguas estrangeiras' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Matemática', 'Matemática e estatística.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Matemática' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Meio ambiente e agricultura', 'Ecologia, meio ambiente e agricultura.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Meio ambiente e agricultura' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Pesquisa e metodologia', 'Pesquisa, metodologia científica e bibliografias.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Pesquisa e metodologia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Poesia', 'Poemas, poesias, cordel e haicais.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Poesia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Política', 'Política e democracia.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Política' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Psicologia', 'Psicologia, comportamento e autoajuda.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Psicologia' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Religião', 'Religião, espiritualidade e teologia.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Religião' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Romance', 'Romances e novelas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Romance' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Saúde e prevenção', 'Saúde, medicina, nutrição e prevenção às drogas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Saúde e prevenção' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Sociologia e ciências sociais', 'Sociologia, antropologia, cidadania e questões sociais.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Sociologia e ciências sociais' AND arquivado_em IS NULL);

INSERT INTO categorias (nome, descricao)
    SELECT 'Teatro', 'Peças de teatro, comédias e dramas.' FROM DUAL
    WHERE NOT EXISTS (SELECT 1 FROM categorias WHERE nome = 'Teatro' AND arquivado_em IS NULL);
