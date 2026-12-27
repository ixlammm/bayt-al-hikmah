import { defineEnvVars } from '@sveltejs/kit/env';

const fallback = (value: string | undefined, fallback: string) => value || fallback;

const boolean = (value: string | undefined, fallback: boolean) => {
	if (value === undefined || value === '') return fallback;
	return value === 'true' || value === '1';
};

export const variables = defineEnvVars({
	API_URL: {
		description: 'Base URL of the Laravel backend that serves /api/site and the /admin panel.',
		schema: (value) => (value ? value.replace(/\/$/, '') : 'http://harpoon:8000')
	},
	SESSION_SECRET: {
		description: 'Secret used to sign the HttpOnly account session cookie. Generate with: openssl rand -hex 32',
		schema: (value) => value ?? ''
	},
	INTERNAL_API_SECRET: {
		description:
			'Shared secret with the Laravel API for server-side authenticated reads (INTERNAL_API_SECRET there).',
		schema: (value) => value ?? ''
	},
	SECURITY_ENABLED: {
		description: 'Enable per-IP rate limits and CrowdSec decisions in the server hooks.',
		schema: (value) => boolean(value, true)
	},
	TRUST_PROXY: {
		description:
			'Read the client IP from X-Real-IP, CF-Connecting-IP and X-Forwarded-For. Only enable behind nginx/Cloudflare.',
		schema: (value) => boolean(value, false)
	},
	CROWDSEC_LAPI_URL: {
		description: 'CrowdSec local API base URL used by the app-level bouncer (empty disables it).',
		schema: (value) => (value ? value.replace(/\/$/, '') : '')
	},
	CROWDSEC_BOUNCER_KEY: {
		description: 'Bouncer API key for the app-level CrowdSec bouncer (empty disables it).',
		schema: (value) => value ?? ''
	},
	CROWDSEC_APPSEC_URL: {
		description:
			'Base URL of the CrowdSec AppSec component (WAF + bot challenge). Empty disables AppSec.',
		schema: (value) => (value ? value.replace(/\/$/, '') : '')
	},
	CROWDSEC_APPSEC_FAIL_OPEN: {
		description:
			'Allow requests through when CrowdSec AppSec is unreachable. Set false to fail closed.',
		schema: (value) => boolean(value, true)
	},
	SECURITY_ACCESS_LOG: {
		description:
			'Optional file path where the hook appends nginx-combined access lines for CrowdSec (dev).',
		schema: (value) => value ?? ''
	},
	IPGUARD_URL: {
		description: 'Base URL of the ipguard IP check service (empty disables the guard).',
		schema: (value) => (value ? value.replace(/\/$/, '') : 'http://127.0.0.1:8100')
	},
	IPGUARD_ENABLED: {
		description: 'Check every request against ipguard (same network / Algeria allow list).',
		schema: (value) => boolean(value, true)
	},
	IPGUARD_FAIL_OPEN: {
		description:
			'Allow requests when ipguard is unreachable. Set false to fail closed during an outage.',
		schema: (value) => boolean(value, true)
	},
	FIREBASE_APP_CHECK_SITE_KEY: {
		description:
			'reCAPTCHA v3 site key for Firebase App Check. Empty leaves App Check off (public).',
		public: true,
		schema: (value) => value ?? ''
	},
	FIREBASE_API_KEY: {
		description: 'Firebase web API key (public).',
		public: true,
		schema: (value) => fallback(value, 'AIzaSyAwBtct-R9xj4lhlxJitVSUkNeSCb0v7IQ')
	},
	FIREBASE_AUTH_DOMAIN: {
		description: 'Firebase Authentication domain (public).',
		public: true,
		schema: (value) => fallback(value, 'ta3alam-dz.firebaseapp.com')
	},
	FIREBASE_PROJECT_ID: {
		description: 'Firebase project id (public).',
		public: true,
		schema: (value) => fallback(value, 'ta3alam-dz')
	},
	FIREBASE_STORAGE_BUCKET: {
		description: 'Firebase Storage bucket (public).',
		public: true,
		schema: (value) => fallback(value, 'ta3alam-dz.firebasestorage.app')
	},
	FIREBASE_MESSAGING_SENDER_ID: {
		description: 'Firebase Cloud Messaging sender id (public).',
		public: true,
		schema: (value) => fallback(value, '588069137598')
	},
	FIREBASE_APP_ID: {
		description: 'Firebase web app id (public).',
		public: true,
		schema: (value) => fallback(value, '1:588069137598:web:32905cb08a18fe897642ef')
	},
	FIREBASE_MEASUREMENT_ID: {
		description: 'Google Analytics measurement id for Firebase Analytics (public, optional).',
		public: true,
		schema: (value) => fallback(value, 'G-4CQ57NSVRK')
	}
});
