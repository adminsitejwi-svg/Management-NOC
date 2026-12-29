<?php

/* Wiki JWI disalin otomatis dari wiki.jwi.id lewat API-nya (app/Services/Wiki/WikiSinkron.php). Wiki sumber hanya dibaca. */
return [
    'url' => rtrim((string) env('WIKI_URL', 'https://wiki.jwi.id'), '/'),
    'token_id' => trim((string) env('WIKI_TOKEN_ID', '')),          // Profil > Access & Security > API Tokens di wiki sumber
    'token_secret' => trim((string) env('WIKI_TOKEN_SECRET', '')),  // kosong = sinkron mati
    'menit' => max(1, (int) env('WIKI_MENIT', 10)),                 // jarak antar sinkron
];
