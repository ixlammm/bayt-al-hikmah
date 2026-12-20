<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderApiTest extends TestCase
{
    use RefreshDatabase;

    private function book(array $overrides = []): Book
    {
        $library = Library::factory()->create(['name' => 'مكتبة المعارف']);
        $category = Category::factory()->create();

        return Book::factory()->create(array_merge([
            'library_id' => $library->id,
            'category_id' => $category->id,
            'title' => 'تفسير القرآن العظيم',
            'price' => 6500,
            'quantity' => 5,
            'status' => Book::STATUS_PUBLISHED,
        ], $overrides));
    }

    public function test_a_guest_can_order_copies_and_stock_is_decremented(): void
    {
        $book = $this->book();

        $response = $this->postJson('/api/orders', [
            'book_id' => $book->id,
            'quantity' => 2,
            'customer_name' => 'أحمد بن سالم',
            'customer_phone' => '0550 12 34 56',
        ]);

        $response->assertCreated()
            ->assertJsonPath('order.book_title', 'تفسير القرآن العظيم')
            ->assertJsonPath('order.quantity', 2)
            ->assertJsonPath('order.unit_price', 6500)
            ->assertJsonPath('order.total_price', 13000)
            ->assertJsonPath('order.customer_name', 'أحمد بن سالم')
            ->assertJsonPath('order.status', Order::STATUS_NEW)
            ->assertJsonPath('order.library.name', 'مكتبة المعارف')
            ->assertJsonPath('remaining_quantity', 3);

        $this->assertDatabaseHas('orders', [
            'book_id' => $book->id,
            'library_id' => $book->library_id,
            'book_title' => 'تفسير القرآن العظيم',
            'quantity' => 2,
            'unit_price' => 6500,
            'total_price' => 13000,
            'customer_phone' => '0550 12 34 56',
        ]);
        $this->assertSame(3, $book->fresh()->quantity);
    }

    public function test_arabic_digits_in_the_phone_are_normalized(): void
    {
        $book = $this->book();

        $this->postJson('/api/orders', [
            'book_id' => $book->id,
            'quantity' => 1,
            'customer_name' => 'زينب',
            'customer_phone' => '٠٥٥٠١٢٣٤٥٦',
        ])->assertCreated();

        $this->assertDatabaseHas('orders', ['customer_phone' => '0550123456']);
    }

    public function test_it_rejects_missing_fields_and_invalid_phone(): void
    {
        $book = $this->book();

        $this->postJson('/api/orders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['book_id', 'quantity', 'customer_name', 'customer_phone']);

        $this->postJson('/api/orders', [
            'book_id' => $book->id,
            'quantity' => 1,
            'customer_name' => 'أحمد',
            'customer_phone' => 'not-a-phone',
        ])->assertUnprocessable()->assertJsonValidationErrors(['customer_phone']);
    }

    public function test_it_rejects_orders_greater_than_the_available_quantity(): void
    {
        $book = $this->book(['quantity' => 2]);

        $this->postJson('/api/orders', [
            'book_id' => $book->id,
            'quantity' => 3,
            'customer_name' => 'أحمد',
            'customer_phone' => '0550123456',
        ])->assertUnprocessable()->assertJsonValidationErrors(['quantity']);

        $this->assertSame(2, $book->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unpublished_or_unpriced_books_cannot_be_ordered(): void
    {
        $draft = $this->book(['status' => Book::STATUS_DRAFT]);
        $unpriced = $this->book(['price' => null]);

        $payload = [
            'quantity' => 1,
            'customer_name' => 'أحمد',
            'customer_phone' => '0550123456',
        ];

        $this->postJson('/api/orders', ['book_id' => $draft->id] + $payload)->assertNotFound();
        $this->postJson('/api/orders', ['book_id' => $unpriced->id] + $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['book_id']);
    }

    public function test_orders_are_guarded_by_ipguard(): void
    {
        config([
            'ipguard.url' => 'http://ipguard.test',
            'ipguard.enabled' => true,
            'ipguard.fail_open' => true,
        ]);
        Http::fake([
            'http://ipguard.test/v1/check*' => Http::response([
                'allowed' => false,
                'ip' => '8.8.8.8',
                'reasons' => ['deny:country_not_allowed:US'],
            ]),
        ]);

        $book = $this->book();

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->postJson('/api/orders', [
                'book_id' => $book->id,
                'quantity' => 1,
                'customer_name' => 'أحمد',
                'customer_phone' => '0550123456',
            ])->assertForbidden();

        $this->assertSame(5, $book->fresh()->quantity);
        $this->assertDatabaseCount('orders', 0);
    }
}
