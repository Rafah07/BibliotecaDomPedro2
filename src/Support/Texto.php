<?php

namespace Biblioteca\Support;

/**
 * Limpeza e comparação de textos vindos das planilhas.
 * A limpeza preserva acentos e caracteres especiais; só a "chave" de comparação os remove.
 */
final class Texto
{
    /**
     * Remove espaços extras, caracteres invisíveis e aspas/pontuação soltas nas pontas.
     * Devolve null quando não sobra conteúdo.
     */
    public static function limpar(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $texto = (string)$valor;
        if (!mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }
        // Caracteres de controle, BOM e espaços de largura zero.
        $texto = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200D}\x{FEFF}]/u', '', $texto);
        $texto = str_replace(["\u{00A0}", "\t", "\r", "\n"], ' ', $texto);
        $texto = preg_replace('/\s+/u', ' ', $texto);
        $texto = trim($texto, " \"'`´“”‘’;,|_*");
        $texto = trim($texto);
        // Traços soltos nas pontas ("- Dom Casmurro -"), sem mexer em hífens internos nem em sinais de números.
        $texto = trim(preg_replace('/^[-–—.\s]+(?=\p{L})|(?<=\p{L}|\d|\))\s+[-–—]+$/u', '', $texto));
        return $texto === '' ? null : $texto;
    }

    /** Letras latinas acentuadas e suas versões sem acento (não depende das extensões intl ou iconv). */
    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y', 'š' => 's', 'ž' => 'z',
        'æ' => 'ae', 'œ' => 'oe', 'ß' => 'ss',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ā' => 'A',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ē' => 'E',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ī' => 'I',
        'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Ō' => 'O',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ū' => 'U',
        'Ç' => 'C', 'Ñ' => 'N', 'Ý' => 'Y', 'Š' => 'S', 'Ž' => 'Z', 'Æ' => 'AE', 'Œ' => 'OE',
    ];

    /**
     * Remove os acentos. A tabela acima cobre o português e as línguas latinas comuns em
     * qualquer instalação (o iconv do Windows/XAMPP troca "í" por "?" e a extensão intl
     * costuma estar desligada); o intl, se existir, só cuida de letras fora da tabela.
     */
    public static function semAcento(string $texto): string
    {
        $texto = strtr($texto, self::ACENTOS);
        if (class_exists(\Normalizer::class) && preg_match('/[^\x00-\x7F]/', $texto)) {
            $decomposto = \Normalizer::normalize($texto, \Normalizer::FORM_D);
            if ($decomposto !== false) {
                $texto = preg_replace('/\p{Mn}+/u', '', $decomposto) ?? $texto;
            }
        }
        return $texto;
    }

    /**
     * Campos textuais bibliográficos guardados em LETRAS MAIÚSCULAS (título, autor, editora, edição,
     * assunto, palavras-chave, observações). ISBN, código BDP, CDD, idioma e sinopse não entram.
     */
    public const CAMPOS_MAIUSCULOS = ['titulo', 'subtitulo', 'editora', 'edicao', 'assunto', 'palavras_chave', 'observacoes_internas'];

    /** "O pequeno príncipe" → "O PEQUENO PRÍNCIPE" (UTF-8: acentos e cedilha preservados). null fica null. */
    public static function maiusculas(?string $texto): ?string
    {
        if ($texto === null || $texto === '') {
            return $texto;
        }
        if (!mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }
        return mb_strtoupper($texto, 'UTF-8');
    }

    /** Palavras que indicam entidade (não pessoa): "BRASIL, MINISTÉRIO DA EDUCAÇÃO" não é invertido. */
    private const AUTOR_ENTIDADE = ['ministerio', 'secretaria', 'governo', 'instituto', 'universidade', 'editora', 'fundacao', 'associacao', 'conselho',
        'departamento', 'escola', 'colegio', 'faculdade', 'biblioteca', 'museu', 'centro', 'sociedade', 'comissao', 'congresso', 'prefeitura', 'estado',
        'brasil', 'ltda', 'companhia', 'cia', 'org', 'orgs', 'coord', 'ed', 'eds', 'trad', 'ilustr', 'et', 'al', 'pe', 'padre', 'frei', 'sir', 'dom', 'scj'];
    /** Fim de sobrenome composto ("MELO NETO, JOÃO CABRAL DE") e partículas no início ("DEL PRIORE, MARY"). */
    private const AUTOR_SUFIXO = ['neto', 'filho', 'junior', 'jr', 'sobrinho'];
    private const AUTOR_PARTICULA = ['de', 'del', 'della', 'da', 'di', 'do', 'dos', 'das', 'van', 'von', 'le', 'la'];

    /**
     * Nome do autor na ordem natural: "CUNHA, CECÍLIA" → "CECÍLIA CUNHA" (e em maiúsculas).
     * Só inverte o formato "SOBRENOME, Nome" de uma pessoa: exatamente uma vírgula, sem números,
     * poucas palavras de cada lado e nenhuma palavra de entidade (ministério, editora...). Um
     * complemento entre parênteses no fim fica no fim: "CUNHA, MARIA (ORG.)" → "MARIA CUNHA (ORG.)".
     * O resto fica como está. null fica null.
     */
    public static function nomeAutor(?string $nome): ?string
    {
        if ($nome === null) {
            return null;
        }
        $nome = trim(preg_replace('/\s+/u', ' ', $nome) ?? '');
        if ($nome === '') {
            return $nome;
        }
        $extra = '';
        if (preg_match('/^(.*?)\s*(\([^()]*\))$/u', $nome, $m)) {
            [$nome, $extra] = [$m[1], ' ' . $m[2]];
        }
        if (substr_count($nome, ',') === 1 && !preg_match('/\d/u', $nome)) {
            [$sobrenome, $prenome] = array_map('trim', explode(',', $nome));
            $palavras = fn (string $x) => preg_split('/[\s.]+/u', self::semAcento(mb_strtolower($x, 'UTF-8')), -1, PREG_SPLIT_NO_EMPTY);
            $ps = $palavras($sobrenome);
            $pp = $palavras($prenome);
            // Dois nomes completos separados por vírgula ("JOSÉ LUIS NEIMBERG, CLÁUDIO TOMANINI") são
            // dois autores, não um nome invertido: só inverte quando o lado de antes é claramente sobrenome.
            $doisNomes = count($ps) >= 2 && count($pp) >= 2
                && !((in_array(end($ps), self::AUTOR_SUFIXO, true) && !in_array(end($pp), self::AUTOR_SUFIXO, true)) || in_array($ps[0], self::AUTOR_PARTICULA, true));
            // "BALDASSARE E CRISTOVÃO" é lista de pessoas; "COSTA E" no fim é parte de "COSTA E SILVA".
            $doisNomes = $doisNomes || in_array('e', $ps, true) || in_array('e', array_slice($pp, 0, -1), true);
            if ($ps && $pp && count($ps) <= 4 && count($pp) <= 5 && !$doisNomes && !preg_match('/\s[-–:]\s/u', $nome) && !array_intersect(array_merge($ps, $pp), self::AUTOR_ENTIDADE)) {
                // "FERREIRA, FÁBIO." → "FÁBIO FERREIRA" (o ponto final só fica quando é abreviação: "J.")
                if (preg_match('/\p{L}{3,}\.$/u', $prenome)) {
                    $prenome = rtrim($prenome, '.');
                }
                $nome = $prenome . ' ' . $sobrenome;
            }
        }
        return self::maiusculas(trim($nome . $extra));
    }

    /** Aplica maiusculas() aos campos bibliográficos presentes em $dados (os outros ficam como estão). */
    public static function maiusculasCampos(array $dados, array $campos = self::CAMPOS_MAIUSCULOS): array
    {
        foreach ($campos as $c) {
            if (isset($dados[$c]) && is_string($dados[$c])) {
                $dados[$c] = self::maiusculas($dados[$c]);
            }
        }
        return $dados;
    }

    /** Minúsculas, sem acentos e só com letras/números separados por um espaço. Usada para comparar. */
    public static function chave(?string $texto): string
    {
        if ($texto === null || $texto === '') {
            return '';
        }
        $texto = self::semAcento(mb_strtolower($texto, 'UTF-8'));
        $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto);
        return trim(preg_replace('/\s+/', ' ', $texto));
    }

    /**
     * Chave do autor independente da ordem dos nomes:
     * "ASSIS, Machado de" e "Machado de Assis" geram a mesma chave.
     */
    public static function chaveAutor(?string $autor): string
    {
        $palavras = array_filter(explode(' ', self::chave($autor)), fn ($p) => strlen($p) > 2 || ctype_digit($p));
        sort($palavras);
        return implode(' ', $palavras);
    }

    /** Chave da obra (título + autor) usada para encontrar registros semelhantes. */
    public static function chaveObra(?string $titulo, ?string $autor): ?string
    {
        $t = self::chave($titulo);
        if ($t === '') {
            return null;
        }
        // Artigos iniciais não mudam a obra ("O Cortiço" = "Cortiço").
        $t = preg_replace('/^(o|a|os|as|um|uma|the) /', '', $t);
        $chave = $t . '|' . self::chaveAutor($autor);
        return mb_substr($chave, 0, 255);
    }

    /** Converte para inteiro quando o texto é um número inteiro ("5", "5,0", "05"). Senão, null. */
    public static function inteiro(?string $texto): ?int
    {
        if ($texto === null) {
            return null;
        }
        $t = str_replace(' ', '', $texto);
        if (preg_match('/^[+-]?\d+$/', $t)) {
            return (int)$t;
        }
        if (preg_match('/^([+-]?\d+)[.,]0+$/', $t, $m)) {
            return (int)$m[1];
        }
        return null;
    }
}
