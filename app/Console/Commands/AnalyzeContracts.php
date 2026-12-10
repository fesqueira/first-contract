<?php

namespace App\Console\Commands;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\DocxReader;
use App\Services\Docx\InvalidDocxException;
use App\Services\Templates\ContractAnalyzer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('docx:analyze {files?* : Sample names or .docx paths (default: all samples)} {--rules : Map with the rules even when an AI key is set}')]
#[Description('Analyse the files of one template: fields and their formats, odd files, contradictions, wording that differs, values that need a decision')]
class AnalyzeContracts extends Command
{
    public function handle(DocxReader $reader, SampleContracts $samples, ContractAnalyzer $analyzer): int
    {
        $files = $this->argument('files') ?: $samples->names();
        try {
            $analysis = $analyzer->analyse(array_map(fn (string $file) => $reader->read($samples->path($file) ?? $file), $files), ! $this->option('rules'));
        } catch (InvalidDocxException|\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $set = $analysis->fields;
        $rank = $analysis->recency;

        $this->info(sprintf('TEMPLATE · suggested name “%s” · %d contracts', $analysis->suggestedName(), count($set->documents)));
        foreach ($set->documents as $i => $name) {
            $this->line(sprintf('  [%d] %s%s', $i, $name, $rank ? '  <fg=gray>'.$rank->dates[$i].'</>' : ''));
        }
        foreach ($analysis->oddFiles as $odd) {
            $this->line(sprintf('  <fg=yellow>! [%d] %s does not look like the others (similarity %.2f): remove it?</>', $odd->document, $odd->name, $odd->similarity));
        }
        $this->line($rank
            ? sprintf('  Reference (most recent, by %s): [%d]%s', str_replace('_', ' ', $rank->source), $rank->latest(), $rank->tied ? ' <fg=yellow>— tied, ask which one</>' : '')
            : '  <fg=yellow>The most recent contract cannot be told from the dates: ask.</>');
        $this->line('  Mapped by: '.$analysis->mapping->source->value);

        $this->newLine();
        foreach ($set->fields as $field) {
            $formats = array_count_values(array_map(fn ($slot) => $slot->format->name(), $field->slots));
            $this->line(sprintf(
                '  %-4s %-8s %-38s %s%s',
                $field->id(),
                $field->kind->value,
                $field->mapped->code ?? '—',
                implode(', ', array_map(fn ($name, $n) => $n > 1 ? "{$name} ×{$n}" : $name, array_keys($formats), $formats)),
                $field->variantOf ? "  <fg=cyan>← written from {$field->variantOf}</>" : '',
            ));
        }

        $this->newLine();
        $this->line($analysis->divergences ? '  <fg=yellow>Contradictions in the files:</>' : '  No contradictions in the files.');
        foreach ($analysis->divergences as $d) {
            $this->line(sprintf('  %s [%d] %s', $d->severity === 'error' ? '<fg=red>✗</>' : '<fg=yellow>?</>', $d->document, $d->message));
        }

        $this->newLine();
        $this->line($analysis->wording ? '  <fg=yellow>Wording that differs (the most recent contract is suggested):</>' : sprintf('  All %d contracts use the same wording.', count($set->documents)));
        foreach ($analysis->wording as $difference) {
            $this->line(sprintf('  %s · %s', $difference->heading ?? $difference->story->value, $difference->kind === 'reworded' ? 'reworded' : 'only in some contracts'));
            foreach ($difference->variants as $i => $variant) {
                $text = $variant->text === null ? '(not in these contracts)' : (mb_strlen($variant->text) > 90 ? mb_substr($variant->text, 0, 89).'…' : $variant->text);
                $this->line(sprintf('    %s [%s] %s', $i === $difference->suggested ? '<fg=green>●</>' : '○', implode(',', $variant->documents), $text));
            }
        }

        $this->newLine();
        $this->line($analysis->deviations ? '  <fg=yellow>Needs a decision (never copied from an earlier contract):</>' : '  Nothing needs a decision.');
        foreach ($analysis->deviations as $deviation) {
            $this->line(sprintf('  <fg=yellow>!</> %s %s', $deviation->field, $deviation->reason));
        }

        return self::SUCCESS;
    }
}
