<?php

namespace App\Services\Mapping;

/**
 * One section of the analysis conditions: a general rule, or how a catalog field usually appears.
 */
final readonly class Condition
{
    /**
     * @param  list<string>  $cues  e.g. "commence the work on {value}"
     */
    public function __construct(
        public string $title,
        public ?string $code,
        public array $cues,
        public string $text,
    ) {}

    /** The condition as the AI reads it. */
    public function asText(): string
    {
        return '## '.$this->title."\n".($this->code ? 'Code: '.$this->code."\n" : '').$this->text;
    }
}
