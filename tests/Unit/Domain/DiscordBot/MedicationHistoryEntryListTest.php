<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\DiscordBot;

use Domain\Common\CreatedAt;
use Domain\Common\UpdatedAt;
use Domain\DiscordBot\MedicationHistoryEntry;
use Domain\DiscordBot\MedicationHistoryEntryList;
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

class MedicationHistoryEntryListTest extends TestCase
{
    #[TestDox('FR-003: 記録が 1 件も無いときは まだ記録がありません')]
    public function testFr003EmptyListSaysThereIsNoRecordYet(): void
    {
        $this->assertSame('まだ記録がありません', (new MedicationHistoryEntryList([]))->getHistoryText()->getRawValue());
        $this->assertSame('まだ記録がありません', MedicationHistoryEntryList::EMPTY_MESSAGE);
    }

    #[TestDox('FR-003: 履歴は 1 件 1 行で、渡された順に並ぶ')]
    public function testFr003HistoryTextHasOneLinePerRecordInTheGivenOrder(): void
    {
        $list = new MedicationHistoryEntryList([
            $this->entry(2, 'アセトアミノフェン', '2026-12-31 08:30', '寝る前'),
            $this->entry(1, 'イブプロフェン', '2026-12-30 21:00', null),
        ]);

        $this->assertSame(
            "12/31 08:30 アセトアミノフェン 10mg メモ: 寝る前\n12/30 21:00 イブプロフェン 10mg",
            $list->getHistoryText()->getRawValue(),
        );
    }

    #[TestDox('FR-003: いちばん多い 20 件が、名前もメモも長くても 1 つの投稿に収まる')]
    public function testFr003TwentyLongRecordsFitInOneDiscordMessage(): void
    {
        $entries = [];

        foreach (range(1, 20) as $id) {
            $entries[] = $this->entry($id, str_repeat('あ', 256), '2026-12-31 08:30', str_repeat('い', 5000));
        }

        $text = (new MedicationHistoryEntryList($entries))->getHistoryText()->getRawValue();

        $this->assertCount(20, explode("\n", $text));
        $this->assertLessThanOrEqual(2000, mb_strlen($text));
    }

    private function entry(int $id, string $drugName, string $medicationDate, ?string $note): MedicationHistoryEntry
    {
        return new MedicationHistoryEntry(
            new MedicationHistory(
                new MedicationHistoryId($id),
                new UserId(1001),
                new DrugId(1),
                new Amount(10.0),
                MedicationDate::forStringTime($medicationDate),
                new MedicationNote($note),
                CreatedAt::forStringTime('2026-12-31 09:00:00'),
                UpdatedAt::forStringTime('2026-12-31 09:00:00'),
            ),
            new Drug(
                new DrugId(1),
                new DrugName($drugName),
                new DrugUrl('https://ja.wikipedia.org/wiki/' . $drugName),
                new DrugNote(null),
            ),
        );
    }
}
