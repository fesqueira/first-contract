<?php

namespace App\Services\Mapping;

/** The AI could not be reached or gave an answer that cannot be read. The mapper falls back to the rules. */
final class AiUnavailable extends \RuntimeException {}
