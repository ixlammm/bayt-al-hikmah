import {
	CROWDSEC_APPSEC_FAIL_OPEN,
	CROWDSEC_APPSEC_URL,
	CROWDSEC_BOUNCER_KEY,
	CROWDSEC_LAPI_URL,
	IPGUARD_ENABLED,
	IPGUARD_FAIL_OPEN,
	IPGUARD_URL,
	SECURITY_ACCESS_LOG,
	SECURITY_ENABLED,
	TRUST_PROXY
} from '$app/env/private';
import type { Handle } from '@sveltejs/kit/hooks';
import { createSecurityHandle } from '#lib/server/security';
import { readSession } from '#lib/server/session';

const crowdsec =
	CROWDSEC_LAPI_URL && CROWDSEC_BOUNCER_KEY
		? { lapiUrl: CROWDSEC_LAPI_URL, apiKey: CROWDSEC_BOUNCER_KEY }
		: undefined;

const ipguard =
	IPGUARD_ENABLED && IPGUARD_URL
		? { url: IPGUARD_URL, failOpen: IPGUARD_FAIL_OPEN }
		: undefined;

const appsec =
	CROWDSEC_APPSEC_URL && CROWDSEC_BOUNCER_KEY
		? {
				url: CROWDSEC_APPSEC_URL,
				apiKey: CROWDSEC_BOUNCER_KEY,
				failOpen: CROWDSEC_APPSEC_FAIL_OPEN
			}
		: undefined;

const securityHandle = createSecurityHandle({
	enabled: SECURITY_ENABLED,
	trustProxy: TRUST_PROXY,
	crowdsec,
	ipguard,
	appsec,
	accessLog: SECURITY_ACCESS_LOG || undefined
});

/** Resolves the signed account cookie, then applies the security rules. */
export const handle: Handle = async ({ event, resolve }) => {
	event.locals.user = readSession(event.cookies);

	// Pages rendered for a signed-in seller contain private account data and must
	// never be cached by a shared proxy or CDN.
	if (
		event.locals.user ||
		event.url.pathname === '/account' ||
		event.url.pathname.startsWith('/account/')
	) {
		event.setHeaders({ 'cache-control': 'private, no-store' });
	}

	return securityHandle({ event, resolve });
};
