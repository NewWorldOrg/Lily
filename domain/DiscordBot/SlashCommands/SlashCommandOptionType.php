<?php

declare(strict_types=1);

namespace Domain\DiscordBot\SlashCommands;

enum SlashCommandOptionType
{
    case STRING;
    case NUMBER;
    case INTEGER;
}
