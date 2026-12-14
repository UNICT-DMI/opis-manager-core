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
        $key = self::spellingKey($raw);

        return $key === null ? null : (config('docenti.aliases', [])[$key] ?? $key);
    }

    /**
     * Come key() ma senza alias: identifica la singola grafia.
     *
     * @param  string|null $raw
     * @return string|null
     */
    private static function spellingKey(?string $raw): ?string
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

        return implode(' ', $tokens);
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
     * Vince la grafia usata più di recente fuori dagli anni con ordine
     * ambiguo, scartando quelle corrette da un alias (refusi, secondi nomi
     * mancanti). Le grafie con maiuscole miste ("ALLEGRA Dario") servono
     * solo a capire quale parte è il cognome quando l'ordine non è noto.
     *
     * @param  array $variants  nome grezzo => lista di anni accademici
     * @return string
     */
    public static function displayName(array $variants): string
    {
        $candidates = array_filter(array_keys($variants), function ($raw) {
            return self::spellingKey((string) $raw) === self::key((string) $raw);
        });
        if (count($candidates) === 0)
            $candidates = array_keys($variants);

        usort($candidates, function ($a, $b) use ($variants) {
            return strcmp(self::latestReliableYear($variants[$b]), self::latestReliableYear($variants[$a]))
                ?: strcmp(max($variants[$b]), max($variants[$a]));
        });

        $best = (string) $candidates[0];
        $ordered = self::surnameFirst($best);
        if ($ordered !== null)
            return self::title($ordered);

        if (self::latestReliableYear($variants[$best]) !== '')
            return self::title($best);

        foreach (array_keys($variants) as $raw) {
            $ordered = self::surnameFirst((string) $raw);
            if ($ordered !== null && self::spellingKey($ordered) === self::spellingKey($best))
                return self::title($ordered);
        }

        return self::title($best);
    }

    /**
     * @param  array $years
     * @return string  anno più recente con ordine "COGNOME NOME" affidabile, o ''
     */
    private static function latestReliableYear(array $years): string
    {
        $reliable = array_diff($years, self::AMBIGUOUS_ORDER_YEARS);

        return count($reliable) > 0 ? max($reliable) : '';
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
        $title = Str::title(trim(preg_replace('/\s+/', ' ', $value)));

        // Str::title lowercases after an apostrophe: D'Agata, Dell'Osso
        return preg_replace_callback("/(?<=['’`])\\p{Ll}/u", function (array $m) {
            return mb_strtoupper($m[0]);
        }, $title);
    }
}
