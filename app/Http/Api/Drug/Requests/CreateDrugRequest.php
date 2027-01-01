<?php

declare(strict_types=1);

namespace App\Http\Api\Drug\Requests;

use App\Http\Api\Shered\Request\ApiRequest;
use Domain\Drug\DrugName;
use Domain\Drug\DrugNote;
use Domain\Drug\DrugUrl;
use OpenApi\Attributes\Property;
use OpenApi\Attributes\Schema;

#[Schema(
    schema: 'create_drug_request',
    properties: [
        new Property(property: 'drug_name', type: 'string'),
        new Property(property: 'url', type: 'string', nullable: true),
        new Property(property: 'note', type: 'string', nullable: true),
    ]
)]
class CreateDrugRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'drug_name' => 'required|string|max:255',
            'url' => 'nullable|url',
            'note' => 'nullable|string',
        ];
    }

    public function getDrugName(): DrugName
    {
        return new DrugName($this->input('drug_name'));
    }

    public function getUrl(): DrugUrl
    {
        return new DrugUrl($this->input('url') ?? '');
    }

    public function getNote(): DrugNote
    {
        return new DrugNote($this->input('note'));
    }
}
