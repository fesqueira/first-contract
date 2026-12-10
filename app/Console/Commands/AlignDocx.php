<?php

namespace App\Console\Commands;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\Alignment\AlignmentStatus;
use App\Services\Docx\Alignment\ParagraphAligner;
use App\Services\Docx\DocxReader;
use App\Services\Docx\InvalidDocxException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docx:align {files?* : Sample names or .docx paths (default: all samples)} {--only= : Show only one status: identical, values_differ, wording_differs, only_in_some}')]
#[Description('Align the paragraphs of several .docx files and show how each row differs')]
class AlignDocx extends Command
{
    private const MARKS = [
        'identical' => '<fg=gray>=</>',
        'values_differ' => '<fg=yellow>V</>',
        'wording_differs' => '<fg=red>W</>',
        'only_in_some' => '<fg=magenta>∅</>',
    ];

    public function handle(DocxReader $reader, SampleContracts $samples, ParagraphAligner $aligner): int
    {
        $files = $this->argument('files') ?: $samples->names();
        try {
            $documents = array_map(fn (string $file) => $reader->read($samples->path($file) ?? $file), $files);
            $alignment = $aligner->align($documents);
        } catch (InvalidDocxException|\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($alignment->documents as $i => $name) {
            $this->line(sprintf('  [%d] %s', $i, $name));
        }
        $this->line('  = identical   V values differ   W wording differs   ∅ only in some');

        $only = $this->option('only');
        $heading = false;
        foreach ($alignment->rows as $row) {
            if ($only && $row->status->value !== $only) {
                continue;
            }
            $group = $row->story->value.($row->heading ? ' · '.$row->heading : '');
            if ($group !== $heading) {
                $this->newLine();
                $this->info(strtoupper($group));
                $heading = $group;
            }
            $texts = $row->texts();
            $this->line(sprintf(' %s %s', self::MARKS[$row->status->value], $this->clip($texts[0] ?? '—')));
            if ($row->status !== AlignmentStatus::Identical) {
                foreach (array_slice($texts, 1, null, true) as $d => $text) {
                    $this->line(sprintf('     <fg=gray>[%d]</> %s', $d, $this->clip($text ?? '—')));
                }
            }
        }

        $this->newLine();
        foreach (AlignmentStatus::cases() as $status) {
            $this->line(sprintf('  %-16s %d rows', $status->value, count($alignment->rowsWith($status))));
        }

        return self::SUCCESS;
    }

    private function clip(string $text): string
    {
        $text = str_replace(["\t", "\n"], ' ', $text);

        return mb_strlen($text) > 110 ? mb_substr($text, 0, 109).'…' : $text;
    }
}
