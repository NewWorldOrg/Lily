<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Drug;

use Tests\Feature\FeatureTestCase;

class UpdateDrugActionTest extends FeatureTestCase
{
    private string $targetApi = '/api/drugs/';

    public function testInvokeWithoutUrl(): void
    {
        $params = ['drug_name' => 'URLを消した薬', 'url' => '', 'note' => null];

        $this->put($this->targetApi . 1, $params)->assertOk();

        $this->assertDatabaseHas('drugs', ['id' => 1, 'drug_name' => 'URLを消した薬', 'url' => '']);
        $this->get($this->targetApi . 1)->assertOk();
    }
}
