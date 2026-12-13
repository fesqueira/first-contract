<?php

namespace App\Services\Ready;

use App\Services\Docx\InvalidDocxException;
use App\Services\Formats\Fill;
use App\Services\Job\FillPlanBuilder;
use App\Services\Job\ValueCheck;
use App\Services\Mapping\FieldKind;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateRepository;
use DateTimeImmutable;

/**
 * Screen 5: the seven conditions of "ready to send" (section 2), run on the contract file the browser
 * produced. The file details are cleaned first (T31), so the file checked is the file Renee downloads.
 * The contract is ready only when all seven pass.
 */
final class ReadinessReport
{
    public function __construct(
        private readonly TemplateRepository $templates,
        private readonly FillPlanBuilder $builder,
        private readonly FilledContractReader $reader,
        private readonly ValueCheck $values = new ValueCheck,
        private readonly MetadataCleaner $cleaner = new MetadataCleaner,
        private readonly ApprovedText $approved = new ApprovedText,
        private readonly LeftoverValues $leftovers = new LeftoverValues,
        private readonly FieldsConfirmedCheck $fields = new FieldsConfirmedCheck,
        private readonly AmountCheck $amount = new AmountCheck,
        private readonly DateOrderCheck $dates = new DateOrderCheck,
        private readonly IntegrityCheck $integrity = new IntegrityCheck,
        private readonly DeviationsCheck $deviations = new DeviationsCheck,
        private readonly HeaderFooterCheck $headerFooter = new HeaderFooterCheck,
        private readonly FileOpensCheck $opens = new FileOpensCheck,
    ) {}

    /** @return list<CheckResult> in the order of section 2 */
    public function run(StoredTemplate $template, string $path, JobInput $job): array
    {
        $checked = $this->values->check($template, $job->values);
        ['plan' => $plan, 'problems' => $planProblems] = $this->builder->places($template, $job->values);
        $fills = $plan?->fills ?? [];
        if ($plan !== null) {
            $this->cleaner->clean($path, $this->replacements($template, $fills), new DateTimeImmutable);
        }
        $opens = $this->opens->check($path);

        try {
            $contract = $plan !== null && $opens->ok() ? $this->reader->read($path) : null;
        } catch (InvalidDocxException) {
            $contract = null;
        }
        if ($contract === null) {
            $why = $plan === null ? 'Not checked yet: fill in every value first.' : 'Not checked: the contract file could not be read.';

            return [
                $this->fields->check($template, $job, $checked['fields'], []),
                new CheckResult('amount', 'The amount in words matches the amount in figures', [], [$why]),
                $this->dates->check($template, $checked['values'], $job->values),
                new CheckResult('integrity', 'The legal text is exactly the approved text', [], [$why]),
                $this->deviations->check($template, $job, $checked['values'], $fills),
                new CheckResult('header_footer', 'Header, footer and file details carry no old values', [], [$why]),
                $opens,
            ];
        }

        $reference = $this->reader->read($this->templates->sourcePath($template->id, $template->documents[$template->base]['file']));
        $clauses = array_values(array_filter(
            $this->builder->build($template, $job->values, $job->wording)['edits'],
            fn (array $edit) => str_starts_with($edit['kind'], 'clause'),
        ));
        $expected = $this->approved->of($template, $fills, $clauses);

        $texts = ['body' => $contract->document->body()->text()];
        foreach ($contract->document->headers() as $story) {
            $texts['header'] = ($texts['header'] ?? '')."\n".$story->text();
        }
        foreach ($contract->document->footers() as $story) {
            $texts['footer'] = ($texts['footer'] ?? '')."\n".$story->text();
        }
        $texts['file details'] = implode("\n", $contract->metadata);
        $leftovers = $this->leftovers->find($template, $fills, $texts);
        $inBody = array_values(array_filter($leftovers, fn (array $l) => $l['where'] === 'body'));
        $outside = array_values(array_filter($leftovers, fn (array $l) => $l['where'] !== 'body'));

        $amountField = $template->fields->forCode('scope_amount');

        return [
            $this->fields->check($template, $job, $checked['fields'], $inBody),
            $this->amount->check($contract->document, $amountField ? ($checked['values'][$amountField->id()] ?? null) : null, $template->fields->forCode('scope_amount_in_words') !== null),
            $this->dates->check($template, $checked['values'], $job->values),
            $this->integrity->check($expected, $contract),
            $this->deviations->check($template, $job, $checked['values'], $fills),
            $this->headerFooter->check($template, $fills, $contract, $reference, $outside),
            $opens,
        ];
    }

    /**
     * Old value => new value, for the file details: what the reference contract had in each place and
     * what this job writes there.
     *
     * @param  list<Fill>  $fills
     * @return array<string, string>
     */
    private function replacements(StoredTemplate $template, array $fills): array
    {
        $replacements = [];
        foreach ($fills as $fill) {
            $field = $template->fields->field($fill->field);
            $old = $fill->occurrence->locations[$template->base]?->text;
            if ($field?->mapped->kind !== FieldKind::Constant && $old !== null && $old !== $fill->text) {
                $replacements[$old] = $fill->text;
            }
        }

        return $replacements;
    }
}
