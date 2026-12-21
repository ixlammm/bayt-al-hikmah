import { API_URL, CROWDSEC_APPSEC_URL } from '$app/env/private';
import { fallbackSiteContent } from '#lib/data/site';
import type { LayoutServerLoad } from './$types';
import type { SiteContent } from '#lib/types/site';
import { SESSION_HINT_COOKIE, parseSessionHint } from '#lib/auth/session-hint';

/** Loads the CMS-managed navigation and top bar, falling back to local defaults. */
export const load: LayoutServerLoad = async ({ fetch, cookies, locals }) => {
	let site: SiteContent = fallbackSiteContent;

	try {
		const response = await fetch(`${API_URL}/api/site`, {
			signal: AbortSignal.timeout(2000)
		});

		if (response.ok) {
			const data = (await response.json()) as Partial<SiteContent>;

			if (Array.isArray(data.nav) && Array.isArray(data.topBar)) {
				site = { nav: data.nav, topBar: data.topBar };
			}
		}
	} catch {
		// The backend is down or unreachable: keep the fallback content so the
		// storefront still renders.
	}

	return {
		site,
		sessionHint: parseSessionHint(cookies.get(SESSION_HINT_COOKIE)),
		needsChallenge:
			Boolean(CROWDSEC_APPSEC_URL) &&
			(locals.appsecChallenge === true || !cookies.get('__crowdsec_challenge'))
	};
};
