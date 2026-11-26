<?php

namespace Tests\Feature;

use App\Models\NavGroup;
use App\Models\NavItem;
use App\Models\NavLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminMenuItemTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
    }

    public function test_index_lists_items_in_order(): void
    {
        NavItem::factory()->create(['label' => 'الثاني', 'position' => 2]);
        NavItem::factory()->create(['label' => 'الأول', 'position' => 1]);

        $this->actingAs($this->admin)
            ->get('/admin/menu')
            ->assertOk()
            ->assertSeeInOrder(['الأول', 'الثاني']);
    }

    public function test_admin_can_create_an_item_with_groups_and_links(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/menu', [
                'label' => 'الأطفال',
                'href' => '/kids',
                'is_visible' => '1',
                'promo_title' => 'بطاقة',
                'promo_text' => 'وصف قصير',
                'promo_cta' => 'اذهب',
                'promo_href' => '/promo',
                'groups' => [
                    [
                        'title' => 'قصص',
                        'links' => [
                            ['label' => 'قصص الأنبياء', 'href' => '/qasas'],
                            ['label' => '', 'href' => ''],
                        ],
                    ],
                    ['title' => '', 'links' => []],
                ],
            ])
            ->assertRedirect(route('admin.menu.index'))
            ->assertSessionHas('status');

        $item = NavItem::with('groups.links')->firstWhere('label', 'الأطفال');

        $this->assertNotNull($item);
        $this->assertSame('/kids', $item->href);
        $this->assertTrue($item->is_visible);
        $this->assertSame('بطاقة', $item->promo_title);
        $this->assertCount(1, $item->groups);
        $this->assertSame('قصص', $item->groups[0]->title);
        $this->assertCount(1, $item->groups[0]->links);
        $this->assertSame('قصص الأنبياء', $item->groups[0]->links[0]->label);
    }

    public function test_item_can_be_saved_without_a_menu_or_promo(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/menu', [
                'label' => 'المكتبات',
                'is_visible' => '0',
            ])
            ->assertRedirect(route('admin.menu.index'));

        $item = NavItem::with('groups')->firstWhere('label', 'المكتبات');

        $this->assertFalse($item->is_visible);
        $this->assertCount(0, $item->groups);
        $this->assertFalse($item->hasPromo());
    }

    public function test_updating_an_item_replaces_its_groups(): void
    {
        $item = NavItem::factory()->create(['label' => 'قديم', 'position' => 0]);
        $group = NavGroup::factory()->create(['nav_item_id' => $item->id]);
        NavLink::factory()->create(['nav_group_id' => $group->id, 'label' => 'رابط قديم']);

        $this->actingAs($this->admin)
            ->put("/admin/menu/{$item->id}", [
                'label' => 'جديد',
                'href' => '/new',
                'is_visible' => '1',
                'groups' => [
                    ['title' => 'جديد', 'links' => [['label' => 'رابط جديد', 'href' => '/new-link']]],
                ],
            ])
            ->assertRedirect(route('admin.menu.index'));

        $item->refresh()->load('groups.links');

        $this->assertSame('جديد', $item->label);
        $this->assertSame('/new', $item->href);
        $this->assertCount(1, $item->groups);
        $this->assertSame('جديد', $item->groups[0]->title);
        $this->assertSame('رابط جديد', $item->groups[0]->links[0]->label);
        $this->assertSame(0, NavLink::where('label', 'رابط قديم')->count());
    }

    public function test_label_is_required(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/menu', ['label' => '', 'is_visible' => '1'])
            ->assertSessionHasErrors('label');

        $this->assertSame(0, NavItem::count());
    }

    public function test_an_item_can_be_moved_up_and_down(): void
    {
        $items = collect(['أ', 'ب', 'ج'])->map(
            fn (string $label, int $position) => NavItem::factory()->create(['label' => $label, 'position' => $position])
        );

        $ordered = fn () => NavItem::query()->ordered()->pluck('label')->all();

        $this->actingAs($this->admin)->post("/admin/menu/{$items[2]->id}/move/up")->assertRedirect();
        $this->assertSame(['أ', 'ج', 'ب'], $ordered());

        $this->actingAs($this->admin)->post("/admin/menu/{$items[2]->id}/move/down")->assertRedirect();
        $this->assertSame(['أ', 'ب', 'ج'], $ordered());

        $this->actingAs($this->admin)->post("/admin/menu/{$items[0]->id}/move/up")->assertRedirect();
        $this->assertSame(['أ', 'ب', 'ج'], $ordered());
    }

    public function test_deleting_an_item_removes_its_groups_and_links(): void
    {
        $item = NavItem::factory()->create();
        $group = NavGroup::factory()->create(['nav_item_id' => $item->id]);
        NavLink::factory()->create(['nav_group_id' => $group->id]);

        $this->actingAs($this->admin)
            ->delete("/admin/menu/{$item->id}")
            ->assertRedirect(route('admin.menu.index'));

        $this->assertSame(0, NavItem::count());
        $this->assertSame(0, NavGroup::count());
        $this->assertSame(0, NavLink::count());
    }

    public function test_edit_page_shows_the_existing_menu(): void
    {
        $item = NavItem::factory()->create(['label' => 'اللغة العربية']);
        $group = NavGroup::factory()->create(['nav_item_id' => $item->id, 'title' => 'النحو']);
        NavLink::factory()->create(['nav_group_id' => $group->id, 'label' => 'الصرف']);

        $this->actingAs($this->admin)
            ->get("/admin/menu/{$item->id}/edit")
            ->assertOk()
            ->assertSee('اللغة العربية')
            ->assertSee('النحو')
            ->assertSee('الصرف');
    }
}
