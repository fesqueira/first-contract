<?php

namespace Tests\Support;

use App\Services\Contracts\SampleContracts;
use ZipArchive;

/**
 * A made-up fourth subcontract, for tests only (the demo uses the three real samples): the Summit Ridge
 * contract rewritten for another subcontractor, with the governing-law clause reworded to arbitration.
 * Everything else (layout, runs, headers, footers) is the real file, so the whole product runs on it.
 */
final class VariantContract
{
    public const NAME = 'subcontract-variant-coastal-plumbing.docx';

    public const VENUE = '8.1 This Subcontract is governed by the laws of the State of Florida. Venue for any action shall be in Hillsborough County, Florida.';

    public const ARBITRATION = '8.1 This Subcontract is governed by the laws of the State of Florida. Any dispute shall be resolved by binding arbitration in Tampa, Florida, under the Construction Industry Rules of the American Arbitration Association.';

    public const EXTRA_CLAUSE = '8.2 Subcontractor shall continue the Work while any dispute is being resolved.';

    /**
     * @param  string  $date  the effective date, as written in the contract
     * @param  bool  $reworded  reword clause 8.1 to arbitration
     * @param  bool  $extraClause  add clause 8.2, found in no other contract
     * @return string path of the .docx, in the system temp folder
     */
    public static function make(string $date = 'February 16, 2026', bool $reworded = true, bool $extraClause = false): string
    {
        $numeric = (new \DateTimeImmutable($date))->format('m/d/Y');
        $replacements = [
            'Summit Ridge Electric, LLC' => 'Coastal Line Plumbing, Inc.',
            'SUMMIT RIDGE ELECTRIC, LLC' => 'COASTAL LINE PLUMBING, INC.',
            'Maria L. Santos' => 'James T. Okafor',
            'EC13008421' => 'CFC1429913',
            'NB-2026-031-SC-014' => 'NB-2026-031-SC-009',
            'March 2, 2026' => $date,
            '03/02/2026' => $numeric,
            'Electrical Work' => 'Plumbing Work',
        ];
        if ($reworded) {
            $replacements[self::VENUE] = self::ARBITRATION;
        }

        $path = sys_get_temp_dir().'/variant-'.md5(serialize(func_get_args())).'-'.self::NAME;
        copy(app(SampleContracts::class)->path('subcontract-summit-ridge-electric.docx'), $path);

        $zip = new ZipArchive;
        $zip->open($path);
        foreach (['word/document.xml', 'word/header1.xml', 'word/footer1.xml'] as $part) {
            $xml = strtr($zip->getFromName($part), $replacements);
            if ($extraClause && $part === 'word/document.xml') {
                $xml = preg_replace_callback('#<w:p>(?:(?!<w:p>).)*?8\.1 This Subcontract(?:(?!<w:p>).)*?</w:p>#s', fn (array $m) => $m[0].preg_replace('#<w:t>8\.1[^<]*</w:t>#', '<w:t>'.self::EXTRA_CLAUSE.'</w:t>', $m[0]), $xml, 1);
            }
            $zip->addFromString($part, $xml);
        }
        $zip->close();

        return $path;
    }
}
