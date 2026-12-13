<?php

namespace App\Services\Job;

/** The ways the dates of a contract can contradict each other. */
enum DateConflict
{
    case CompletedBeforeStart;
    case EffectiveAfterCompletion;
    case EffectiveAfterStart;

    /** The date to correct. */
    public function date(): ContractDate
    {
        return match ($this) {
            self::CompletedBeforeStart => ContractDate::Completion,
            self::EffectiveAfterCompletion, self::EffectiveAfterStart => ContractDate::Effective,
        };
    }
}
