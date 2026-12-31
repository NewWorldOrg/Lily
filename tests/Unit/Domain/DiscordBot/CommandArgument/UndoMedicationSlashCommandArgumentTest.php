<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\DiscordBot\CommandArgument;

use Domain\DiscordBot\CommandArgument\UndoMedicationSlashCommandArgument;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UndoMedicationSlashCommandArgumentTest extends TestCase
{
    public function testReadsTheSelectedRecordId(): void
    {
        $argument = UndoMedicationSlashCommandArgument::fromSelectedValue('1234');

        $this->assertSame(1234, $argument->getMedicationHistoryId()->getRawValue());
    }

    #[DataProvider('provideUnreadableValue')]
    public function testValueThatIsNotARecordIdIsTreatedAsNotFound(?string $value): void
    {
        try {
            UndoMedicationSlashCommandArgument::fromSelectedValue($value);
            $this->fail('記録の id でない値を受け取った');
        } catch (MedicationCommandException $e) {
            $this->assertSame(MedicationCommandFailure::UNDO_TARGET_NOT_FOUND, $e->getFailure());
            $this->assertSame('消す記録が見つかりません', $e->getMessage());
        }
    }

    public static function provideUnreadableValue(): array
    {
        return [
            'nothing selected' => [null],
            'empty' => [''],
            'zero' => ['0'],
            'negative' => ['-1'],
            'not a number' => ['abc'],
            'number with trailing text' => ['12abc'],
            'decimal' => ['1.5'],
            'leading zero' => ['012'],
            'surrounding space' => [' 12 '],
            'too long for an id' => ['12345678901234567890'],
        ];
    }
}
