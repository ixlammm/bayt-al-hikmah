<?php

namespace Tests\Feature;

use App\Models\NavGroup;
use App\Models\NavItem;
use App\Models\NavLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_menu_page_mounts_the_manager(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/menu')
            ->assertOk()
            ->assertSee('menu-manager', false)
            ->assertSee(route('admin.menu.data'), false)
            ->assertSee(route('admin.menu.save'), false);
    }

    public function test_data_returns_the_ordered_tree(): void
    {
        NavItem::factory()->create(['label' => 'Second', 'position' => 2]);
        $first = NavItem::factory()->create([
            'label' => 'First',
            'position' => 1,
            'promo_title' => 'Promo',
        ]);
        $group = NavGroup::factory()->create([
            'nav_item_id' => $first->id,
            'title' => 'Group',
            'position' => 0,
        ]);
        NavLink::factory()->create([
            'nav_group_id' => $group->id,
            'label' => 'Link',
            'href' => '/link',
        ]);

        $this->actingAs($this->admin)
            ->getJson('/admin/menu/data')
            ->assertOk()
            ->assertJsonPath('items.0.label', 'First')
            ->assertJsonPath('items.0.promo_title', 'Promo')
            ->assertJsonPath('items.0.groups.0.title', 'Group')
            ->assertJsonPath('items.0.groups.0.links.0.label', 'Link')
            ->assertJsonPath('items.0.groups.0.links.0.href', '/link')
            ->assertJsonPath('items.1.label', 'Second');
    }

    public function test_save_replaces_the_menu_with_the_submitted_tree(): void
    {
        NavItem::factory()->create(['label' => 'Old item']);

        $this->actingAs($this->admin)
            ->putJson('/admin/menu/data', [
                'items' => [
                    [
                        'label' => 'Quran',
                        'href' => '/quran',
                        'is_visible' => true,
                        'promo_title' => 'Noble Quran',
                        'promo_text' => 'A short line',
                        'promo_cta' => 'Browse',
                        'promo_href' => '/promo',
                        'groups' => [
                            [
                                'title' => 'Tafsir',
                                'links' => [
                                    ['label' => 'Full tafsir', 'href' => '/tafsir'],
                                    ['label' => '', 'href' => ''],
                                ],
                            ],
                            ['title' => '', 'links' => []],
                        ],
                    ],
                    [
                        'label' => 'Bookstores',
                        'href' => null,
                        'is_visible' => false,
                        'groups' => [],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('items.0.label', 'Quran')
            ->assertJsonPath('items.0.groups.0.links.0.label', 'Full tafsir')
            ->assertJsonPath('items.1.label', 'Bookstores')
            ->assertJsonPath('items.1.is_visible', false);

        $this->assertSame(2, NavItem::count());
        $this->assertFalse(NavItem::where('label', 'Old item')->exists());

        $quran = NavItem::with('groups.links')->firstWhere('label', 'Quran');

        $this->assertSame('/quran', $quran->href);
        $this->assertTrue($quran->is_visible);
        $this->assertSame('Noble Quran', $quran->promo_title);
        $this->assertCount(1, $quran->groups);
        $this->assertSame('Tafsir', $quran->groups[0]->title);
        $this->assertCount(1, $quran->groups[0]->links);
        $this->assertSame('Full tafsir', $quran->groups[0]->links[0]->label);

        $bookstores = NavItem::firstWhere('label', 'Bookstores');

        $this->assertFalse($bookstores->is_visible);
        $this->assertFalse($bookstores->hasPromo());
        $this->assertSame(1, $bookstores->position);
    }

    public function test_save_requires_a_label_for_every_item(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/menu/data', [
                'items' => [['label' => '', 'groups' => []]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.label');

        $this->assertSame(0, NavItem::count());
    }

    public function test_hidden_items_are_not_exposed_by_the_public_api(): void
    {
        $this->actingAs($this->admin)
            ->putJson('/admin/menu/data', [
                'items' => [
                    ['label' => 'Shown', 'is_visible' => true, 'groups' => []],
                    ['label' => 'Hidden', 'is_visible' => false, 'groups' => []],
                ],
            ])
            ->assertOk();

        $this->getJson('/api/site')
            ->assertOk()
            ->assertJsonPath('nav.0.label', 'Shown')
            ->assertJsonCount(1, 'nav');
    }
}
