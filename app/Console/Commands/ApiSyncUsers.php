<?php

namespace App\Console\Commands;

use App\Constants\Auth\ApiSync;
use App\Models\ClientModule;
use App\Services\ApiSync\ApiSyncManager;
use App\Services\ClientModule\ClientModuleFetcher;
use App\Services\User\UserSynchronizer;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ApiSyncUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'api:sync:users:thiscompany';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Synchronize ThisCompany's users.";

    /**
     * Execute the console command.
     *
     * @param App\Services\ApiSync\ApiSyncManager $apiSyncManager
     * @param App\Services\ClientModule\ClientModuleFetcher $clientModuleFetcher
     * @param App\Services\User\UserSynchronizer $userSynchronizer
     */
    public function handle(
        ApiSyncManager $apiSyncManager,
        ClientModuleFetcher $clientModuleFetcher,
        UserSynchronizer $userSynchronizer
    ): int {
        $this->line('ThisCompany API sync started...');

        $apiDriver = $apiSyncManager->driver(ApiSync::DRIVER_THISCOMPANY);

        $brandsToSync = ApiSync::getBrandsToSync();
        $modulesToSync = $clientModuleFetcher->getByUuids(Arr::flatten($brandsToSync));

        $apiUsers = new Collection(
            $apiDriver->user()->index()->json()
        );

        // Filter external users collection by brand
        $thisCompanyUsers = $this->prepareUsersData($brandsToSync, $apiUsers, $modulesToSync);

        $results = $userSynchronizer
            ->synchronize(
                $thisCompanyUsers,
                ApiSync::DRIVER_THISCOMPANY
            );

        $this->info('ThisCompany users have successfully been imported.');

        $this->logSyncInfo($results);

        return Command::SUCCESS;
    }

    /**
     * Prepare data from the external API to use in UserSynchronizer
     *
     * @param array $brandsToSync
     * @param \Illuminate\Support\Collection $apiUsers
     * @param \Illuminate\Database\Eloquent\Collection $modulesToSync
     * @return \Illuminate\Support\Collection
     */
    private function prepareUsersData(
        array $brandsToSync,
        Collection $apiUsers,
        EloquentCollection $modulesToSync
    ): Collection {
        $brandsKeys = array_keys($brandsToSync);

        return $apiUsers
            ->unique('email')
            ->filter(
                fn (array $user): bool => (bool) array_intersect($brandsKeys, $user['access_list'])
            )
            ->map(function (array $user) use ($brandsToSync, $brandsKeys, $modulesToSync): array {
                $accessBrands = array_intersect($brandsKeys, $user['access_list']);
                $accessModules = $modulesToSync->filter(
                    fn (ClientModule $module): bool => in_array($module->uuid, Arr::only($brandsToSync, $accessBrands))
                );

                return [
                    'email' => $user['email'],
                    'first_name' => $user['first_name'],
                    'last_name' => $user['last_name'],
                    'sync_with_api' => ApiSync::DRIVER_THISCOMPANY,
                    'clients' => $accessModules->pluck('client.id')->sort()->toArray(),
                    'client_modules' => $accessModules->pluck('id')->sort()->toArray(),
                ];
            });
    }

    /**
     * @param array $results
     * @return void
     */
    private function logSyncInfo(array $results): void
    {
        $driver = ApiSync::DRIVER_THISCOMPANY;
        $createdCount = count($results['created']);
        $updatedCount = count($results['updated']);
        $deletedCount = count($results['deleted']);

        Log::info(
            "USERS API IMPORTER [$driver] :: Created $createdCount, updated $updatedCount, deleted $deletedCount users."
        );
    }
}
