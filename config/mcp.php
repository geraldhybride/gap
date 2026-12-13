<?php

/*
 * Connecteur Claude de GAP (laravel/mcp, 0.5.0), comme dans Hybride Manager : adresses de retour OAuth permises à
 * l'enregistrement automatique des clients (claude.ai, claude.com, Claude Code en local) et origines acceptées.
 */
return [

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'http://localhost',
    ],

    'custom_schemes' => [],

    'allowed_origins' => [
        'https://claude.ai',
        'https://claude.com',
    ],

    'authorization_server' => null,

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],

    'clients' => [],

];
