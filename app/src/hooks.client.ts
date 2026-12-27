import type { HandleClientError } from '@sveltejs/kit/hooks';
import { browser } from '$app/env';

const RELOAD_KEY = 'bayt-al-hikmah:auto-reload-at';
const RELOAD_GUARD_MS = 10_000;

// The dev server is also used as a live preview. Reload the whole document when
// Vite invalidates modules instead of letting tabs navigate on stale modules.
const hot = (import.meta as ImportMeta & { hot?: { on(event: string, cb: () => void): void } }).hot;
if (hot) {
	const reload = () => location.reload();
	hot.on('vite:beforeUpdate', reload);
	hot.on('vite:invalidate', reload);
}

/**
 * A navigation data request can fail transiently (a bot challenge, a deploy
 * swapping asset chunks, a dropped connection). Reloading once turns it into a
 * normal document request; repeat failures still show the error page.
 */
export const handleError: HandleClientError = ({ kind, error }) => {
	const status =
		kind === 'unknown'
			? 500
			: typeof error === 'object' && error !== null && 'status' in error
				? Number((error as { status: unknown }).status)
				: 500;
	if (!browser || status < 500) return;

	try {
		const last = Number(sessionStorage.getItem(RELOAD_KEY) ?? 0);
		if (Date.now() - last < RELOAD_GUARD_MS) return;
		sessionStorage.setItem(RELOAD_KEY, String(Date.now()));
		location.reload();
	} catch {
		// Storage may be unavailable in private modes; fall back to the error page.
	}
};
