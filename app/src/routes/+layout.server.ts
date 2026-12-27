import { API_URL, CROWDSEC_APPSEC_URL } from '$app/env/private';
import { fallbackSiteContent } from '#lib/data/site';
import type { LayoutServerLoad } from './$types';
import type { SiteContent } from '#lib/types/site';
import { SESSION_HINT_COOKIE, parseSessionHint } from '#lib/auth/session-hint';
import { serverFetchStore } from '#lib/server/store-api';

/** Loads the CMS-managed navigation, top bar and signed-in store, falling back to defaults. */
export const load: LayoutServerLoad = async ({ fetch, cookies, locals, url }) => {
	const sitePromise = (async (): Promise<SiteContent> => {
		try {
			const response = await fetch(`${API_URL}/api/site`, {
				signal: AbortSignal.timeout(2000)
			});

			if (response.ok) {
				const data = (await response.json()) as Partial<SiteContent>;

				if (Array.isArray(data.nav) && Array.isArray(data.topBar)) {
					return { nav: data.nav, topBar: data.topBar };
				}
			}
		} catch {
			// The backend is down or unreachable: keep the fallback content so the
			// storefront still renders.
		}

		return fallbackSiteContent;
	})();

	const storePromise = locals.user
		? serverFetchStore(locals.user)
				.then((store) => ({ store, failed: false }))
				.catch(() => ({ store: null, failed: true }))
		: Promise.resolve({ store: null, failed: false });

	const [site, storeResult] = await Promise.all([sitePromise, storePromise]);
	const { store, failed: storeFailed } = storeResult;

	// The server knows the signed-in account, so the header can render it on the
	// first paint even when the browser has not written the display hint cookie yet.
	const serverName = locals.user
		? store?.name || locals.user.displayName || locals.user.email
		: '';
	const serverHint = serverName ? { signedIn: true as const, name: serverName.slice(0, 120) } : null;
	const existingHint = parseSessionHint(cookies.get(SESSION_HINT_COOKIE));
	const sessionHint = serverHint ?? existingHint;

	if (serverHint && (!existingHint || existingHint.name !== serverHint.name)) {
		cookies.set(SESSION_HINT_COOKIE, JSON.stringify(serverHint), {
			path: '/',
			sameSite: 'lax',
			httpOnly: false,
			secure: url.protocol === 'https:',
			maxAge: 60 * 60 * 24 * 30
		});
	}

	return {
		site,
		store,
		storeFailed,
		serverUser: locals.user ?? null,
		sessionHint,
		needsChallenge:
			Boolean(CROWDSEC_APPSEC_URL) &&
			(locals.appsecChallenge === true || !cookies.get('__crowdsec_challenge'))
	};
};
