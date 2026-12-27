<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CrowdSecClient;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Read-only CrowdSec monitoring: active decisions (bans) and recent alerts.
 */
class CrowdSecAdminController extends Controller
{
    public function __construct(private readonly CrowdSecClient $crowdsec) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
        ];

        $decisions = null;
        $alerts = null;
        $decisionsError = null;
        $alertsError = null;

        if (! $this->crowdsec->enabled()) {
            $decisionsError = __('admin.crowdsec.not_configured');
            $alertsError = $decisionsError;
        } else {
            try {
                $decisions = $this->crowdsec->decisions();
            } catch (Throwable $exception) {
                $decisionsError = __('admin.crowdsec.unavailable', ['message' => $exception->getMessage()]);
            }

            try {
                $alerts = $this->crowdsec->alerts(100);
            } catch (Throwable $exception) {
                $alertsError = __('admin.crowdsec.unavailable', ['message' => $exception->getMessage()]);
            }
        }

        $query = mb_strtolower($filters['q']);
        if ($query !== '') {
            if ($decisions !== null) {
                $decisions = array_values(array_filter($decisions, function (array $decision) use ($query) {
                    $haystack = implode(' ', array_map('strval', [
                        $decision['value'] ?? '',
                        $decision['type'] ?? '',
                        $decision['scope'] ?? '',
                        $decision['origin'] ?? '',
                        $decision['scenario'] ?? '',
                    ]));

                    return str_contains(mb_strtolower($haystack), $query);
                }));
            }

            if ($alerts !== null) {
                $alerts = array_values(array_filter($alerts, function (array $alert) use ($query) {
                    $fields = [
                        $alert['sourceIp'] ?? '',
                        $alert['scenario'] ?? '',
                        $alert['message'] ?? '',
                        $alert['kind'] ?? '',
                    ];
                    foreach ((array) ($alert['decisions'] ?? []) as $decision) {
                        $fields[] = $decision['value'] ?? '';
                        $fields[] = $decision['scenario'] ?? '';
                        $fields[] = $decision['type'] ?? '';
                    }

                    return str_contains(mb_strtolower(implode(' ', array_map('strval', $fields))), $query);
                }));
            }
        }

        if ($alerts !== null) {
            usort($alerts, fn (array $a, array $b) => strcmp(
                (string) ($b['createdAt'] ?? ''),
                (string) ($a['createdAt'] ?? ''),
            ));
        }

        return view('admin.crowdsec.index', [
            'filters' => $filters,
            'decisions' => $decisions,
            'alerts' => $alerts,
            'decisionsError' => $decisionsError,
            'alertsError' => $alertsError,
        ]);
    }
}
