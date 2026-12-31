<?php

declare(strict_types=1);

namespace Infra\EloquentRepository;

use Domain\Common\OrderKey;
use Domain\Common\Paginator\Paginate;
use Domain\Common\RawString;
use Domain\DiscordBot\SlashCommands\SlashCommandOption;
use Domain\Drug\Drug;
use Domain\Drug\DrugCount;
use Domain\Drug\DrugId;
use Domain\Drug\DrugList;
use Domain\Drug\DrugName;
use Domain\Drug\DrugNote;
use Domain\Drug\DrugRepository as DrugRepositoryInterface;
use Domain\Drug\DrugUrl;
use Domain\Exception\LogicException;
use Domain\Exception\NotFoundException;
use Domain\MedicationHistory\UserId;
use Illuminate\Database\Eloquent\Collection;
use Infra\EloquentModels\Drug as DrugModel;
use Infra\EloquentModels\MedicationHistory as MedicationHistoryModel;

class DrugRepository implements DrugRepositoryInterface
{
    public function get(DrugId $drugId): Drug
    {
        $model = DrugModel::where(['id' => $drugId->getRawValue()])->first();

        if (!$model) {
            throw new NotFoundException();
        }

        return $model->toDomain();
    }

    public function getDrugs(): DrugList
    {
        $builder = DrugModel::sortSetting('id', 'desc');
        /* @var $collection Collection */
        $collection = $builder->get();

        return new DrugList($collection->map(function ($model) {
            /** @var $model DrugModel */
            return $model->toDomain();
        })->toArray());
    }

    public function getCount(): DrugCount
    {
        $query = DrugModel::query();
        return new DrugCount($query->count());
    }

    public function findDrugByName(DrugName $drugName): Drug
    {
        $model = DrugModel::where(['drug_name' => $drugName->getRawValue()])->first();

        if (!$model) {
            throw new NotFoundException();
        }

        return $model->toDomain();
    }

    public function getPaginator(Paginate $paginate): DrugList
    {
        $builder = DrugModel::query()
            ->orderBy('drug_name', 'asc')
            ->limit($paginate->getLimit()->getRawValue())
            ->offset($paginate->offset()->getRawValue());

        $collection = $builder->get();

        return new DrugList($collection->map(function (DrugModel $model) {
            return $model->toDomain();
        })->toArray());
    }

    public function getSuggestionList(UserId $userId, RawString $keyword): DrugList
    {
        $takenCount = MedicationHistoryModel::query()
            ->selectRaw('count(*)')
            ->whereColumn('medication_histories.drug_id', 'drugs.id')
            ->where('medication_histories.user_id', $userId->getRawValue());

        $collection = DrugModel::query()
            ->select('drugs.*')
            ->selectSub($takenCount, 'taken_count')
            ->where('drug_name', 'like', '%' . addcslashes($keyword->getRawValue(), '\\%_') . '%')
            ->whereRaw('char_length(drug_name) <= ?', [SlashCommandOption::MAX_CHOICE_LENGTH])
            ->orderByDesc('taken_count')
            ->orderBy('drug_name')
            ->limit(SlashCommandOption::MAX_CHOICE_COUNT)
            ->get();

        return new DrugList($collection->map(function (DrugModel $model) {
            return $model->toDomain();
        })->toArray());
    }

    public function create(DrugName $drugName, DrugUrl $drugUrl, DrugNote $drugNote): Drug
    {
        $model = new DrugModel();
        $model->drug_name = $drugName->getRawValue();
        $model->url = $drugUrl->getRawValue();
        $model->note = $drugNote->getRawValue();

        $model->save();

        return $model->toDomain();
    }

    public function update(Drug $drug): Drug
    {
        $model = DrugModel::where(['id' => $drug->getId()->getRawValue()])->first();
        $model->drug_name = $drug->getName()->getRawValue();
        $model->url = $drug->getUrl()->getRawValue();
        $model->note = $drug->getNote()->getRawValue();

        $model->save();

        return $model->toDomain();
    }

    public function delete(DrugId $drugId): void
    {
        $model = DrugModel::where(['id' => $drugId->getRawValue()])->first();

        if (!$model) {
            throw new NotFoundException();
        }

        $result = $model->delete();

        if (!$result) {
            throw new LogicException();
        }
    }
}
