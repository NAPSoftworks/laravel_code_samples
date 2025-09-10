<?php

namespace Tests\Unit\Console\Commands;

use App\Eloquent\Api\Customer as ApiCustomer;
use App\Mail\Location\ImportLocationsSummary;
use App\Services\Cache\LocationCacher;
use App\Services\Location\Excel\ImportLocationsExcelExport;
use Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ImportLocationsTest extends TestCase
{
    public function testHandle(): void
    {
        Mail::fake();

        /** @var \App\Eloquent\Api\Customer $customer */
        $customer = ApiCustomer::factory()->create();

        $csvContents = "Customer Name,Name,Address,Address 2,City,State,Zip,Timezone,External ID
{$customer->name},Test location,123 Sesame Street,,New York,NY,12345,US,ET,";

        Storage::shouldReceive('disk->get')
            ->with('locations/import-locations.csv')
            ->andReturn($csvContents)
            ->once();

        Excel::shouldReceive('store')
            ->with(
                ImportLocationsExcelExport::class,
                Mockery::on(function (string $path): bool {
                    return preg_match('/locations-imports\/[a-f0-9\-]{36}\.csv/', $path) === 1;
                }),
            )
            ->once();

        $this->mock(LocationCacher::class, function (MockInterface $mock) use ($customer): void {
            $mock->shouldReceive('setAccountName')->with($customer->name)->once();
            $mock->shouldReceive('useApiKey')->once();
            $mock->shouldReceive('refresh')->once();
        });

        $this
            ->artisan('locations:import')
            ->expectsOutput('Number of locations imported: 1')
            ->expectsOutput('Number of locations failed: 0')
            ->expectsOutput('Finished importing locations.')
            ->assertExitCode(0);

        Mail::assertQueued(ImportLocationsSummary::class);
    }

    public function testHandleWithInvalidData(): void
    {
        Mail::fake();

        $csvContents = 'Customer Name,Name,Address,Address 2,City,State,Zip,Country,Timezone,External ID
C1234,Test location,,,New York,NY,123456789,,ETC,';

        Storage::shouldReceive('disk->get')
            ->with('locations/import-locations.csv')
            ->andReturn($csvContents)
            ->once();

        ApiCustomer::factory()->create();

        $this->mock(LocationCacher::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('setAccountName');
            $mock->shouldNotReceive('useApiKey');
            $mock->shouldNotReceive('refresh');
        });

        $this->artisan('locations:import')
            ->expectsOutput('Number of locations imported: 0')
            ->expectsOutput('Number of locations failed: 1')
            ->expectsOutputToContain(__('validation.required', ['attribute' => 'address']))
            ->expectsOutputToContain(__('validation.max.string', ['attribute' => 'zip', 'max' => 7]))
            ->expectsOutputToContain(__('validation.required', ['attribute' => 'country']))
            ->expectsOutputToContain(__('validation.size.string', ['attribute' => 'timezone', 'size' => 2]))
            ->expectsOutput('Finished importing locations.')
            ->assertExitCode(0);

        Mail::assertNotQueued(ImportLocationsSummary::class);
    }
}
