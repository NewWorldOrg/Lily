<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\DiscordBot;

use Domain\Common\CreatedAt;
use Domain\Common\UpdatedAt;
use Domain\DiscordBot\MedicationHistoryEntry;
use Domain\Drug\Drug;
use Domain\Drug\DrugId;
use Domain\Drug\DrugName;
use Domain\Drug\DrugNote;
use Domain\Drug\DrugUrl;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationHistory;
use Domain\MedicationHistory\MedicationHistoryId;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class MedicationHistoryEntryTest extends TestCase
{
    #[TestDox('FR-004: メニューの行は 12/31 08:30 薬の名前 10mg の形で、値は記録の id')]
    public function testFr004MenuLabelAndValue(): void
    {
        $entry = $this->entry('アセトアミノフェン', 10.0, null);

        $this->assertSame('12/31 08:30 アセトアミノフェン 10mg', $entry->getMenuLabel()->getRawValue());
        $this->assertSame('77', $entry->getMenuValue()->getRawValue());
    }

    public function testAmountKeepsItsDecimals(): void
    {
        $this->assertSame(
            '12/31 08:30 アセトアミノフェン 2.5mg',
            $this->entry('アセトアミノフェン', 2.5, null)->getMenuLabel()->getRawValue(),
        );
    }

    #[TestDox('FR-004: メモがあれば、メニューの行の下に頭の部分を出す')]
    public function testFr004MenuDescriptionIsTheHeadOfTheNote(): void
    {
        $this->assertSame('寝る前', $this->entry('アセトアミノフェン', 10.0, '寝る前')->getMenuDescription()?->getRawValue());
        $this->assertNull($this->entry('アセトアミノフェン', 10.0, null)->getMenuDescription());
        $this->assertNull($this->entry('アセトアミノフェン', 10.0, "  \n ")->getMenuDescription());
    }

    public function testMenuDescriptionIsOneLineWithinDiscordLimit(): void
    {
        $description = $this->entry('アセトアミノフェン', 10.0, "頭痛\nひどい" . str_repeat('あ', 200))
            ->getMenuDescription()
            ?->getRawValue();

        $this->assertSame(100, mb_strlen((string)$description));
        $this->assertStringStartsWith('頭痛 ひどいあ', (string)$description);
        $this->assertStringEndsWith('…', (string)$description);
    }

    public function testMenuLabelShortensALongDrugNameAndKeepsTheAmount(): void
    {
        $label = $this->entry(str_repeat('あ', 256), 99999999.0, null)->getMenuLabel()->getRawValue();

        $this->assertSame(100, mb_strlen($label));
        $this->assertStringStartsWith('12/31 08:30 ああ', $label);
        $this->assertStringEndsWith('… 99999999mg', $label);
    }

    #[TestDox('FR-003: 履歴の行は 日時・薬・量・メモ')]
    public function testFr003HistoryLine(): void
    {
        $this->assertSame(
            '12/31 08:30 アセトアミノフェン 10mg メモ: 寝る前',
            $this->entry('アセトアミノフェン', 10.0, '寝る前')->getHistoryLine()->getRawValue(),
        );
        $this->assertSame(
            '12/31 08:30 アセトアミノフェン 10mg',
            $this->entry('アセトアミノフェン', 10.0, null)->getHistoryLine()->getRawValue(),
        );
    }

    public function testHistoryLineIsOneLineWithinItsLimit(): void
    {
        $line = $this->entry(str_repeat('あ', 256), 99999999.0, "一行目\n二行目" . str_repeat('い', 500))
            ->getHistoryLine()
            ->getRawValue();

        $this->assertSame(MedicationHistoryEntry::MAX_HISTORY_LINE_LENGTH, mb_strlen($line));
        $this->assertStringNotContainsString("\n", $line);
        $this->assertStringContainsString('… 99999999mg メモ: 一行目 二行目い', $line);
    }

    #[TestDox('FR-004: 消したあとの返事は、消した記録の日時・薬・量・メモ')]
    public function testFr004DeletedText(): void
    {
        $this->assertSame(
            "記録を消しました\n12/31 08:30 アセトアミノフェン 10mg\nメモ: 寝る前",
            $this->entry('アセトアミノフェン', 10.0, '寝る前')->getDeletedText()->getRawValue(),
        );
        $this->assertSame(
            "記録を消しました\n12/31 08:30 アセトアミノフェン 10mg",
            $this->entry('アセトアミノフェン', 10.0, null)->getDeletedText()->getRawValue(),
        );
    }

    public function testDeletedTextFitsInOneDiscordMessage(): void
    {
        $text = $this->entry(str_repeat('あ', 256), 99999999.0, str_repeat('い', 5000))
            ->getDeletedText()
            ->getRawValue();

        $this->assertLessThanOrEqual(2000, mb_strlen($text));
        $this->assertStringEndsWith('…', $text);
    }

    private function entry(string $drugName, float $amount, ?string $note): MedicationHistoryEntry
    {
        return new MedicationHistoryEntry(
            $this->medicationHistory($amount, $note),
            new Drug(
                new DrugId(1),
                new DrugName($drugName),
                new DrugUrl('https://ja.wikipedia.org/wiki/' . $drugName),
                new DrugNote(null),
            ),
        );
    }

    private function medicationHistory(float $amount, ?string $note): MedicationHistory
    {
        return new MedicationHistory(
            new MedicationHistoryId(77),
            new UserId(1001),
            new DrugId(1),
            new Amount($amount),
            MedicationDate::forStringTime('2026-12-31 08:30:15'),
            new MedicationNote($note),
            CreatedAt::forStringTime('2026-12-31 09:00:00'),
            UpdatedAt::forStringTime('2026-12-31 09:00:00'),
        );
    }
}
