<?php

declare(strict_types=1);

namespace Infra\Discord;

use Discord\Builders\Components\Option;
use Discord\Builders\Components\SelectMenu;
use Discord\Builders\Components\SelectMenuOption;
use Discord\Builders\Components\StringSelect;
use Discord\Builders\MessageBuilder;
use Discord\Discord;
use Discord\Exceptions\IntentException;
use Discord\Helpers\Collection;
use Discord\Parts\Application\Command\Choice;
use Discord\Parts\Channel\Channel;
use Discord\Parts\Channel\Message;
use Discord\Parts\Interactions\ApplicationCommand;
use Discord\Parts\Interactions\ApplicationCommandAutocomplete;
use Discord\Parts\Interactions\Interaction;
use Discord\Parts\Interactions\Request\Option as RequestOption;
use Discord\WebSockets\Intents;
use Domain\Channel\ChannelRepository;
use Domain\Channel\DiscordChannelId;
use Domain\Common\RawString;
use Domain\DiscordBot\BotCommand;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\MedicationHistoryEntry;
use Domain\DiscordBot\MedicationHistoryEntryList;
use Domain\DiscordBot\SlashCommands\SlashCommand;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\Drug\Drug;
use Domain\Drug\DrugName;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\UserId;
use Domain\Message\DiscordMessageId;
use Domain\Message\MessageRepository;
use Illuminate\Support\Facades\Log;
use Infra\Discord\EmbedHelper\DrugRegisterHelper;
use Infra\Discord\EmbedHelper\MedicationHistoryHelper;

class DiscordBotClient
{
    private const string UNDO_MENU_PLACEHOLDER = '消す記録を選んでください';
    private const int UNDO_MENU_LIFETIME_SECONDS = 900;

    public function __construct(
        private readonly DiscordBotCommandSystem $discordBotCommandSystem,
        private readonly ChannelRepository $channelRepository,
        private readonly MessageRepository $messageRepository,
        private readonly MessageBackfill $messageBackfill,
        private readonly MessageSweep $messageSweep,
        private readonly SlashCommandRegistrar $slashCommandRegistrar,
    ) {
    }

    /**
     * Discord Instants
     *
     * @var Discord
     */
    protected Discord $discord;
    protected Message $message;

    /**
     * The command prefix.
     *
     * @var string
     */
    protected string $commandPrefix = '!';

