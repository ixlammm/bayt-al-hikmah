<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CrowdSecClient;
use App\Services\IpGuardClient;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Landing page for the advanced area (accounts/permissions and IP reputation),
 * kept separate from the storefront content dashboard.
 */
class AdvancedController extends Controller
{
    public function __construct(
        private readonly IpGuardClient $ipguard,
        private readonly CrowdSecClient $crowdsec,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(
            $user && (
                $user->hasPermission('users')
                || $user->hasPermission('ipguard')
                || $user->hasPermission('crowdsec')
            ),
            403,
        );

        $userStats = null;
        if ($user->hasPermission('users')) {
            $userStats = [
                'total' => User::query()->count(),
                'active' => User::query()->where('is_active', true)->count(),
                'admins' => User::query()
                    ->where('role', User::ROLE_ADMIN)
                    ->where('is_active', true)
                    ->count(),
            ];
        }

        $ipguardStats = null;
        $ipguardError = null;
        if ($user->hasPermission('ipguard')) {
            if (! $this->ipguard->enabled()) {
                $ipguardError = __('admin.ipguard.not_configured');
            } else {
                try {
                    $payload = $this->ipguard->stats();
                    $ipguardStats = $payload['stats'] ?? $payload;
                } catch (Throwable $exception) {
                    $ipguardError = __('admin.ipguard.unavailable', ['message' => $exception->getMessage()]);
                }
            }
        }

        $crowdsecStats = null;
        $crowdsecError = null;
        if ($user->hasPermission('crowdsec')) {
            if (! $this->crowdsec->enabled()) {
                $crowdsecError = __('admin.crowdsec.not_configured');
            } else {
                try {
                    $crowdsecStats = [
                        'decisions' => count($this->crowdsec->decisions()),
                        'alerts' => count($this->crowdsec->alerts(20)),
                    ];
                } catch (Throwable $exception) {
                    $crowdsecError = __('admin.crowdsec.unavailable', ['message' => $exception->getMessage()]);
                }
            }
        }

        return view('admin.advanced.index', [
            'userStats' => $userStats,
            'ipguardStats' => $ipguardStats,
            'ipguardError' => $ipguardError,
            'crowdsecStats' => $crowdsecStats,
            'crowdsecError' => $crowdsecError,
        ]);
    }
}
