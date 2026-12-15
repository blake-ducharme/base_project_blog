<?php

namespace App\Console\Commands;

use App\Project\EnvFile;
use App\Project\InvalidProjectBrief;
use App\Project\ProjectApplier;
use App\Project\ProjectBrief;
use Illuminate\Console\Command;

class ProjectApply extends Command
{
    protected $signature = 'project:apply
        {--force : Overwrite existing settings and .env values with project.json}
        {--dir= : Directory holding project.json (defaults to the project root)}';

    protected $description = 'Apply project.json to General settings, starter pages, menu links and local .env';

    public function handle(ProjectApplier $applier): int
    {
        $dir = rtrim($this->option('dir') ?: base_path(), '/');
        $path = $dir.'/'.ProjectBrief::JSON_FILE;

        try {
            $brief = ProjectBrief::load($path);
        } catch (InvalidProjectBrief $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($brief === null) {
            $this->warn("No project.json at {$path} — nothing to apply. Run: php artisan project:intake");

            return self::SUCCESS;
        }

        $report = $applier->apply(
            $brief,
            new EnvFile($this->laravel->environmentFilePath()),
            (bool) $this->option('force'),
        );

        foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped'] as $bucket => $label) {
            foreach ($report[$bucket] as $item) {
                $this->line("  {$label}: {$item}");
            }
        }

        foreach ($report['errors'] as $item) {
            $this->error("  Failed: {$item}");
        }

        if (array_merge(...array_values($report)) === []) {
            $this->line('  Nothing to change.');
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
