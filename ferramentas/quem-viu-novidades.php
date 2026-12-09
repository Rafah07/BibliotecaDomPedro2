<?php
/**
 * Mostra quem já viu cada aviso de novidade do painel (clicou em "Ok, entendi") e quem ainda não viu.
 * Só leitura. Uso: php ferramentas/quem-viu-novidades.php
 * Na Hostinger, por cron: /usr/bin/php /home/USUARIO/domains/DOMINIO/public_html/ferramentas/quem-viu-novidades.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../admin/includes/novidades.php';

$perfis = ['administrador' => 'Administrador', 'bibliotecaria' => 'Bibliotecária'];
foreach (NOVIDADES as $chave => $n) {
    echo $n['titulo'] . " ($chave)\n";
    $linhas = db_query("SELECT u.nome, u.perfil, u.ativo, u.excluido_em,
                               (SELECT MIN(a.criado_em) FROM acoes_administrativas a WHERE a.usuario_id = u.id AND a.acao = 'novidade.vista' AND a.entidade = 'novidade' AND a.entidade_id = ?) AS visto_em
                        FROM administradores u ORDER BY u.perfil DESC, u.nome", [$n['numero']])->fetchAll(PDO::FETCH_ASSOC);
    foreach ($linhas as $l) {
        if ($l['excluido_em'] !== null) {
            continue;
        }
        echo '  - ' . $l['nome'] . ' (' . ($perfis[$l['perfil']] ?? $l['perfil']) . ($l['ativo'] ? '' : ', inativa') . '): '
            . ($l['visto_em'] ? 'viu em ' . date('d/m/Y H:i', strtotime($l['visto_em'])) : 'ainda não viu') . "\n";
    }
}

// Lembretes do calendário (lista de alunos todo mês, revisão do início do ano): quem clicou em Ok e quando.
echo "\nLembretes confirmados (mais recentes primeiro)\n";
$lembretes = db_query("SELECT a.entidade, a.entidade_id, u.nome, MIN(a.criado_em) AS visto_em FROM acoes_administrativas a JOIN administradores u ON u.id = a.usuario_id
                       WHERE a.acao = 'lembrete.visto' GROUP BY a.entidade, a.entidade_id, u.id, u.nome ORDER BY visto_em DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
if (!$lembretes) {
    echo "  (nenhum ainda)\n";
}
foreach ($lembretes as $l) {
    $p = (string)$l['entidade_id'];
    $qual = $l['entidade'] === 'lembrete-anual' ? 'Revisão do ano ' . $p : 'Lista de alunos de ' . substr($p, 4, 2) . '/' . substr($p, 0, 4);
    echo '  - ' . $qual . ': ' . $l['nome'] . ' em ' . date('d/m/Y H:i', strtotime($l['visto_em'])) . "\n";
}
