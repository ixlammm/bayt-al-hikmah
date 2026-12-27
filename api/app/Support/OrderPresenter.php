<?php

namespace App\Support;

use App\Models\Order;

class OrderPresenter
{
    /** @return array<string, mixed> */
    public function payload(Order $order): array
    {
        $order->loadMissing(['book.images', 'library']);

        return [
            'id' => $order->id,
            'book_id' => $order->book_id,
            'book_title' => $order->book_title,
            'quantity' => $order->quantity,
            'unit_price' => $order->unit_price,
            'total_price' => $order->total_price,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'status' => $order->status,
            'created_at' => $order->created_at?->toIso8601String(),
            'book' => $order->book ? [
                'id' => $order->book->id,
                'title' => $order->book->title,
                'cover' => Media::url($order->book->images->first()?->path),
                'cover_blur' => $order->book->coverBlur(),
                'quantity' => $order->book->quantity,
            ] : null,
            'library' => $order->library ? [
                'name' => $order->library->name,
                'slug' => $order->library->slug,
            ] : null,
        ];
    }
}
