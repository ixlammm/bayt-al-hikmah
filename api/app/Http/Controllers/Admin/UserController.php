<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin accounts and their section permissions. Administrators have full
 * access; members only get the sections ticked on their account.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderByRaw("role = 'admin' DESC")
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'search' => $search,
            'permissionLabels' => AdminPermissions::labels(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new User([
                'role' => User::ROLE_MEMBER,
                'permissions' => [],
                'is_active' => true,
            ]),
            'permissionGroups' => AdminPermissions::GROUPS,
            'permissionLabels' => AdminPermissions::labels(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['permissions'] = $data['role'] === User::ROLE_ADMIN ? [] : $data['permissions'];

        $user = User::query()->create($data);

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('admin.flash.user_created', ['name' => $user->name]));
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'permissionGroups' => AdminPermissions::GROUPS,
            'permissionLabels' => AdminPermissions::labels(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $data['permissions'] = $data['role'] === User::ROLE_ADMIN ? [] : $data['permissions'];

        if ($user->is($request->user()) && ! $data['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => __('admin.users.cannot_deactivate_self'),
            ]);
        }

        $keepsAdminAccess = $user->isAdmin() && $data['role'] === User::ROLE_ADMIN && $data['is_active'];
        if ($user->isAdmin() && ! $keepsAdminAccess && ! $this->anotherActiveAdminExists($user)) {
            throw ValidationException::withMessages([
                'role' => __('admin.users.last_admin'),
            ]);
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->update($data);

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('admin.flash.user_updated', ['name' => $user->name]));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', __('admin.users.cannot_delete_self'));
        }

        if ($user->isAdmin() && ! User::query()->where('role', User::ROLE_ADMIN)->where('id', '!=', $user->id)->exists()) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', __('admin.users.last_admin'));
        }

        $name = $user->name;
        $user->delete();

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('admin.flash.user_deleted', ['name' => $name]));
    }

    private function anotherActiveAdminExists(User $except): bool
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $except->id)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_MEMBER])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(AdminPermissions::keys())],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $permissions = array_values(array_intersect(
            (array) ($data['permissions'] ?? []),
            AdminPermissions::keys(),
        ));

        return [
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'] ?? null,
            'role' => $data['role'],
            'permissions' => $permissions,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
