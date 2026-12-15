<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Valori segnaposto
    |--------------------------------------------------------------------------
    |
    | Valori del campo docente che non identificano un docente reale.
    | Sono confrontati con il nome già normalizzato (minuscolo, senza
    | apostrofi e trattini, spazi compattati) ma prima dell'ordinamento
    | dei token: "-- manca ! --" diventa "manca !".
    |
    */

    'placeholders' => [
        'manca !',
        'non assegnato',
        'test docente di',
    ],

    /*
    |--------------------------------------------------------------------------
    | Alias
    |--------------------------------------------------------------------------
    |
    | Chiavi normalizzate (token ordinati) dello stesso docente scritto in
    | modo diverso: refusi o secondi nomi mancanti. Ogni coppia condivide
    | almeno un insegnamento (codice_gomp) nei dati 2015/2016 - 2024/2025.
    | Non si usa un confronto approssimato automatico perché unirebbe
    | persone diverse (es. Giuseppe/Giuseppa Grasso, Antonio/Antonino Longo).
    |
    */

    'aliases' => [
        'chiirinos karin'              => 'chirinos karin',
        'maria marranzano'             => 'marina marranzano',
        'deodato ludovica'             => 'deodato giovanna ludovica',
        'monica pennisi'               => 'carla monica nunziatina pennisi',
        'arancio orazio'               => 'arancio ermanno orazio',
        'castorina emilio'             => 'castorina emilio salvatore',
        'caserta maurizio'             => 'caserta giacomo giuseppe maurizio',
        'calvi valeria'                => 'calvi ilia valeria',
        'costanzo massimo'             => 'costanzo massimo riccardo',
        'castro monica'                => 'castro maria monica',
        'grazia maria messina'         => 'grazia lucia maria messina',
        'alessandra la rosa'           => 'alessandra concita la rosa',
        'mazzone stefania'             => 'giulia mazzone stefania',
        'giuseppa grasso'              => 'giuseppa grasso ida',
        'letizia maria pumo'           => 'letizia maria piera pumo',
        'giulia maria varrica'         => 'giulia maria sara varrica',
        'elsayed kamel kenawi mohamed' => 'elsayed kamel kenawi mohamed mohamed',
        'gabriele lanzafame'           => 'gabriele lanzafame natale',
    ],

    /*
    |--------------------------------------------------------------------------
    | Foto
    |--------------------------------------------------------------------------
    |
    | Siti dei dipartimenti da cui il comando docenti:foto prende gli indirizzi
    | delle foto. Usano tutti lo stesso tema Drupal: l'elenco in table#persone
    | rimanda ai profili, e il profilo mostra la foto in div.avatar (assente se
    | il docente non ne ha una). www.lex ha un tema più vecchio, con l'elenco in
    | table#docenti e la foto in div#foto, che senza foto mostra un'immagine
    | vuota fuori da /foto_docenti/. www.medicina e www.architettura sono esclusi
    | perché elencano solo docenti già presenti negli altri siti.
    |
    | Gli elenchi del personale non sono completi: i docenti mancanti si cercano
    | nelle pagine corsi/<corso>/docenti dei corsi di studio di ogni sito.
    |
    | www.lex non invia il certificato intermedio, quindi la verifica fallisce
    | con le sole autorità di sistema: "certificati" lo fornisce per quell'host.
    |
    */

    'foto' => [
        'user_agent' => 'OPIS-Manager teacher photo indexer (https://github.com/UNICT-DMI/opis-manager-core)',
        'pausa_ms' => 1000,
        'elenco' => "//table[@id='persone' or @id='docenti']//td/a[@href]",
        'elenco_corso' => "//td/a[contains(@href, '/docenti/')]",
        'foto' => "//div[contains(concat(' ', normalize-space(@class), ' '), ' avatar ')]//img | //div[@id='foto']//img[contains(@src, '/foto_docenti/')]",
        'certificati' => [
            'www.lex.unict.it' => resource_path('certs/geant-tls-rsa-1.pem'),
        ],
        'siti' => [
            ['base' => 'https://web.dmi.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.biometec.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.chirmed.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dei.unict.it', 'elenchi' => ['/dipartimento/docenti']],
            ['base' => 'https://www.dfa.unict.it', 'elenchi' => ['/it/lista-rubrica-docenti']],
            ['base' => 'https://www.di3a.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dicar.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dieei.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.disfor.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.disum.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dsbga.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dsc.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dsf.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.dsps.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.gfingrassia.unict.it', 'elenchi' => ['/it/docenti']],
            ['base' => 'https://www.lex.unict.it', 'elenchi' => ['/it/persone/rubrica-docenti-e-ricercatori']],
            ['base' => 'https://www.medclin.unict.it', 'elenchi' => ['/it/content/docenti']],
        ],
    ],

];
