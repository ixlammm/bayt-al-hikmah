<?php

namespace App\Console\Commands;

use App\Enums\PointReason;
use App\Models\Library;
use App\Services\PointLedger;
use Illuminate\Console\Command;

class GrantPoints extends Command
{
    protected $signature = 'points:grant
        {library : Library id or slug}
        {points : Points to add; use a negative number to deduct}
        {--note= : Why the balance changed}';

    protected $description = 'Add or remove points from a store and write a ledger entry';

    public function handle(PointLedger $ledger): int
    {
        $target = (string) $this->argument('library');
        $points = (int) $this->argument('points');

        if ($points === 0) {
            $this->error('The points amount cannot be zero.');

            return self::FAILURE;
        }

        $library = Library::query()
            ->where('slug', $target)
            ->when(ctype_digit($target), fn ($query) => $query->orWhere('id', (int) $target))
            ->first();

        if (! $library) {
            $this->error("No store matches \"{$target}\".");

            return self::FAILURE;
        }

        $note = is_string($this->option('note')) && $this->option('note') !== ''
            ? $this->option('note')
            : null;

        try {
            if ($points > 0) {
                $ledger->grant($library, $points, PointReason::Adjustment, null, null, $note);
            } else {
                $ledger->spend($library, abs($points), PointReason::Adjustment, null, null, $note);
            }
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("{$library->name} now has {$library->points_balance} points.");

        return self::SUCCESS;
    }
}
