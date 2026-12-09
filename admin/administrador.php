<?php
/**
 * Cadastro e edição de uma conta de administrador (?id= para editar). Único perfil (migração 200):
 * toda conta tem acesso total; o campo Função só identifica a pessoa.
 * Ações (POST com CSRF): salvar (dados e situação), senha (redefinir a senha) e excluir (migração 280:
 * a conta some da lista e não entra mais; o histórico continua mostrando o nome).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/administradores.php';

$usuario = administradores_iniciar();
$id = (int)($_GET['id'] ?? 0) ?: null;
$conta = $id ? administradores_repo()->buscar($id) : null;
if ($id && !$conta) {
    http_response_code(404);
    admin_pagina_erro('Conta não encontrada', 'A conta solicitada não existe.', 'user-x');
    exit;
}
$propria = $conta && $conta['id'] === $usuario['id'];
$valores = $conta ?? ['nome' => '', 'email' => '', 'cargo' => '', 'ativo' => true];
$erros = [];
$errosSenha = null;
$falha = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    admin_exigir_csrf();
    $acao = admin_param($_POST, 'acao');
    try {
        if ($acao === 'excluir' && $conta) {
            if (admin_param($_POST, 'confirmar') !== '1') {
                $falha = 'Marque a confirmação para excluir a conta.';
            } else {
                $r = administradores_repo()->excluir($conta['id'], (int)$usuario['id']);
                registrar_acao('usuario.excluir', 'administrador', $conta['id'], ['nome' => $r['nome'], 'email' => $r['email']]);
                admin_flash('sucesso', 'Administrador excluído.', $r['nome'] . ' não consegue mais entrar no painel e saiu da lista. O histórico do que essa pessoa fez continua guardado com o nome dela.');
                admin_redirecionar(admin_url('administradores'));
            }
        } elseif ($acao === 'senha' && $conta) {
            $nova = (string)($_POST['senha'] ?? '');
            $errosSenha = auth_senha_problema($nova, (string)($_POST['senha_confirmacao'] ?? ''));
            if (!$errosSenha) {
                $hash = password_hash($nova, PASSWORD_DEFAULT);
                // Senha provisória (migração 310): a pessoa cria uma senha só dela ao entrar.
                $provisoria = !$propria && admin_param($_POST, 'trocar_proximo') === '1';
                administradores_repo()->definirSenha($conta['id'], $hash, $propria ? false : $provisoria);
                if ($propria) {
                    auth_renovar_marca_senha($hash);
                }
                registrar_acao('usuario.redefinir_senha', 'administrador', $conta['id'], ['email' => $conta['email'], 'provisoria' => $provisoria]);
                admin_flash('sucesso', 'Senha redefinida.', $propria
                    ? 'Sua nova senha já está valendo.'
                    : 'Entregue a senha provisória a ' . $conta['nome'] . ' pessoalmente (não por e-mail ou grupo). As sessões abertas com a senha antiga foram encerradas.'
                        . ($provisoria && administradores_repo()->temTrocaSenha() ? ' Ao entrar com ela, o painel vai pedir que ' . $conta['nome'] . ' crie uma senha nova, só dela.' : ''));
                admin_redirecionar(admin_url('administrador') . '?id=' . $conta['id']);
            }
        } elseif ($acao === 'salvar') {
            $post = $_POST;
            if ($propria) {
                // Ninguém desativa a própria conta (evita ficar sem acesso por engano).
                $post['ativo'] = '1';
            }
            [$dados, $erros] = administradores_validar($post, $conta['id'] ?? null);
            $valores = $dados + $valores;
            // Nível de acesso (migração 270). Ninguém muda o próprio nível, e sempre fica ao menos um administrador ativo.
            $perfilNovo = array_key_exists(admin_param($_POST, 'perfil'), AUTH_PERFIS) ? admin_param($_POST, 'perfil') : ($conta['perfil'] ?? 'administrador');
            if ($propria) {
                $perfilNovo = $conta['perfil'] === 'bibliotecaria' ? 'bibliotecaria' : 'administrador';
            }
            $valores['perfil'] = $perfilNovo;
            if (!$erros && $conta && $perfilNovo !== 'administrador' && $conta['perfil'] !== 'bibliotecaria'
                && (int)db_query("SELECT COUNT(*) FROM administradores WHERE ativo = 1 AND perfil <> 'bibliotecaria' AND excluido_em IS NULL AND id <> ?"
                    . (administradores_repo()->temTrocaSenha() ? ' AND protegida = 0' : ''), [$conta['id']])->fetchColumn() === 0) {
                $erros['perfil'] = 'Esta é a única conta com nível Administrador. Cadastre outra conta de administrador antes de mudar o nível desta.';
            }
            if (!$erros) {
                if ($conta) {
                    $alteracoes = administradores_repo()->atualizar($conta['id'], $dados['nome'], $dados['email'], $dados['cargo'], $dados['ativo']);
                    $perfilAntes = $conta['perfil'] === 'bibliotecaria' ? 'bibliotecaria' : 'administrador';
                    if ($perfilNovo !== $perfilAntes) {
                        db_query('UPDATE administradores SET perfil = ? WHERE id = ?', [$perfilNovo, $conta['id']]);
                        $alteracoes['perfil'] = [AUTH_PERFIS[$perfilAntes], AUTH_PERFIS[$perfilNovo]];
                    }
                    if ($alteracoes) {
                        $detalhes = [];
                        foreach ($alteracoes as $campo => [$antes, $depois]) {
                            $detalhes[$campo] = ['antes' => $antes, 'depois' => $depois];
                        }
                        registrar_acao(isset($alteracoes['ativo']) ? ($dados['ativo'] ? 'usuario.ativar' : 'usuario.desativar') : 'usuario.editar', 'administrador', $conta['id'], $detalhes);
                        admin_flash('sucesso', 'Conta atualizada.', isset($alteracoes['ativo']) && !$dados['ativo'] ? $dados['nome'] . ' não consegue mais entrar no painel.' : 'As alterações já estão valendo.');
                    } else {
                        admin_flash('aviso', 'Nenhuma alteração', 'Os dados enviados são iguais aos que já estavam cadastrados.');
                    }
                    admin_redirecionar(admin_url('administrador') . '?id=' . $conta['id']);
                }
                $novoId = administradores_repo()->criar($dados['nome'], $dados['email'], $dados['cargo'], password_hash((string)$_POST['senha'], PASSWORD_DEFAULT));
                // A senha inicial é provisória: no primeiro acesso a pessoa cria uma senha só dela (migração 310).
                administradores_repo()->marcarTrocaSenha($novoId, admin_param($_POST, 'trocar_proximo', '1') === '1');
                if ($perfilNovo !== 'administrador') {
                    db_query('UPDATE administradores SET perfil = ? WHERE id = ?', [$perfilNovo, $novoId]);
                }
                if (!$dados['ativo']) {
                    administradores_repo()->atualizar($novoId, $dados['nome'], $dados['email'], $dados['cargo'], false);
                }
                registrar_acao('usuario.cadastrar', 'administrador', $novoId, ['email' => $dados['email'], 'cargo' => $dados['cargo'] ?: 'Administrador']);
                admin_flash('sucesso', 'Administrador cadastrado.', $dados['nome'] . ' já pode entrar no painel com o e-mail ' . $dados['email'] . ' e a senha inicial. Entregue a senha pessoalmente: no primeiro acesso, o painel pede que a pessoa crie uma senha só dela.');
                admin_redirecionar(admin_url('administradores'));
            }
        }
    } catch (RuntimeException $e) {
        if ($e instanceof PDOException) {
            error_log('[biblioteca] Erro ao salvar conta: ' . $e->getMessage());
            $falha = 'Não foi possível salvar. Tente novamente.';
        } else {
            $falha = $e->getMessage();
        }
    }
}

$v = fn (string $campo) => e((string)($valores[$campo] ?? ''));
$erro = fn (string $campo) => isset($erros[$campo]) ? '<span class="adm-field__error">' . e($erros[$campo]) . '</span>' : '';
$inv = fn (string $campo) => isset($erros[$campo]) ? ' is-invalid' : '';
$titulo = $conta ? 'Editar administrador' : 'Novo administrador';

admin_page_start('administradores', $titulo, 'Administradores', 'Contas de acesso ao painel', ['assets/css/acervo.css?v=20261115mob']);
?>

<?= acervo_breadcrumb([['Administração', admin_url('dashboard')], ['Administradores', admin_url('administradores')], [$titulo]]) ?>

<section class="adm-page-head">
    <div>
        <h1><?= e($conta ? $conta['nome'] : $titulo) ?></h1>
        <p><?= $conta
            ? 'Cadastrada em ' . admin_data_hora($conta['criado_em'], false) . ' · último acesso: ' . ($conta['ultimo_acesso'] ? admin_data_hora($conta['ultimo_acesso']) : 'nunca entrou')
            : 'A pessoa entra no painel com o e-mail e a senha inicial definidos aqui, com acesso total.' ?></p>
    </div>
    <div class="adm-page-head__actions">
        <a class="adm-button adm-button--ghost" href="<?= e(admin_url('administradores')) ?>"><?= icon('arrow-left') ?> Voltar à lista</a>
    </div>
</section>

<?= admin_flash_html() ?>
<?php if ($falha): ?><?= admin_aviso('erro', 'Não foi possível salvar.', $falha) ?><?php endif; ?>
<?php if ($erros): ?><?= admin_aviso('erro', 'Verifique os campos destacados.') ?><?php endif; ?>

<div class="adm-form-layout">
    <div class="adm-form-layout__main">
        <form class="adm-card adm-panel adm-form-section" method="post" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="salvar">
            <div class="adm-form-section__header">
                <span class="adm-step">1</span>
                <div>
                    <h2>Dados da conta</h2>
                    <p>O e-mail é usado para entrar no painel e não pode se repetir.</p>
                </div>
            </div>
            <div class="adm-form-grid">
                <label class="adm-field adm-field--full<?= $inv('nome') ?>">
                    <span class="adm-field__label">Nome completo <span class="adm-required" aria-hidden="true">*</span></span>
                    <input class="adm-input" type="text" name="nome" maxlength="150" required value="<?= $v('nome') ?>" autocomplete="off">
                    <?= $erro('nome') ?>
                </label>
                <label class="adm-field adm-field--full<?= $inv('email') ?>">
                    <span class="adm-field__label">E-mail <span class="adm-required" aria-hidden="true">*</span></span>
                    <input class="adm-input" type="email" name="email" maxlength="190" required value="<?= $v('email') ?>" autocomplete="off">
                    <?= $erro('email') ?>
                </label>
                <label class="adm-field adm-field--full<?= $inv('cargo') ?>">
                    <span class="adm-field__label">Função <span class="adm-table__muted">(opcional)</span></span>
                    <input class="adm-input" type="text" name="cargo" maxlength="<?= ADMINISTRADORES_FUNCAO_MAX ?>" value="<?= $v('cargo') ?>" placeholder="Ex.: Bibliotecária, Coordenação" autocomplete="off">
                    <span class="adm-field__hint">Só identifica a pessoa no painel.</span>
                    <?= $erro('cargo') ?>
                </label>
                <label class="adm-field adm-field--full<?= $inv('perfil') ?>">
                    <span class="adm-field__label">Nível de acesso</span>
                    <select class="adm-select" name="perfil"<?= $propria ? ' disabled' : '' ?>>
                        <?php $perfilAtual = ($valores['perfil'] ?? 'administrador') === 'bibliotecaria' ? 'bibliotecaria' : 'administrador'; ?>
                        <?php foreach (AUTH_PERFIS as $pk => $pr): ?><option value="<?= e($pk) ?>"<?= $perfilAtual === $pk ? ' selected' : '' ?>><?= e($pr) ?></option><?php endforeach; ?>
                    </select>
                    <span class="adm-field__hint"><?= $propria ? 'Você não pode mudar o seu próprio nível. ' : '' ?>Administrador: tudo. Bibliotecária (operacional): todo o trabalho da biblioteca, sem gerenciar contas, configurações e manutenção do sistema.</span>
                    <?= $erro('perfil') ?>
                </label>

                <?php if (!$conta): ?>
                    <label class="adm-field<?= isset($erros['senha']) ? ' is-invalid' : '' ?>">
                        <span class="adm-field__label">Senha inicial <span class="adm-required" aria-hidden="true">*</span></span>
                        <input class="adm-input" type="password" name="senha" minlength="<?= AUTH_SENHA_MINIMA ?>" maxlength="72" required autocomplete="new-password">
                        <span class="adm-field__hint">Pelo menos <?= AUTH_SENHA_MINIMA ?> caracteres, com letras e números.</span>
                        <?= $erro('senha') ?>
                    </label>
                    <label class="adm-field">
                        <span class="adm-field__label">Confirmação da senha <span class="adm-required" aria-hidden="true">*</span></span>
                        <input class="adm-input" type="password" name="senha_confirmacao" maxlength="72" required autocomplete="new-password">
                    </label>
                    <div class="adm-field adm-field--full">
                        <input type="hidden" name="trocar_proximo" value="0">
                        <label class="adm-check-confirm">
                            <input type="checkbox" name="trocar_proximo" value="1"<?= admin_param($_POST, 'trocar_proximo', '1') === '1' ? ' checked' : '' ?>>
                            <span><strong>Senha provisória.</strong> No primeiro acesso, o painel pede que a pessoa crie uma senha só dela.</span>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="adm-field adm-field--full">
                    <input type="hidden" name="ativo" value="0">
                    <label class="adm-check-confirm">
                        <input type="checkbox" name="ativo" value="1"<?= !empty($valores['ativo']) ? ' checked' : '' ?><?= $propria ? ' disabled' : '' ?>>
                        <span><strong>Conta ativa.</strong> Desmarque para bloquear o acesso sem apagar a conta nem o histórico de ações.</span>
                    </label>
                    <?php if ($propria): ?><input type="hidden" name="ativo" value="1"><span class="adm-field__hint">Você não pode desativar a sua própria conta.</span><?php endif; ?>
                </div>
            </div>
            <div class="adm-form-actions adm-form-actions--static">
                <a class="adm-button adm-button--ghost" href="<?= e(admin_url('administradores')) ?>">Cancelar</a>
                <button type="submit" class="adm-button adm-button--primary"><?= icon('check') ?> <?= $conta ? 'Salvar alterações' : 'Cadastrar administrador' ?></button>
            </div>
        </form>
    </div>

    <aside class="adm-form-layout__side">
        <?php if ($conta): ?>
            <form class="adm-card adm-panel adm-form-section" method="post" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="senha">
                <div class="adm-form-section__header">
                    <span class="adm-step">2</span>
                    <div>
                        <h2>Redefinir senha</h2>
                        <p><?= $propria
                            ? 'A senha atual nunca é exibida. Ao redefinir, as sessões abertas com a senha antiga são encerradas.'
                            : 'Use quando a pessoa esqueceu a senha. Crie uma senha provisória e entregue pessoalmente; ao entrar, ela cria uma senha só dela. As sessões abertas com a senha antiga são encerradas.' ?></p>
                    </div>
                </div>
                <?php if ($errosSenha): ?><?= admin_aviso('erro', $errosSenha) ?><?php endif; ?>
                <label class="adm-field">
                    <span class="adm-field__label">Nova senha</span>
                    <input class="adm-input" type="password" name="senha" minlength="<?= AUTH_SENHA_MINIMA ?>" maxlength="72" required autocomplete="new-password">
                    <span class="adm-field__hint">Pelo menos <?= AUTH_SENHA_MINIMA ?> caracteres, com letras e números.</span>
                </label>
                <label class="adm-field">
                    <span class="adm-field__label">Confirmação</span>
                    <input class="adm-input" type="password" name="senha_confirmacao" maxlength="72" required autocomplete="new-password">
                </label>
                <?php if (!$propria): ?>
                    <input type="hidden" name="trocar_proximo" value="0">
                    <label class="adm-check-confirm">
                        <input type="checkbox" name="trocar_proximo" value="1" checked>
                        <span><strong>Pedir que troque no próximo acesso.</strong> Ao entrar com a senha provisória, a pessoa precisa criar uma senha nova antes de usar o painel.</span>
                    </label>
                <?php endif; ?>
                <button type="submit" class="adm-button adm-button--ghost adm-button--block"><?= icon('key-round') ?> Redefinir senha</button>
            </form>
        <?php endif; ?>

        <?php if ($conta && !$propria): ?>
            <form class="adm-card adm-panel adm-form-section" method="post" novalidate>
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="excluir">
                <div class="adm-form-section__header">
                    <span class="adm-step">3</span>
                    <div>
                        <h2>Excluir administrador</h2>
                        <p>A conta sai da lista e a pessoa não entra mais no painel. O e-mail fica livre para uma conta nova. Empréstimos, conferências e demais registros feitos por ela continuam no histórico, com o nome dela.</p>
                    </div>
                </div>
                <label class="adm-check-confirm">
                    <input type="checkbox" name="confirmar" value="1" required>
                    <span>Confirmo a exclusão da conta de <strong><?= e($conta['nome']) ?></strong>. Não dá para desfazer.</span>
                </label>
                <button type="submit" class="adm-button adm-button--danger adm-button--block"><?= icon('trash-2') ?> Excluir administrador</button>
            </form>
        <?php elseif ($propria): ?>
            <p class="adm-field__hint">Você não pode excluir a sua própria conta. Peça a outro administrador.</p>
        <?php endif; ?>

        <section class="adm-card adm-panel adm-form-section">
            <div class="adm-form-section__header">
                <div>
                    <h2>Acesso</h2>
                    <p><?= e(ADMINISTRADORES_ACESSO) ?></p>
                </div>
            </div>
        </section>
    </aside>
</div>

<?php
admin_page_end();
