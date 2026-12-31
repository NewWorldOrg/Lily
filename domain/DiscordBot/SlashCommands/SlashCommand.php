<?php

declare(strict_types=1);

namespace Domain\DiscordBot\SlashCommands;

use Domain\Base\BaseEnum;
use Domain\Common\RawString;

enum SlashCommand: string implements BaseEnum
{
    case MEDICATION = 'のんだ';
    case REGISTER_DRUG = '薬物登録';
    case HISTORY = '履歴';
    case UNDO = '取り消し';
    case CLEANUP_HISTORY = 'cleanup-history';
    case REGISTER_CHANNEL = 'register-channel';

    public function getValue(): RawString
    {
        return new RawString($this->value);
    }

    public function displayName(): RawString
    {
        return match ($this) {
            self::MEDICATION => new RawString('のんだ'),
            self::REGISTER_DRUG => new RawString('薬物登録'),
            self::HISTORY => new RawString('履歴'),
            self::UNDO => new RawString('取り消し'),
            self::CLEANUP_HISTORY => new RawString('一括削除'),
            self::REGISTER_CHANNEL => new RawString('チャンネル登録'),
        };
    }

    public function getDescription(): Description
    {
        return match ($this) {
            self::MEDICATION => new Description('服薬を記録します'),
            self::REGISTER_DRUG => new Description('薬を登録します'),
            self::HISTORY => new Description('自分の服薬の記録を新しい順に出します'),
            self::UNDO => new Description('自分の服薬の記録を選んで消します'),
            self::CLEANUP_HISTORY => new Description('直近100件のログを一括削除します'),
            self::REGISTER_CHANNEL => new Description('チャンネルを監視対象に追加'),
        };
    }

    public function getOptions(): SlashCommandOptionList
    {
        return new SlashCommandOptionList(match ($this) {
            self::MEDICATION => [
                SlashCommandOption::DRUG,
                SlashCommandOption::AMOUNT,
                SlashCommandOption::MEDICATION_DATE,
                SlashCommandOption::NOTE,
            ],
            self::REGISTER_DRUG => [SlashCommandOption::DRUG_NAME],
            self::HISTORY => [SlashCommandOption::COUNT],
            self::UNDO, self::CLEANUP_HISTORY, self::REGISTER_CHANNEL => [],
        });
    }

    public static function toArray(): SlashCommandList
    {
        return new SlashCommandList(self::cases());
    }
}
