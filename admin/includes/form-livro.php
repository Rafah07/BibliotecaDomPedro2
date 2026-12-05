<?php
/**
 * Formulário de livro, usado pelo cadastro e pela edição.
 * Espera: $modo ('cadastrar' | 'editar'), $livroForm (array|null), $erros (array), $valores (array).
 * Opcional: $duplicados (livros com o mesmo título, exige confirmação), $versao (atualizado_em na edição).
 * Com o banco configurado o formulário grava de verdade (data-persistir); sem banco, só simula.
 */
// 'cadastrar' | 'editar' | 'conferir' (Conferir obra, migração 270: mesmos campos, botão "Confirmar conferência").
$editando = $modo === 'editar' || $modo === 'conferir';
$conferindo = $modo === 'conferir';
$persistir = livros_persistem();
$duplicados = $duplicados ?? [];
$categoriasForm = livros_categorias_ativas();
$idiomas = ACERVO_IDIOMAS;
if (!empty($valores['idioma']) && !in_array($valores['idioma'], $idiomas, true)) {
    array_unshift($idiomas, $valores['idioma']); // idioma vindo da planilha, mantido como está
}
$v = fn (string $campo, $padrao = '') => htmlspecialchars((string)($valores[$campo] ?? $padrao));
$erro = fn (string $campo): string => isset($erros[$campo])
    ? '<span class="adm-field__error" data-error-for="' . $campo . '">' . htmlspecialchars($erros[$campo]) . '</span>'
    : '<span class="adm-field__error" data-error-for="' . $campo . '"></span>';
