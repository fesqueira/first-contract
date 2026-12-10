<?php

return [

    // Sample subcontracts shipped with the challenge (a copy of its docs/ folder).
    'samples_path' => env('CONTRACTS_SAMPLES_PATH', resource_path('contracts')),

    // Merge fields the platform knows, and the analysis conditions the field mapper reads (T13).
    'catalog_path' => env('CONTRACTS_CATALOG_PATH', resource_path('analysis/catalog.json')),
    'conditions_path' => env('CONTRACTS_CONDITIONS_PATH', resource_path('analysis/conditions.md')),

    // Largest .docx accepted, in bytes.
    'max_file_bytes' => 20 * 1024 * 1024,

];
