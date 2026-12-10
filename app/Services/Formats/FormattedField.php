<?php

namespace App\Services\Formats;

use App\Services\Mapping\MappedField;

/**
 * A mapped field stored by meaning (typed values), with the format of every place it is written.
 */
final readonly class FormattedField
{
    /**
     * @param  list<TypedValue>  $values  the value in each document
     * @param  list<Slot>  $slots
     */
    public function __construct(
        public MappedField $mapped,
        public ValueKind $kind,
        public array $values,
        public array $slots,
        /** Id of the field this one is another spelling of ("03/09/2026" of the effective date): filled from it, never typed. */
        public ?string $variantOf = null,
    ) {}

    public function id(): string
    {
        return $this->mapped->field->id;
    }

    /** The format to show the value in on its own: the first place not written in capitals. */
    public function displayFormat(): ValueFormat
    {
        foreach ($this->slots as $slot) {
            if ($slot->format->name() !== 'text:capitals') {
                return $slot->format;
            }
        }

        return $this->slots[0]->format;
    }

    /** Whether its catalog code holds this kind natively (a date code on a date, not "amount in words" on money). */
    public function isNative(): bool
    {
        return $this->mapped->type !== null && $this->mapped->type === $this->kind->catalogType();
    }

    public function asVariantOf(string $id): self
    {
        return new self($this->mapped, $this->kind, $this->values, $this->slots, $id);
    }
}
