<?php

namespace App\Services\Mapping;

/**
 * The analysis conditions (resources/analysis/conditions.md), one Condition per "##" section.
 */
final class KnowledgeBase
{
    /** @param  list<Condition>  $conditions */
    public function __construct(public readonly array $conditions) {}

    public static function fromFile(string $path): self
    {
        $markdown = @file_get_contents($path);
        if ($markdown === false) {
            throw new \RuntimeException("The analysis conditions at {$path} cannot be read.");
        }

        return self::fromMarkdown($markdown);
    }

    public static function fromMarkdown(string $markdown): self
    {
        $conditions = [];
        foreach (array_slice(preg_split('/^## /m', $markdown), 1) as $section) {
            $lines = explode("\n", trim($section));
            $title = trim(array_shift($lines));
            $code = null;
            $cues = [];
            $text = [];
            foreach ($lines as $line) {
                if (preg_match('/^Code:\s*(\S+)/', $line, $m)) {
                    $code = $m[1];
                } elseif (preg_match('/^Cues:\s*(.+)$/', $line, $m)) {
                    $cues = array_values(array_filter(array_map('trim', explode('|', $m[1]))));
                } else {
                    $text[] = $line;
                }
            }
            $conditions[] = new Condition($title, $code, $cues, trim(implode("\n", $text)));
        }

        return new self($conditions);
    }

    /** @return list<Condition> */
    public function forCode(string $code): array
    {
        return array_values(array_filter($this->conditions, fn (Condition $c) => $c->code === $code));
    }
}
