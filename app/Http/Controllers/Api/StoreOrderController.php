<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Orders received by the signed-in seller's store.
 */
class StoreOrderController extends Controller
{
    public function index(Request $request, OrderPresenter $presenter): JsonResponse
    {
        $uid = $request->attributes->get('firebase_uid');

        if (! is_string($uid) || $uid === '') {
            return response()->json(['message' => 'No store is linked to this account.'], 403);
        }

        $library = Library::query()->where('firebase_uid', $uid)->first();

        if (! $library) {
            return response()->json(['message' => 'No store is linked to this account.'], 403);
        }

        $orders = $library->orders()
            ->with(['book.images', 'library'])
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $order) => $presenter->payload($order))->all(),
        ]);
    }
}
