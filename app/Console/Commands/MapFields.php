<?php

namespace App\Console\Commands;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\DocxReader;
use App\Services\Docx\Fields\FieldDetector;
use App\Services\Docx\InvalidDocxException;
use App\Services\Mapping\FieldKind;
use App\Services\Mapping\FieldMapper;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docx:map {files?* : Sample names or .docx paths (default: all samples)} {--rules : Use the rule-based fallback even when an AI key is set}')]
#[Description('Map the fields of several .docx files to the catalog (AI when a key is set, rules otherwise)')]
class MapFields extends Command
{
    private const KINDS = ['varies' => 'Values that change', 'constant' => 'Values that never change', 'prose' => 'Written for each contract'];

    public function handle(DocxReader $reader, SampleContracts $samples, ParagraphAligner $aligner, FieldDetector $detector, FieldMapper $mapper): int
    {
        $files = $this->argument('files') ?: $samples->names();
        try {
            $documents = array_map(fn (string $file) => $reader->read($samples->path($file) ?? $file), $files);
            $alignment = $aligner->align($documents);
            $mapping = $mapper->map($alignment, $detector->detect($alignment, $documents), $documents, ! $this->option('rules'));
        } catch (InvalidDocxException|\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($mapping->documents as $i => $name) {
            $this->line(sprintf('  [%d] %s', $i, $name));
        }
        $this->line('  Mapped by: '.($mapping->source->value === 'ai' ? 'AI ('.config('services.openai.model').')' : 'rules'));

        foreach (FieldKind::cases() as $kind) {
            $fields = array_filter($mapping->fields, fn ($f) => $f->kind === $kind);
            if (! $fields) {
                continue;
            }
            $this->newLine();
            $this->info(strtoupper(self::KINDS[$kind->value]));
            foreach ($fields as $mapped) {
                $value = str_replace(["\t", "\n"], ' ', $mapped->field->values[0]);
                $this->line(sprintf(
                    '  %-4s %-40s %s  <fg=gray>(%d %s)</>',
                    $mapped->field->id,
                    $mapped->code ?? '<fg=yellow>— no code —</>',
                    mb_strlen($value) > 60 ? mb_substr($value, 0, 59).'…' : $value,
                    count($mapped->field->occurrences),
                    count($mapped->field->occurrences) === 1 ? 'place' : 'places',
                ));
                if ($this->output->isVerbose()) {
                    $this->line('       <fg=gray>'.$mapped->reason.'</>');
                }
                foreach ($mapped->issues as $issue) {
                    $this->line('       <fg=yellow>! '.$issue.'</>');
                }
            }
        }

        if ($mapping->notes) {
            $this->newLine();
            foreach ($mapping->notes as $note) {
                $this->line('  <fg=gray>'.$note.'</>');
            }
        }

        return self::SUCCESS;
    }
}