    /**
     * Launch the bot
     *
     * @param string $botToken
     * @throws IntentException
     */
    public function run(): void
    {
        $this->discord = new Discord([
            'token' => env('DISCORD_BOT_TOKEN'),
            'loadAllMembers' => true,
            'intents' => Intents::getDefaultIntents() | Intents::GUILD_MEMBERS |  Intents::MESSAGE_CONTENT,
        ]);

        $this->discord->listenCommand(
            SlashCommand::MEDICATION->getValue()->getRawValue(),
            function (ApplicationCommand $interaction): void {
                $this->medicationBySlashCommand($interaction);
            },
            function (ApplicationCommandAutocomplete $interaction, ?RequestOption $option): void {
                $this->suggestDrugs($interaction, $option);
            },
        );

        $this->discord->listenCommand(
            SlashCommand::REGISTER_DRUG->getValue()->getRawValue(),
            function (ApplicationCommand $interaction): void {
                $this->registerDrugBySlashCommand($interaction);
            },
        );

        $this->discord->listenCommand(
            SlashCommand::HISTORY->getValue()->getRawValue(),
            function (ApplicationCommand $interaction): void {
                $this->historyBySlashCommand($interaction);
            },
        );

        $this->discord->listenCommand(
            SlashCommand::UNDO->getValue()->getRawValue(),
            function (ApplicationCommand $interaction): void {
                $this->undoBySlashCommand($interaction);
            },
        );

        $this->discord->listenCommand(SlashCommand::CLEANUP_HISTORY->getValue()->getRawValue(), function (Interaction $interaction) {
            $channels = $interaction->guild->channels;

            if (is_null($interaction->guild_id)) {
                $interaction->respondWithMessage(MessageBuilder::new()->setContent('サーバ内でのみ使用できます。'), true);
            }

            if (is_null($channels)) {
                $interaction->respondWithMessage(MessageBuilder::new()->setContent('利用可能なチャンネルが見つかりませんでした。'), true);
            }

            $selectMenu = StringSelect::new();
            $selectMenu
                ->setPlaceholder('チャンネルを選択してください。')
                ->setMaxValues(1)
                ->setMinValues(1)
                ->setCustomId(SlashCommand::CLEANUP_HISTORY->getValue()->getRawValue());

            $channels->map(function (Channel $channel) use ($selectMenu) {
                $isTextChannel = match ($channel->type) {
                    Channel::TYPE_TEXT => true,
                    default => false,
                };

                if (!$isTextChannel) {
                    return;
                }

                $selectMenu->addOption(new SelectMenuOption("#{$channel->name}", $channel->id));
            });

            $interaction->respondWithMessage(MessageBuilder::new()->addComponent($selectMenu), true);


            $selectMenu->setListener(function (Interaction $interaction, Collection $options) {
                $values = $options->map(fn (Option $option) => $option->getValue())->toArray();

                $channel = $this->discord->getChannel($values[0]);


                $channel->getMessageHistory(['limit' => 100])->then(function (Collection $messages) use ($channel) {
                    $channel->deleteMessages($messages);
                });

            }, $this->discord);
        });

        $this->discord->listenCommand(SlashCommand::REGISTER_CHANNEL->getValue()->getRawValue(), function (Interaction $interaction) {
            $channels = $interaction->guild->channels;

            if (is_null($interaction->guild_id)) {
                $interaction->respondWithMessage(MessageBuilder::new()->setContent('サーバ内でのみ使用できます。'), true);
            }

            if (is_null($channels)) {
                $interaction->respondWithMessage(MessageBuilder::new()->setContent('利用可能なチャンネルが見つかりませんでした。'), true);
            }

            $selectMenu = StringSelect::new();
            $selectMenu
                ->setPlaceholder('チャンネルを選択してください。')
                ->setMaxValues(1)
                ->setMinValues(1)
                ->setCustomId(SlashCommand::REGISTER_CHANNEL->getValue()->getRawValue());

            $channels->map(function (Channel $channel) use ($selectMenu) {
                $isTextChannel = match ($channel->type) {
                    Channel::TYPE_TEXT => true,
                    default => false,
                };

                if (!$isTextChannel) {
                    return;
                }

                $selectMenu->addOption(new SelectMenuOption("#{$channel->name}", $channel->id));
            });

            $interaction->respondWithMessage(MessageBuilder::new()->addComponent($selectMenu), true);


            $selectMenu->setListener(function (Interaction $interaction, Collection $options) {
                $values = $options->map(fn (Option $option) => $option->getValue())->toArray();

                $channel = $this->discord->getChannel($values[0]);

                $this->channelRepository->create(new DiscordChannelId($channel->id));

            }, $this->discord);

            $interaction->respondWithMessage(MessageBuilder::new()->setContent('監視対象に追加しました'), true);
        });

        $this->discord->on('ready', function (Discord $discord) {
            $this->slashCommandRegistrar->register($discord);
            $this->messageBackfill->run($discord);

            $discord->getLoop()->addPeriodicTimer(1, function () use ($discord) {
                $this->messageSweep->run($discord);
            });
            $discord->on('message', function (Message $message) use ($discord) {
                $this->message = $message;

                $this->audit($this->message);

                $commandPrefix = substr($this->message->content, 0, 1);

                if (!$this->commandPrefixChecker($commandPrefix) || $this->botCheck($this->message)) {
                    return false;
                }

                $input = str_replace($this->commandPrefix, '', $this->message->content);
                $input = mb_convert_kana($input, 'rsa');
                $commandName = mb_strstr($input, ' ', true) ?: '';
                $cmd = BotCommand::makeFromDisplayName($commandName);
                $args = $cmd->getCommandArgumentClass($this->argSplitter($input));

                if (is_null($args)) {
                    $this->discordBotCommandSystem->commandNotFound($discord, $this->message);
                    return true;
                }

                match (true) {
                    $cmd->isRegisterDrug() => $this->discordBotCommandSystem->registerDrug(
                        $args,
                        $discord,
                        $this->message,
                    ),
                    $cmd->isMedication() => $this->discordBotCommandSystem->medication($args, $discord, $this->message),
                    $cmd->isInitSlashCommands() => $this->slashCommandRegistrar->register($discord),
                };

                return true;
            });
        });

        $this->discord->run();
    }

    private function audit(Message $message): void
    {
        try {
            $channel = $this->channelRepository->getByDiscordChannelId(new DiscordChannelId($message->channel_id));

            if (
                !$this->channelRepository->existsByDiscordChannelId(new DiscordChannelId($message->channel_id))
            ) {
                return;
            }

            $this->messageRepository->create(
                $channel->getId(),
                new DiscordMessageId($message->id),
            );
        } catch (NotFoundException) {
            return;
        }
    }

