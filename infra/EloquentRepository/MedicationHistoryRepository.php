<?php

declare(strict_types=1);

namespace Infra\EloquentRepository;

use Domain\Common\OrderKey;
use Domain\Common\Paginator\Paginate;
use Domain\Common\RawPositiveInteger;
use Domain\Drug\DrugId;
use Domain\Exception\LogicException;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\MedicationDate;
use Domain\MedicationHistory\MedicationHistory;
use Domain\MedicationHistory\Amount;
use Domain\MedicationHistory\MedicationHistoryCount;
use Domain\MedicationHistory\MedicationHistoryId;
use Domain\MedicationHistory\MedicationHistoryList;
use Domain\MedicationHistory\MedicationHistoryRepository as MedicationHistoryRepositoryInterface;
use Domain\MedicationHistory\MedicationNote;
use Domain\MedicationHistory\UserId;
use Infra\EloquentModels\MedicationHistory as MedicationHistoryModel;

class MedicationHistoryRepository implements MedicationHistoryRepositoryInterface
{
    private const WITH_MODEL = [
        'drug',
    ];

    public function get(MedicationHistoryId $id): MedicationHistory
    {
        $model = MedicationHistoryModel::with(self::WITH_MODEL)->find($id->getRawValue());

        if (!$model) {
            throw new NotFoundException();
        }

        return $model->toDomain();
    }

    public function getPaginator(Paginate $paginate): MedicationHistoryList
    {
        $builder = MedicationHistoryModel::with(self::WITH_MODEL)
            ->orderByDesc('id')
            ->limit($paginate->getLimit()->getRawValue())
            ->offset($paginate->offset()->getRawValue());

        $collection = $builder->get();

        return new MedicationHistoryList($collection->map(function (MedicationHistoryModel $model) {
            return $model->toDomain();
        })->toArray());
    }

    public function getPaginatorByUserId(Paginate $paginate, UserId $userId): MedicationHistoryList
    {
        $builder = MedicationHistoryModel::with(self::WITH_MODEL)
            ->where(['user_id' => $userId->getRawValue()])
            ->orderByDesc('id')
            ->limit($paginate->getLimit()->getRawValue())
            ->offset($paginate->offset()->getRawValue());

        $collection = $builder->get();

        return new MedicationHistoryList($collection->map(function (MedicationHistoryModel $model) {
            return $model->toDomain();
        })->toArray());
    }

    public function getCount(): MedicationHistoryCount
    {
        $query = MedicationHistoryModel::query();
        return new MedicationHistoryCount($query->count());
    }

    public function getCountByUserId(UserId $userId): MedicationHistoryCount
    {
        $query = MedicationHistoryModel::where(['user_id' => $userId->getRawValue()]);
        return new MedicationHistoryCount($query->count());
    }

    public function getCountMedicationTake(DrugId $drugId): RawPositiveInteger
    {
        return new RawPositiveInteger(
            MedicationHistoryModel::where(['drug_id' => $drugId->getRawValue()])->count()
        );
    }

    public function create(
        UserId $userId,
        DrugId $drugId,
        Amount $amount,
        MedicationDate $medicationDate,
        MedicationNote $note,
    ): MedicationHistory {
        $model = new MedicationHistoryModel();

        $model->user_id = $userId->getRawValue();
        $model->drug_id = $drugId->getRawValue();
        $model->amount = $amount->getRawValue();
        $model->medication_date = $medicationDate->getSqlTimeStamp();
        $model->note = $note->getRawValue();

        $model->save();

        return $model->toDomain();
    }

    public function update(MedicationHistory $medicationHistory): MedicationHistory
    {
        $model = MedicationHistoryModel::where([
            'id' => $medicationHistory->getId()->getRawValue()
        ])->first();

        $model->amount = $medicationHistory->getAmount()->getRawValue();
        $model->note = $medicationHistory->getNote()->getRawValue();
        $model->medication_date = $medicationHistory->getMedicationDate()->getSqlTimeStamp();

        $model->save();

        return $model->toDomain();
    }

    public function delete(MedicationHistoryId $id): RawPositiveInteger
    {
        $model = MedicationHistoryModel::where(['id' => $id->getRawValue()]);

        if (!$model) {
            throw new NotFoundException();
        }

        $result = $model->delete();

        if (!$result) {
            throw new LogicException();
        }

        return new RawPositiveInteger($result);
    }
}
