<?php

namespace App\Services\Docx\Data;

final readonly class DocxDocument
{
    /**
     * @param  list<Story>  $stories  body first, then headers and footers in the order sections reference them
     * @param  list<Section>  $sections
     */
    public function __construct(
        public string $name,
        public array $stories,
        public array $sections,
        public bool $differentEvenPages,
    ) {}

    public function body(): Story
    {
        return $this->stories[0];
    }

    /** @return list<Story> */
    public function headers(): array
    {
        return $this->storiesOfType(StoryType::Header);
    }

    /** @return list<Story> */
    public function footers(): array
    {
        return $this->storiesOfType(StoryType::Footer);
    }

    public function story(string $part): ?Story
    {
        foreach ($this->stories as $story) {
            if ($story->part === $part) {
                return $story;
            }
        }

        return null;
    }

    /** @return list<Story> */
    private function storiesOfType(StoryType $type): array
    {
        return array_values(array_filter($this->stories, fn (Story $s) => $s->type === $type));
    }
}
