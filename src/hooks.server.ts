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
import { createSecurityHandle } from '#lib/server/security';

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

/** Per-IP rate limits, CrowdSec decisions and the ipguard check, applied before any route runs. */
export const handle = createSecurityHandle({
	enabled: SECURITY_ENABLED,
	trustProxy: TRUST_PROXY,
	crowdsec,
	ipguard,
	appsec,
	accessLog: SECURITY_ACCESS_LOG || undefined
});
