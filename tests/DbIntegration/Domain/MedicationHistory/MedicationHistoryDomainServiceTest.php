<?php

declare(strict_types=1);

namespace Tests\DbIntegration\Domain\MedicationHistory;

use Domain\Common\Paginator\Paginate;
use Domain\Drug\DrugId;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationHistory;
use Domain\MedicationHistory\MedicationHistoryDomainService;
use Domain\MedicationHistory\MedicationHistoryId;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DbIntegration\DbIntegrationTestCase;

class MedicationHistoryDomainServiceTest extends DbIntegrationTestCase
{
    private MedicationHistoryDomainService $medicationHistoryDomainService;

    public function setUp(): void
    {
        parent::setUp();

        $this->medicationHistoryDomainService = $this->app->make(MedicationHistoryDomainService::class);
    }

    #[DataProvider('provideCreate')]
    public function testCreate(UserId $userId, DrugId $drugId, Amount $amount, ?MedicationDate $medicationDate): void
    {
        $result = $this->medicationHistoryDomainService->create($userId, $drugId, $amount, $medicationDate);

        $this->assertTrue($userId->isEqual($result->getUserId()));
        $this->assertTrue($drugId->isEqual($result->getDrugId()));
        $this->assertTrue($amount->isEqual($result->getAmount()));

        if (is_null($medicationDate)) {
            $this->assertTrue($result->getCreatedAt()->isEqual($result->getMedicationDate()));
            return;
        }

        $this->assertTrue($result->getMedicationDate()->isEqual($medicationDate));
    }

    public function testCreateSavesNote(): void
    {
        $result = $this->medicationHistoryDomainService->create(
            new UserId(930316),
            new DrugId(1),
            new Amount(2),
            MedicationDate::forStringTime('2025-03-16 03:16:05'),
            new MedicationNote('寝る前'),
        );

        $this->assertSame('寝る前', $result->getNote()->getRawValue());
        $this->assertDatabaseHas('medication_histories', [
            'id' => $result->getId()->getRawValue(),
            'note' => '寝る前',
        ]);
    }

    public function testCreateWithoutNoteLeavesNoteEmpty(): void
    {
        $result = $this->medicationHistoryDomainService->create(
            new UserId(930316),
            new DrugId(1),
            new Amount(2),
            MedicationDate::forStringTime('2025-03-16 03:16:05'),
        );

        $this->assertNull($result->getNote()->getRawValue());
        $this->assertDatabaseHas('medication_histories', [
            'id' => $result->getId()->getRawValue(),
            'note' => null,
        ]);
    }

    #[TestDox('BR-BOT-005: 自分の記録を消すと、その 1 件だけが消える')]
    public function testBrBot005DeleteOwnDeletesOnlyThatRecord(): void
    {
        $target = $this->createHistory(1001);
        $kept = $this->createHistory(1001);

        $deleted = $this->medicationHistoryDomainService->deleteOwn(new UserId(1001), $target->getId());

        $this->assertSame($target->getId()->getRawValue(), $deleted->getId()->getRawValue());
        $this->assertDatabaseMissing('medication_histories', ['id' => $target->getId()->getRawValue()]);
        $this->assertDatabaseHas('medication_histories', ['id' => $kept->getId()->getRawValue()]);
    }

    #[TestDox('BR-BOT-005: ほかの人の記録は消えない')]
    public function testBrBot005DeleteOwnLeavesAnotherUsersRecord(): void
    {
        $others = $this->createHistory(2002);

        try {
            $this->medicationHistoryDomainService->deleteOwn(new UserId(1001), $others->getId());
            $this->fail('ほかの人の記録を消した');
        } catch (NotFoundException) {
            $this->assertDatabaseHas('medication_histories', [
                'id' => $others->getId()->getRawValue(),
                'user_id' => 2002,
            ]);
        }
    }

    public function testDeleteOwnTwiceReportsNotFoundTheSecondTime(): void
    {
        $target = $this->createHistory(1001);
        $this->medicationHistoryDomainService->deleteOwn(new UserId(1001), $target->getId());

        $this->expectException(NotFoundException::class);

        $this->medicationHistoryDomainService->deleteOwn(new UserId(1001), $target->getId());
    }

    public function testDeleteOwnReportsNotFoundForAnIdThatDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->medicationHistoryDomainService->deleteOwn(new UserId(1001), new MedicationHistoryId(999999));
    }

    #[TestDox('BR-BOT-001: 利用者ごとの一覧は、その人の記録だけを登録の新しい順に返す')]
    public function testBrBot001GetPaginateByUserIdReturnsOnlyOwnRecordsNewestFirst(): void
    {
        $this->createHistory(1001);
        $this->createHistory(2002);
        $second = $this->createHistory(1001);
        $third = $this->createHistory(1001);

        $list = $this->medicationHistoryDomainService->getPaginateByUserId(Paginate::make(1, 2), new UserId(1001));

        $this->assertSame(
            [$third->getId()->getRawValue(), $second->getId()->getRawValue()],
            array_map(
                fn (MedicationHistory $medicationHistory) => $medicationHistory->getId()->getRawValue(),
                $list->toArray(),
            ),
        );
    }

    private function createHistory(int $userId): MedicationHistory
    {
        return $this->medicationHistoryDomainService->create(
            new UserId($userId),
            new DrugId(1),
            new Amount(2),
            MedicationDate::forStringTime('2025-03-16 03:16:05'),
        );
    }

    public static function provideCreate(): array
    {
        return [
            [
                new UserId(930316),
                new DrugId(1),
                new Amount(2),
                MedicationDate::forStringTime('2025-03-16 03:16:05')
            ], [
                new UserId(930316),
                new DrugId(1),
                new Amount(0.5),
                null,
            ]
        ];
    }
}
