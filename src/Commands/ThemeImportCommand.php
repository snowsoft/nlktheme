<?php

namespace Nlk\Theme\Commands;

use Illuminate\Console\Command;
use Nlk\Theme\PageBuilder\PageBuilder;

class ThemeImportCommand extends Command
{
    protected $signature = 'theme:import
                            {file : Path to JSON file}
                            {--tenant= : Tenant ID}';

    protected $description = 'Import a FlexPage JSON page layout into the database';

    public function handle(PageBuilder $builder): int
    {
        $file     = $this->argument('file');
        $tenantId = $this->option('tenant') ?? config('theme.default_tenant', 'default');

        if (!is_file($file) || !is_readable($file)) {
            $this->error("File not found or not readable: {$file}");
            return Command::FAILURE;
        }

        $maxBytes = 5 * 1024 * 1024; // 5 MiB safety limit
        $size = filesize($file);
        if ($size === false || $size > $maxBytes) {
            $this->error("Import file exceeds 5 MiB safety limit.");
            return Command::FAILURE;
        }

        $json = file_get_contents($file);
        if ($json === false) {
            $this->error("Failed to read file: {$file}");
            return Command::FAILURE;
        }

        json_decode($json);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error("Invalid JSON payload: " . json_last_error_msg());
            return Command::FAILURE;
        }

        try {
            $page = $builder->importJson($json, $tenantId);
            $this->info("Page [{$page->page_key}] imported for tenant [{$tenantId}]. ID: {$page->id}");
        } catch (\Throwable $e) {
            $this->error("Import failed: " . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
