<?php

return [
    /*
     * CrowdSec local API base URL. Empty disables the Laravel-side bouncer and
     * the monitoring dashboard shows a not-configured message.
     * Dev: http://127.0.0.1:18080 (app/compose.crowdsec.dev.yml); deploy: http://crowdsec:8080.
     */
    'url' => rtrim((string) env('CROWDSEC_LAPI_URL', ''), '/'),

    /** Bouncer key used to read active ban decisions (and the app-level bouncer uses the same). */
    'bouncer_key' => (string) env('CROWDSEC_BOUNCER_KEY', ''),

    /** Machine credentials used to read alerts on the monitoring dashboard. */
    'monitor_username' => (string) env('CROWDSEC_MONITOR_USERNAME', ''),
    'monitor_password' => (string) env('CROWDSEC_MONITOR_PASSWORD', ''),

    'timeout' => (float) env('CROWDSEC_TIMEOUT', 2.5),

    /** Seconds to cache the active decision list for the Laravel-side bouncer. */
    'cache_seconds' => (int) env('CROWDSEC_CACHE_SECONDS', 30),
];
