<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\MedicationHistory;

use Domain\Common\CreatedAt;
use Domain\Common\RawPositiveInteger;
use Domain\Common\UpdatedAt;
use Domain\Drug\DrugId;
use Domain\Exception\LogicException;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationHistory;
use Domain\MedicationHistory\MedicationHistoryDomainService;
use Domain\MedicationHistory\MedicationHistoryId;
use Domain\MedicationHistory\MedicationHistoryRepository;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class MedicationHistoryDomainServiceTest extends TestCase
{
    private const OWNER_ID = 1001;
    private const OTHER_USER_ID = 2002;
    private const HISTORY_ID = 77;

    #[TestDox('BR-BOT-005: 自分の記録は消せて、消した記録が返る')]
    public function testBrBot005OwnerDeletesTheRecord(): void
    {
        $repository = $this->createMock(MedicationHistoryRepository::class);
        $repository->method('get')->willReturn($this->medicationHistory());
        $repository->expects($this->once())
            ->method('delete')
            ->with($this->callback(fn (MedicationHistoryId $id) => $id->getRawValue() === self::HISTORY_ID))
            ->willReturn(new RawPositiveInteger(1));

        $deleted = (new MedicationHistoryDomainService($repository))->deleteOwn(
            new UserId(self::OWNER_ID),
            new MedicationHistoryId(self::HISTORY_ID),
        );

        $this->assertSame(self::HISTORY_ID, $deleted->getId()->getRawValue());
    }

    #[TestDox('BR-BOT-005: ほかの人の記録は消さず、見つからない扱いにする')]
    public function testBrBot005OtherUserCannotDeleteTheRecord(): void
    {
        $repository = $this->createMock(MedicationHistoryRepository::class);
        $repository->method('get')->willReturn($this->medicationHistory());
        $repository->expects($this->never())->method('delete');

        $this->expectException(NotFoundException::class);

        (new MedicationHistoryDomainService($repository))->deleteOwn(
            new UserId(self::OTHER_USER_ID),
            new MedicationHistoryId(self::HISTORY_ID),
        );
    }

    #[TestDox('BR-BOT-005: ほかの人の記録は、持ち主を確かめる照会でも見つからない扱いにする')]
    public function testBrBot005OtherUserCannotGetTheRecord(): void
    {
        $repository = $this->createStub(MedicationHistoryRepository::class);
        $repository->method('get')->willReturn($this->medicationHistory());

        $this->expectException(NotFoundException::class);

        (new MedicationHistoryDomainService($repository))->getOwn(
            new UserId(self::OTHER_USER_ID),
            new MedicationHistoryId(self::HISTORY_ID),
        );
    }

    public function testRecordThatDoesNotExistIsNotDeleted(): void
    {
        $repository = $this->createMock(MedicationHistoryRepository::class);
        $repository->method('get')->willThrowException(new NotFoundException());
        $repository->expects($this->never())->method('delete');

        $this->expectException(NotFoundException::class);

        (new MedicationHistoryDomainService($repository))->deleteOwn(
            new UserId(self::OWNER_ID),
            new MedicationHistoryId(self::HISTORY_ID),
        );
    }

    public function testRecordDeletedByAnotherRequestInBetweenIsReportedAsNotFound(): void
    {
        $repository = $this->createStub(MedicationHistoryRepository::class);
        $repository->method('get')->willReturn($this->medicationHistory());
        $repository->method('delete')->willThrowException(new LogicException());

        $this->expectException(NotFoundException::class);

        (new MedicationHistoryDomainService($repository))->deleteOwn(
            new UserId(self::OWNER_ID),
            new MedicationHistoryId(self::HISTORY_ID),
        );
    }

    private function medicationHistory(): MedicationHistory
    {
        return new MedicationHistory(
            new MedicationHistoryId(self::HISTORY_ID),
            new UserId(self::OWNER_ID),
            new DrugId(1),
            new Amount(10.0),
            MedicationDate::forStringTime('2026-12-31 08:30:00'),
            new MedicationNote(null),
            CreatedAt::forStringTime('2026-12-31 09:00:00'),
            UpdatedAt::forStringTime('2026-12-31 09:00:00'),
        );
    }
}
