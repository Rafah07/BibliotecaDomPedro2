<?php
/**
 * Aviso de vencimento da hospedagem e do domínio do site (Hostinger), mostrado no topo do painel
 * para os administradores: 1 mês antes, 2 semanas antes e na semana do vencimento (e depois de vencido).
 *
 * As datas ficam aqui como padrão e podem ser trocadas no .env, sem mexer no código, depois de cada
 * renovação: HOSPEDAGEM_VENCIMENTO=AAAA-MM-DD e DOMINIO_VENCIMENTO=AAAA-MM-DD.
 * O contato da criadora do site pode ser trocado com SUPORTE_CRIADORA_TELEFONE.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icones.php';

const VENCIMENTO_HOSPEDAGEM_PADRAO = '2027-11-25';
const VENCIMENTO_DOMINIO_PADRAO = '2027-11-26';
const SUPORTE_CRIADORA_TELEFONE_PADRAO = 'Rafaella Gomes, (65) 99313-7382';

/** @return list<array{nome: string, data: DateTimeImmutable}> */
function vencimentos_servicos(): array
{
    $itens = [
        ['nome' => 'a hospedagem do site', 'data' => env('HOSPEDAGEM_VENCIMENTO', VENCIMENTO_HOSPEDAGEM_PADRAO)],
        ['nome' => 'o domínio bibliotecadompedro.com.br', 'data' => env('DOMINIO_VENCIMENTO', VENCIMENTO_DOMINIO_PADRAO)],
    ];
    $lista = [];
    foreach ($itens as $item) {
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$item['data']);
        if ($data !== false) {
            $lista[] = ['nome' => $item['nome'], 'data' => $data];
        }
    }
    return $lista;
}

/**
 * Fase do aviso conforme os dias que faltam: null (ainda longe), 'mes' (até 30 dias),
 * 'quinzena' (até 14 dias), 'semana' (até 7 dias) ou 'vencido'.
 */
function vencimento_fase(int $dias): ?string
{
    return match (true) {
        $dias < 0 => 'vencido',
        $dias <= 7 => 'semana',
        $dias <= 14 => 'quinzena',
        $dias <= 30 => 'mes',
        default => null,
    };
}

/** HTML do aviso (vazio quando nada vence nos próximos 30 dias ou quem entrou não é administrador). */
function vencimentos_aviso_html(?DateTimeImmutable $hoje = null): string
{
    $usuario = auth_usuario();
    if ($usuario === null || ($usuario['perfil'] ?? '') !== 'administrador') {
        return '';
    }
    $hoje ??= new DateTimeImmutable('today');
    $linhas = [];
    $pior = null;
    $ordem = ['mes' => 1, 'quinzena' => 2, 'semana' => 3, 'vencido' => 4];
    foreach (vencimentos_servicos() as $s) {
        $dias = (int)$hoje->diff($s['data'])->format('%r%a');
        $fase = vencimento_fase($dias);
        if ($fase === null) {
            continue;
        }
        $data = $s['data']->format('d/m/Y');
        $linhas[] = match ($fase) {
            'vencido' => ucfirst($s['nome']) . ' venceu em ' . $data . '.',
            default => ucfirst($s['nome']) . ' vence em ' . $data . ($dias === 0 ? ' (hoje)' : ($dias === 1 ? ' (amanhã)' : ' (faltam ' . $dias . ' dias)')) . '.',
        };
        if ($pior === null || $ordem[$fase] > $ordem[$pior]) {
            $pior = $fase;
        }
    }
    if ($pior === null) {
        return '';
    }
    [$titulo, $tom, $papel] = match ($pior) {
        'vencido' => ['Serviço do site vencido: o site pode sair do ar', 'red', 'alert'],
        'semana' => ['O site vence nesta semana', 'red', 'alert'],
        'quinzena' => ['O site vence em 2 semanas', 'amber', 'status'],
        default => ['O site vence em 1 mês', 'amber', 'status'],
    };
    $telefone = trim((string)env('SUPORTE_CRIADORA_TELEFONE', SUPORTE_CRIADORA_TELEFONE_PADRAO));
    $contato = 'Para demais dúvidas quanto à renovação, consulte a criadora do site'
        . ($telefone !== '' ? ': ' . $telefone : '') . '.';
    $html = '<div class="adm-vencimento adm-vencimento--' . $tom . '" role="' . $papel . '">' . icon('calendar-clock')
        . '<div><strong>' . e($titulo) . '</strong>';
    foreach ($linhas as $linha) {
        $html .= '<p>' . e($linha) . '</p>';
    }
    $html .= '<p>Consulte a coordenação para estar regularizando a renovação.</p>'
        . '<p>' . e($contato) . '</p></div></div>';
    return $html;
}
