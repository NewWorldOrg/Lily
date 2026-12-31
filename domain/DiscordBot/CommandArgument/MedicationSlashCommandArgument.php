<?php

declare(strict_types=1);

namespace Domain\DiscordBot\CommandArgument;

use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\Drug\DrugName;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationNote;

readonly class MedicationSlashCommandArgument
{
    private function __construct(
        private DrugName $drugName,
        private Amount $amount,
        private ?MedicationDate $medicationDate,
        private MedicationNote $note,
    ) {
    }

    public static function fromOptionValues(
        ?string $drugName,
        ?float $amount,
        ?string $medicationDate,
        ?string $note,
    ): self {
        return new self(
            self::toDrugName($drugName),
            self::toAmount($amount),
            self::toMedicationDate($medicationDate),
            self::toNote($note),
        );
    }

    public function getDrugName(): DrugName
    {
        return $this->drugName;
    }

    public function getAmount(): Amount
    {
        return $this->amount;
    }

    public function getMedicationDate(): ?MedicationDate
    {
        return $this->medicationDate;
    }

    public function getNote(): MedicationNote
    {
        return $this->note;
    }

    private static function toDrugName(?string $drugName): DrugName
    {
        if (is_null($drugName)) {
            throw new MedicationCommandException(MedicationCommandFailure::DRUG_NOT_FOUND);
        }

        return new DrugName($drugName);
    }

    private static function toAmount(?float $amount): Amount
    {
        if (is_null($amount) || $amount > SlashCommandOption::MAX_AMOUNT) {
            throw new MedicationCommandException(MedicationCommandFailure::INVALID_AMOUNT);
        }

        try {
            return new Amount($amount);
        } catch (\InvalidArgumentException) {
            throw new MedicationCommandException(MedicationCommandFailure::INVALID_AMOUNT);
        }
    }

    private static function toMedicationDate(?string $medicationDate): ?MedicationDate
    {
        if (is_null($medicationDate)) {
            return null;
        }

        try {
            return MedicationDate::forStringTime($medicationDate);
        } catch (\InvalidArgumentException) {
            throw new MedicationCommandException(MedicationCommandFailure::INVALID_MEDICATION_DATE);
        }
    }

    private static function toNote(?string $note): MedicationNote
    {
        if (is_null($note) || trim($note) === '') {
            return new MedicationNote(null);
        }

        if (mb_strlen($note) > SlashCommandOption::MAX_NOTE_LENGTH) {
            throw new MedicationCommandException(MedicationCommandFailure::NOTE_TOO_LONG);
        }

        return new MedicationNote($note);
    }
}
