<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | The proxies or the CDN that sit in front of the application, as a list of
    | addresses (or ranges) separated by commas, or "*" to trust whoever connects,
    | which is only safe when the container can be reached through the proxy alone.
    | Nothing is trusted by default, which is right for development.
    |
    | Behind a proxy it must be set. Without it every visitor looks like the
    | address of the proxy, so the limits that count requests by address (the
    | reservations, the reports, the recovery of tickets) are shared by everybody:
    | one person is enough to use them up and keep the real buyers out. It also
    | lets the application know that the request came over HTTPS.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
