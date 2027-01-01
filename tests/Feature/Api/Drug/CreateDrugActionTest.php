<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Drug;

use Tests\Feature\FeatureTestCase;

class CreateDrugActionTest extends FeatureTestCase
{
    private string $targetApi = '/api/drugs';

    public function testInvoke(): void
    {
        $params = [
            'drug_name' => '高田憂希',
            'url' => 'https://takada-yuki.test/',
        ];

        $this->post($this->targetApi, $params)->assertOk();
    }

    public function testInvokeWithoutUrl(): void
    {
        $this->post($this->targetApi, ['drug_name' => 'URLなしの薬', 'url' => ''])->assertOk();

        $this->assertDatabaseHas('drugs', ['drug_name' => 'URLなしの薬', 'url' => '']);
        $this->get($this->targetApi)->assertOk();
    }

    public function testInvokeWithInvalidUrl(): void
    {
        $this->postJson($this->targetApi, ['drug_name' => 'URLが不正な薬', 'url' => 'abc'])->assertStatus(422);

        $this->assertDatabaseMissing('drugs', ['drug_name' => 'URLが不正な薬']);
    }
}
