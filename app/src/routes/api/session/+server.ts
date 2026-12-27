import { json } from '@sveltejs/kit';
import { verifyFirebaseIdToken } from '#lib/server/firebase';
import { clearSessionCookie, setSessionCookie } from '#lib/server/session';
import type { RequestHandler } from './$types';

/** Opens an HttpOnly account session from a freshly verified Firebase ID token. */
export const POST: RequestHandler = async ({ request, cookies, url }) => {
	const header = request.headers.get('authorization') ?? '';
	const token = header.startsWith('Bearer ') ? header.slice(7).trim() : '';
	if (!token) return json({ message: 'Unauthenticated.' }, { status: 401 });

	try {
		const user = await verifyFirebaseIdToken(token);
		setSessionCookie(cookies, url, user);
		return json({ user });
	} catch {
		return json({ message: 'Unauthenticated.' }, { status: 401 });
	}
};

/** Clears the account session cookie on sign out. */
export const DELETE: RequestHandler = ({ cookies, url }) => {
	clearSessionCookie(cookies, url);
	return json({ ok: true });
};
