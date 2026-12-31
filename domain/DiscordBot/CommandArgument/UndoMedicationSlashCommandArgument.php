<?php

declare(strict_types=1);

namespace Domain\DiscordBot\CommandArgument;

use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\MedicationHistory\MedicationHistoryId;

readonly class UndoMedicationSlashCommandArgument
{
    private const string ID_PATTERN = '/\A[1-9][0-9]{0,17}\z/';

    private function __construct(private MedicationHistoryId $medicationHistoryId)
    {
    }

    public static function fromSelectedValue(?string $value): self
    {
        if (is_null($value) || preg_match(self::ID_PATTERN, $value) !== 1) {
            throw new MedicationCommandException(MedicationCommandFailure::UNDO_TARGET_NOT_FOUND);
        }

        return new self(new MedicationHistoryId((int)$value));
    }

    public function getMedicationHistoryId(): MedicationHistoryId
    {
        return $this->medicationHistoryId;
    }
}
