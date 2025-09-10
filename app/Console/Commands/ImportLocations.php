<?php

namespace App\Console\Commands;

use App\Mail\Location\ImportLocationsSummary;
use App\Models\Location;
use App\Services\Cache\LocationCacher;
use App\Services\Csv\CsvReader;
use App\Services\Location\Excel\ImportLocationsExcelExport;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use League\Flysystem\UnableToReadFile;
use Maatwebsite\Excel\Facades\Excel;

class ImportLocations extends Command
{
    /**
     * @inheritDoc
     */
    protected $signature = 'locations:import';

    /**
     * @inheritDoc
     */
    protected $description = 'Create locations from a locations/import-locations.csv file.';

    /**
     * @var string
     */
    private const REPORT_EMAIL = 'example@email.com';

    /**
     * @var string
     */
    private const DEFAULT_LOCATION_TYPE = 'standard';

    /**
     * @var string
     */
    private const IMPORT_FILE_PATH = 'locations/import-locations.csv';

    /**
     * Execute the console command.
     *
     * @param \App\Services\Cache\LocationCacher $locationCacher
     * @return int
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(LocationCacher $locationCacher): int
    {
        $successCount = 0;
        $failedCount = 0;
        $errorsBag = [];
        $customersInvolved = [];
        $locationsCreated = [];

        try {
            $csvLocationsArray = CsvReader::fromStorage(self::IMPORT_FILE_PATH)->array();
        } catch (UnableToReadFile $e) {
            $this->error($e->getMessage());

            return Command::FAILURE;
        }

        $progressBar = $this->output->createProgressBar(count($csvLocationsArray));
        $progressBar->start();

        foreach ($csvLocationsArray as $csvLocationRow) {
            $locationData = $this->formatLocationData($csvLocationRow);
            $validator = $this->validateLocationData($locationData);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $errorMessage) {
                    $errorsBag[$locationData['customer_name']][]
                        = $locationData['customer_name']
                        . ', ' . $this->getFullAddress($locationData)
                        . ' :: ' . $errorMessage;
                }

                $failedCount++;

                continue;
            }

            $locationData = $validator->validated();
            $locationData['type'] = self::DEFAULT_LOCATION_TYPE;
            $externalId = $locationData['external_id'] ?? null;

            unset($locationData['external_id']);

            try {
                // Post a new location
                $newLocationResponse = Location::postLocation(
                    $locationData,
                    $locationData['customer_name'],
                );

                if (isset($externalId)) {
                    info("Location {$newLocationResponse->site_id} imported for external id {$externalId}");
                }

                // Save the customer's name for caching purpose
                $customersInvolved[] = $locationData['customer_name'];

                $locationsCreated[] = [
                    'site_id' => $newLocationResponse->site_id,
                    'customer_name' => $locationData['customer_name'],
                    'location_name' => $locationData['name'],
                ];

                $successCount++;
            } catch (Exception $e) {
                $errorsBag[$locationData['customer_name']][] = $locationData['customer_name']
                    . ', ' . $this->getFullAddress($locationData)
                    . ' :: ' . $e->getMessage();

                $failedCount++;

                report($e);
            }

            $progressBar->advance();
        }

        // Cache new locations
        foreach (array_unique($customersInvolved) as $customerName) {
            $locationCacher
                ->setAccountName($customerName)
                ->useApiKey()
                ->refresh();
        }

        $progressBar->finish();
        $this->newLine(2);

        if (!empty($locationsCreated)) {
            Mail::to(self::REPORT_EMAIL)->send(
                new ImportLocationsSummary(
                    $successCount,
                    $this->generateCsvReport($locationsCreated),
                ),
            );
        }

        $this->info("Number of locations imported: {$successCount}");
        $this->warn("Number of locations failed: {$failedCount}");

        // Print out errors at the end of an importing process
        foreach (Arr::flatten($errorsBag) as $errorMessage) {
            $this->error($errorMessage);
        }

        $this->newLine();
        $this->info('Finished importing locations.');
        info('Finished importing locations');

        return Command::SUCCESS;
    }

    /**
     * Format location data.
     *
     * @param array $locationData
     * @return array
     */
    private function formatLocationData(array $locationData): array
    {
        return [
            'customer_name' => $locationData[0],
            'name' => $locationData[1],
            'address' => $locationData[2],
            'address2' => $locationData[3] ?: null,
            'city' => $locationData[4],
            'state' => $locationData[5],
            'zip' => $locationData[6],
            'country' => $locationData[7],
            'timezone' => $locationData[8],
            'external_id' => trim($locationData[9]) ?: null,
        ];
    }

    /**
     * @param array $locationData
     * @return \Illuminate\Validation\Validator
     */
    private function validateLocationData(array $locationData): Validator
    {
        return ValidatorFacade::make(
            $locationData,
            [
                'customer_name' => 'required|string|size:12',
                'name' => 'required|string|max:64',
                'address' => 'required|string|max:255',
                'address2' => 'nullable|string|max:255',
                'city' => 'required|string|max:255',
                'state' => 'required|string|size:2',
                'zip' => 'required|string|min:5|max:7',
                'country' => 'required|string|size:2',
                'timezone' => 'required|string|size:2',
                'external_id' => 'nullable',
            ],
        );
    }

    /**
     * Compose a full address string out of a location data array.
     *
     * @param array $locationData
     * @return string
     */
    private function getFullAddress(array $locationData): string
    {
        return "{$locationData['address']} {$locationData['city']}, {$locationData['state']} {$locationData['zip']}";
    }

    /**
     * Generate a report of successfully imported locations
     * and return the file path.
     *
     * @param array $importedLocations
     * @return string
     */
    private function generateCsvReport(array $importedLocations): string
    {
        $csvReport = new ImportLocationsExcelExport($importedLocations);
        $uuid = Str::uuid();
        $filePath = "locations-imports/{$uuid}.csv";

        Excel::store($csvReport, $filePath);

        return $filePath;
    }
}
