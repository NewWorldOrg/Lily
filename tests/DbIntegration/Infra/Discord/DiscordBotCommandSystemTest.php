<?php

declare(strict_types=1);

namespace Tests\DbIntegration\Infra\Discord;

use Discord\Builders\MessageBuilder;
use Discord\Discord;
use Discord\Factory\Factory;
use Discord\Helpers\Collection;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message;
use Discord\Parts\User\User;
use Domain\Common\RawString;
use Domain\DiscordBot\CommandArgument\MedicationCommandArgument;
use Domain\DiscordBot\CommandArgument\RegisterDrugCommandArgument;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\MedicationCommandResult;
use Domain\DiscordBot\MedicationHistoryEntry;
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
use PHPUnit\Framework\MockObject\Stub;
use Tests\DbIntegration\DbIntegrationTestCase;

use function React\Promise\resolve;

class DiscordBotCommandSystemTest extends DbIntegrationTestCase
{
    private const USER_ID = 1001;
    private const OTHER_USER_ID = 2002;
    private const SEEDED_DRUG_NAME = 'ゾルピデム';

    private DiscordBotCommandSystem $discordBotCommandSystem;
    private Discord&Stub $discord;
    private Message&Stub $message;
    private array $sentMessages = [];

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Log::spy();

        $this->discordBotCommandSystem = $this->app->make(DiscordBotCommandSystem::class);

        $this->discord = $this->createStub(Discord::class);
        $this->discord->method('getFactory')->willReturn(new Factory($this->discord));
        $this->discord->method('getCollectionClass')->willReturn(Collection::class);
        $bot = new User($this->discord, ['id' => '9001', 'username' => 'bot', 'discriminator' => '0']);
        $this->discord->method('__get')->willReturnCallback(fn (string $name) => $name === 'user' ? $bot : null);

