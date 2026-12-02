<?php
/**
 * Ações de trabalho das equipes (Grupo 1, 3 e 4), comuns à Central de Equipes (equipe/api.php, com a
 * sessão temporária do participante) e ao painel (admin/etapas-api.php, com o "ator" do administrador,
 * Reorganizacao::atorAdministrador). Uma lista só de ações e as mesmas regras dos serviços: as
 * permissões são conferidas pelos serviços (participante: lote atribuído na equipe; administrador:
 * qualquer lote das equipes ainda não concluído).
 *
 * @return array|null resposta (sem 'ok') ou null quando a ação não é de trabalho das etapas
 */

use Biblioteca\Reorganizacao\Reorganizacao;
use Biblioteca\Services\AcervoException;

function reorg_equipe_executar(Reorganizacao $r, array $ator, array $p, string $base): ?array
{
    $lev = $r->levantamento();
    $et = $r->etapas();
    $int = fn (string $c) => (int)($p[$c] ?? 0);
    $sim = fn (string $c) => in_array((string)($p[$c] ?? ''), ['1', 'true', 'on'], true);
    $sep = str_contains($base, '?') ? '&' : '?';

    switch ((string)($p['acao'] ?? '')) {
        case 'novo':
            $reg = $lev->novoRegistro($ator, $int('lote'));
            return ['id' => (int)$reg['id'], 'url' => $base . $sep . 'lote=' . $reg['lote_id'] . '&reg=' . $reg['id']];
        case 'salvar':
            return $lev->salvar($ator, $int('id'), $p, $int('versao'));
        case 'liberar':
            $lev->liberar($int('id'), $ator);
            return [];
        case 'pesquisar':
            if ($ator['equipe'] !== 'grupo1') {
                throw new AcervoException('A pesquisa de obras é do Grupo 1.');
            }
            return ['obras' => array_map(fn ($o) => array_intersect_key($o, array_flip(['id', 'titulo', 'subtitulo', 'autores', 'isbn', 'editora', 'ano_publicacao', 'edicao', 'idioma', 'assunto', 'categoria_id', 'cdd', 'exemplares'])),
                $lev->pesquisarObras((string)($p['q'] ?? '')))];
        case 'sugerir':
            $lev->sugerirObra($int('id'), $int('livro_id') ?: null, $ator);
            return [];
        case 'descartar':
            $lev->descartar($int('id'), $ator, null, (string)($p['motivo'] ?? ''));
            return [];
        case 'previa_g2':
            return $lev->previaEncaminhamento(reorg_equipe_lote($r, $ator, $int('lote'), 'grupo1'));
        case 'encaminhar_g2':
            return $lev->encaminhar($int('lote'), $ator);
        case 'reservar':
            $et->reservar($ator, $int('id'), (string)$ator['equipe']);
            return [];
        case 'liberar_reserva':
            $et->liberarReserva($ator, $int('id'));
            return [];
        case 'carimbar':
            return ['codigo' => $et->marcarCarimbado($ator, $int('id'))];
        case 'carimbar_lote':
            return $et->marcarVariosCarimbados($ator, (array)($p['ids'] ?? []));
        case 'previa_g4':
            return $et->previaEncaminhamentoG4(reorg_equipe_lote($r, $ator, $int('lote'), 'grupo3'));
        case 'encaminhar_g4':
            return $et->encaminharG4($int('lote'), $ator);
        case 'conferir':
            $x = $et->conferirCodigo($ator, $int('lote'), (string)($p['codigo'] ?? ''));
            if (isset($x['exemplar'])) {
                $x['exemplar']['conservacao'] = Reorganizacao::CONSERVACAO[$x['exemplar']['estado_conservacao']] ?? '';
            }
            return $x;
        case 'confirmar':
            return $et->confirmarConferencia($ator, $int('id'), $sim('codigo_ok'), $sim('info_ok'), $sim('organizado'), $int('localizacao_id') ?: null);
        case 'organizar':
            return ['codigo' => $et->organizar($ator, $int('id'), $int('localizacao_id') ?: null)];
        case 'estante':
            return ['codigo' => $et->colocarNaEstante($ator, $int('id'), $int('localizacao_id') ?: null)];
        case 'estante_lote':
            return $et->colocarVariosNaEstante($ator, (array)($p['ids'] ?? []), $int('localizacao_id') ?: null);
        case 'desfazer_estante':
            return ['codigo' => $et->desfazerEstante($ator, $int('id'))];
        case 'problema':
            $id = $r->registrarPendencia($int('lote'), (string)($p['tipo'] ?? ''), (string)($p['descricao'] ?? ''), (string)$ator['equipe'], $ator, Reorganizacao::adminDoAtor($ator),
                ['registro_id' => $int('registro'), 'registro_exemplar_id' => $int('exemplar')]);
            return ['id' => $id];
    }
    return null;
}

/** Lote em que o ator pode trabalhar nesta equipe (para as prévias, que só leem). */
function reorg_equipe_lote(Reorganizacao $r, array $ator, int $loteId, string $equipe): int
{
    if (Reorganizacao::ehAdministrador($ator)) {
        if ($r->lote($loteId)) {
            return $loteId;
        }
        throw new AcervoException('Lote não encontrado.');
    }
    foreach ($r->lotesDaSessao((int)$ator['id']) as $l) {
        if ((int)$l['id'] === $loteId && $l['equipe'] === $equipe) {
            return $loteId;
        }
    }
    throw new AcervoException('Este lote não está atribuído a você nesta equipe.');
}
