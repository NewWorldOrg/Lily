<?php

declare(strict_types=1);

namespace Domain\DiscordBot;

use Domain\Base\BaseListValue;
use Domain\Common\RawString;

class MedicationHistoryEntryList extends BaseListValue
{
    public const int MAX_MENU_CHOICE_COUNT = 25;
    public const string EMPTY_MESSAGE = 'まだ記録がありません';

    public function getHistoryText(): RawString
    {
        $lines = [];

        foreach ($this->toArray() as $entry) {
            if ($entry instanceof MedicationHistoryEntry) {
                $lines[] = $entry->getHistoryLine()->getRawValue();
            }
        }

        if ($lines === []) {
            return new RawString(self::EMPTY_MESSAGE);
        }

        return new RawString(implode("\n", $lines));
    }
}
