<?php

namespace Tests\Feature;

use App\Enums\PointReason;
use App\Exceptions\InsufficientPoints;
use App\Models\Library;
use App\Models\PointTransaction;
use App\Services\PointLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PointLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_store_receives_the_welcome_balance_once(): void
    {
        $library = Library::factory()->create(['points_balance' => 0]);
        $ledger = app(PointLedger::class);

        $ledger->welcome($library);
        $ledger->welcome($library);

        $this->assertSame((int) config('points.initial'), $library->points_balance);
        $this->assertSame(1, PointTransaction::query()->count());
        $this->assertDatabaseHas('libraries', [
            'id' => $library->id,
            'points_balance' => (int) config('points.initial'),
        ]);
    }

    public function test_spending_writes_a_negative_ledger_row(): void
    {
        $library = Library::factory()->create(['points_balance' => 100]);
        $ledger = app(PointLedger::class);

        $transaction = $ledger->spend(
            $library,
            25,
            PointReason::TelegramExtract,
            'telegram_import_book',
            7,
        );

        $this->assertSame(-25, $transaction->points);
        $this->assertSame(75, $library->points_balance);
        $this->assertDatabaseHas('point_transactions', [
            'library_id' => $library->id,
            'points' => -25,
            'reason' => 'telegram_extract',
            'reference_type' => 'telegram_import_book',
            'reference_id' => 7,
        ]);
    }

    public function test_the_same_reference_is_only_charged_once(): void
    {
        $library = Library::factory()->create(['points_balance' => 100]);
        $ledger = app(PointLedger::class);

        $first = $ledger->spend($library, 25, PointReason::TelegramExtract, 'telegram_import_book', 9);
        $second = $ledger->spend($library, 25, PointReason::TelegramExtract, 'telegram_import_book', 9);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(75, $library->points_balance);
        $this->assertSame(1, PointTransaction::query()->count());
    }

    public function test_it_refuses_to_spend_more_than_the_balance(): void
    {
        $library = Library::factory()->create(['points_balance' => 10]);
        $ledger = app(PointLedger::class);

        try {
            $ledger->spend($library, 25, PointReason::TelegramExtract, 'telegram_import_book', 1);
            $this->fail('Spending more than the balance should throw.');
        } catch (InsufficientPoints $exception) {
            $this->assertSame(25, $exception->required);
            $this->assertSame(10, $exception->available);
        }

        $this->assertSame(10, $library->points_balance);
        $this->assertSame(0, PointTransaction::query()->count());
    }

    public function test_the_grant_command_can_add_and_remove_points(): void
    {
        $library = Library::factory()->create(['slug' => 'al-afaq', 'points_balance' => 100]);

        $this->artisan('points:grant', ['library' => 'al-afaq', 'points' => 40, '--note' => 'Goodwill'])
            ->assertSuccessful();

        $this->assertSame(140, $library->fresh()->points_balance);

        $this->artisan('points:grant', ['library' => (string) $library->id, 'points' => -20])
            ->assertSuccessful();

        $this->assertSame(120, $library->fresh()->points_balance);
        $this->assertSame(2, PointTransaction::query()->count());
    }
}
