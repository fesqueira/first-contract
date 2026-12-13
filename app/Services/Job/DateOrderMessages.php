<?php

namespace App\Services\Job;

/**
 * Says in Renee's words what DateOrder found, for the form (screen 3) and for the final check (screen 5).
 * It decides nothing: every sentence comes from a fact in the result.
 */
final class DateOrderMessages
{
    /** What contradicts what, and what to do about it. */
    public function conflict(DateConflict $conflict, DateOrderResult $result): string
    {
        $effective = $this->write($result->date(ContractDate::Effective));
        $start = $this->write($result->date(ContractDate::Start));
        $completion = $this->write($result->date(ContractDate::Completion));

        return match ($conflict) {
            DateConflict::CompletedBeforeStart => "The completion date ({$completion}) is not after the start date ({$start}). Correct one of the two.",
            DateConflict::EffectiveAfterCompletion => "The effective date ({$effective}) is after the completion date ({$completion}): the contract would begin when the work is already finished. ".$this->latestEffective($result),
            DateConflict::EffectiveAfterStart => "The effective date ({$effective}) is after the start date ({$start}): the work would begin without a contract. ".$this->latestEffective($result),
        };
    }

    /** @return list<string> everything that stops the dates from being right: what contradicts, then what could not be compared */
    public function problems(DateOrderResult $result): array
    {
        $problems = array_map(fn (DateConflict $c) => $this->conflict($c, $result), $result->conflicts);
        foreach ($result->missing as $date) {
            $problems[] = "The {$this->name($date)} is empty, so it could not be compared with the other dates. Fill it in on “This job”.";
        }
        foreach ($result->unreadable as $code => $typed) {
            $problems[] = "The {$this->name(ContractDate::from($code))} “{$typed}” cannot be read as a date, so it could not be compared. Write it like July 13, 2026.";
        }

        return $problems;
    }

    /** @return list<string> what was compared, and what contracts of this kind do not have */
    public function passed(DateOrderResult $result): array
    {
        $lines = [];
        if (count($result->dates) > 1) {
            $lines[] = 'The dates are in order: '.implode('; ', array_map(
                fn (string $code, \DateTimeImmutable $date) => "{$this->name(ContractDate::from($code))} {$this->write($date)}",
                array_keys($result->dates), $result->dates,
            )).'.';
        }
        if ($result->notInTemplate !== []) {
            $names = implode(' or ', array_map($this->name(...), $result->notInTemplate));
            $lines[] = "Contracts made from this template have no {$names}".(count($result->dates) > 1 ? ', so only the dates above were compared.' : ': there is nothing to compare.');
        }

        return $lines;
    }

    /** The start date is the limit to write, unless it is unknown or is itself in question. */
    private function latestEffective(DateOrderResult $result): string
    {
        $start = in_array(DateConflict::CompletedBeforeStart, $result->conflicts, true) ? null : $result->date(ContractDate::Start);

        return $start === null ? 'Write an earlier effective date.' : "Write {$this->write($start)} or an earlier date.";
    }

    private function name(ContractDate $date): string
    {
        return match ($date) {
            ContractDate::Effective => 'effective date',
            ContractDate::Start => 'start date',
            ContractDate::Completion => 'completion date',
        };
    }

    private function write(?\DateTimeImmutable $date): ?string
    {
        return $date?->format('F j, Y');
    }
}
