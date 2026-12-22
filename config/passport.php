<?php

use App\Http\Middleware\LeaveInertiaForOtherSites;

return [

    /*
    |--------------------------------------------------------------------------
    | Passport Guard and Middleware
    |--------------------------------------------------------------------------
    |
    | Passport signs MCP clients such as Claude in to the MCP server. The guard
    | is the one people sign in to the site with before they approve a client,
    | and the middleware runs on every Passport route.
    |
    */

    'guard' => 'web',

    'middleware' => [LeaveInertiaForOtherSites::class],

    /*
    |--------------------------------------------------------------------------
    | Encryption Keys
    |--------------------------------------------------------------------------
    |
    | The keys access tokens are signed and checked with. The live site reads
    | them from here, since files on it are lost each time it scales to zero.
    | Without them, the files made by "php artisan passport:keys" are used.
    |
    */

    'private_key' => env('PASSPORT_PRIVATE_KEY'),

    'public_key' => env('PASSPORT_PUBLIC_KEY'),

    'connection' => env('PASSPORT_CONNECTION'),

];
