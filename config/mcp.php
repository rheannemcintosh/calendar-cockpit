<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Anyone can ask to register as a client of the MCP server, so only these
    | addresses can be sent a sign-in: the Claude apps, and programs on your
    | own machine, such as Claude Code and the MCP inspector.
    |
    */

    'redirect_domains' => [
        'https://claude.ai',
        'http://localhost',
    ],

];