$invalido = fn (string $campo): string => isset($erros[$campo]) ? ' is-invalid' : '';
$autoresForm = $valores['autores'] ?? [];
$statusAtual = $valores['status_validacao'] ?? 'aguardando_conferencia';
$opcoesStatus = [
    'validado' => 'Os dados bibliográficos foram conferidos com o livro em mãos.',
    'aguardando_conferencia' => 'O cadastro existe, mas o livro físico ainda não foi conferido.',
    'dados_incompletos' => 'Faltam informações importantes, como editora, ano ou ISBN.',
];
if ($editando) {
    $opcoesStatus['com_divergencia'] = 'Há diferença entre o cadastro e o que foi encontrado fisicamente.';
}
$capaLivro = $livroForm ?? ['titulo' => $valores['titulo'] ?? '', 'autor_principal' => $autoresForm[0] ?? '', 'cor' => '#143477'];
if (($capaLivro['titulo'] ?? '') === '') {
    $capaLivro['titulo'] = 'Título do livro';
}
?>
<form class="adm-book-form" method="post" novalidate data-livro-form data-modo="<?= $modo ?>" data-aviso-alteracoes<?= $editando ? ' data-livro-id="' . (int)$livroForm['id'] . '"' : '' ?><?= $persistir ? ' data-persistir="1"' : '' ?>>
    <?= csrf_campo() ?>
    <?php foreach (($camposOcultos ?? []) as $nomeOculto => $valorOculto): ?><input type="hidden" name="<?= e($nomeOculto) ?>" value="<?= e($valorOculto) ?>"><?php endforeach; ?>
    <?php if ($editando): ?>
        <input type="hidden" name="versao" value="<?= e((string)($versao ?? '')) ?>">
        <?php // Dados como estavam ao abrir o formulário: base da comparação se outra pessoa salvar antes (migração 190). ?>
        <input type="hidden" name="base" value="<?= e(json_encode($baseEdicao ?? [], JSON_UNESCAPED_UNICODE)) ?>">
        <?php if (!empty($conflito)) { include __DIR__ . '/conflito-edicao.php'; } ?>
    <?php endif; ?>
    <?php if ($duplicados): ?>
        <div class="adm-notice adm-notice--amber" role="alert">
            <?= icon('copy') ?>
            <div class="adm-notice__content">
                <strong>Encontramos <?= count($duplicados) > 1 ? count($duplicados) . ' obras parecidas' : 'uma obra parecida' ?> no acervo.</strong>
                <p>Confira se não é a mesma obra antes de cadastrar. Edições diferentes de uma mesma obra são permitidas: a decisão é sua.</p>
                <ul class="adm-dupe-list">
                    <?php foreach ($duplicados as $d): ?>
                        <li><a class="adm-link" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$d['id']) ?>" target="_blank" rel="noopener"><?= e($d['titulo']) ?></a>
                            <small><?= e(implode(' · ', array_filter([$d['autores'] ? str_replace('; ', ', ', $d['autores']) : 'Autor não informado', $d['editora'] ?? null, $d['ano_publicacao'] ?? null, $d['edicao'] ?? null, !empty($d['isbn']) ? 'ISBN ' . $d['isbn'] : null]))) ?></small>
                            <?php if (!empty($d['motivos'])): ?><small class="adm-text-warn"><?= e(ucfirst(implode(', ', $d['motivos']))) ?> · <?= (int)($d['exemplares'] ?? 0) ?> exemplar(es)</small><?php endif; ?>
                            <?php if (!empty($retornoExemplar)): ?><a class="adm-button adm-button--ghost adm-button--sm" href="<?= e(admin_url('cadastrar-exemplar') . '?livro=' . (int)$d['id'] . $retornoExemplar) ?>"><?= icon('book-plus') ?> Usar esta obra</a><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul>
                <label class="adm-check-confirm"><input type="checkbox" name="confirmar_duplicidade" value="1"> <span>Conferi as obras acima: é outra obra ou outra edição. Cadastrar mesmo assim.</span></label>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($erros): ?>
        <div class="adm-notice adm-notice--red" role="alert" data-form-errors>
            <?= icon('circle-alert') ?>
            <div>
                <strong>Não foi possível salvar as informações.</strong>
                <p>Verifique os campos destacados e tente novamente.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="adm-notice adm-notice--red" role="alert" data-form-errors hidden>
            <?= icon('circle-alert') ?>
            <div>
                <strong>Não foi possível salvar as informações.</strong>
                <p>Verifique os campos destacados e tente novamente.</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="adm-form-layout">
        <div class="adm-form-layout__main">
            <section class="adm-card adm-panel adm-form-section" aria-labelledby="secao-principal">
                <div class="adm-form-section__header">
                    <span class="adm-step">1</span>
                    <div>
                        <h2 id="secao-principal">Informações principais</h2>
                        <p>Dados que identificam a obra e a edição.</p>
                    </div>
                </div>
                <div class="adm-form-grid">
                    <label class="adm-field adm-field--full<?= $invalido('titulo') ?>">
                        <span class="adm-field__label">Título <span class="adm-required" aria-hidden="true">*</span><span class="adm-visually-hidden">(obrigatório)</span></span>
                        <input class="adm-input" type="text" name="titulo" required maxlength="255" placeholder="Digite o título da obra" value="<?= $v('titulo') ?>" data-cover-title autocomplete="off">
                        <?= $erro('titulo') ?>
                    </label>

                    <label class="adm-field adm-field--full">
                        <span class="adm-field__label">Subtítulo <span class="adm-optional">opcional</span></span>
                        <input class="adm-input" type="text" name="subtitulo" maxlength="255" value="<?= $v('subtitulo') ?>">
                    </label>

                    <div class="adm-field adm-field--full<?= $invalido('autores') ?>">
                        <span class="adm-field__label" id="rotulo-autores">Autor ou autores</span>
                        <div class="adm-combobox" data-autores>
                            <div class="adm-chips-input">
                                <ul class="adm-chips" data-chips aria-label="Autores selecionados">
                                    <?php foreach ($autoresForm as $nomeAutor): ?>
                                        <li class="adm-chip adm-chip--removable">
                                            <?= htmlspecialchars($nomeAutor) ?>
                                            <input type="hidden" name="autores[]" value="<?= htmlspecialchars($nomeAutor) ?>">
                                            <button type="button" data-chip-remove aria-label="Remover <?= htmlspecialchars($nomeAutor) ?>"><?= icon('x') ?></button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <input type="text" class="adm-chips-input__field" placeholder="Pesquise um autor cadastrado ou digite um novo nome"
                                       role="combobox" aria-labelledby="rotulo-autores" aria-autocomplete="list" aria-expanded="false" aria-controls="lista-autores" autocomplete="off" data-autor-input>
                            </div>
                            <ul class="adm-combobox__list" id="lista-autores" role="listbox" hidden></ul>
                        </div>
                        <span class="adm-field__hint">Pressione Enter para adicionar. É possível informar mais de um autor.</span>
                        <?= $erro('autores') ?>
                    </div>

                    <label class="adm-field<?= $invalido('isbn') ?>">
                        <span class="adm-field__label">ISBN <span class="adm-optional">opcional</span></span>
                        <input class="adm-input adm-mono" type="text" name="isbn" maxlength="20" inputmode="numeric" placeholder="978-85-0000-000-0" value="<?= $v('isbn') ?>" data-isbn>
                        <span class="adm-field__hint" data-isbn-hint>Aceita ISBN-10 ou ISBN-13, com ou sem hífens.</span>
                        <?= $erro('isbn') ?>
                    </label>

                    <label class="adm-field">
                        <span class="adm-field__label">Editora <span class="adm-optional">opcional</span></span>
                        <input class="adm-input" type="text" name="editora" maxlength="150" value="<?= $v('editora') ?>" list="sugestoes-editora" data-sugestoes="editora" autocomplete="off">
                        <datalist id="sugestoes-editora"></datalist>
                        <span class="adm-field__hint">Ao digitar, aparecem as editoras já cadastradas (padronização). Um nome novo também é aceito.</span>
                    </label>

                    <label class="adm-field<?= $invalido('ano_publicacao') ?>">
                        <span class="adm-field__label">Ano de publicação</span>
                        <input class="adm-input" type="number" name="ano_publicacao" min="1450" max="<?= (int)date('Y') + 1 ?>" step="1" inputmode="numeric" placeholder="Ex.: 2019" value="<?= $v('ano_publicacao') ?>">
                        <?= $erro('ano_publicacao') ?>
                    </label>

                    <label class="adm-field">
                        <span class="adm-field__label">Edição <span class="adm-optional">opcional</span></span>
                        <input class="adm-input" type="text" name="edicao" maxlength="60" placeholder="Ex.: 2ª edição" value="<?= $v('edicao') ?>">
                    </label>

                    <label class="adm-field">
                        <span class="adm-field__label">Idioma</span>
                        <select class="adm-select" name="idioma">
                            <?php foreach ($idiomas as $idioma): ?>
                                <option<?= ($valores['idioma'] ?? 'Português') === $idioma ? ' selected' : '' ?>><?= e($idioma) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="adm-field<?= $invalido('categoria') ?>">
                        <span class="adm-field__label">Gênero / categoria <span class="adm-optional">opcional</span></span>
                        <select class="adm-select" name="categoria">
                            <option value="">Sem categoria</option>
                            <?php foreach ($categoriasForm as $cid => $cnome): ?>
                                <option value="<?= (int)$cid ?>"<?= (int)($valores['categoria'] ?? 0) === (int)$cid ? ' selected' : '' ?>><?= e($cnome) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$categoriasForm): ?><span class="adm-field__hint">Nenhuma categoria cadastrada ainda.</span><?php endif; ?>
                        <?= $erro('categoria') ?>
                    </label>

                    <label class="adm-field adm-field--full">
                        <span class="adm-field__label">Assunto <span class="adm-optional">opcional</span></span>
                        <input class="adm-input" type="text" name="assunto" maxlength="255" placeholder="Ex.: Literatura brasileira — romance" value="<?= $v('assunto') ?>">
                        <span class="adm-field__hint">Assunto principal da obra. Ajuda na pesquisa e na classificação CDD.</span>
                    </label>

                    <?php if (!$editando): ?>
                        <label class="adm-field<?= $invalido('cdd') ?>">
                            <span class="adm-field__label">CDD <span class="adm-optional">se conhecida</span></span>
                            <input class="adm-input adm-mono" type="text" name="cdd" maxlength="60" placeholder="Ex.: 869.3" value="<?= $v('cdd') ?>" autocomplete="off">
                            <span class="adm-field__hint">Deixe em branco se não souber. A CDD informada entra como sugestão e só vale depois de aprovada na Classificação CDD.</span>
                            <?= $erro('cdd') ?>
                        </label>
                        <label class="adm-field">
                            <span class="adm-field__label">Fonte da CDD <span class="adm-optional">opcional</span></span>
                            <input class="adm-input" type="text" name="cdd_fonte" maxlength="255" placeholder="Ex.: ficha catalográfica do livro" value="<?= $v('cdd_fonte') ?>">
                        </label>
                    <?php elseif ($persistir): ?>
                        <p class="adm-field adm-field--full adm-side-note"><?= icon('list-tree') ?> A CDD é registrada e aprovada pela <a class="adm-link" href="<?= e(admin_url('classificar-livro') . '?id=' . (int)$livroForm['id']) ?>">Classificação CDD</a>, com fonte e histórico.</p>
                    <?php endif; ?>
                </div>
                <div class="adm-notice adm-notice--blue adm-notice--compact" data-edition-hint hidden>
                    <?= icon('info') ?>
                    <p data-edition-hint-text></p>
                </div>
            </section>

            <section class="adm-card adm-panel adm-form-section" aria-labelledby="secao-complementar">
                <div class="adm-form-section__header">
                    <span class="adm-step">2</span>
                    <div>
                        <h2 id="secao-complementar">Informações complementares</h2>
                        <p>Ajudam na pesquisa e na recomendação de leituras.</p>
                    </div>
                </div>
                <div class="adm-form-grid">
                    <label class="adm-field<?= $invalido('numero_paginas') ?>">
                        <span class="adm-field__label">Número de páginas</span>
                        <input class="adm-input" type="number" name="numero_paginas" min="1" max="10000" inputmode="numeric" value="<?= $v('numero_paginas') ?>">
                        <?= $erro('numero_paginas') ?>
                    </label>
                    <label class="adm-field">
                        <span class="adm-field__label">Palavras-chave</span>
                        <input class="adm-input" type="text" name="palavras_chave" maxlength="255" placeholder="Separe por vírgulas: amizade, aventura" value="<?= $v('palavras_chave') ?>">
                    </label>
                    <label class="adm-field adm-field--full">
                        <span class="adm-field__label">Sinopse</span>
                        <textarea class="adm-textarea" name="sinopse" rows="5" maxlength="3000" placeholder="Resumo da obra, sem revelar o final" data-counter><?= $v('sinopse') ?></textarea>
                        <span class="adm-field__hint"><span data-counter-value>0</span>/3000 caracteres</span>
                    </label>
                    <label class="adm-field adm-field--full">
                        <span class="adm-field__label"><?= icon('shield-alert', 'adm-field__icon') ?> Observações</span>
                        <textarea class="adm-textarea adm-textarea--internal" name="observacoes_internas" rows="3" maxlength="1000" placeholder="Anotações para a equipe da biblioteca"><?= $v('observacoes_internas') ?></textarea>
                        <span class="adm-field__hint">Visível apenas para os administradores. Não aparece no catálogo público.</span>
                    </label>
                </div>
            </section>
        </div>

        <aside class="adm-form-layout__side">
            <?php if (!$persistir): ?>
            <section class="adm-card adm-panel adm-form-section" aria-labelledby="secao-capa">
                <div class="adm-form-section__header">
                    <span class="adm-step">3</span>
                    <div>
                        <h2 id="secao-capa">Capa do livro</h2>
                        <p>JPG, PNG ou WebP, até 2 MB.</p>
                    </div>
                </div>
                <div class="adm-upload" data-upload>
                    <div class="adm-upload__preview" data-upload-preview>
                        <?= acervo_capa($capaLivro, 'lg') ?>
                    </div>
                    <p class="adm-upload__status" data-upload-status>Sem imagem: será usada a capa padrão com o título.</p>
                    <input type="file" name="capa" accept="image/jpeg,image/png,image/webp" class="adm-visually-hidden" id="campo-capa" data-upload-input>
                    <div class="adm-upload__actions">
                        <label class="adm-button adm-button--ghost adm-button--sm" for="campo-capa"><?= icon('image') ?> Selecionar imagem</label>
                        <button type="button" class="adm-button adm-button--ghost adm-button--sm adm-button--danger-text" data-upload-remove disabled><?= icon('trash-2') ?> Remover imagem</button>
                    </div>
                    <span class="adm-field__error" data-error-for="capa"></span>
                </div>
            </section>
            <?php endif; ?>

            <input type="hidden" name="status_validacao" value="<?= e($statusAtual) ?>">
            <section class="adm-card adm-panel adm-form-section" aria-labelledby="secao-situacao">
                <div class="adm-form-section__header">
                    <div>
                        <h2 id="secao-situacao">Conferência</h2>
                        <?php if ($modo === 'cadastrar'): ?>
                            <p>A obra será registrada como <strong>Conferida</strong>, em seu nome e com a data de hoje.</p>
                        <?php elseif ($conferindo): ?>
                            <p>Confira os campos com o livro em mãos, corrija o que for preciso e clique em <strong>Confirmar conferência</strong>. Se tudo estiver certo, basta confirmar.</p>
                        <?php else: ?>
                            <p><?= !empty($livroForm['dados_verificados_em']) ? 'Esta obra está <strong>Conferida</strong>. Corrigir informações não muda essa situação.' : 'Esta obra ainda <strong>não foi conferida</strong>. Você pode salvar e confirmar a conferência de uma vez.' ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="adm-side-note"><?= icon('info') ?> Conferir a obra não significa que os exemplares foram encontrados. A disponibilidade depende dos exemplares cadastrados.</p>
            </section>

            <?php if ($editando): ?>
                <section class="adm-card adm-panel adm-form-section" aria-labelledby="secao-registro">
                    <div class="adm-form-section__header">
                        <div>
                            <h2 id="secao-registro">Registro</h2>
                            <p>Informações que não são alteradas por aqui.</p>
                        </div>
                    </div>
                    <dl class="adm-meta adm-meta--stack">
                        <div><dt>Origem</dt><dd><?= htmlspecialchars(ACERVO_ORIGENS[$livroForm['origem_cadastro']]) ?></dd></div>
                        <div><dt>Cadastrado em</dt><dd><?= acervo_data($livroForm['criado_em']) ?></dd></div>
                        <div><dt>Exemplares identificados</dt><dd><?= $livroForm['total_exemplares'] ?> (<?= $livroForm['disponiveis'] ?> disponíveis)</dd></div>
                    </dl>
                    <?php if ($livroForm['origem_cadastro'] === 'planilha'): ?>
                        <p class="adm-side-note"><?= icon('file-spreadsheet') ?> Os valores originais da planilha ficam preservados e não mudam com esta edição. <a class="adm-link" href="<?= e(admin_url('detalhes-livro') . '?id=' . (int)$livroForm['id'] . '#origem') ?>">Ver dados da importação</a></p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </aside>
    </div>

    <div class="adm-form-actions">
        <?php if (!$persistir): ?><p class="adm-form-actions__note"><?= icon('info') ?> Versão demonstrativa: o salvamento é apenas simulado.</p><?php endif; ?>
        <a class="adm-button adm-button--ghost" href="<?= htmlspecialchars($urlCancelar ?? ($editando ? admin_url('detalhes-livro') . '?id=' . (int)$livroForm['id'] : admin_url('acervo'))) ?>">Cancelar</a>
        <?php if ($conferindo): ?>
            <button type="submit" class="adm-button adm-button--primary" name="acao" value="verificar" data-submit><?= icon('check-check') ?> <span data-submit-label>Confirmar conferência</span></button>
        <?php elseif ($editando): ?>
            <button type="submit" class="adm-button <?= empty($livroForm['dados_verificados_em']) ? 'adm-button--ghost' : 'adm-button--primary' ?>" name="acao" value="salvar" data-submit><?= icon('check') ?> <span data-submit-label>Salvar alterações</span></button>
            <?php if ($persistir && empty($livroForm['dados_verificados_em'])): ?>
                <button type="submit" class="adm-button adm-button--primary" name="acao" value="verificar" data-submit><?= icon('check-check') ?> <span data-submit-label>Salvar e confirmar conferência</span></button>
            <?php endif; ?>
        <?php else: ?>
            <button type="submit" class="adm-button adm-button--primary" name="acao" value="salvar" data-submit><?= icon('check') ?> <span data-submit-label><?= e($rotuloCadastrar ?? 'Cadastrar obra') ?></span></button>
        <?php endif; ?>
    </div>
</form>
