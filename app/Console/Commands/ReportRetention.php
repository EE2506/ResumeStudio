<?php

namespace App\Console\Commands;

use App\Support\RetentionRecords;
use Illuminate\Console\Command;

class ReportRetention extends Command
{
    protected $signature = 'resume-studio:retention-report';

    protected $description = 'Count records eligible under the retention schedule without changing data';

    public function handle(): int
    {
        $rows = [];
        foreach (RetentionRecords::targets(now()->toImmutable()) as $category => ['cutoff' => $cutoff, 'query' => $query]) {
            $rows[] = [$category, $cutoff, $query->count()];
        }
        $this->info('Retention dry run.');
        $this->table(['Category', 'Cutoff', 'Eligible'], $rows);

        return self::SUCCESS;
    }
}
