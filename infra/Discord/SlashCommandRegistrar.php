<?php

declare(strict_types=1);

namespace Infra\Discord;

use Discord\Builders\CommandBuilder;
use Discord\Discord;
use Discord\Parts\Application\Command\Option;
use Domain\DiscordBot\SlashCommands\SlashCommand;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\DiscordBot\SlashCommands\SlashCommandOptionType;
use Illuminate\Support\Facades\Log;

class SlashCommandRegistrar
{
    public function register(Discord $discord): void
    {
        $commands = [];

        foreach (SlashCommand::cases() as $slashCommand) {
            $commands[] = $this->toCommandBuilder($discord, $slashCommand);
        }

        $discord->application->commands->bulkOverwrite($commands)->then(
            null,
            function (\Throwable $e): void {
                Log::error('スラッシュコマンドの登録に失敗しました: ' . $e->getMessage());
            },
        );
    }

    public function toCommandBuilder(Discord $discord, SlashCommand $slashCommand): CommandBuilder
    {
        $builder = CommandBuilder::new()
            ->setName($slashCommand->getValue()->getRawValue())
            ->setDescription($slashCommand->getDescription()->getRawValue());

        foreach ($slashCommand->getOptions()->toArray() as $option) {
            if ($option instanceof SlashCommandOption) {
                $builder->addOption($this->toDiscordOption($discord, $option));
            }
        }

        return $builder;
    }

    private function toDiscordOption(Discord $discord, SlashCommandOption $option): Option
    {
        $discordOption = (new Option($discord))
            ->setType(match ($option->getType()) {
                SlashCommandOptionType::STRING => Option::STRING,
                SlashCommandOptionType::NUMBER => Option::NUMBER,
                SlashCommandOptionType::INTEGER => Option::INTEGER,
            })
            ->setName($option->getName()->getRawValue())
            ->setDescription($option->getDescription()->getRawValue())
            ->setRequired($option->isRequired());

        if ($option->hasAutocomplete()) {
            $discordOption->setAutoComplete(true);
        }

        if (!is_null($option->getMinValue())) {
            $discordOption->setMinValue($this->toDiscordNumber($option, $option->getMinValue()));
        }

        if (!is_null($option->getMaxValue())) {
            $discordOption->setMaxValue($this->toDiscordNumber($option, $option->getMaxValue()));
        }

        if (!is_null($option->getMaxLength())) {
            $discordOption->setMaxLength($option->getMaxLength());
        }

        return $discordOption;
    }

    private function toDiscordNumber(SlashCommandOption $option, float $value): int|float
    {
        return $option->getType() === SlashCommandOptionType::INTEGER ? (int)$value : $value;
    }
}
