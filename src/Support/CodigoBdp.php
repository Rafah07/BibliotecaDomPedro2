<?php

namespace Biblioteca\Support;

/**
 * Código escrito dos exemplares físicos: BDP-000001, BDP-000002...
 *
 * A identificação é feita só pela digitação do código impresso na etiqueta (sem código de
 * barras, QR Code, RFID ou NFC). Função central: todo campo que pede código BDP passa por aqui.
 *   * maiúsculas e minúsculas são equivalentes ("bdp-000001" = "BDP-000001");
 *   * espaços antes e depois são ignorados;
 *   * o hífen pode faltar ou ser trocado por espaço ("BDP000001", "BDP 000001");
 *   * as letras BDP podem faltar: só o número também vale ("12", "000012", "BDP-12" → BDP-000012);
 *   * os zeros da frente são completados (ou ignorados, quando sobram).
 * Não há correspondência aproximada: o número digitado aponta para UM código exato
 * (12 é sempre BDP-000012, nunca BDP-000120 ou BDP-001200).
 *
 * Nas pesquisas livres (título, autor, ISBN...), um número sozinho também pode ser parte de um
 * título ou de um ano ("1984"). Por isso elas usam normalizar($texto, false), que só trata como
 * código exato quando as letras BDP foram digitadas; o número sozinho continua pesquisando
 * normalmente (e encontra o código BDP que contém esse número).
 */
final class CodigoBdp
{
    public const PREFIXO = 'BDP-';
    public const DIGITOS = 6;
    public const EXEMPLO = 'BDP-000001';
    public const MAIOR = 999999;

    /**
     * Código no formato oficial (BDP-000012) ou null quando o texto não é um código.
     * Aceita "BDP-000012", "bdp 12", "BDP12", "12" e "000012".
     * Com $aceitarSoNumero = false, exige as letras BDP (pesquisas livres, ver acima).
     */
    public static function normalizar(string $texto, bool $aceitarSoNumero = true): ?string
    {
        if (!preg_match('/^(BDP\s*-?\s*)?(\d{1,12})$/i', self::limpar($texto), $m)) {
            return null;
        }
        if ($m[1] === '' && !$aceitarSoNumero) {
            return null;
        }
        $numero = ltrim($m[2], '0');
        if ($numero === '' || strlen($numero) > self::DIGITOS) {
            return null; // 0 não é código; mais de 6 números significativos não cabe no formato
        }
        return self::formatar((int)$numero);
    }

    /** O texto começa com as letras BDP (a pessoa quis digitar um código). */
    public static function temPrefixo(string $texto): bool
    {
        return (bool)preg_match('/^BDP/i', self::limpar($texto));
    }

    /** O texto é só um número que pode ser um código BDP ("12", "000012"). */
    public static function soNumero(string $texto): bool
    {
        return !self::temPrefixo($texto) && self::normalizar($texto) !== null;
    }

    /**
     * O texto começa como um código BDP ("BDP", "bdp-", "BDP-0000000"), mesmo que incompleto
     * ou errado. Serve para avisar "código inválido" em vez de pesquisar o texto como título.
     */
    public static function pareceCodigo(string $texto): bool
    {
        return (bool)preg_match('/^BDP\s*-?\s*\d*$/i', self::limpar($texto));
    }

    /** Mensagem para um texto que parece código, mas não é válido. */
    public static function mensagemInvalido(string $texto): string
    {
        return 'O código "' . mb_substr(self::limpar($texto), 0, 30) . '" não é um código BDP válido. '
            . 'Digite o número escrito na etiqueta: pode ser só o número (ex.: 12) ou o código completo (ex.: ' . self::EXEMPLO . ').';
    }

    /** Monta o código a partir do número da sequência (1 → BDP-000001). */
    public static function formatar(int $numero): string
    {
        return sprintf(self::PREFIXO . '%0' . self::DIGITOS . 'd', $numero);
    }

    /** Remove espaços (inclusive os "invisíveis" de texto colado) antes e depois. */
    private static function limpar(string $texto): string
    {
        return trim(preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', $texto) ?? $texto);
    }
}
