<?php

/**
 * Only what differs from Livewire's own defaults (the package merges the rest, one top-level key at a time, so the
 * whole `temporary_file_upload` block has to be here).
 *
 * Owner 2026-12-28: partners could not upload their documents. New phones take 12 to 25 MB photos and the 12 MB / 5
 * minute defaults refused them before our own check could say why. Every screen still has its own, smaller limit.
 */
return [
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:30720'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 20,
        'cleanup' => true,
    ],
];
