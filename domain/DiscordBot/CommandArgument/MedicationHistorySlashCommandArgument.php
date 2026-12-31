<?php

declare(strict_types=1);

namespace Domain\DiscordBot\CommandArgument;

use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;

readonly class MedicationHistorySlashCommandArgument
{
    private function __construct(private int $count)
    {
    }

    public static function fromOptionValues(?int $count): self
    {
        if (is_null($count)) {
            return new self(SlashCommandOption::DEFAULT_HISTORY_COUNT);
        }

        if ($count < SlashCommandOption::MIN_HISTORY_COUNT || $count > SlashCommandOption::MAX_HISTORY_COUNT) {
            throw new MedicationCommandException(MedicationCommandFailure::INVALID_HISTORY_COUNT);
        }

        return new self($count);
    }

    public function getCount(): int
    {
        return $this->count;
    }
}