        $channel = $this->createStub(Channel::class);
        $channel->method('sendMessage')->willReturnCallback(function (MessageBuilder $builder) {
            $this->sentMessages[] = json_decode((string)json_encode($builder), true);

            return resolve(null);
        });
        $author = new User(
            $this->discord,
            ['id' => (string)self::USER_ID, 'username' => 'tester', 'discriminator' => '0'],
        );
        $this->message = $this->createStub(Message::class);
        $this->message->method('__get')->willReturnCallback(fn (string $name) => match ($name) {
            'author' => $author,
            'channel' => $channel,
            default => null,
        });
    }

    #[TestDox('FR-006: 文字の 薬物登録 は薬を 1 件作り、今と同じカードを 1 つ返す')]
    public function testFr006MessageCommandRegistersDrugAndReplies(): void
    {
        $this->fakeWikipediaTitle('アセトアミノフェン');
        $before = DB::table('drugs')->count();

        $this->discordBotCommandSystem->registerDrug(
            new RegisterDrugCommandArgument(['アセトアミノフェン']),
            $this->discord,
            $this->message,
        );

        $this->assertSame($before + 1, DB::table('drugs')->count());
        $this->assertDatabaseHas('drugs', ['drug_name' => 'アセトアミノフェン']);
        $this->assertCount(1, $this->sentMessages);
        $this->assertSame('薬物登録', $this->sentMessages[0]['embeds'][0]['title']);
        $this->assertSame('アセトアミノフェンを登録しました', $this->sentMessages[0]['embeds'][0]['description']);
        $this->assertSame('tester', $this->sentMessages[0]['embeds'][0]['author']['name']);
    }

    #[TestDox('FR-006: 文字の 薬物登録 が失敗したら、今と同じ失敗のカードを返す')]
    public function testFr006MessageCommandRepliesFailureWhenRegistrationFails(): void
    {
        Http::fake(['ja.wikipedia.org/*' => Http::response('', 500)]);

        $this->discordBotCommandSystem->registerDrug(
            new RegisterDrugCommandArgument(['アセトアミノフェン']),
            $this->discord,
            $this->message,
        );

        $this->assertDatabaseMissing('drugs', ['drug_name' => 'アセトアミノフェン']);
        $this->assertCount(1, $this->sentMessages);
        $this->assertSame('見てるんだぞ', $this->sentMessages[0]['embeds'][0]['description']);
        $this->assertSame('薬物の登録に失敗しました', $this->sentMessages[0]['embeds'][0]['fields'][0]['value']);
    }

    #[TestDox('FR-006: 文字の のんだ は打った人の記録を 1 件作り、今と同じカードを 1 つ返す')]
    public function testFr006MessageCommandRecordsMedicationAndReplies(): void
    {
        $before = DB::table('medication_histories')->count();

        $this->discordBotCommandSystem->medication(
            new MedicationCommandArgument([self::SEEDED_DRUG_NAME, '10', '2026-12-31 08:30']),
            $this->discord,
            $this->message,
        );

        $this->assertSame($before + 1, DB::table('medication_histories')->count());
        $this->assertDatabaseHas('medication_histories', [
            'user_id' => self::USER_ID,
            'amount' => 10,
            'medication_date' => '2026-12-31 08:30:00',
            'note' => null,
        ]);
        $this->assertCount(1, $this->sentMessages);
        $this->assertSame('のんだ', $this->sentMessages[0]['embeds'][0]['title']);
        $this->assertSame(
            '<@' . self::USER_ID . '> took ' . self::SEEDED_DRUG_NAME . ' 10mg at 2026/12/31 08:30:00',
            $this->sentMessages[0]['embeds'][0]['description'],
        );
        $this->assertArrayNotHasKey('fields', $this->sentMessages[0]['embeds'][0]);
    }

    #[TestDox('FR-006: 文字の のんだ は登録の無い薬では記録せず、今と同じ失敗のカードを返す')]
    public function testFr006MessageCommandRepliesFailureForUnregisteredDrug(): void
    {
        $before = DB::table('medication_histories')->count();

        $this->discordBotCommandSystem->medication(
            new MedicationCommandArgument(['ゾルピ', '10']),
            $this->discord,
            $this->message,
        );

        $this->assertSame($before, DB::table('medication_histories')->count());
        $this->assertCount(1, $this->sentMessages);
        $this->assertSame('飲むな', $this->sentMessages[0]['embeds'][0]['description']);
        $this->assertSame('のめませんでした', $this->sentMessages[0]['embeds'][0]['fields'][0]['value']);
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

    #[TestDox('FR-003: 履歴は打った人の記録だけを、登録の新しい順に出す')]
    public function testFr003HistoryShowsOnlyOwnRecordsNewestFirst(): void
    {
        $this->record(self::USER_ID, 'フルニトラゼパム', 2.0, '2026-12-31 08:30', null);
        $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 99.0, '2026-12-31 09:00', 'ほかの人');
        $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 10.0, '2026-12-30 22:00', '寝る前');

        $text = $this->discordBotCommandSystem
            ->describeMedicationHistoriesBySlashCommand(new UserId(self::USER_ID), null)
            ->getRawValue();

        $this->assertSame(
            "12/30 22:00 ゾルピデム 10mg メモ: 寝る前\n12/31 08:30 フルニトラゼパム 2mg",
            $text,
        );
    }

    #[TestDox('FR-003: 件数を省くと新しい 5 件、指定するとその件数だけ出す')]
    public function testFr003HistoryShowsFiveByDefaultAndTheGivenCountOtherwise(): void
    {
        foreach (range(1, 21) as $amount) {
            $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, (float)$amount, '2026-12-31 08:30', null);
        }

        $default = $this->historyLines(null);
        $two = $this->historyLines(2);
        $twenty = $this->historyLines(20);

        $this->assertCount(5, $default);
        $this->assertSame('12/31 08:30 ゾルピデム 21mg', $default[0]);
        $this->assertSame('12/31 08:30 ゾルピデム 17mg', $default[4]);
        $this->assertSame(['12/31 08:30 ゾルピデム 21mg', '12/31 08:30 ゾルピデム 20mg'], $two);
        $this->assertCount(20, $twenty);
        $this->assertSame('12/31 08:30 ゾルピデム 2mg', $twenty[19]);
    }

    #[TestDox('FR-003: 記録が 1 件も無い人には まだ記録がありません')]
    public function testFr003HistorySaysThereIsNoRecordYet(): void
    {
        $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 10.0, null, null);

        $this->assertSame(
            'まだ記録がありません',
            $this->discordBotCommandSystem
                ->describeMedicationHistoriesBySlashCommand(new UserId(self::USER_ID), null)
                ->getRawValue(),
        );
    }

    public function testFr003HistoryRejectsCountOutOfRange(): void
    {
        try {
            $this->discordBotCommandSystem->describeMedicationHistoriesBySlashCommand(new UserId(self::USER_ID), 21);
            $this->fail('範囲の外の件数で履歴を出した');
        } catch (MedicationCommandException $e) {
            $this->assertSame(MedicationCommandFailure::INVALID_HISTORY_COUNT, $e->getFailure());
        }
    }

    #[TestDox('FR-004: 取り消しのメニューに出るのは、打った人の新しい 25 件だけ')]
    public function testFr004UndoCandidatesAreTheLatestTwentyFiveOwnRecords(): void
    {
        $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 99.0, '2026-12-31 09:00', 'ほかの人');

        foreach (range(1, 26) as $amount) {
            $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, (float)$amount, '2026-12-31 08:30', 'メモ' . $amount);
        }

        $before = DB::table('medication_histories')->count();
        $entries = $this->discordBotCommandSystem->getUndoCandidates(new UserId(self::USER_ID))->toArray();

        $this->assertCount(25, $entries);
        $this->assertSame($before, DB::table('medication_histories')->count());
        $this->assertSame(
            '12/31 08:30 ゾルピデム 26mg',
            $this->entryAt($entries, 0)->getMenuLabel()->getRawValue(),
        );
        $this->assertSame('メモ26', $this->entryAt($entries, 0)->getMenuDescription()?->getRawValue());
        $this->assertSame(
            '12/31 08:30 ゾルピデム 2mg',
            $this->entryAt($entries, 24)->getMenuLabel()->getRawValue(),
        );

        foreach ($entries as $entry) {
            $this->assertInstanceOf(MedicationHistoryEntry::class, $entry);
            $this->assertSame(self::USER_ID, $entry->getMedicationHistory()->getUserId()->getRawValue());
            $this->assertDatabaseHas('medication_histories', [
                'id' => (int)$entry->getMenuValue()->getRawValue(),
                'user_id' => self::USER_ID,
            ]);
        }
    }

    #[TestDox('FR-004: 記録が 1 件も無い人のメニューは空')]
    public function testFr004UndoCandidatesAreEmptyForAUserWithoutRecords(): void
    {
        $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 10.0, null, null);

        $this->assertTrue($this->discordBotCommandSystem->getUndoCandidates(new UserId(self::USER_ID))->isEmpty());
    }

    #[TestDox('FR-004: 選んだ記録だけが消え、消した中身が返る')]
    public function testFr004UndoDeletesOnlyTheSelectedRecordAndDescribesIt(): void
    {
        $kept = $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 5.0, '2026-12-30 08:30', null);
        $target = $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 10.0, '2026-12-31 08:30', '寝る前');
        $before = DB::table('medication_histories')->count();

        $text = $this->discordBotCommandSystem->undoMedicationBySlashCommand(
            new UserId(self::USER_ID),
            (string)$target->getMedicationHistory()->getId()->getRawValue(),
        );

        $this->assertSame("記録を消しました\n12/31 08:30 ゾルピデム 10mg\nメモ: 寝る前", $text->getRawValue());
        $this->assertSame($before - 1, DB::table('medication_histories')->count());
        $this->assertDatabaseMissing('medication_histories', [
            'id' => $target->getMedicationHistory()->getId()->getRawValue(),
        ]);
        $this->assertDatabaseHas('medication_histories', [
            'id' => $kept->getMedicationHistory()->getId()->getRawValue(),
        ]);
    }

    #[TestDox('BR-BOT-005: メニューの値がほかの人の記録の id でも、その記録は消えない')]
    public function testBrBot005UndoDoesNotDeleteAnotherUsersRecord(): void
    {
        $others = $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 10.0, null, null);
        $before = DB::table('medication_histories')->count();

        try {
            $this->discordBotCommandSystem->undoMedicationBySlashCommand(
                new UserId(self::USER_ID),
                (string)$others->getMedicationHistory()->getId()->getRawValue(),
            );
            $this->fail('ほかの人の記録を消した');
        } catch (MedicationCommandException $e) {
            $this->assertSame(MedicationCommandFailure::UNDO_TARGET_NOT_FOUND, $e->getFailure());
            $this->assertSame('消す記録が見つかりません', $e->getMessage());
        }

        $this->assertSame($before, DB::table('medication_histories')->count());
        $this->assertDatabaseHas('medication_histories', [
            'id' => $others->getMedicationHistory()->getId()->getRawValue(),
            'user_id' => self::OTHER_USER_ID,
        ]);
    }

    #[TestDox('BR-BOT-005: 2 人がそれぞれ選ぶと、それぞれ自分が選んだ 1 件だけが消える')]
    public function testBrBot005TwoUsersEachDeleteOnlyTheirOwnSelection(): void
    {
        $mine = $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 10.0, null, null);
        $mineKept = $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 11.0, null, null);
        $others = $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 20.0, null, null);
        $othersKept = $this->record(self::OTHER_USER_ID, self::SEEDED_DRUG_NAME, 21.0, null, null);
        $before = DB::table('medication_histories')->count();

        $this->discordBotCommandSystem->undoMedicationBySlashCommand(
            new UserId(self::OTHER_USER_ID),
            (string)$others->getMedicationHistory()->getId()->getRawValue(),
        );
        $this->discordBotCommandSystem->undoMedicationBySlashCommand(
            new UserId(self::USER_ID),
            (string)$mine->getMedicationHistory()->getId()->getRawValue(),
        );

        $this->assertSame($before - 2, DB::table('medication_histories')->count());
        $this->assertDatabaseMissing('medication_histories', [
            'id' => $mine->getMedicationHistory()->getId()->getRawValue(),
        ]);
        $this->assertDatabaseMissing('medication_histories', [
            'id' => $others->getMedicationHistory()->getId()->getRawValue(),
        ]);
        $this->assertDatabaseHas('medication_histories', [
            'id' => $mineKept->getMedicationHistory()->getId()->getRawValue(),
        ]);
        $this->assertDatabaseHas('medication_histories', [
            'id' => $othersKept->getMedicationHistory()->getId()->getRawValue(),
        ]);
    }

    #[TestDox('FR-004: 選んだ記録がもう無いときは、何も消さずに 消す記録が見つかりません')]
    public function testFr004UndoOfARecordAlreadyDeletedDeletesNothing(): void
    {
        $target = $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 10.0, null, null);
        $id = (string)$target->getMedicationHistory()->getId()->getRawValue();
        $this->discordBotCommandSystem->undoMedicationBySlashCommand(new UserId(self::USER_ID), $id);
        $before = DB::table('medication_histories')->count();

        try {
            $this->discordBotCommandSystem->undoMedicationBySlashCommand(new UserId(self::USER_ID), $id);
            $this->fail('もう無い記録を消したことにした');
        } catch (MedicationCommandException $e) {
            $this->assertSame('消す記録が見つかりません', $e->getMessage());
        }

        $this->assertSame($before, DB::table('medication_histories')->count());
    }

    #[DataProvider('provideValueThatIsNotARecordId')]
    public function testFr004UndoDeletesNothingForAValueThatIsNotARecordId(?string $value): void
    {
        $this->record(self::USER_ID, self::SEEDED_DRUG_NAME, 10.0, null, null);
        $before = DB::table('medication_histories')->count();

        try {
            $this->discordBotCommandSystem->undoMedicationBySlashCommand(new UserId(self::USER_ID), $value);
            $this->fail('記録の id でない値で消した');
        } catch (MedicationCommandException $e) {
            $this->assertSame(MedicationCommandFailure::UNDO_TARGET_NOT_FOUND, $e->getFailure());
        }

        $this->assertSame($before, DB::table('medication_histories')->count());
    }

    public static function provideValueThatIsNotARecordId(): array
    {
        return [
            'nothing selected' => [null],
            'not a number' => ['1 or 1=1'],
            'zero' => ['0'],
        ];
    }

    public function testFailureMessagesForHistoryAndUndoSayWhatDidNotWork(): void
    {
        $this->assertSame(
            '履歴を出せませんでした。少し待ってからもう一度打ってください',
            MedicationCommandFailure::HISTORY_UNAVAILABLE->getMessage()->getRawValue(),
        );
        $this->assertSame(
            '取り消せませんでした。少し待ってからもう一度打ってください',
            MedicationCommandFailure::UNDO_UNAVAILABLE->getMessage()->getRawValue(),
        );
    }

    private function record(
        int $userId,
        string $drugName,
        float $amount,
        ?string $medicationDate,
        ?string $note,
    ): MedicationCommandResult {
        return $this->discordBotCommandSystem->recordMedicationBySlashCommand(
            new UserId($userId),
            $drugName,
            $amount,
            $medicationDate,
            $note,
        );
    }

    private function historyLines(?int $count): array
    {
        return explode(
            "\n",
            $this->discordBotCommandSystem
                ->describeMedicationHistoriesBySlashCommand(new UserId(self::USER_ID), $count)
                ->getRawValue(),
        );
    }

    private function entryAt(array $entries, int $index): MedicationHistoryEntry
    {
        $this->assertInstanceOf(MedicationHistoryEntry::class, $entries[$index]);

        return $entries[$index];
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
