<?php

// AV08 : adresses institutionnelles fixes, sans identifiant ni jeton partagé.
return [
    'cetsarl_url' => env('APP_ENV') === 'demo' ? env('DEMO_CET_URL', '#') : 'https://cetsarl.dgafrique.com',
    'avelis_url' => env('APP_ENV') === 'demo' ? env('DEMO_AVELIS_URL', '#') : 'https://gesimo.dgafrique.com',
];
