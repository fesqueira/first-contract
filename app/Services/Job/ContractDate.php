<?php

namespace App\Services\Job;

/** The dates of a contract that are compared with each other, by their catalog code. */
enum ContractDate: string
{
    case Effective = 'contract_effective_date';
    case Start = 'project_estimated_start_date';
    case Completion = 'project_estimated_end_date';
}
