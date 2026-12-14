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

];
