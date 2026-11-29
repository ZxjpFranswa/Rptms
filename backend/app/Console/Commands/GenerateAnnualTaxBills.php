<?php

namespace App\Console\Commands;

use App\Models\TaxDeclaration;
use App\Services\BillingService;
use Illuminate\Console\Command;

class GenerateAnnualTaxBills extends Command
{
    protected $signature = 'billing:generate-annual-bills {--year= : Tax year to generate (defaults to the current year)}';

    protected $description = 'Generate annual tax bills for active taxable properties';

    public function handle(BillingService $billingService): int
    {
        $yearOption = $this->option('year');
        $year = $yearOption === null ? now()->year : filter_var($yearOption, FILTER_VALIDATE_INT);

        if (! is_int($year) || $year < 1) {
            $this->error('The --year option must be a valid positive year.');

            return self::FAILURE;
        }

        $processed = 0;

        TaxDeclaration::query()
            ->where('status', 'Active')
            ->where('total_assessed_value', '>', 0)
            ->whereHas('assessment', fn ($query) => $query->where('taxability_status', '!=', 'Exempt'))
            ->whereDoesntHave('taxBills', fn ($query) => $query->where('taxable_year', $year))
            ->with(['assessment.application.taxpayer'])
            ->chunkById(100, function ($declarations) use ($billingService, $year, &$processed): void {
                foreach ($declarations as $declaration) {
                    $effectiveYear = $declaration->assessment?->effective_year
                        ?? $declaration->effectivity_date?->year
                        ?? $declaration->created_at?->year;

                    if ($effectiveYear !== null && $year < (int) $effectiveYear) {
                        continue;
                    }

                    $billingService->generateBill($declaration, $year, null);
                    $processed++;
                }
            });

        $this->info("Processed {$processed} active taxable properties for tax year {$year}.");

        return self::SUCCESS;
    }
}
