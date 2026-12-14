<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Il campo insegnamento.docente è testo libero: lo stesso docente compare
 * con maiuscole e ordine di nome/cognome diversi a seconda dell'anno
 * (es. "ALLEGRA DARIO" e "DARIO ALLEGRA"). Questa classe ricava una chiave
 * stabile per raggruppare tutte le varianti dello stesso docente.
 */
class DocenteName
{
    /**
     * Anni accademici in cui i nomi interamente maiuscoli possono essere
     * sia "COGNOME NOME" sia "NOME COGNOME": non si usano per decidere
     * l'ordine del nome visualizzato se esiste un'alternativa.
     *
     * @var array
     */
    private const AMBIGUOUS_ORDER_YEARS = ['2019/2020', '2020/2021'];

    /**
     * Ritorna la chiave normalizzata del docente (token minuscoli, senza
     * accenti e apostrofi, in ordine alfabetico, con alias applicati),
     * oppure null se il valore è vuoto o un segnaposto.
     *
     * @param  string|null $raw
     * @return string|null
     */
    public static function key(?string $raw): ?string
    {
        if ($raw === null)
            return null;

        $normalized = Str::lower(Str::ascii($raw));
        $normalized = preg_replace("/['`’.\-]/u", '', $normalized);
        $normalized = trim(preg_replace('/\s+/', ' ', $normalized));

        if ($normalized === '' || in_array($normalized, config('docenti.placeholders', []), true))
            return null;

        $tokens = explode(' ', $normalized);
        sort($tokens, SORT_STRING);
        $key = implode(' ', $tokens);

        return config('docenti.aliases', [])[$key] ?? $key;
    }

    /**
     * Identificativo del docente da usare negli URL.
     *
     * @param  string $key
     * @return string
     */
    public static function slug(string $key): string
    {
        return str_replace(' ', '-', $key);
    }

    /**
     * Sceglie il nome da mostrare nel formato "Cognome Nome".
     * Le varianti con maiuscole miste ("ALLEGRA Dario", "Dario ALLEGRA")
     * indicano il cognome con certezza; altrimenti si usa la variante più
     * recente scritta come "COGNOME NOME".
     *
     * @param  array $variants  nome grezzo => lista di anni accademici
     * @return string
     */
    public static function displayName(array $variants): string
    {
        $latest = [];
        foreach ($variants as $raw => $years)
            $latest[$raw] = max($years);

        arsort($latest, SORT_STRING);

        foreach (array_keys($latest) as $raw) {
            $ordered = self::surnameFirst((string) $raw);
            if ($ordered !== null)
                return self::title($ordered);
        }

        foreach (array_keys($latest) as $raw) {
            $reliable = array_diff($variants[$raw], self::AMBIGUOUS_ORDER_YEARS);
            if (count($reliable) > 0)
                return self::title((string) $raw);
        }

        return self::title((string) array_keys($latest)[0]);
    }

    /**
     * Se il nome mescola token maiuscoli (cognome) e non (nome), ritorna
     * "COGNOME Nome"; altrimenti null perché l'ordine non è deducibile.
     *
     * @param  string $raw
     * @return string|null
     */
    private static function surnameFirst(string $raw): ?string
    {
        $tokens = preg_split('/\s+/', trim($raw));
        $surname = [];
        $name = [];

        foreach ($tokens as $token) {
            if (Str::upper($token) === $token && Str::lower($token) !== $token)
                $surname[] = $token;
            else
                $name[] = $token;
        }

        if (count($surname) === 0 || count($name) === 0)
            return null;

        return implode(' ', array_merge($surname, $name));
    }

    /**
     * @param  string $value
     * @return string
     */
    private static function title(string $value): string
    {
        return Str::title(trim(preg_replace('/\s+/', ' ', $value)));
    }
}
