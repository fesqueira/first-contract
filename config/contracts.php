<?php

return [

    // Sample subcontracts shipped with the challenge (a copy of its docs/ folder).
    'samples_path' => env('CONTRACTS_SAMPLES_PATH', resource_path('contracts')),

    // Largest .docx accepted, in bytes.
    'max_file_bytes' => 20 * 1024 * 1024,

];
