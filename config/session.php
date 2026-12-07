<?php

return [
    'driver' => 'stateless',
    'lifetime' => 120,
    'lottery' => [0, 100],
    'cookie' => 'nostium_session',
    'path' => '/',
    'http_only' => true,
    'same_site' => 'lax',
];
