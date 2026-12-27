<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\PointTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The store owner's points balance and recent ledger entries.
 */
class StorePointsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $uid = $request->attributes->get('firebase_uid');

        if (! is_string($uid) || $uid === '') {
            return response()->json(['message' => 'No store is linked to this account.', 'code' => 'no_store'], 403);
        }

        $library = Library::query()->where('firebase_uid', $uid)->first();

        if (! $library) {
            return response()->json(['message' => 'No store is linked to this account.', 'code' => 'no_store'], 403);
        }

        return response()->json([
            'points_balance' => $library->points_balance,
            'telegram_book_cost' => (int) config('points.telegram_book', 25),
            'transactions' => $library->pointTransactions()
                ->limit(20)
                ->get()
                ->map(fn (PointTransaction $transaction) => [
                    'id' => $transaction->id,
                    'points' => $transaction->points,
                    'reason' => $transaction->reason,
                    'note' => $transaction->note,
                    'created_at' => $transaction->created_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }
}
