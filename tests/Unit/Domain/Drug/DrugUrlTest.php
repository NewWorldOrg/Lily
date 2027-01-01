<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Drug;

use Domain\Drug\DrugUrl;
use Domain\Exception\InvalidArgumentException;
use Tests\TestCase;

class DrugUrlTest extends TestCase
{
    public function testConstructWithUrl(): void
    {
        $this->assertSame('https://example.com/a', (new DrugUrl('https://example.com/a'))->getRawValue());
    }

    public function testConstructWithoutUrl(): void
    {
        $this->assertSame('', (new DrugUrl(''))->getRawValue());
    }

    public function testConstructWithInvalidUrl(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DrugUrl('高田憂希');
    }
}
