<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\DiscordBot\CommandArgument;

use Domain\DiscordBot\CommandArgument\MedicationSlashCommandArgument;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MedicationSlashCommandArgumentTest extends TestCase
{
    public function testReadsAllOptions(): void
    {
        $argument = MedicationSlashCommandArgument::fromOptionValues(
            'アセトアミノフェン',
            200.5,
            '2026-12-31 08:30',
            '頭痛',
        );

        $this->assertSame('アセトアミノフェン', $argument->getDrugName()->getRawValue());
        $this->assertSame(200.5, $argument->getAmount()->getRawValue());
        $this->assertSame('2026/12/31 08:30:00', $argument->getMedicationDate()?->getDetail());
        $this->assertSame('頭痛', $argument->getNote()->getRawValue());
    }

    public function testMedicationDateIsReadAsJapanTime(): void
    {
        $argument = MedicationSlashCommandArgument::fromOptionValues('アセトアミノフェン', 1.0, '2026-12-31 08:30', null);

        $this->assertSame(
            (new \DateTimeImmutable('2026-12-31 08:30', new \DateTimeZone('Asia/Tokyo')))->getTimestamp(),
            $argument->getMedicationDate()?->getRawValue(),
        );
    }

    public function testOmittedDateAndNoteAreEmpty(): void
    {
        $argument = MedicationSlashCommandArgument::fromOptionValues('アセトアミノフェン', 10.0, null, null);

        $this->assertNull($argument->getMedicationDate());
        $this->assertNull($argument->getNote()->getRawValue());
    }

    #[DataProvider('provideReadableDate')]
    public function testReadsTheSameDateFormatsAsTheMessageCommand(string $medicationDate): void
    {
        $argument = MedicationSlashCommandArgument::fromOptionValues('アセトアミノフェン', 10.0, $medicationDate, null);

        $this->assertSame(strtotime($medicationDate), $argument->getMedicationDate()?->getRawValue());
    }

    public static function provideReadableDate(): array
    {
        return [
            'date and time' => ['2026-12-31 08:30'],
            'time only' => ['08:30'],
            'relative' => ['yesterday 22:00'],
        ];
    }

    public function testBlankNoteIsTreatedAsNoNote(): void
    {
        $argument = MedicationSlashCommandArgument::fromOptionValues('アセトアミノフェン', 10.0, null, '   ');

        $this->assertNull($argument->getNote()->getRawValue());
    }

    public function testZeroAmountIsAcceptedLikeAmount(): void
    {
        $argument = MedicationSlashCommandArgument::fromOptionValues('アセトアミノフェン', 0.0, null, null);

        $this->assertSame(0.0, $argument->getAmount()->getRawValue());
    }

    public function testLargestAmountAndLongestNoteAreAccepted(): void
    {
        $note = str_repeat('あ', SlashCommandOption::MAX_NOTE_LENGTH);
        $argument = MedicationSlashCommandArgument::fromOptionValues(
            'アセトアミノフェン',
            SlashCommandOption::MAX_AMOUNT,
            null,
            $note,
        );

        $this->assertSame(SlashCommandOption::MAX_AMOUNT, $argument->getAmount()->getRawValue());
        $this->assertSame($note, $argument->getNote()->getRawValue());
    }

    #[DataProvider('provideUnreadableOptions')]
    public function testTellsWhichOptionCouldNotBeRead(
        ?string $drugName,
        ?float $amount,
        ?string $medicationDate,
        ?string $note,
        MedicationCommandFailure $expected,
    ): void {
        try {
            MedicationSlashCommandArgument::fromOptionValues($drugName, $amount, $medicationDate, $note);
            $this->fail('読めない引数が通った');
        } catch (MedicationCommandException $e) {
            $this->assertSame($expected, $e->getFailure());
            $this->assertSame($expected->getMessage()->getRawValue(), $e->getMessage());
        }
    }

    public static function provideUnreadableOptions(): array
    {
        return [
            'drug is missing' => [null, 10.0, null, null, MedicationCommandFailure::DRUG_NOT_FOUND],
            'amount is missing' => ['アセトアミノフェン', null, null, null, MedicationCommandFailure::INVALID_AMOUNT],
            'amount is negative' => ['アセトアミノフェン', -0.5, null, null, MedicationCommandFailure::INVALID_AMOUNT],
            'amount is too large' => [
                'アセトアミノフェン',
                SlashCommandOption::MAX_AMOUNT + 1,
                null,
                null,
                MedicationCommandFailure::INVALID_AMOUNT,
            ],
            'date is not a date' => [
                'アセトアミノフェン',
                10.0,
                'きのうの夜',
                null,
                MedicationCommandFailure::INVALID_MEDICATION_DATE,
            ],
            'note is too long' => [
                'アセトアミノフェン',
                10.0,
                null,
                str_repeat('あ', SlashCommandOption::MAX_NOTE_LENGTH + 1),
                MedicationCommandFailure::NOTE_TOO_LONG,
            ],
        ];
    }

    public function testFailureMessagesNameTheCause(): void
    {
        $this->assertSame(
            'その名前の薬は登録されていません',
            MedicationCommandFailure::DRUG_NOT_FOUND->getMessage()->getRawValue(),
        );
        $this->assertStringContainsString('量', MedicationCommandFailure::INVALID_AMOUNT->getMessage()->getRawValue());
        $this->assertStringContainsString(
            '日時',
            MedicationCommandFailure::INVALID_MEDICATION_DATE->getMessage()->getRawValue(),
        );
        $this->assertStringContainsString('メモ', MedicationCommandFailure::NOTE_TOO_LONG->getMessage()->getRawValue());
    }
}
