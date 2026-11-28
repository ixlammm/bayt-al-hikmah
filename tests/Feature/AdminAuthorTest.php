<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthorTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_the_author_screens_render(): void
    {
        $author = Author::factory()->create(['display_name' => 'ابن كثير']);

        $this->actingAs($this->admin)->get('/admin/authors')->assertOk()->assertSee('ابن كثير');
        $this->actingAs($this->admin)->get('/admin/authors/create')->assertOk();
        $this->actingAs($this->admin)->get('/admin/authors/'.$author->id.'/edit')->assertOk();
    }

    public function test_authors_can_be_searched_by_display_name(): void
    {
        Author::factory()->create(['display_name' => 'ابن كثير']);
        Author::factory()->create(['display_name' => 'ابن تيمية']);

        $this->actingAs($this->admin)
            ->get('/admin/authors?q=تيمية')
            ->assertOk()
            ->assertSee('ابن تيمية')
            ->assertDontSee('ابن كثير');
    }

    public function test_author_search_returns_matching_names(): void
    {
        Author::factory()->create(['display_name' => 'ابن كثير']);
        Author::factory()->create(['display_name' => 'ابن تيمية']);

        $this->actingAs($this->admin)
            ->getJson('/admin/authors/search?q=تيمية')
            ->assertOk()
            ->assertJsonCount(1, 'authors')
            ->assertJsonPath('authors.0.display_name', 'ابن تيمية');
    }

    public function test_author_search_does_not_repeat_a_display_name_and_prefers_the_sourced_row(): void
    {
        Author::factory()->create(['display_name' => 'ابن كثير']);
        Author::factory()->create([
            'display_name' => 'ابن كثير',
            'source' => 'shamila.ws',
            'source_id' => '1234',
        ]);

        $this->actingAs($this->admin)
            ->getJson('/admin/authors/search?q=ابن كثير')
            ->assertOk()
            ->assertJsonCount(1, 'authors')
            ->assertJsonPath('authors.0.source', 'shamila.ws');
    }

    public function test_an_author_can_be_created_edited_and_deleted(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/authors', [
                'display_name' => 'ابن كثير',
            ])
            ->assertRedirect(route('admin.authors.index'));

        $author = Author::firstWhere('display_name', 'ابن كثير');

        $this->assertNull($author->source);
        $this->assertNull($author->source_id);

        $this->actingAs($this->admin)
            ->put('/admin/authors/'.$author->id, [
                'display_name' => 'إسماعيل بن عمر بن كثير',
            ])
            ->assertRedirect(route('admin.authors.index'));

        $this->assertDatabaseHas('authors', [
            'id' => $author->id,
            'display_name' => 'إسماعيل بن عمر بن كثير',
        ]);

        $this->actingAs($this->admin)
            ->delete('/admin/authors/'.$author->id)
            ->assertRedirect(route('admin.authors.index'));

        $this->assertDatabaseMissing('authors', ['id' => $author->id]);
    }

    public function test_a_sourced_author_cannot_be_edited(): void
    {
        $author = Author::factory()->create([
            'display_name' => 'ابن كثير',
            'source' => 'shamila.ws',
            'source_id' => '1234',
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/authors/'.$author->id.'/edit')
            ->assertRedirect(route('admin.authors.index'))
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->put('/admin/authors/'.$author->id, ['display_name' => 'اسم آخر'])
            ->assertRedirect(route('admin.authors.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('authors', [
            'id' => $author->id,
            'display_name' => 'ابن كثير',
        ]);
    }
}
