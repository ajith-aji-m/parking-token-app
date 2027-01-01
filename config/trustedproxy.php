<?php

/*
 * Proxies in front of the app, such as a load balancer or a tunnel, whose word is taken
 * for the visitor's address and for https. Comma separated; none by default.
 */
return [
    'proxies' => env('TRUSTED_PROXIES'),
];
