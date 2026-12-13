<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Services\Job\ValueCheck;
use App\Services\Ready\ContractComparison;
use App\Services\Ready\JobInput;
use App\Services\Ready\PreparedContracts;
use App\Services\Ready\ReadinessReport;
use App\Services\Templates\StoredTemplate;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\Request;

/**
 * POST /templates/{id}/ready: receives the contract file SuperDoc produced, cleans its file details,
 * runs the seven "ready to send" checks on it, and compares its values with the earlier contracts. The token names the checked file for the download.
 */
final class CheckReadiness extends Controller
{
    public function __invoke(string $id, Request $request, TemplateRepository $templates, PreparedContracts $prepared, ReadinessReport $report, ValueCheck $values, ContractComparison $comparison): array
    {
        $template = $templates->find($id) ?? abort(404);
        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'job' => ['required', 'json'],
        ]);
        $job = json_decode($request->input('job'), true);
        validator($job, [
            'values' => ['present', 'array'], 'values.*' => ['nullable', 'string', 'max:10000'],
            'sources' => ['sometimes', 'array'], 'sources.*' => ['nullable', 'string', 'max:40'],
            'wording' => ['sometimes', 'array'], 'wording.*' => ['integer', 'min:0'],
            'confirmations' => ['sometimes', 'array'], 'confirmations.*' => ['nullable', 'string', 'max:200'],
        ])->validate();

        $token = $prepared->store($request->file('file'));
        $checks = $report->run($template, $prepared->path($token), new JobInput(
            $job['values'],
            array_filter($job['sources'] ?? []),
            $job['wording'] ?? [],
            array_filter($job['confirmations'] ?? []),
        ));
        $ready = array_reduce($checks, fn (bool $all, $check) => $all && $check->ok(), true);
        $names = $this->names($template, $job['values']);
        $prepared->describe($token, ['template' => $template->id, 'ready' => $ready, ...$names]);

        return [
            'token' => $token, 'ready' => $ready, ...$names,
            'checks' => array_map(fn ($check) => $check->toArray(), $checks),
            'comparison' => $comparison->of($template, $values->check($template, $job['values'])['values']),
        ];
    }

    /**
     * "Subcontract NB-2026-047-SC-006 – Bayside Concrete Co.", and a file name made of it.
     *
     * @return array{title: string, name: string}
     */
    private function names(StoredTemplate $template, array $values): array
    {
        $value = fn (string $code) => trim((string) ($values[$template->fields->forCode($code)?->id() ?? ''] ?? ''));
        $title = implode(' – ', array_filter(['Subcontract '.$value('scope_contract_number'), $value('selling_company_name')], fn ($p) => trim($p) !== 'Subcontract'));
        $name = rtrim(trim(preg_replace('/[^\pL\pN .,&()-]+/u', '', str_replace(' – ', ' - ', $title))), '. ') ?: 'Subcontract';

        return ['title' => $title, 'name' => "{$name}.docx"];
    }
}
