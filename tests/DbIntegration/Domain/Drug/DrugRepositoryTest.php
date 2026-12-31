<?php

declare(strict_types=1);

namespace Tests\DbIntegration\Domain\Drug;

use Domain\Common\RawString;
use Domain\Drug\Drug;
use Domain\Drug\DrugName;
use Domain\Drug\DrugNote;
use Domain\Drug\DrugRepository;
use Domain\Drug\DrugUrl;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationHistoryRepository;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DbIntegration\DbIntegrationTestCase;

class DrugRepositoryTest extends DbIntegrationTestCase
{
    private const USER_ID = 1001;
    private const OTHER_USER_ID = 1002;

    private DrugRepository $drugRepository;
    private MedicationHistoryRepository $medicationHistoryRepository;

    public function setUp(): void
    {
        parent::setUp();

        DB::table('medication_histories')->delete();
        DB::table('drugs')->delete();

        $this->drugRepository = $this->app->make(DrugRepository::class);
        $this->medicationHistoryRepository = $this->app->make(MedicationHistoryRepository::class);
    }

    #[TestDox('BR-BOT-002: 何も打っていないときは、打った人が飲んだ回数の多い薬から並び、同じ回数は名前の順')]
    public function testBrBot002OrdersByOwnCountThenName(): void
    {
        $this->createDrugs(['イブプロフェン', 'アスピリン', 'ロキソプロフェン', 'カフェイン']);
        $this->take(self::USER_ID, 'ロキソプロフェン', 3);
        $this->take(self::USER_ID, 'イブプロフェン', 1);
        $this->take(self::USER_ID, 'アスピリン', 1);

        $this->assertSame(
            ['ロキソプロフェン', 'アスピリン', 'イブプロフェン', 'カフェイン'],
            $this->suggest(self::USER_ID, ''),
        );
    }

    #[TestDox('BR-BOT-002: ほかの人の記録は並びに数えない')]
    public function testBrBot002IgnoresOtherUsersHistories(): void
    {
        $this->createDrugs(['イブプロフェン', 'アスピリン', 'ロキソプロフェン']);
        $this->take(self::OTHER_USER_ID, 'ロキソプロフェン', 5);
        $this->take(self::USER_ID, 'イブプロフェン', 1);

        $this->assertSame(
            ['イブプロフェン', 'アスピリン', 'ロキソプロフェン'],
            $this->suggest(self::USER_ID, ''),
        );
    }

    #[TestDox('BR-BOT-002: 記録の無い人には名前の順')]
    public function testBrBot002OrdersByNameForUserWithoutHistories(): void
    {
        $this->createDrugs(['イブプロフェン', 'ロキソプロフェン', 'アスピリン']);
        $this->take(self::OTHER_USER_ID, 'ロキソプロフェン', 2);

        $this->assertSame(
            ['アスピリン', 'イブプロフェン', 'ロキソプロフェン'],
            $this->suggest(self::USER_ID, ''),
        );
    }

    #[TestDox('BR-BOT-002: 1 字でも打ったら、その字を名前に含む薬だけを同じ並びで出す')]
    public function testBrBot002FiltersByTypedText(): void
    {
        $this->createDrugs(['イブプロフェン', 'アスピリン', 'ロキソプロフェン', 'ケトプロフェン']);
        $this->take(self::USER_ID, 'ロキソプロフェン', 2);

        $this->assertSame(
            ['ロキソプロフェン', 'イブプロフェン', 'ケトプロフェン'],
            $this->suggest(self::USER_ID, 'プロフェン'),
        );
        $this->assertSame(['アスピリン'], $this->suggest(self::USER_ID, 'ス'));
        $this->assertSame([], $this->suggest(self::USER_ID, 'ワルファリン'));
    }

    #[TestDox('BR-BOT-002: 打った字の % と _ は文字として探す')]
    public function testBrBot002TreatsWildcardCharactersLiterally(): void
    {
        $this->createDrugs(['アスピリン', '配合剤_A', '濃度50%液']);

        $this->assertSame(['濃度50%液'], $this->suggest(self::USER_ID, '%'));
        $this->assertSame(['配合剤_A'], $this->suggest(self::USER_ID, '_'));
    }

    #[TestDox('BR-BOT-002: 候補は最大 25 件')]
    public function testBrBot002ReturnsAtMostTwentyFive(): void
    {
        $names = [];
        foreach (range(1, SlashCommandOption::MAX_CHOICE_COUNT + 5) as $number) {
            $names[] = sprintf('薬%02d', $number);
        }
        $this->createDrugs($names);
        $this->take(self::USER_ID, '薬30', 1);

        $suggested = $this->suggest(self::USER_ID, '');

        $this->assertCount(SlashCommandOption::MAX_CHOICE_COUNT, $suggested);
        $this->assertSame('薬30', $suggested[0]);
        $this->assertSame('薬01', $suggested[1]);
        $this->assertSame('薬24', $suggested[24]);
    }

    #[TestDox('BR-BOT-002: Discord が候補に受け付けない 100 字を超える名前は候補に出さない')]
    public function testBrBot002LeavesOutNamesTooLongForChoice(): void
    {
        $longest = str_repeat('あ', SlashCommandOption::MAX_CHOICE_LENGTH);
        $tooLong = str_repeat('い', SlashCommandOption::MAX_CHOICE_LENGTH + 1);
        $this->createDrugs([$longest, $tooLong]);

        $this->assertSame([$longest], $this->suggest(self::USER_ID, ''));
    }

    private function createDrugs(array $names): void
    {
        foreach ($names as $name) {
            $this->drugRepository->create(
                new DrugName($name),
                new DrugUrl('https://ja.wikipedia.org/wiki/' . $name),
                new DrugNote(null),
            );
        }
    }

    private function take(int $userId, string $drugName, int $times): void
    {
        $drug = $this->drugRepository->findDrugByName(new DrugName($drugName));

        foreach (range(1, $times) as $ignored) {
            $this->medicationHistoryRepository->create(
                new UserId($userId),
                $drug->getId(),
                new Amount(1.0),
                MedicationDate::now(),
                new MedicationNote(null),
            );
        }
    }

    private function suggest(int $userId, string $keyword): array
    {
        return array_map(
            fn (Drug $drug) => $drug->getName()->getRawValue(),
            $this->drugRepository->getSuggestionList(new UserId($userId), new RawString($keyword))->toArray(),
        );
    }
}
