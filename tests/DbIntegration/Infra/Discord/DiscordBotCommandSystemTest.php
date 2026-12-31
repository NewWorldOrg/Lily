<?php

declare(strict_types=1);

namespace Tests\DbIntegration\Infra\Discord;

use Domain\Common\RawString;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\Drug\Drug;
use Domain\Drug\DrugName;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Infra\Discord\DiscordBotCommandSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DbIntegration\DbIntegrationTestCase;

class DiscordBotCommandSystemTest extends DbIntegrationTestCase
{
    private const USER_ID = 1001;
    private const SEEDED_DRUG_NAME = 'ゾルピデム';

    private DiscordBotCommandSystem $discordBotCommandSystem;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Log::spy();

        $this->discordBotCommandSystem = $this->app->make(DiscordBotCommandSystem::class);
    }

    #[TestDox('FR-006: 薬物登録は Wikipedia の題で薬を 1 件作る')]
    public function testFr006RegisterDrugCreatesDrug(): void
    {
        $this->fakeWikipediaTitle('アセトアミノフェン');
        $before = DB::table('drugs')->count();

        $drug = $this->discordBotCommandSystem->registerDrugByName(new DrugName('アセトアミノフェン'));

        $this->assertSame('アセトアミノフェン', $drug?->getName()->getRawValue());
        $this->assertSame($before + 1, DB::table('drugs')->count());
        $this->assertDatabaseHas('drugs', [
            'drug_name' => 'アセトアミノフェン',
            'url' => 'https://ja.wikipedia.org/wiki/アセトアミノフェン',
        ]);
    }

    #[TestDox('FR-002: Wikipedia が転送先の題を返したら、その題を薬の名前にする')]
    public function testFr002RegisterDrugUsesRedirectedTitle(): void
    {
        $this->fakeWikipediaTitle('アセトアミノフェン');

        $drug = $this->discordBotCommandSystem->registerDrugByName(new DrugName('パラセタモール'));

        $this->assertSame('アセトアミノフェン', $drug?->getName()->getRawValue());
        $this->assertDatabaseHas('drugs', ['drug_name' => 'アセトアミノフェン']);
        $this->assertDatabaseMissing('drugs', ['drug_name' => 'パラセタモール']);
        Http::assertSent(fn ($request) => $request['titles'] === 'パラセタモール' && $request['redirects'] === '1');
    }

    #[TestDox('FR-002: 登録した薬は、すぐ のんだ の候補に出る')]
    public function testFr002RegisteredDrugIsSuggested(): void
    {
        $this->fakeWikipediaTitle('アセトアミノフェン');

        $this->discordBotCommandSystem->registerDrugByName(new DrugName('アセトアミノフェン'));

        $this->assertContains('アセトアミノフェン', $this->suggest(self::USER_ID, 'アセト'));
    }

    #[DataProvider('provideWikipediaFailure')]
    public function testRegisterDrugFailsWithoutCreatingDrug(\Closure $fake): void
    {
        $fake();
        $before = DB::table('drugs')->count();

        $drug = $this->discordBotCommandSystem->registerDrugByName(new DrugName('アセトアミノフェン'));

        $this->assertNull($drug);
        $this->assertSame($before, DB::table('drugs')->count());
    }

    public static function provideWikipediaFailure(): array
    {
        return [
            'server error' => [fn () => Http::fake(['ja.wikipedia.org/*' => Http::response('', 500)])],
            'no connection' => [
                fn () => Http::fake(fn () => throw new ConnectionException('connection refused')),
            ],
            'unexpected body' => [fn () => Http::fake(['ja.wikipedia.org/*' => Http::response(['error' => []])])],
        ];
    }

    public function testRegisterDrugFailsForNameAlreadyRegistered(): void
    {
        $this->fakeWikipediaTitle(self::SEEDED_DRUG_NAME);

        $drug = $this->discordBotCommandSystem->registerDrugByName(new DrugName(self::SEEDED_DRUG_NAME));

        $this->assertNull($drug);
        $this->assertSame(1, DB::table('drugs')->where('drug_name', self::SEEDED_DRUG_NAME)->count());
    }

    #[TestDox('BR-BOT-001: 記録の持ち主は、コマンドを打った人の利用者 id')]
    public function testBrBot001RecordBelongsToTheUserWhoSentTheCommand(): void
    {
        $result = $this->discordBotCommandSystem->recordMedicationBySlashCommand(
            new UserId(self::USER_ID),
            self::SEEDED_DRUG_NAME,
            10.0,
            '2026-12-31 08:30',
            '寝る前',
        );

        $this->assertSame(self::USER_ID, $result->getMedicationHistory()->getUserId()->getRawValue());
        $this->assertSame(self::SEEDED_DRUG_NAME, $result->getDrug()->getName()->getRawValue());
        $this->assertDatabaseHas('medication_histories', [
            'id' => $result->getMedicationHistory()->getId()->getRawValue(),
            'user_id' => self::USER_ID,
            'drug_id' => $result->getDrug()->getId()->getRawValue(),
            'amount' => 10,
            'medication_date' => '2026-12-31 08:30:00',
            'note' => '寝る前',
        ]);
    }

    #[TestDox('FR-001: 日時を省くと、送った時刻で記録される')]
    public function testFr001OmittedDateIsRecordedAsNow(): void
    {
        $this->freezeSecond();

        $result = $this->discordBotCommandSystem->recordMedicationBySlashCommand(
            new UserId(self::USER_ID),
            self::SEEDED_DRUG_NAME,
            10.0,
            null,
            null,
        );

        $this->assertSame(now()->getTimestamp(), $result->getMedicationHistory()->getMedicationDate()->getRawValue());
        $this->assertNull($result->getMedicationHistory()->getNote()->getRawValue());
    }

    #[TestDox('BR-BOT-003: 送られた字と名前が合う薬が無ければ記録しない')]
    public function testBrBot003DoesNotRecordForUnregisteredName(): void
    {
        $before = DB::table('medication_histories')->count();

        try {
            $this->discordBotCommandSystem->recordMedicationBySlashCommand(
                new UserId(self::USER_ID),
                'ゾルピ',
                10.0,
                null,
                null,
            );
            $this->fail('登録の無い名前で記録された');
        } catch (MedicationCommandException $e) {
            $this->assertSame(MedicationCommandFailure::DRUG_NOT_FOUND, $e->getFailure());
            $this->assertSame('その名前の薬は登録されていません', $e->getMessage());
        }

        $this->assertSame($before, DB::table('medication_histories')->count());
    }

    #[DataProvider('provideUnreadableOptions')]
    public function testFr001DoesNotRecordWhenAnOptionCannotBeRead(
        ?float $amount,
        ?string $medicationDate,
        ?string $note,
        MedicationCommandFailure $expected,
    ): void {
        $before = DB::table('medication_histories')->count();

        try {
            $this->discordBotCommandSystem->recordMedicationBySlashCommand(
                new UserId(self::USER_ID),
                self::SEEDED_DRUG_NAME,
                $amount,
                $medicationDate,
                $note,
            );
            $this->fail('読めない引数で記録された');
        } catch (MedicationCommandException $e) {
            $this->assertSame($expected, $e->getFailure());
        }

        $this->assertSame($before, DB::table('medication_histories')->count());
    }

    public static function provideUnreadableOptions(): array
    {
        return [
            'negative amount' => [-1.0, null, null, MedicationCommandFailure::INVALID_AMOUNT],
            'amount too large' => [
                SlashCommandOption::MAX_AMOUNT + 1,
                null,
                null,
                MedicationCommandFailure::INVALID_AMOUNT,
            ],
            'unreadable date' => [10.0, 'きのうの夜', null, MedicationCommandFailure::INVALID_MEDICATION_DATE],
            'note too long' => [
                10.0,
                null,
                str_repeat('あ', SlashCommandOption::MAX_NOTE_LENGTH + 1),
                MedicationCommandFailure::NOTE_TOO_LONG,
            ],
        ];
    }

    public function testLargestAmountAndLongestNoteAreStored(): void
    {
        $note = str_repeat('あ', SlashCommandOption::MAX_NOTE_LENGTH);

        $result = $this->discordBotCommandSystem->recordMedicationBySlashCommand(
            new UserId(self::USER_ID),
            self::SEEDED_DRUG_NAME,
            SlashCommandOption::MAX_AMOUNT,
            null,
            $note,
        );

        $this->assertDatabaseHas('medication_histories', [
            'id' => $result->getMedicationHistory()->getId()->getRawValue(),
            'amount' => SlashCommandOption::MAX_AMOUNT,
            'note' => $note,
        ]);
    }

    #[TestDox('FR-006: 文字の のんだ と同じ処理で、メモの無い記録が 1 件増える')]
    public function testFr006RecordMedicationCreatesHistoryWithoutNote(): void
    {
        $before = DB::table('medication_histories')->count();

        $result = $this->discordBotCommandSystem->recordMedication(
            new UserId(self::USER_ID),
            new DrugName(self::SEEDED_DRUG_NAME),
            new Amount(10.0),
            null,
            new MedicationNote(null),
        );

        $this->assertSame($before + 1, DB::table('medication_histories')->count());
        $this->assertSame(self::USER_ID, $result->getMedicationHistory()->getUserId()->getRawValue());
        $this->assertNull($result->getMedicationHistory()->getNote()->getRawValue());
    }

    public function testRecordMedicationThrowsForUnregisteredName(): void
    {
        $this->expectException(NotFoundException::class);

        $this->discordBotCommandSystem->recordMedication(
            new UserId(self::USER_ID),
            new DrugName('ゾルピ'),
            new Amount(10.0),
            null,
            new MedicationNote(null),
        );
    }

    #[TestDox('BR-BOT-002: 候補は打った人の記録の回数で並ぶ')]
    public function testBrBot002SuggestsDrugsTakenMostOftenFirst(): void
    {
        $this->discordBotCommandSystem->recordMedicationBySlashCommand(
            new UserId(self::USER_ID),
            self::SEEDED_DRUG_NAME,
            10.0,
            null,
            null,
        );

        $this->assertSame([self::SEEDED_DRUG_NAME, 'フルニトラゼパム'], $this->suggest(self::USER_ID, ''));
        $this->assertSame(['フルニトラゼパム'], $this->suggest(self::USER_ID, 'ニトラ'));
    }

    private function fakeWikipediaTitle(string $title): void
    {
        Http::fake([
            'ja.wikipedia.org/*' => Http::response([
                'query' => ['pages' => ['100' => ['title' => $title]]],
            ]),
        ]);
    }

    private function suggest(int $userId, string $keyword): array
    {
        return array_map(
            fn (Drug $drug) => $drug->getName()->getRawValue(),
            $this->discordBotCommandSystem->suggestDrugs(new UserId($userId), new RawString($keyword))->toArray(),
        );
    }
}
