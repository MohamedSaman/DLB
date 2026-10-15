<?php

namespace App\Console\Commands;

use App\Imports\ProductsImportWithVariants;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Facades\Excel;

class ImportProductsExcel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'products:import-excel {file? : The path to the Excel file to import}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import products from Excel price list with automatic DLB product code generation';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $file = $this->argument('file');

        if (! $file) {
            $defaultFile = base_path('DLB_Price_ListF(1).xlsx');
            if (File::exists($defaultFile)) {
                $file = $defaultFile;
            } else {
                $this->error('Please specify an Excel file to import.');

                return Command::FAILURE;
            }
        }

        if (! File::exists($file)) {
            $this->error("File not found at: {$file}");

            return Command::FAILURE;
        }

        $this->info("Importing products from: {$file}");

        $import = new ProductsImportWithVariants;
        Excel::import($import, $file);

        $success = $import->getSuccessCount();
        $skipped = $import->getSkipCount();
        $errors = $import->getErrors();

        $this->newLine();
        $this->info("✅ Successfully imported/updated: {$success} product(s)");

        if ($skipped > 0) {
            $this->warn("⚠️ Skipped: {$skipped} row(s)");
        }

        if (! empty($errors)) {
            $this->newLine();
            $this->error('Errors encountered:');
            foreach ($errors as $error) {
                $this->line(' - '.$error);
            }
        }

        return Command::SUCCESS;
    }
}
