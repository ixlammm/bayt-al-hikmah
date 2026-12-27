<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\NavGroup;
use App\Models\NavItem;
use App\Models\NavLink;
use App\Models\TopBarMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteContentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_visible_navigation_in_order_with_groups_and_promo(): void
    {
        $second = NavItem::factory()->create(['label' => 'الثاني', 'position' => 2]);
        $first = NavItem::factory()->create(['label' => 'الأول', 'position' => 1]);

        $group = NavGroup::factory()->create([
            'nav_item_id' => $first->id,
            'title' => 'التفسير',
            'position' => 0,
        ]);
        NavLink::factory()->create([
            'nav_group_id' => $group->id,
            'label' => 'تفسير كامل',
            'href' => '/tafseer',
        ]);

        NavItem::factory()->create(['label' => 'مخفي', 'position' => 0, 'is_visible' => false]);

        $response = $this->getJson('/api/site')->assertOk();

        $nav = $response->json('nav');

        $this->assertSame(['الأول', 'الثاني'], array_column($nav, 'label'));
        $this->assertSame('#', $nav[0]['href']);
        $this->assertSame('التفسير', $nav[0]['groups'][0]['title']);
        $this->assertSame('تفسير كامل', $nav[0]['groups'][0]['links'][0]['label']);
        $this->assertSame('/tafseer', $nav[0]['groups'][0]['links'][0]['href']);
        $this->assertSame([], $nav[1]['groups']);
        $this->assertNull($nav[1]['promo']);
    }

    public function test_menu_entries_pointed_at_a_category_use_the_category_path(): void
    {
        $category = Category::factory()->create(['slug' => 'tafsir-kamil']);

        $item = NavItem::factory()->create([
            'label' => 'المكتبات',
            'href' => '/ignored',
            'category_id' => $category->id,
        ]);
        $group = NavGroup::factory()->create(['nav_item_id' => $item->id]);
        NavLink::factory()->create([
            'nav_group_id' => $group->id,
            'label' => 'التفسير الكامل',
            'href' => '/ignored-too',
            'category_id' => $category->id,
        ]);

        $nav = $this->getJson('/api/site')->assertOk()->json('nav');

        $this->assertSame('/tafsir-kamil', $nav[0]['href']);
        $this->assertSame('/tafsir-kamil', $nav[0]['groups'][0]['links'][0]['href']);
    }

    public function test_it_returns_only_active_top_bar_messages(): void
    {
        TopBarMessage::factory()->create(['content' => 'الأولى', 'position' => 1]);
        TopBarMessage::factory()->create(['content' => 'الثانية', 'position' => 2]);
        TopBarMessage::factory()->create(['content' => 'متوقفة', 'position' => 0, 'is_active' => false]);

        $this->getJson('/api/site')
            ->assertOk()
            ->assertExactJson([
                'nav' => [],
                'topBar' => ['الأولى', 'الثانية'],
            ]);
    }
}
