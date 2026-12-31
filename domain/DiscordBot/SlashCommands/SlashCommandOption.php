<?php

declare(strict_types=1);

namespace Domain\DiscordBot\SlashCommands;

use Domain\Common\RawString;

enum SlashCommandOption: string
{
    case DRUG = '薬';
    case AMOUNT = '量';
    case MEDICATION_DATE = '日時';
    case NOTE = 'メモ';
    case DRUG_NAME = '名前';
    case COUNT = '件数';

    public const int MAX_CHOICE_COUNT = 25;
    public const int MAX_CHOICE_LENGTH = 100;
    public const float MAX_AMOUNT = 99999999.0;
    public const int MAX_NOTE_LENGTH = 500;
    public const int MIN_HISTORY_COUNT = 1;
    public const int MAX_HISTORY_COUNT = 20;
    public const int DEFAULT_HISTORY_COUNT = 5;

    public function getName(): RawString
    {
        return new RawString($this->value);
    }

    public function getDescription(): Description
    {
        return match ($this) {
            self::DRUG => new Description('登録済みの薬の名前'),
            self::AMOUNT => new Description('量(mg)'),
            self::MEDICATION_DATE => new Description('飲んだ日時(省略すると今)。例: 2026-12-31 08:30、08:30、yesterday 22:00'),
            self::NOTE => new Description('履歴に残すメモ'),
            self::DRUG_NAME => new Description('登録する薬の名前'),
            self::COUNT => new Description('出す件数(1 から 20。省略すると 5)'),
        };
    }

    public function getType(): SlashCommandOptionType
    {
        return match ($this) {
            self::AMOUNT => SlashCommandOptionType::NUMBER,
            self::COUNT => SlashCommandOptionType::INTEGER,
            default => SlashCommandOptionType::STRING,
        };
    }

    public function isRequired(): bool
    {
        return match ($this) {
            self::DRUG, self::AMOUNT, self::DRUG_NAME => true,
            default => false,
        };
    }

    public function hasAutocomplete(): bool
    {
        return $this === self::DRUG;
    }

    public function getMinValue(): ?float
    {
        return match ($this) {
            self::AMOUNT => 0.0,
            self::COUNT => (float)self::MIN_HISTORY_COUNT,
            default => null,
        };
    }

    public function getMaxValue(): ?float
    {
        return match ($this) {
            self::AMOUNT => self::MAX_AMOUNT,
            self::COUNT => (float)self::MAX_HISTORY_COUNT,
            default => null,
        };
    }

    public function getMaxLength(): ?int
    {
        return match ($this) {
            self::NOTE => self::MAX_NOTE_LENGTH,
            default => null,
        };
    }
}
