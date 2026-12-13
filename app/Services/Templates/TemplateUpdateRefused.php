<?php

namespace App\Services\Templates;

/** A contract could not be added to a template or removed from it; the message says why. The template is unchanged. */
final class TemplateUpdateRefused extends \RuntimeException {}
