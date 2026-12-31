<?php

declare(strict_types=1);

namespace Tests\DbIntegration\Infra\Discord;

use Discord\Discord;
use Discord\Parts\Channel\Message;
use Domain\DiscordBot\CommandArgument\RegisterDrugCommandArgument;
use Illuminate\Support\Facades\Http;
use Infra\Discord\DiscordBotCommandSystem;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DbIntegration\DbIntegrationTestCase;

class DiscordBotCommandSystemTest extends DbIntegrationTestCase
{
    private DiscordBotCommandSystem $discordBotCommandSystem;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->discordBotCommandSystem = $this->app->make(DiscordBotCommandSystem::class);
    }

    #[TestDox('FR-006: 薬物登録は Wikipedia の題で薬を 1 件作る')]
    public function testFr006RegisterDrugCreatesDrug(): void
    {
        Http::fake([
            'ja.wikipedia.org/*' => Http::response([
                'query' => ['pages' => ['100' => ['title' => 'アセトアミノフェン']]],
            ]),
        ]);

        $this->discordBotCommandSystem->registerDrug(
            new RegisterDrugCommandArgument(['アセトアミノフェン']),
            $this->createStub(Discord::class),
            $this->createStub(Message::class),
        );

        $this->assertDatabaseHas('drugs', [
            'drug_name' => 'アセトアミノフェン',
            'url' => 'https://ja.wikipedia.org/wiki/アセトアミノフェン',
        ]);
    }
}
