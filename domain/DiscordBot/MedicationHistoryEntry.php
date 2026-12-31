<?php

declare(strict_types=1);

namespace Domain\DiscordBot;

use Domain\Common\RawString;
use Domain\Drug\Drug;
use Domain\MedicationHistory\MedicationHistory;

readonly class MedicationHistoryEntry
{
    public const int MAX_MENU_LABEL_LENGTH = 100;
    public const int MAX_MENU_DESCRIPTION_LENGTH = 100;
    public const int MAX_HISTORY_LINE_LENGTH = 99;

    private const int MAX_HISTORY_SUMMARY_LENGTH = 60;
    private const int MAX_DELETED_NOTE_LENGTH = 1500;
    private const string NOTE_LABEL = 'メモ: ';
    private const string DELETED_HEADING = '記録を消しました';
    private const string ELLIPSIS = '…';

    public function __construct(
        private MedicationHistory $medicationHistory,
        private Drug $drug,
    ) {
    }

    public function getMedicationHistory(): MedicationHistory
    {
        return $this->medicationHistory;
    }

    public function getMenuValue(): RawString
    {
        return new RawString((string)$this->medicationHistory->getId()->getRawValue());
    }

    public function getMenuLabel(): RawString
    {
        return new RawString($this->summarize(self::MAX_MENU_LABEL_LENGTH));
    }

    public function getMenuDescription(): ?RawString
    {
        $note = $this->noteOnOneLine();

        if ($note === '') {
            return null;
        }

        return new RawString($this->shorten($note, self::MAX_MENU_DESCRIPTION_LENGTH));
    }

    public function getHistoryLine(): RawString
    {
        $summary = $this->summarize(self::MAX_HISTORY_SUMMARY_LENGTH);
        $note = $this->noteOnOneLine();

        if ($note === '') {
            return new RawString($summary);
        }

        $noteLength = self::MAX_HISTORY_LINE_LENGTH - mb_strlen($summary . ' ' . self::NOTE_LABEL);

        return new RawString($summary . ' ' . self::NOTE_LABEL . $this->shorten($note, $noteLength));
    }

    public function getDeletedText(): RawString
    {
        $text = self::DELETED_HEADING . "\n" . $this->summarize(self::MAX_MENU_LABEL_LENGTH);
        $note = trim((string)$this->medicationHistory->getNote()->getRawValue());

        if ($note === '') {
            return new RawString($text);
        }

        return new RawString($text . "\n" . self::NOTE_LABEL . $this->shorten($note, self::MAX_DELETED_NOTE_LENGTH));
    }

    private function summarize(int $maxLength): string
    {
        $date = date('m/d H:i', $this->medicationHistory->getMedicationDate()->getRawValue());
        $amount = $this->medicationHistory->getAmount()->toFloat() . 'mg';
        $drugName = $this->drug->getName()->getRawValue();
        $drugNameLength = $maxLength - mb_strlen($date . '  ' . $amount);

        return $date . ' ' . $this->shorten($drugName, $drugNameLength) . ' ' . $amount;
    }

    private function noteOnOneLine(): string
    {
        $note = (string)$this->medicationHistory->getNote()->getRawValue();

        return trim((string)preg_replace('/\s+/u', ' ', $note));
    }

    private function shorten(string $text, int $maxLength): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, $maxLength - 1) . self::ELLIPSIS;
    }
}
