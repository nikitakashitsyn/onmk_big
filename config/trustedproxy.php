<?php

return [
    /*
     |--------------------------------------------------------------------------
     | Trusted Proxies
     |--------------------------------------------------------------------------
     |
     | Set to "*" or a comma-separated list of reverse proxy IP addresses
     | when running behind Nginx / Traefik / load balancer.
     |
     */
    'proxies' => env('TRUSTED_PROXIES', null),
];
