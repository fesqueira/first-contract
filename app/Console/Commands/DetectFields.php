<?php

namespace App\Console\Commands;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\DocxReader;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Docx\InvalidDocxException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docx:fields {files?* : Sample names or .docx paths (default: all samples)}')]
#[Description('Find the values that change between several .docx files and group repeated ones into fields')]
class DetectFields extends Command
{
    public function handle(DocxReader $reader, SampleContracts $samples, ParagraphAligner $aligner, FieldDetector $detector): int
    {
        $files = $this->argument('files') ?: $samples->names();
        try {
            $documents = array_map(fn (string $file) => $reader->read($samples->path($file) ?? $file), $files);
            $fields = $detector->detect($aligner->align($documents), $documents);
        } catch (InvalidDocxException|\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($fields->documents as $i => $name) {
            $this->line(sprintf('  [%d] %s', $i, $name));
        }

        foreach ($fields->fields as $field) {
            $this->newLine();
            $this->info(sprintf('%s  %d %s', $field->id, count($field->occurrences), count($field->occurrences) === 1 ? 'place' : 'places'));
            foreach ($field->values as $d => $value) {
                $this->line(sprintf('     <fg=gray>[%d]</> %s', $d, $value));
            }
            foreach ($field->occurrences as $occurrence) {
                $location = $occurrence->locations[0];
                $this->line(sprintf(
                    '     <fg=gray>·</> %s%s, paragraph %d, run %s%s%s',
                    $occurrence->story->value,
                    $occurrence->heading ? ' · '.$occurrence->heading : '',
                    $location->paragraph,
                    implode('+', $location->runs),
                    $location->wholeRuns ? '' : ' (part of the run)',
                    $occurrence->uppercase ? ' <fg=yellow>in capitals</>' : '',
                ));
            }
        }

        $this->newLine();
        $this->line(sprintf('  %d fields in %d places', count($fields->fields), array_sum(array_map(fn ($f) => count($f->occurrences), $fields->fields))));

        return self::SUCCESS;
    }
}
