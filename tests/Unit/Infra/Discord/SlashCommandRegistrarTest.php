<?php

declare(strict_types=1);

namespace Tests\Unit\Infra\Discord;

use Discord\Builders\CommandBuilder;
use Discord\Discord;
use Discord\Helpers\Collection;
use Discord\Parts\OAuth\Application;
use Discord\Repository\Interaction\GlobalCommandRepository;
use Domain\DiscordBot\SlashCommands\SlashCommand;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Illuminate\Support\Facades\Log;
use Infra\Discord\SlashCommandRegistrar;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use React\Promise\Deferred;
use Tests\TestCase;

class SlashCommandRegistrarTest extends TestCase
{
    private const TYPE_STRING = 3;
    private const TYPE_INTEGER = 4;
    private const TYPE_NUMBER = 10;

    private Discord&Stub $discord;
    private SlashCommandRegistrar $slashCommandRegistrar;

    private array $overwrites = [];

    private Deferred $response;

    public function setUp(): void
    {
        parent::setUp();

        Log::spy();

        $this->response = new Deferred();

        $commands = $this->createStub(GlobalCommandRepository::class);
        $commands->method('bulkOverwrite')->willReturnCallback(function (array $builders) {
            $this->overwrites[] = $builders;

            return $this->response->promise();
        });

        $application = $this->createStub(Application::class);
        $application->method('__get')->willReturnCallback(
            fn (string $name) => $name === 'commands' ? $commands : null,
        );

        $this->discord = $this->createStub(Discord::class);
        $this->discord->method('getCollectionClass')->willReturn(Collection::class);
        $this->discord->method('__get')->willReturnCallback(
            fn (string $name) => $name === 'application' ? $application : null,
        );

        $this->slashCommandRegistrar = new SlashCommandRegistrar();
    }

    #[TestDox('FR-005: 6 つのコマンドの定義を 1 回の要求でまとめて登録する')]
    public function testFr005RegistersAllCommandsInOneRequest(): void
    {
        $this->slashCommandRegistrar->register($this->discord);

        $this->assertCount(1, $this->overwrites);
        $this->assertSame(
            ['のんだ', '薬物登録', '履歴', '取り消し', 'cleanup-history', 'register-channel'],
            array_map(fn (CommandBuilder $builder) => $builder->jsonSerialize()['name'], $this->overwrites[0]),
        );
    }

    #[TestDox('FR-005: 登録に失敗しても止まらず、ログに残す')]
    public function testFr005LogsWhenRegistrationFails(): void
    {
        $this->slashCommandRegistrar->register($this->discord);

        $this->response->reject(new \RuntimeException('rejected'));

        Log::shouldHaveReceived('error')->once();
    }

    #[TestDox('FR-001: のんだ の定義は、薬(候補つき)・量(数)・日時・メモ を Discord の形で持つ')]
    public function testFr001MedicationCommandPayload(): void
    {
        $payload = $this->slashCommandRegistrar
            ->toCommandBuilder($this->discord, SlashCommand::MEDICATION)
            ->jsonSerialize();

        $this->assertSame('のんだ', $payload['name']);
        $this->assertSame('服薬を記録します', $payload['description']);
        $this->assertEquals(
            [
                [
                    'type' => self::TYPE_STRING,
                    'name' => '薬',
                    'description' => SlashCommandOption::DRUG->getDescription()->getRawValue(),
                    'required' => true,
                    'autocomplete' => true,
                ],
                [
                    'type' => self::TYPE_NUMBER,
                    'name' => '量',
                    'description' => SlashCommandOption::AMOUNT->getDescription()->getRawValue(),
                    'required' => true,
                    'min_value' => 0.0,
                    'max_value' => SlashCommandOption::MAX_AMOUNT,
                ],
                [
                    'type' => self::TYPE_STRING,
                    'name' => '日時',
                    'description' => SlashCommandOption::MEDICATION_DATE->getDescription()->getRawValue(),
                    'required' => false,
                ],
                [
                    'type' => self::TYPE_STRING,
                    'name' => 'メモ',
                    'description' => SlashCommandOption::NOTE->getDescription()->getRawValue(),
                    'required' => false,
                    'max_length' => SlashCommandOption::MAX_NOTE_LENGTH,
                ],
            ],
            $this->withoutUnsetFields($payload['options']),
        );
    }

    #[TestDox('FR-002: 薬物登録 の定義は、必須の 名前 を Discord の形で持つ')]
    public function testFr002RegisterDrugCommandPayload(): void
    {
        $payload = $this->slashCommandRegistrar
            ->toCommandBuilder($this->discord, SlashCommand::REGISTER_DRUG)
            ->jsonSerialize();

        $this->assertSame('薬物登録', $payload['name']);
        $this->assertEquals(
            [
                [
                    'type' => self::TYPE_STRING,
                    'name' => '名前',
                    'description' => SlashCommandOption::DRUG_NAME->getDescription()->getRawValue(),
                    'required' => true,
                ],
            ],
            $this->withoutUnsetFields($payload['options']),
        );
    }

    #[TestDox('FR-003: 履歴 の定義は、省略できる整数の 件数(1 から 20)を Discord の形で持つ')]
    public function testFr003HistoryCommandPayload(): void
    {
        $payload = $this->slashCommandRegistrar
            ->toCommandBuilder($this->discord, SlashCommand::HISTORY)
            ->jsonSerialize();
        $options = json_decode((string)json_encode($payload['options']), true);

        $this->assertSame('履歴', $payload['name']);
        $this->assertSame(
            [
                [
                    'type' => self::TYPE_INTEGER,
                    'name' => '件数',
                    'description' => SlashCommandOption::COUNT->getDescription()->getRawValue(),
                    'required' => false,
                    'min_value' => 1,
                    'max_value' => 20,
                ],
            ],
            $this->withoutUnsetFields($options),
        );
    }

    #[TestDox('FR-004: 取り消し の定義に引数は無い')]
    public function testFr004UndoCommandPayload(): void
    {
        $payload = $this->slashCommandRegistrar
            ->toCommandBuilder($this->discord, SlashCommand::UNDO)
            ->jsonSerialize();

        $this->assertSame('取り消し', $payload['name']);
        $this->assertArrayNotHasKey('options', $payload);
    }

    public function testChannelCommandsKeepTheirDefinitions(): void
    {
        $cleanup = $this->slashCommandRegistrar
            ->toCommandBuilder($this->discord, SlashCommand::CLEANUP_HISTORY)
            ->jsonSerialize();
        $register = $this->slashCommandRegistrar
            ->toCommandBuilder($this->discord, SlashCommand::REGISTER_CHANNEL)
            ->jsonSerialize();

        $this->assertSame('cleanup-history', $cleanup['name']);
        $this->assertSame('直近100件のログを一括削除します', $cleanup['description']);
        $this->assertArrayNotHasKey('options', $cleanup);
        $this->assertSame('register-channel', $register['name']);
        $this->assertSame('チャンネルを監視対象に追加', $register['description']);
        $this->assertArrayNotHasKey('options', $register);
    }

    private function withoutUnsetFields(array $options): array
    {
        return array_map(
            fn (array $option) => array_filter($option, fn ($value) => !is_null($value) && $value !== []),
            $options,
        );
    }
}
