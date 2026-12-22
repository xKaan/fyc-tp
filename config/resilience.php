<?php

/*
 * Retry, coupe-circuit et repli (S3.2).
 */

return [

    // Essais au total pour un appel au modèle, le premier compris.
    'essais' => (int) env('LLM_ESSAIS', 3),

    // Le circuit s'ouvre après « seuil » échecs et reste ouvert « pause » secondes.
    'seuil' => (int) env('LLM_CIRCUIT_SEUIL', 5),
    'pause' => (int) env('LLM_CIRCUIT_PAUSE', 30),

    // Panne simulée dans l'application : 429 ou 503 remplace le premier niveau
    // par la doublure. Vide : pas de panne.
    'panne' => env('LLM_PANNE'),

];
