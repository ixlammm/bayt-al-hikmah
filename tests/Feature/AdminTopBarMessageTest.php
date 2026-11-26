<?php

namespace Tests\Feature;

use App\Models\TopBarMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTopBarMessageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_index_lists_messages_in_order(): void
    {
        TopBarMessage::factory()->create(['content' => 'الأولى', 'position' => 1]);
        TopBarMessage::factory()->create(['content' => 'الثانية', 'position' => 2]);

        $this->actingAs($this->admin)
            ->get('/admin/topbar')
            ->assertOk()
            ->assertSeeInOrder(['الأولى', 'الثانية']);
    }

    public function test_admin_can_create_a_message_and_html_is_sanitized(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/topbar', [
                'content' => '<strong>عرض</strong> <script>alert(1)</script><a href="javascript:alert(1)">رابط</a><em onclick="x()">مائل</em>',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.topbar.index'))
            ->assertSessionHas('status');

        $message = TopBarMessage::first();

        $this->assertStringContainsString('<strong>عرض</strong>', $message->content);
        $this->assertStringContainsString('<em>مائل</em>', $message->content);
        $this->assertStringNotContainsString('<script', $message->content);
        $this->assertStringNotContainsString('javascript:', $message->content);
        $this->assertStringNotContainsString('onclick', $message->content);
        $this->assertTrue($message->is_active);
    }

    public function test_message_can_be_saved_inactive(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/topbar', [
                'content' => 'رسالة مؤجلة',
                'is_active' => '0',
            ])
            ->assertRedirect(route('admin.topbar.index'));

        $this->assertFalse(TopBarMessage::first()->is_active);
    }

    public function test_content_is_required(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/topbar', ['content' => '', 'is_active' => '1'])
            ->assertSessionHasErrors('content');

        $this->assertSame(0, TopBarMessage::count());
    }

    public function test_message_can_be_updated(): void
    {
        $message = TopBarMessage::factory()->create(['content' => 'قديمة', 'is_active' => true]);

        $this->actingAs($this->admin)
            ->put("/admin/topbar/{$message->id}", [
                'content' => 'جديدة',
                'is_active' => '0',
            ])
            ->assertRedirect(route('admin.topbar.index'));

        $this->assertSame('جديدة', $message->refresh()->content);
        $this->assertFalse($message->is_active);
    }

    public function test_message_can_be_moved_and_deleted(): void
    {
        $first = TopBarMessage::factory()->create(['content' => 'أ', 'position' => 0]);
        $second = TopBarMessage::factory()->create(['content' => 'ب', 'position' => 1]);

        $this->actingAs($this->admin)->post("/admin/topbar/{$second->id}/move/up")->assertRedirect();

        $this->assertSame(['ب', 'أ'], TopBarMessage::query()->ordered()->pluck('content')->all());

        $this->actingAs($this->admin)->delete("/admin/topbar/{$first->id}")->assertRedirect();

        $this->assertSame(1, TopBarMessage::count());
    }
}
