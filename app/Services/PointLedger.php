<?php

namespace App\Services;

use App\Enums\PointReason;
use App\Exceptions\InsufficientPoints;
use App\Models\Library;
use App\Models\PointTransaction;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `libraries.points_balance`. Every change gets a ledger
 * row and is serialized on the library row so two concurrent spends cannot
 * both pass the balance check.
 */
class PointLedger
{
    public function welcome(Library $library): PointTransaction
    {
        return $this->grant(
            $library,
            (int) config('points.initial', 500),
            PointReason::Welcome,
            'library',
            $library->id,
            'Welcome balance',
        );
    }

    public function grant(
        Library $library,
        int $points,
        PointReason $reason,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): PointTransaction {
        return $this->write($library, abs($points), $reason, $referenceType, $referenceId, $note);
    }

    public function spend(
        Library $library,
        int $points,
        PointReason $reason,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): PointTransaction {
        return $this->write($library, -abs($points), $reason, $referenceType, $referenceId, $note);
    }

    private function write(
        Library $library,
        int $points,
        PointReason $reason,
        ?string $referenceType,
        ?int $referenceId,
        ?string $note,
    ): PointTransaction {
        return DB::transaction(function () use ($library, $points, $reason, $referenceType, $referenceId, $note) {
            /** @var Library $locked */
            $locked = Library::query()->whereKey($library->id)->lockForUpdate()->firstOrFail();

            // A retried job or a double-clicked request must not spend twice.
            if ($referenceType !== null && $referenceId !== null) {
                $existing = PointTransaction::query()
                    ->where('library_id', $locked->id)
                    ->where('reason', $reason->value)
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->first();

                if ($existing) {
                    $library->setAttribute('points_balance', $locked->points_balance);

                    return $existing;
                }
            }

            $balance = (int) $locked->points_balance;

            if ($balance + $points < 0) {
                throw new InsufficientPoints(abs($points), $balance);
            }

            $transaction = PointTransaction::query()->create([
                'library_id' => $locked->id,
                'points' => $points,
                'reason' => $reason->value,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'note' => $note,
                'created_at' => now(),
            ]);

            $locked->forceFill(['points_balance' => $balance + $points])->save();
            $library->setAttribute('points_balance', $balance + $points);

            return $transaction;
        });
    }
}
