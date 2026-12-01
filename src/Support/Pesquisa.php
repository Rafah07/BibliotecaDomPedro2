<?php

namespace Biblioteca\Support;

/**
 * Regras comuns da pesquisa das listas (parte do servidor do componente de pesquisa,
 * admin/assets/js/pesquisa.js).
 *
 * - Cada palavra digitada precisa aparecer em algum dos campos (pesquisa por parte da palavra).
 * - Sem diferenciar maiúsculas, minúsculas e acentos: no MySQL as colunas são utf8mb4_unicode_ci
 *   (o LIKE já ignora os dois); nas listas montadas em PHP, Texto::semAcento + minúsculas.
 * - Sempre com parâmetros preparados; % e _ digitados valem como texto.
 */
final class Pesquisa
{
    /** Palavras da pesquisa (no máximo $max, cada uma com até 100 caracteres). @return list<string> */
    public static function termos(?string $q, int $max = 6): array
    {
        $partes = preg_split('/\s+/u', trim((string)$q)) ?: [];
        $partes = array_values(array_filter($partes, fn ($t) => $t !== '' && mb_strlen($t) <= 100));
        return array_slice($partes, 0, $max);
    }

    /** Valor do LIKE "contém" para um termo. */
    public static function like(string $termo): string
    {
        return '%' . addcslashes($termo, '%_\\') . '%';
    }

    /**
     * Condição SQL "todas as palavras aparecem em alguma das colunas".
     * $colunas aceita expressões (ex.: "e.codigo_individual") e subconsultas com "?",
     * escritas como ['EXISTS (... a.nome LIKE ?)'] — cada "?" recebe o termo.
     * Devolve '' quando não há termos.
     * @param list<string> $colunas
     * @param list<mixed> $params recebe os valores, na ordem
     */
    public static function condicao(?string $q, array $colunas, array &$params, int $max = 6): string
    {
        $partes = [];
        foreach (self::termos($q, $max) as $termo) {
            $like = self::like($termo);
            $ou = [];
            foreach ($colunas as $coluna) {
                $n = substr_count($coluna, '?');
                $ou[] = $n ? $coluna : "$coluna LIKE ?";
                array_push($params, ...array_fill(0, max(1, $n), $like));
            }
            $partes[] = '(' . implode(' OR ', $ou) . ')';
        }
        return implode(' AND ', $partes);
    }

    /**
     * Campos de uma obra (tabela livros com o apelido $l) para condicao(): título, subtítulo,
     * editora, ISBN, autores e CDD.
     * @return list<string>
     */
    public static function camposObra(string $l = 'l'): array
    {
        return [
            "$l.titulo", "$l.subtitulo", "$l.editora", "$l.isbn",
            "EXISTS (SELECT 1 FROM livro_autores pla JOIN autores pau ON pau.id = pla.autor_id WHERE pla.livro_id = $l.id AND pau.nome LIKE ?)",
            "EXISTS (SELECT 1 FROM classificacoes_cdd pcc WHERE pcc.livro_id = $l.id AND (pcc.cdd_aprovada LIKE ? OR pcc.cdd_proposta LIKE ?))",
        ];
    }

    /** Localização atual do exemplar ($e = apelido da tabela exemplares): setor, estante, prateleira ou código do local. */
    public static function campoLocalExemplar(string $e = 'e'): string
    {
        return "EXISTS (SELECT 1 FROM localizacoes plo WHERE plo.id = $e.localizacao_id AND (plo.setor LIKE ? OR plo.estante LIKE ? OR plo.prateleira LIKE ? OR plo.codigo LIKE ?))";
    }

    /** Exemplar e a sua obra: código BDP, dados da obra e localização. @return list<string> */
    public static function camposExemplar(string $e = 'e', string $l = 'l'): array
    {
        return array_merge(["$e.codigo_individual"], self::camposObra($l), [self::campoLocalExemplar($e)]);
    }

    /** Texto normalizado para comparar (minúsculas, sem acentos, espaços simples). */
    public static function normalizar(?string ...$partes): string
    {
        $texto = implode(' ', array_map('strval', $partes));
        return trim((string)preg_replace('/\s+/u', ' ', Texto::semAcento(mb_strtolower($texto, 'UTF-8'))));
    }

    /** Para listas filtradas em PHP: todas as palavras de $q aparecem no texto dos campos? */
    public static function combina(?string $q, ?string ...$campos): bool
    {
        $termos = self::termos($q, 12);
        if (!$termos) {
            return true;
        }
        $texto = self::normalizar(...$campos);
        foreach ($termos as $t) {
            if (!str_contains($texto, self::normalizar($t))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Filtra uma lista (de arrays) em PHP pelos campos indicados.
     * @template T of array
     * @param list<T> $itens
     * @param list<string> $campos chaves de cada item
     * @return list<T>
     */
    public static function filtrar(array $itens, ?string $q, array $campos): array
    {
        if (!self::termos($q)) {
            return array_values($itens);
        }
        return array_values(array_filter($itens, function ($item) use ($q, $campos) {
            $valores = [];
            foreach ($campos as $c) {
                $v = $item[$c] ?? '';
                $valores[] = is_array($v) ? implode(' ', array_map('strval', $v)) : (string)$v;
            }
            return self::combina($q, ...$valores);
        }));
    }
}
