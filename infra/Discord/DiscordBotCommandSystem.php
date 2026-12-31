<?php

declare(strict_types=1);

namespace Infra\Discord;

use Discord\Discord;
use Discord\Parts\Channel\Message;
use Domain\Common\RawString;
use Domain\DiscordBot\CommandArgument\MedicationCommandArgument;
use Domain\DiscordBot\CommandArgument\MedicationSlashCommandArgument;
use Domain\DiscordBot\CommandArgument\RegisterDrugCommandArgument;
use Domain\DiscordBot\MedicationCommandException;
use Domain\DiscordBot\MedicationCommandFailure;
use Domain\DiscordBot\MedicationCommandResult;
use Domain\Drug\Drug;
use Domain\Drug\DrugList;
use Domain\Drug\DrugName;
use Domain\Drug\DrugNote;
use Domain\Drug\DrugRepository;
use Domain\Drug\DrugUrl;
use Domain\Exception\InvalidArgumentException;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationHistoryDomainService;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Infra\Discord\EmbedHelper\CommandNotFoundHelper;
use Infra\Discord\EmbedHelper\DrugRegisterHelper;
use Infra\Discord\EmbedHelper\HelloHelper;
use Infra\Discord\EmbedHelper\MedicationHistoryHelper;

class DiscordBotCommandSystem
{
    private RawString $wikiApiUrl;
    private RawString $wikiViewPageUrl;
    private MessageSender $messageSender;

    public function __construct(
        private DrugRepository $drugRepository,
        private MedicationHistoryDomainService $medicationHistoryDomainService,
    ) {
        $this->wikiApiUrl = new RawString('https://ja.wikipedia.org/w/api.php');
        $this->wikiViewPageUrl = new RawString('https://ja.wikipedia.org/wiki/');
    }

    public function hello(Discord $discord, Message $message): void
    {
        $this->messageSender = new MessageSender();
        $this->messageSender->sendEmbed(
            $message,
            (new HelloHelper($discord))->convertIntoDiscordEmbed(),
        );
    }

    public function registerDrug(
        RegisterDrugCommandArgument $args,
        Discord $discord,
        Message $message,
    ): void {
        $author = $message->author;

        if (is_null($author)) {
            return;
        }

        $this->messageSender = new MessageSender();
        $drugRegisterHelper = new DrugRegisterHelper($discord, $author);
        $drug = $this->registerDrugByName($args->getDrugName());

        if (is_null($drug)) {
            $this->messageSender->sendEmbed(
                $message,
                $drugRegisterHelper->convertIntoDiscordEmbedFailure(),
            );
            return;
        }

        $this->messageSender->sendEmbed(
            $message,
            $drugRegisterHelper->convertInToDiscordEmbed($drug),
        );
    }

    public function registerDrugByName(DrugName $drugName): ?Drug
    {
        try {
            $result = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0'
            ])->get(
                $this->wikiApiUrl->getRawValue(),
                [
                    'format' => 'json',
                    'action' => 'query',
                    'prop' => 'extracts',
                    'redirects' => '1',
                    'titles' => $drugName->getRawValue(),
                ]
            );

            if ($result->failed()) {
                return null;
            }

            $drugName = $this->resolveDrugName($drugName, $result->json('query.pages'));
            $url = new DrugUrl($this->wikiViewPageUrl->getRawValue() . $drugName->getRawValue());

            return $this->drugRepository->create($drugName, $url, new DrugNote(null));
        } catch (\Exception $e) {
            Log::warning($e->getTraceAsString());

            return null;
        }
    }

    public function medication(
        MedicationCommandArgument $args,
        Discord $discord,
        Message $message,
    ): void {
        $author = $message->author;

        if (is_null($author)) {
            return;
        }

        $this->messageSender = new MessageSender();

        $medicationHistoryHelper = new MedicationHistoryHelper($discord, $author);

        try {
            $result = $this->recordMedication(
                new UserId((int)$author->id),
                $args->getDrugName(),
                $args->getAmount(),
                $args->getMedicationDate(),
                new MedicationNote(null),
            );

            $this->messageSender->sendEmbed(
                $message,
                $medicationHistoryHelper->toMedicationHistoryCreatedEmbed(
                    $result->getMedicationHistory(),
                    $result->getDrug(),
                ),
            );
        } catch (InvalidArgumentException | NotFoundException $e) {
            Log::error($e->getTraceAsString());
            $this->messageSender->sendEmbed(
                $message,
                $medicationHistoryHelper->toMedicationHistoryFailedEmbed(),
            );
        }
    }

    public function recordMedication(
        UserId $userId,
        DrugName $drugName,
        Amount $amount,
        ?MedicationDate $medicationDate,
        MedicationNote $note,
    ): MedicationCommandResult {
        $drug = $this->drugRepository->findDrugByName($drugName);

        $medicationHistory = $this->medicationHistoryDomainService->create(
            $userId,
            $drug->getId(),
            $amount,
            $medicationDate,
            $note,
        );

        return new MedicationCommandResult($medicationHistory, $drug);
    }

    public function recordMedicationBySlashCommand(
        UserId $userId,
        ?string $drugName,
        ?float $amount,
        ?string $medicationDate,
        ?string $note,
    ): MedicationCommandResult {
        $args = MedicationSlashCommandArgument::fromOptionValues($drugName, $amount, $medicationDate, $note);

        try {
            return $this->recordMedication(
                $userId,
                $args->getDrugName(),
                $args->getAmount(),
                $args->getMedicationDate(),
                $args->getNote(),
            );
        } catch (NotFoundException) {
            throw new MedicationCommandException(MedicationCommandFailure::DRUG_NOT_FOUND);
        }
    }

    public function suggestDrugs(UserId $userId, RawString $keyword): DrugList
    {
        return $this->drugRepository->getSuggestionList($userId, $keyword);
    }

    public function commandNotFound(Discord $discord, Message $message): void
    {
        $this->messageSender = new MessageSender();
        $commandNotFoundHelper = new CommandNotFoundHelper($discord, $message);

        $embed = $commandNotFoundHelper->convertIntoDiscordEmbed();

        $this->messageSender->sendEmbed($message, $embed);
    }

    private function resolveDrugName(DrugName $drugName, mixed $pages): DrugName
    {
        if (!is_array($pages)) {
            throw new \UnexpectedValueException('Wikipedia の応答に pages が無い');
        }

        foreach ($pages as $page) {
            if (is_array($page) && is_string($page['title'] ?? null)) {
                $drugName = new DrugName($page['title']);
            }
        }

        return $drugName;
    }
}
