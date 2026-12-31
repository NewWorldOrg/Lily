<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\DiscordBot\SlashCommands;

use Domain\DiscordBot\SlashCommands\SlashCommand;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\DiscordBot\SlashCommands\SlashCommandOptionType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class SlashCommandTest extends TestCase
{
    private const NAME_PATTERN = '/^[-_\x{02BC}\p{L}\p{N}\p{sc=Deva}\p{sc=Thai}]{1,32}$/u';

    #[TestDox('FR-005: 登録するコマンドは のんだ・薬物登録・履歴・取り消し・cleanup-history・register-channel の 6 つ')]
    public function testFr005RegistersSixCommands(): void
    {
        $names = array_map(
            fn (SlashCommand $slashCommand) => $slashCommand->getValue()->getRawValue(),
            SlashCommand::toArray()->toArray(),
        );

        $this->assertSame(
            ['のんだ', '薬物登録', '履歴', '取り消し', 'cleanup-history', 'register-channel'],
            $names,
        );
    }

    #[TestDox('FR-001: のんだ の引数は 薬・量・日時・メモ の順で、薬と量だけが必須')]
    public function testFr001MedicationOptions(): void
    {
        $options = SlashCommand::MEDICATION->getOptions()->toArray();

        $this->assertSame(
            [
                SlashCommandOption::DRUG,
                SlashCommandOption::AMOUNT,
                SlashCommandOption::MEDICATION_DATE,
                SlashCommandOption::NOTE,
            ],
            $options,
        );
        $this->assertSame(
            ['薬', '量', '日時', 'メモ'],
            array_map(fn (SlashCommandOption $option) => $option->getName()->getRawValue(), $options),
        );
        $this->assertSame(
            [true, true, false, false],
            array_map(fn (SlashCommandOption $option) => $option->isRequired(), $options),
        );
    }

    #[TestDox('FR-001: 候補が出るのは 薬 だけ')]
    public function testFr001OnlyDrugHasAutocomplete(): void
    {
        $withAutocomplete = array_filter(
            SlashCommandOption::cases(),
            fn (SlashCommandOption $option) => $option->hasAutocomplete(),
        );

        $this->assertSame([SlashCommandOption::DRUG], array_values($withAutocomplete));
    }

    #[TestDox('FR-001: 量 は 0 以上の数で、ほかの引数は文字')]
    public function testFr001AmountIsNumberFromZero(): void
    {
        $this->assertSame(SlashCommandOptionType::NUMBER, SlashCommandOption::AMOUNT->getType());
        $this->assertSame(0.0, SlashCommandOption::AMOUNT->getMinValue());
        $this->assertSame(SlashCommandOption::MAX_AMOUNT, SlashCommandOption::AMOUNT->getMaxValue());

        foreach ([SlashCommandOption::DRUG, SlashCommandOption::MEDICATION_DATE, SlashCommandOption::NOTE] as $option) {
            $this->assertSame(SlashCommandOptionType::STRING, $option->getType());
            $this->assertNull($option->getMinValue());
            $this->assertNull($option->getMaxValue());
        }
    }

    #[TestDox('FR-002: 薬物登録 の引数は必須の 名前 だけ')]
    public function testFr002RegisterDrugOptions(): void
    {
        $options = SlashCommand::REGISTER_DRUG->getOptions()->toArray();

        $this->assertSame([SlashCommandOption::DRUG_NAME], $options);
        $this->assertSame('名前', SlashCommandOption::DRUG_NAME->getName()->getRawValue());
        $this->assertTrue(SlashCommandOption::DRUG_NAME->isRequired());
        $this->assertSame(SlashCommandOptionType::STRING, SlashCommandOption::DRUG_NAME->getType());
    }

    #[TestDox('FR-003: 履歴 の引数は省略できる 件数 だけで、1 から 20 までの整数')]
    public function testFr003HistoryOptions(): void
    {
        $this->assertSame([SlashCommandOption::COUNT], SlashCommand::HISTORY->getOptions()->toArray());
        $this->assertSame('件数', SlashCommandOption::COUNT->getName()->getRawValue());
        $this->assertFalse(SlashCommandOption::COUNT->isRequired());
        $this->assertSame(SlashCommandOptionType::INTEGER, SlashCommandOption::COUNT->getType());
        $this->assertSame(1.0, SlashCommandOption::COUNT->getMinValue());
        $this->assertSame(20.0, SlashCommandOption::COUNT->getMaxValue());
        $this->assertSame(5, SlashCommandOption::DEFAULT_HISTORY_COUNT);
    }

    #[TestDox('FR-004: 取り消し に引数は無い')]
    public function testFr004UndoHasNoOptions(): void
    {
        $this->assertTrue(SlashCommand::UNDO->getOptions()->isEmpty());
    }

    #[DataProvider('provideCommandWithoutOptions')]
    public function testChannelCommandsHaveNoOptions(SlashCommand $slashCommand): void
    {
        $this->assertTrue($slashCommand->getOptions()->isEmpty());
    }

    public static function provideCommandWithoutOptions(): array
    {
        return [
            'cleanup-history' => [SlashCommand::CLEANUP_HISTORY],
            'register-channel' => [SlashCommand::REGISTER_CHANNEL],
        ];
    }

    public function testNamesAndDescriptionsFitDiscordLimits(): void
    {
        foreach (SlashCommand::cases() as $slashCommand) {
            $this->assertMatchesRegularExpression(self::NAME_PATTERN, $slashCommand->getValue()->getRawValue());
            $this->assertDescriptionLength($slashCommand->getDescription()->getRawValue());
        }

        foreach (SlashCommandOption::cases() as $option) {
            $this->assertMatchesRegularExpression(self::NAME_PATTERN, $option->getName()->getRawValue());
            $this->assertDescriptionLength($option->getDescription()->getRawValue());
        }
    }

    public function testRequiredOptionsComeBeforeOptionalOnes(): void
    {
        foreach (SlashCommand::cases() as $slashCommand) {
            $required = array_map(
                fn (SlashCommandOption $option) => $option->isRequired(),
                $slashCommand->getOptions()->toArray(),
            );
            $sorted = $required;
            rsort($sorted);

            $this->assertSame($sorted, $required);
        }
    }

    private function assertDescriptionLength(string $description): void
    {
        $this->assertGreaterThanOrEqual(1, mb_strlen($description));
        $this->assertLessThanOrEqual(100, mb_strlen($description));
    }
}