    /**
     * Command prefix check
     *
     * @param string $commandPrefix
     * @return bool
     */
    private function commandPrefixChecker(string $commandPrefix): bool
    {
        return $this->commandPrefix === $commandPrefix;
    }

    private function argSplitter(string $commandContents): array
    {
        $pattern = '/
            "([^"\\\\]*(?:\\\\.[^"\\\\]*)*)"
            | \'([^\'\\\\]*(?:\\\\.[^\'\\\\]*)*)\'
            | ([^\\s]+)
            /xu';

        preg_match_all($pattern, $commandContents, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $tokens = [];

        foreach ($matches as $m) {
            $tokens[] = match (true) {
                !is_null($m[1]) => stripcslashes($m[1]),
                !is_null($m[2]) => stripcslashes($m[2]),
                default => $m[3],
            };
        }

        unset($tokens[0]);

        return array_values($tokens);
    }

    private function medicationBySlashCommand(ApplicationCommand $interaction): void
    {
        $user = $interaction->user;

        if (is_null($user)) {
            return;
        }

        try {
            $result = $this->discordBotCommandSystem->recordMedicationBySlashCommand(
                new UserId((int)$user->id),
                $this->stringOption($interaction, SlashCommandOption::DRUG),
                $this->numberOption($interaction, SlashCommandOption::AMOUNT),
                $this->stringOption($interaction, SlashCommandOption::MEDICATION_DATE),
                $this->stringOption($interaction, SlashCommandOption::NOTE),
            );
            $message = MessageBuilder::new()->addEmbed(
                (new MedicationHistoryHelper($this->discord, $user))->toMedicationHistoryCreatedEmbed(
                    $result->getMedicationHistory(),
                    $result->getDrug(),
                ),
            );

            $interaction->respondWithMessage($message)->then(null, $this->logFailure(...));
        } catch (MedicationCommandException $e) {
            $interaction->respondWithMessage($e->getMessage(), true)->then(null, $this->logFailure(...));
        } catch (\Throwable $e) {
            $this->logFailure($e);
            $interaction->respondWithMessage(
                MedicationCommandFailure::UNEXPECTED->getMessage()->getRawValue(),
                true,
            )->then(null, $this->logFailure(...));
        }
    }

    private function suggestDrugs(ApplicationCommandAutocomplete $interaction, ?RequestOption $option): void
    {
        $user = $interaction->user;
        $keyword = $option?->value;

        if (is_null($user) || !is_string($keyword)) {
            return;
        }

        $choices = [];

        try {
            $drugs = $this->discordBotCommandSystem->suggestDrugs(
                new UserId((int)$user->id),
                new RawString($keyword),
            );

            foreach ($drugs->toArray() as $drug) {
                if ($drug instanceof Drug) {
                    $choices[] = Choice::new(
                        $this->discord,
                        $drug->getName()->getRawValue(),
                        $drug->getName()->getRawValue(),
                    );
                }
            }
        } catch (\Throwable $e) {
            $this->logFailure($e);
            $choices = [];
        }

        $interaction->autoCompleteResult($choices)->then(null, $this->logFailure(...));
    }

    private function registerDrugBySlashCommand(ApplicationCommand $interaction): void
    {
        $user = $interaction->user;
        $drugName = $this->stringOption($interaction, SlashCommandOption::DRUG_NAME);

        if (is_null($user) || is_null($drugName)) {
            return;
        }

        $interaction->acknowledgeWithResponse()->then(function () use ($interaction, $user, $drugName): void {
            $drugRegisterHelper = new DrugRegisterHelper($this->discord, $user);
            $drug = null;

            try {
                $drug = $this->discordBotCommandSystem->registerDrugByName(new DrugName($drugName));
            } catch (\Throwable $e) {
                $this->logFailure($e);
            }

            $embed = is_null($drug)
                ? $drugRegisterHelper->convertIntoDiscordEmbedFailure()
                : $drugRegisterHelper->convertInToDiscordEmbed($drug);

            $interaction->updateOriginalResponse(MessageBuilder::new()->addEmbed($embed))
                ->then(null, $this->logFailure(...));
        })->then(null, $this->logFailure(...));
    }

    private function historyBySlashCommand(ApplicationCommand $interaction): void
    {
        $user = $interaction->user;

        if (is_null($user)) {
            return;
        }

        try {
            $reply = $this->discordBotCommandSystem->describeMedicationHistoriesBySlashCommand(
                new UserId((int)$user->id),
                $this->integerOption($interaction, SlashCommandOption::COUNT),
            )->getRawValue();
        } catch (MedicationCommandException $e) {
            $reply = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logFailure($e);
            $reply = MedicationCommandFailure::HISTORY_UNAVAILABLE->getMessage()->getRawValue();
        }

        $interaction->respondWithMessage($reply, true)->then(null, $this->logFailure(...));
    }

    private function undoBySlashCommand(ApplicationCommand $interaction): void
    {
        $user = $interaction->user;

        if (is_null($user)) {
            return;
        }

        try {
            $message = $this->toUndoMenuMessage(
                $this->discordBotCommandSystem->getUndoCandidates(new UserId((int)$user->id)),
            );
        } catch (\Throwable $e) {
            $this->logFailure($e);
            $message = MessageBuilder::new()->setContent(
                MedicationCommandFailure::UNDO_UNAVAILABLE->getMessage()->getRawValue(),
            );
        }

        $interaction->respondWithMessage($message, true)->then(null, $this->logFailure(...));
    }

    private function toUndoMenuMessage(MedicationHistoryEntryList $entries): MessageBuilder
    {
        if ($entries->isEmpty()) {
            return MessageBuilder::new()->setContent(MedicationHistoryEntryList::EMPTY_MESSAGE);
        }

        $selectMenu = StringSelect::new();
        $selectMenu
            ->setPlaceholder(self::UNDO_MENU_PLACEHOLDER)
            ->setMinValues(1)
            ->setMaxValues(1);

        foreach ($entries->toArray() as $entry) {
            if ($entry instanceof MedicationHistoryEntry) {
                $selectMenu->addOption($this->toUndoMenuOption($entry));
            }
        }

        $message = MessageBuilder::new()->addComponent($selectMenu);

        $selectMenu->setListener(
            function (Interaction $interaction): void {
                $this->undoSelectedMedication($interaction);
            },
            $this->discord,
            true,
            self::UNDO_MENU_LIFETIME_SECONDS,
        );

        return $message;
    }

    private function toUndoMenuOption(MedicationHistoryEntry $entry): SelectMenuOption
    {
        $option = new SelectMenuOption(
            $entry->getMenuLabel()->getRawValue(),
            $entry->getMenuValue()->getRawValue(),
        );
        $option->setDescription($entry->getMenuDescription()?->getRawValue());

        return $option;
    }

    private function undoSelectedMedication(Interaction $interaction): void
    {
        $user = $interaction->user;

        if (is_null($user)) {
            return;
        }

        try {
            $reply = $this->discordBotCommandSystem->undoMedicationBySlashCommand(
                new UserId((int)$user->id),
                $this->selectedValue($interaction),
            )->getRawValue();
        } catch (MedicationCommandException $e) {
            $reply = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logFailure($e);
            $reply = MedicationCommandFailure::UNDO_UNAVAILABLE->getMessage()->getRawValue();
        }

        $interaction->updateMessage(MessageBuilder::new()->setContent($reply)->setComponents([]))
            ->then(null, $this->logFailure(...));
    }

    private function selectedValue(Interaction $interaction): ?string
    {
        $values = $interaction->data?->values;
        $value = is_array($values) ? ($values[0] ?? null) : null;

        return is_string($value) ? $value : null;
    }

    private function integerOption(ApplicationCommand $interaction, SlashCommandOption $option): ?int
    {
        $value = $this->findOption($interaction, $option)?->value;

        return is_int($value) ? $value : null;
    }

    private function stringOption(ApplicationCommand $interaction, SlashCommandOption $option): ?string
    {
        $value = $this->findOption($interaction, $option)?->value;

        return is_string($value) ? $value : null;
    }

    private function numberOption(ApplicationCommand $interaction, SlashCommandOption $option): ?float
    {
        $value = $this->findOption($interaction, $option)?->value;

        return is_int($value) || is_float($value) ? (float)$value : null;
    }

    private function findOption(ApplicationCommand $interaction, SlashCommandOption $option): ?RequestOption
    {
        $found = $interaction->data->options?->get('name', $option->value);

        return $found instanceof RequestOption ? $found : null;
    }

    private function logFailure(\Throwable $e): void
    {
        Log::error('スラッシュコマンドの返事に失敗しました: ' . $e->getMessage());
    }

    /**
     * Return true if this message was sent by the bot.
     *
     * @param Message $message
     * @return bool
     */
    private function botCheck(Message $message): bool
    {
        $bot = $this->discord->user;

        if (
            $message->author->id !== $bot->id
            || !$message->author->bot
        ) {
            return false;
        }

        return true;
    }
}
