<?php

namespace App\Console\Commands;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Data\Run;
use App\Services\Docx\DocxReader;
use App\Services\Docx\InvalidDocxException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docx:read {file : A sample name (see /contracts) or a path to a .docx} {--runs : List every run with its offsets} {--json : Print the full result as JSON}')]
#[Description('Show the paragraphs and runs of a .docx body, headers and footers')]
class ReadDocx extends Command
{
    public function handle(DocxReader $reader, SampleContracts $samples): int
    {
        $file = $this->argument('file');
        $path = $samples->path($file) ?? $file;

        try {
            $document = $reader->read($path);
        } catch (InvalidDocxException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        foreach ($document->sections as $section) {
            foreach ([...$section->headers, ...$section->footers] as $ref) {
                $this->line(sprintf('Section %d · %s %s → %s%s%s', $section->index, $ref->kind->value, $ref->variant, $ref->part,
                    $ref->inherited ? ' (inherited)' : '', $ref->active ? '' : ' (not shown)'));
            }
        }

        foreach ($document->stories as $story) {
            $this->newLine();
            $this->info(sprintf('%s · %s · %d paragraphs', strtoupper($story->type->value), $story->part, count($story->paragraphs)));

            foreach ($story->paragraphs as $p) {
                if ($p->text === '' && ! $this->option('runs')) {
                    continue;
                }
                $where = $p->cell ? sprintf(' [table %d r%d c%d]', $p->cell->table, $p->cell->row, $p->cell->cell) : '';
                $this->line(sprintf('  ¶%-3d%s %s', $p->index, $where, $this->visible($p->text)));

                if ($this->option('runs')) {
                    foreach ($p->runs as $run) {
                        $this->line(sprintf('        r%-2d %4d–%-4d %s%s', $run->index, $run->start, $run->end, $this->visible($run->text), $this->flags($run)));
                    }
                }
            }
        }

        return self::SUCCESS;
    }

    private function visible(string $text): string
    {
        return '"'.str_replace(["\t", "\n"], ['→', '↵'], $text).'"';
    }

    private function flags(Run $run): string
    {
        $flags = array_keys(array_filter([
            'bold' => $run->format->bold,
            'italic' => $run->format->italic,
            'underline' => $run->format->underline,
            'caps' => $run->format->caps,
            'inserted' => $run->inserted,
        ]));
        if ($run->field) {
            $flags[] = "field {$run->field}";
        }

        return $flags ? '  <fg=gray>'.implode(', ', $flags).'</>' : '';
    }
}
