<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Order;
use App\Support\OrderPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guest checkout: a visitor buys copies of a published book by leaving a name
 * and phone number. The route sits behind ipguard and the CrowdSec middleware.
 */
class OrderController extends Controller
{
    public function store(Request $request, OrderPresenter $presenter): JsonResponse
    {
        $data = $request->validate([
            'book_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'customer_name' => ['required', 'string', 'min:2', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:50'],
        ]);

        $name = trim((string) preg_replace('/\s+/u', ' ', $data['customer_name']));
        $phone = $this->normalizePhone($data['customer_phone']);

        if (mb_strlen($name) < 2) {
            throw ValidationException::withMessages([
                'customer_name' => ['Enter the customer\'s full name.'],
            ]);
        }

        if ($phone === null) {
            throw ValidationException::withMessages([
                'customer_phone' => ['Enter a valid phone number.'],
            ]);
        }

        $quantity = (int) $data['quantity'];

        [$order, $remaining] = DB::transaction(function () use ($data, $name, $phone, $quantity) {
            $book = Book::query()
                ->published()
                ->lockForUpdate()
                ->find($data['book_id']);

            if (! $book) {
                abort(404);
            }

            if ($book->price === null) {
                throw ValidationException::withMessages([
                    'book_id' => ['This book is not available for purchase yet.'],
                ]);
            }

            if ($book->quantity < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => [$book->quantity > 0
                        ? 'Only '.$book->quantity.' copies are available.'
                        : 'This book is out of stock.'],
                ]);
            }

            $book->decrement('quantity', $quantity);

            $order = Order::query()->create([
                'book_id' => $book->id,
                'library_id' => $book->library_id,
                'book_title' => $book->title,
                'quantity' => $quantity,
                'unit_price' => (int) $book->price,
                'total_price' => (int) $book->price * $quantity,
                'customer_name' => $name,
                'customer_phone' => $phone,
                'status' => Order::STATUS_NEW,
            ]);

            return [$order, $book->quantity];
        });

        return response()->json([
            'order' => $presenter->payload($order),
            'remaining_quantity' => $remaining,
        ], 201);
    }

    /** Converts Arabic-Indic digits and strips formatting; returns null when not a phone. */
    private function normalizePhone(string $value): ?string
    {
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        if (preg_match('/^[0-9+\s().\-]{6,50}$/', $value) !== 1) {
            return null;
        }

        if (strlen((string) preg_replace('/\D+/', '', $value)) < 6) {
            return null;
        }

        return $value;
    }
}
