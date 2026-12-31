<?php

declare(strict_types=1);

namespace Domain\DiscordBot;

use Domain\Drug\Drug;
use Domain\MedicationHistory\MedicationHistory;

readonly class MedicationCommandResult
{
    public function __construct(
        private MedicationHistory $medicationHistory,
        private Drug $drug,
    ) {
    }

    public function getMedicationHistory(): MedicationHistory
    {
        return $this->medicationHistory;
    }

    public function getDrug(): Drug
    {
        return $this->drug;
    }
}
