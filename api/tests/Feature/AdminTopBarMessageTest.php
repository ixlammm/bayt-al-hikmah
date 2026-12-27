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

    public function test_top_bar_page_mounts_the_manager(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/topbar')
            ->assertOk()
            ->assertSee('top-bar-manager', false)
            ->assertSee(route('admin.topbar.data'), false)
            ->assertSee(route('admin.topbar.save'), false);
    }

    public function test_data_returns_markdown_for_the_editor(): void
    {
        TopBarMessage::factory()->create([
            'content' => '<strong>خصم</strong> على <a href="#">الكتب</a>',
            'markdown' => null,
        ]);
        TopBarMessage::factory()->create([
            'content' => '<strong>ثانية</strong>',
            'markdown' => '**ثانية**',
            'position' => 1,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/admin/topbar/data')
            ->assertOk()
            ->assertJsonPath('messages.0.markdown', '**خصم** على [الكتب](#)')
            ->assertJsonPath('messages.1.markdown', '**ثانية**');
    }

    public function test_save_stores_markdown_and_the_sanitized_html(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/topbar/data', [
                'messages' => [
                    [
                        'markdown' => '**خصم 15%** على [الكتب](#)',
                        'is_active' => true,
                    ],
                    [
                        'markdown' => 'رسالة ثانية',
                        'is_active' => false,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('messages.0.markdown', '**خصم 15%** على [الكتب](#)')
            ->assertJsonPath('messages.0.is_active', true)
            ->assertJsonPath('messages.1.is_active', false);

        $first = TopBarMessage::query()->ordered()->first();

        $this->assertSame('**خصم 15%** على [الكتب](#)', $first->markdown);
        $this->assertSame('<strong>خصم 15%</strong> على <a href="#">الكتب</a>', $first->content);
        $this->assertTrue($first->is_active);
        $this->assertSame(1, TopBarMessage::where('is_active', false)->value('position'));
    }

    public function test_save_removes_raw_html_and_unsafe_links(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/topbar/data', [
                'messages' => [
                    [
                        'markdown' => 'قبل <script>alert(1)</script> **بعد** [رابط](javascript:alert(1))',
                        'is_active' => true,
                    ],
                ],
            ])
            ->assertOk();

        $message = TopBarMessage::first();

        $this->assertStringNotContainsString('<script', $message->content);
        $this->assertStringNotContainsString('javascript:', $message->content);
        $this->assertStringContainsString('<strong>بعد</strong>', $message->content);
    }

    public function test_markdown_blocks_are_flattened_to_a_single_line(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/topbar/data', [
                'messages' => [
                    ['markdown' => "# عنوان\n\nفقرة أولى\n\nفقرة ثانية", 'is_active' => true],
                ],
            ])
            ->assertOk();

        $this->assertSame('عنوان فقرة أولى فقرة ثانية', TopBarMessage::first()->content);
    }

    public function test_save_requires_content(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/topbar/data', [
                'messages' => [['markdown' => '   ', 'is_active' => true]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('messages.0.markdown');

        $this->assertSame(0, TopBarMessage::count());
    }

    public function test_saving_an_empty_list_clears_the_top_bar(): void
    {
        TopBarMessage::factory()->create();

        $this->actingAs($this->admin)
            ->putJson('/admin/topbar/data', ['messages' => []])
            ->assertOk()
            ->assertJsonPath('messages', []);

        $this->assertSame(0, TopBarMessage::count());
    }
}
