<?php

declare(strict_types=1);

namespace Domain\DiscordBot;

use Domain\Common\RawString;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;

enum MedicationCommandFailure
{
    case DRUG_NOT_FOUND;
    case INVALID_AMOUNT;
    case INVALID_MEDICATION_DATE;
    case NOTE_TOO_LONG;
    case UNEXPECTED;
    case INVALID_HISTORY_COUNT;
    case HISTORY_UNAVAILABLE;
    case UNDO_TARGET_NOT_FOUND;
    case UNDO_UNAVAILABLE;

    public function getMessage(): RawString
    {
        return match ($this) {
            self::DRUG_NOT_FOUND => new RawString('その名前の薬は登録されていません'),
            self::INVALID_AMOUNT => new RawString(
                '量が読めません。0 から ' . (int)SlashCommandOption::MAX_AMOUNT . ' までの数で書いてください'
            ),
            self::INVALID_MEDICATION_DATE => new RawString(
                '日時が読めません。2026-12-31 08:30 や 08:30 のように書いてください'
            ),
            self::NOTE_TOO_LONG => new RawString(
                'メモが長すぎます。' . SlashCommandOption::MAX_NOTE_LENGTH . ' 字までで書いてください'
            ),
            self::UNEXPECTED => new RawString('記録できませんでした。少し待ってからもう一度打ってください'),
            self::INVALID_HISTORY_COUNT => new RawString(
                '件数が読めません。' . SlashCommandOption::MIN_HISTORY_COUNT . ' から '
                . SlashCommandOption::MAX_HISTORY_COUNT . ' までの数で書いてください'
            ),
            self::HISTORY_UNAVAILABLE => new RawString('履歴を出せませんでした。少し待ってからもう一度打ってください'),
            self::UNDO_TARGET_NOT_FOUND => new RawString('消す記録が見つかりません'),
            self::UNDO_UNAVAILABLE => new RawString('取り消せませんでした。少し待ってからもう一度打ってください'),
        };
    }
}
