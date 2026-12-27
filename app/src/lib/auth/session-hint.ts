/**
 * A display-only cache of the signed-in account name, kept in a cookie so the
 * server can render the header with the right name on the first paint instead
 * of flashing "sign in" until Firebase resolves on the client. Never used for
 * authorisation: the real session still comes from Firebase on the client.
 */
export const SESSION_HINT_COOKIE = 'bayt_al_hikmah_session_hint';

export type SessionHint = {
	signedIn: true;
	name: string;
};

export function parseSessionHint(raw: string | undefined): SessionHint | null {
	if (!raw) return null;

	try {
		const parsed: unknown = JSON.parse(raw);
		if (
			typeof parsed === 'object' &&
			parsed !== null &&
			'signedIn' in parsed &&
			parsed.signedIn === true &&
			'name' in parsed &&
			typeof parsed.name === 'string' &&
			parsed.name.trim().length > 0
		) {
			return { signedIn: true, name: parsed.name.slice(0, 120) };
		}
	} catch {
		// A malformed cookie is simply treated as no hint.
	}

	return null;
}
