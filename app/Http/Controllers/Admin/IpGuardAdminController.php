<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\IpGuardClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Read-only IP reputation dashboard backed by the ipguard service.
 */
class IpGuardAdminController extends Controller
{
    public function __construct(private readonly IpGuardClient $ipguard) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'all');
        $sort = (string) $request->query('sort', 'last_seen');

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'source' => trim((string) $request->query('source', '')),
            'status' => in_array($status, ['all', 'active', 'expired'], true) ? $status : 'all',
            'sort' => in_array($sort, ['last_seen', 'first_seen', 'expires_at', 'ip'], true)
                ? $sort
                : 'last_seen',
            'dir' => $request->query('dir') === 'asc' ? 'asc' : 'desc',
            'page' => max(1, (int) $request->query('page', 1)),
        ];

        $stats = null;
        $list = null;
        $error = null;

        if (! $this->ipguard->enabled()) {
            $error = __('admin.ipguard.not_configured');
        } else {
            try {
                $statsPayload = $this->ipguard->stats();
                $stats = $statsPayload['stats'] ?? $statsPayload;
                $list = $this->ipguard->ips([...$filters, 'per_page' => 25]);
            } catch (Throwable $exception) {
                $error = __('admin.ipguard.unavailable', ['message' => $exception->getMessage()]);
            }
        }

        $sources = array_values(array_unique(array_merge(
            is_array($stats['sources'] ?? null) ? $stats['sources'] : [],
            ['flashproxy-lite', 'tor'],
        )));

        return view('admin.ipguard.index', [
            'filters' => $filters,
            'stats' => $stats,
            'list' => $list,
            'error' => $error,
            'sources' => $sources,
        ]);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ip' => ['required', 'string', 'max:64'],
        ]);

        $ip = trim($data['ip']);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return back()
                ->withInput()
                ->withErrors(['ip' => __('admin.ipguard.invalid_ip')]);
        }

        return redirect()->route('admin.ipguard.show', ['ip' => $ip]);
    }

    public function show(Request $request, string $ip): View
    {
        $ip = trim($ip);
        abort_if(filter_var($ip, FILTER_VALIDATE_IP) === false, 404);

        $country = strtoupper(trim((string) $request->query('country', '')));
        if ($country !== '' && ! preg_match('/^([A-Z]{2}|T1)$/', $country)) {
            $country = '';
        }

        $detail = null;
        $error = null;

        if (! $this->ipguard->enabled()) {
            $error = __('admin.ipguard.not_configured');
        } else {
            try {
                $detail = $this->ipguard->lookupIp($ip, $country !== '' ? $country : null);
            } catch (Throwable $exception) {
                $error = __('admin.ipguard.unavailable', ['message' => $exception->getMessage()]);
            }
        }

        return view('admin.ipguard.show', [
            'ip' => $ip,
            'country' => $country,
            'detail' => $detail,
            'error' => $error,
        ]);
    }
}
