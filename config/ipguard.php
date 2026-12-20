<?php

return [
    /*
     * Base URL of the ipguard service. Empty disables the guard.
     * The local dev server runs on 127.0.0.1:8100; compose uses http://ipguard:8100.
     */
    'url' => rtrim((string) env('IPGUARD_URL', ''), '/'),

    'enabled' => filter_var(env('IPGUARD_ENABLED', true), FILTER_VALIDATE_BOOL),

    /** Seconds to wait for the ipguard HTTP call. */
    'timeout' => (float) env('IPGUARD_TIMEOUT', 2.5),

    /** Let requests through when ipguard cannot be reached. */
    'fail_open' => filter_var(env('IPGUARD_FAIL_OPEN', true), FILTER_VALIDATE_BOOL),

    /**
     * Local dev convenience: let denied IPs through so the dashboard can be
     * inspected. Ignored outside APP_ENV=local; the verdict still reports Denied.
     */
    'allow_blocked_in_dev' => filter_var(env('IPGUARD_ALLOW_BLOCKED_IN_DEV', false), FILTER_VALIDATE_BOOL),

    /** Paths that bypass the guard so the verdict can always be inspected. */
    'exempt' => [
        'api/ip-check',
        'up',
    ],
];
