<?php

namespace App\Console\Commands;

use App\Services\StorageTelemetryService;
use Illuminate\Console\Command;

class PurgeExpiredOrderFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pressqueue:purge-expired-files';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Purge expired customer artwork files from private storage past each shop retention window while preserving order receipts.';

    public function __construct(
        private StorageTelemetryService $storageTelemetryService,
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $result = $this->storageTelemetryService->purgeExpiredFiles();
        $freedLabel = StorageTelemetryService::formatBytes($result['freed_bytes']);

        $this->info("Purged {$result['purged_files']} expired order artwork file(s). Reclaimed {$freedLabel}.");

        return self::SUCCESS;
    }
}
