<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Providers\DataBaseQueryLoggerServiceProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\Feature\FeatureTestCase;

class DataBaseQueryLoggerServiceProviderTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $app = Mockery::mock(Application::class);
        $app->shouldReceive('environment')->withNoArgs()->andReturn('production');
        $app->shouldReceive('environment')->with('local')->andReturn(false);
        $app->shouldReceive('runningInConsole')->andReturn(false);

        (new DataBaseQueryLoggerServiceProvider($app))->boot();
    }

    public function testCreateMedicationHistoryWithQueryLog(): void
    {
        $log = Log::spy();
        $log->shouldReceive('channel')->andReturnSelf();

        $this->post('/api/medication_histories', [
            'drug_id' => 1,
            'user_id' => 930316,
            'amount' => 1.5,
            'medication_date' => '2027-01-01 18:00:00',
        ])->assertOk();

        $log->shouldHaveReceived('info')->withArgs(
            fn (string $message) => str_starts_with($message, '[QUERY]insert into `medication_histories`')
                && str_contains($message, '1.5')
        );
    }

    public function testUpdateMedicationHistoryWithQueryLog(): void
    {
        $this->put('/api/medication_histories/1', [
            'amount' => 2.5,
            'note' => '備考',
            'medication_date' => '2027-01-01 18:00:00',
        ])->assertOk();

        $this->assertDatabaseHas('medication_histories', ['id' => 1, 'amount' => 2.5, 'note' => '備考']);
    }
}
