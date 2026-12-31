<?php

declare(strict_types=1);

namespace Infra\Discord\EmbedHelper;

use Carbon\Carbon;
use Discord\Discord;
use Discord\Parts\Embed\Embed;
use Discord\Parts\User\User;
use Domain\Drug\Drug;
use Domain\MedicationHistory\MedicationHistory;

class MedicationHistoryHelper
{
    private string $title = 'のんだ';

    public function __construct(private readonly Discord $discord, private readonly User $user)
    {
    }

    public function toMedicationHistoryCreatedEmbed(MedicationHistory $medicationHistory, Drug $drug): Embed
    {
        $userAvatar = $this->user->getAvatarAttribute('png');
        $botAvatar = $this->discord->user->getAvatarAttribute('png');
        $embed = new Embed($this->discord);
        $embed->setTitle($this->title);
        $embed->setDescription(
            '<@' . $this->user->id . '>' . ' took '
            . $drug->getName()->getRawValue()
            . ' '
            . $medicationHistory->getAmount()->toFloat()
            . 'mg at '
            . $medicationHistory->getMedicationDate()->getDetail()
        );
        $embed->setColor('#eac645');
        $embed->setAuthor($this->user->username, $userAvatar);
        $embed->setThumbnail($botAvatar);
        $embed->setFooter('NewWorldMilitaryAdviser');

        $note = $medicationHistory->getNote()->getRawValue();

        if (!is_null($note)) {
            $embed->addFieldValues('メモ', $note);
        }

        return $embed;
    }

    public function toMedicationHistoryFailedEmbed(): Embed
    {
        $botAvatar = $this->discord->user->getAvatarAttribute('png');
        $embed = new Embed($this->discord);
        $embed->setTitle($this->title);
        $embed->setDescription('飲むな');
        $embed->setColor('#eac645');
        $embed->setAuthor($this->discord->user->username, $botAvatar);
        $embed->addFieldValues('失敗', 'のめませんでした', true);

        return $embed;
    }
}
