<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsWithFirebase;
use Tests\TestCase;

class StoreOrderApiTest extends TestCase
{
    use InteractsWithFirebase;
    use RefreshDatabase;

    private Library $library;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFirebase();

        $this->library = Library::factory()->create(['firebase_uid' => 'firebase-uid-1']);
        $this->category = Category::factory()->create();
    }

    public function test_a_store_owner_sees_only_their_orders(): void
    {
        $book = Book::factory()->create([
            'library_id' => $this->library->id,
            'category_id' => $this->category->id,
            'title' => 'تفسير القرآن',
            'price' => 5000,
            'quantity' => 4,
        ]);

        $own = Order::query()->create([
            'book_id' => $book->id,
            'library_id' => $this->library->id,
            'book_title' => $book->title,
            'quantity' => 2,
            'unit_price' => 5000,
            'total_price' => 10000,
            'customer_name' => 'أحمد',
            'customer_phone' => '0550123456',
        ]);

        $otherLibrary = Library::factory()->create();
        $otherBook = Book::factory()->create([
            'library_id' => $otherLibrary->id,
            'category_id' => $this->category->id,
        ]);
        Order::query()->create([
            'book_id' => $otherBook->id,
            'library_id' => $otherLibrary->id,
            'book_title' => $otherBook->title,
            'quantity' => 1,
            'unit_price' => 1000,
            'total_price' => 1000,
            'customer_name' => 'آخر',
            'customer_phone' => '0660000000',
        ]);

        $this->getJson('/api/store/orders', $this->firebaseHeaders())
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $own->id)
            ->assertJsonPath('orders.0.book_title', 'تفسير القرآن')
            ->assertJsonPath('orders.0.quantity', 2)
            ->assertJsonPath('orders.0.total_price', 10000)
            ->assertJsonPath('orders.0.customer_name', 'أحمد')
            ->assertJsonPath('orders.0.customer_phone', '0550123456')
            ->assertJsonPath('orders.0.book.quantity', 4);
    }

    public function test_guests_cannot_read_store_orders(): void
    {
        $this->getJson('/api/store/orders')->assertUnauthorized();
    }

    public function test_an_account_without_a_store_gets_403(): void
    {
        $this->getJson('/api/store/orders', $this->firebaseHeaders($this->firebaseToken(['sub' => 'no-store-uid'])))
            ->assertForbidden();
    }
}
