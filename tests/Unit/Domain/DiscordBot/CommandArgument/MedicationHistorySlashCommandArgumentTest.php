<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\DiscordBot\CommandArgument;

use Domain\DiscordBot\CommandArgument\MedicationHistorySlashCommandArgument;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class MedicationHistorySlashCommandArgumentTest extends TestCase
{
    #[TestDox('FR-003: 件数を省くと 5 件')]
    public function testFr003OmittedCountIsFive(): void
    {
        $this->assertSame(5, MedicationHistorySlashCommandArgument::fromOptionValues(null)->getCount());
    }

    #[DataProvider('provideReadableCount')]
    public function testFr003ReadsCountFromOneToTwenty(int $count): void
    {
        $this->assertSame($count, MedicationHistorySlashCommandArgument::fromOptionValues($count)->getCount());
    }

    public static function provideReadableCount(): array
    {
        return [
            'smallest' => [1],
            'default' => [5],
            'largest' => [20],
        ];
    }

    #[DataProvider('provideUnreadableCount')]
    public function testFr003RejectsCountOutOfRange(int $count): void
    {
        try {
            MedicationHistorySlashCommandArgument::fromOptionValues($count);
            $this->fail('範囲の外の件数を受け取った');
        } catch (MedicationCommandException $e) {
            $this->assertSame(MedicationCommandFailure::INVALID_HISTORY_COUNT, $e->getFailure());
            $this->assertSame('件数が読めません。1 から 20 までの数で書いてください', $e->getMessage());
        }
    }

    public static function provideUnreadableCount(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'too many' => [21],
        ];
    }
}
