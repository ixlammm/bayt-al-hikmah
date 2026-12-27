<?php

return [
    /*
     * The internal Model2Vec service (see embeddings/). It runs
     * minishlab/potion-multilingual-128M locally on CPU and produces
     * 256-dimensional vectors. No external API or quota is involved.
     */
    'url' => env('MODEL2VEC_URL', 'http://127.0.0.1:8091'),
    'token' => env('MODEL2VEC_TOKEN'),
    'model' => env('MODEL2VEC_MODEL', 'minishlab/potion-multilingual-128M'),
    'dimensions' => (int) env('MODEL2VEC_DIMENSIONS', 256),
    'timeout' => (int) env('MODEL2VEC_TIMEOUT', 60),
];
