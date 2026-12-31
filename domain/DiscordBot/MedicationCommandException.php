<?php

declare(strict_types=1);

namespace Domain\DiscordBot;

class MedicationCommandException extends \RuntimeException
{
    public function __construct(private readonly MedicationCommandFailure $failure)
    {
        parent::__construct($failure->getMessage()->getRawValue());
    }

    public function getFailure(): MedicationCommandFailure
    {
        return $this->failure;
    }
}
