import {
	CROWDSEC_BOUNCER_KEY,
	CROWDSEC_LAPI_URL,
	SECURITY_ENABLED,
	TRUST_PROXY
} from '$app/env/private';
import { createSecurityHandle } from '#lib/server/security';

const crowdsec =
	CROWDSEC_LAPI_URL && CROWDSEC_BOUNCER_KEY
		? { lapiUrl: CROWDSEC_LAPI_URL, apiKey: CROWDSEC_BOUNCER_KEY }
		: undefined;

/** Per-IP rate limits plus CrowdSec decisions, applied before any route runs. */
export const handle = createSecurityHandle({
	enabled: SECURITY_ENABLED,
	trustProxy: TRUST_PROXY,
	crowdsec
});
