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

        $connection = $this->describeConnection($request);
        $connectionVerdict = null;
        $connectionError = null;
        if ($user->hasPermission('ipguard')) {
            if ($ipguardError !== null) {
                $connectionError = $ipguardError;
            } else {
                try {
                    $connectionVerdict = $this->ipguard->check($request);
                } catch (Throwable $exception) {
                    $connectionError = __('admin.ipguard.unavailable', ['message' => $exception->getMessage()]);
                }
            }
        }

        return view('admin.advanced.index', [
            'userStats' => $userStats,
            'ipguardStats' => $ipguardStats,
            'ipguardError' => $ipguardError,
            'crowdsecStats' => $crowdsecStats,
            'crowdsecError' => $crowdsecError,
            'connection' => $connection,
            'connectionVerdict' => $connectionVerdict,
            'connectionError' => $connectionError,
        ]);
    }

    /**
     * Describes the IP and proxy headers of the current admin request, using the
     * same precedence as the security middleware (Cloudflare first).
     *
     * @return array{ip: string, source: ?string, cfConnectingIp: ?string, cfCountry: ?string, remoteIp: ?string}
     */
    private function describeConnection(Request $request): array
    {
        $remoteIp = $request->ip();
        $ip = is_string($remoteIp) && $remoteIp !== '' ? $remoteIp : '0.0.0.0';
        $source = null;

        foreach (['CF-Connecting-IP', 'X-Client-IP', 'X-Real-IP'] as $header) {
            $value = $request->header($header);
            if (is_string($value) && filter_var(trim($value), FILTER_VALIDATE_IP) !== false) {
                $ip = trim($value);
                $source = $header;
                break;
            }
        }

        if ($source === null) {
            $forwarded = $request->header('X-Forwarded-For');
            if (is_string($forwarded)) {
                $first = trim(explode(',', $forwarded)[0]);
                if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                    $ip = $first;
                    $source = 'X-Forwarded-For';
                }
            }
        }

        $cfConnecting = trim((string) $request->header('CF-Connecting-IP', ''));
        $cfCountry = strtoupper(trim((string) $request->header('CF-IPCountry', '')));

        return [
            'ip' => $ip,
            'source' => $source,
            'cfConnectingIp' => $cfConnecting !== '' ? $cfConnecting : null,
            'cfCountry' => $cfCountry !== '' ? $cfCountry : null,
            'remoteIp' => is_string($remoteIp) && $remoteIp !== '' ? $remoteIp : null,
        ];
    }
}
