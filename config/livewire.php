<?php

/*
 * Seul réglage changé de Livewire (0.7.8) : les envois de fichiers temporaires (pièces jointes des notes clients)
 * jusqu'à 20 Mo au lieu de 12. Les autres valeurs sont celles de Livewire (fusion par clé de premier niveau : le
 * bloc temporary_file_upload est donc repris en entier).
 */
return [
    'temporary_file_upload' => [
        'disk' => null,
        'rules' => ['required', 'file', 'max:20480'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => ['png', 'gif', 'bmp', 'svg', 'wav', 'mp4', 'mov', 'avi', 'wmv', 'mp3', 'm4a', 'jpg', 'jpeg', 'mpga', 'webp', 'wma'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
