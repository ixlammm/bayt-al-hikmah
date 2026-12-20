<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_create_edit_and_delete_users(): void
    {
        $admin = User::factory()->create(['name' => 'Root Admin', 'email' => 'root@example.com']);

        $this->actingAs($admin)
            ->get('/admin/advanced/users')
            ->assertOk()
            ->assertSee('Root Admin')
            ->assertSee('root@example.com');

        $this->actingAs($admin)->get('/admin/advanced/users/create')->assertOk()->assertSee('Permissions');

        $this->actingAs($admin)->post('/admin/advanced/users', [
            'name' => 'Content Editor',
            'email' => 'editor@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'role' => User::ROLE_MEMBER,
            'permissions' => ['menu', 'books'],
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $editor = User::query()->where('email', 'editor@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_MEMBER, $editor->role);
        $this->assertSame(['menu', 'books'], $editor->permissions);
        $this->assertTrue($editor->is_active);
        $this->assertTrue(Hash::check('secret-password', $editor->password));

        $this->actingAs($admin)
            ->get("/admin/advanced/users/{$editor->id}/edit")
            ->assertOk()
            ->assertSee('Content Editor');

        $this->actingAs($admin)->put("/admin/advanced/users/{$editor->id}", [
            'name' => 'Content Lead',
            'email' => 'editor@example.com',
            'password' => '',
            'password_confirmation' => '',
            'role' => User::ROLE_MEMBER,
            'permissions' => ['reviews'],
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $editor->refresh();
        $this->assertSame('Content Lead', $editor->name);
        $this->assertSame(['reviews'], $editor->permissions);
        $this->assertTrue(Hash::check('secret-password', $editor->password));

        $this->actingAs($admin)
            ->delete("/admin/advanced/users/{$editor->id}")
            ->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseMissing('users', ['id' => $editor->id]);
    }

    public function test_members_only_reach_the_sections_they_are_granted(): void
    {
        $member = User::factory()->member(['menu'])->create(['email' => 'member@example.com']);

        $this->actingAs($member)->get('/admin')->assertOk()->assertSee('Main menu')->assertDontSee('Users');
        $this->actingAs($member)->get('/admin/menu')->assertOk();
        $this->actingAs($member)->get('/admin/topbar')->assertForbidden();
        $this->actingAs($member)->get('/admin/categories')->assertForbidden();
        $this->actingAs($member)->get('/admin/advanced/users')->assertForbidden();
    }

    public function test_member_with_users_permission_can_manage_accounts(): void
    {
        User::factory()->create(); // another active admin
        $manager = User::factory()->member(['users'])->create();

        $this->actingAs($manager)->get('/admin/advanced/users')->assertOk();
        $this->actingAs($manager)->get('/admin/categories')->assertForbidden();
    }

    public function test_new_member_can_sign_in_and_is_bound_by_permissions(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post('/admin/advanced/users', [
            'name' => 'Reviewer',
            'email' => 'reviewer@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'role' => User::ROLE_MEMBER,
            'permissions' => ['reviews'],
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        auth()->logout();

        $this->post('/admin/login', [
            'email' => 'reviewer@example.com',
            'password' => 'secret-password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get('/admin/reviews')->assertOk();
        $this->get('/admin/menu')->assertForbidden();
    }

    public function test_inactive_accounts_cannot_sign_in_or_keep_a_session(): void
    {
        $inactive = User::factory()->inactive()->create(['email' => 'gone@example.com']);

        $this->from('/admin/login')->post('/admin/login', [
            'email' => 'gone@example.com',
            'password' => 'password',
        ])->assertRedirect('/admin/login')->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($inactive)
            ->get('/admin')
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_role_always_has_every_permission_and_clears_stored_ones(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->member(['menu'])->create();

        $this->actingAs($admin)->put("/admin/advanced/users/{$member->id}", [
            'name' => 'Promoted',
            'email' => $member->email,
            'password' => '',
            'password_confirmation' => '',
            'role' => User::ROLE_ADMIN,
            'permissions' => ['menu'],
            'is_active' => '1',
        ])->assertRedirect(route('admin.users.index'));

        $member->refresh();
        $this->assertTrue($member->isAdmin());
        $this->assertSame([], $member->permissions);
        $this->assertTrue($member->hasPermission('ipguard'));
    }

    public function test_admin_cannot_delete_or_deactivate_themselves_or_remove_the_last_admin(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->delete("/admin/advanced/users/{$admin->id}")
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->actingAs($admin)
            ->from("/admin/advanced/users/{$admin->id}/edit")
            ->put("/admin/advanced/users/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'password' => '',
                'password_confirmation' => '',
                'role' => User::ROLE_ADMIN,
                'permissions' => [],
                'is_active' => '0',
            ])
            ->assertRedirect("/admin/advanced/users/{$admin->id}/edit")
            ->assertSessionHasErrors('is_active');

        $this->actingAs($admin)
            ->from("/admin/advanced/users/{$admin->id}/edit")
            ->put("/admin/advanced/users/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'password' => '',
                'password_confirmation' => '',
                'role' => User::ROLE_MEMBER,
                'permissions' => ['menu'],
                'is_active' => '1',
            ])
            ->assertRedirect("/admin/advanced/users/{$admin->id}/edit")
            ->assertSessionHasErrors('role');

        $admin->refresh();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->is_active);
    }

    public function test_validation_rejects_unknown_permissions_short_passwords_and_duplicate_emails(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.com']);

        $this->actingAs($admin)->from('/admin/advanced/users/create')->post('/admin/advanced/users', [
            'name' => 'Bad User',
            'email' => 'admin@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
            'role' => User::ROLE_MEMBER,
            'permissions' => ['menu', 'not-a-section'],
            'is_active' => '1',
        ])->assertRedirect('/admin/advanced/users/create')
            ->assertSessionHasErrors(['email', 'password', 'permissions.1']);
    }
}
