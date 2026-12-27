import { createHmac, timingSafeEqual } from 'node:crypto';
import type { Cookies } from '@sveltejs/kit';
import { SESSION_SECRET } from '$app/env/private';
import type { ServerSessionUser } from '#lib/auth/types';

const SESSION_COOKIE = 'bayt_al_hikmah_session';
const SESSION_MAX_AGE = 60 * 60 * 24 * 30;

type SessionPayload = ServerSessionUser & { exp: number };

function sign(value: string): string {
	if (!SESSION_SECRET) throw new Error('SESSION_SECRET is not configured.');
	return createHmac('sha256', SESSION_SECRET).update(value).digest('base64url');
}

export function createSessionValue(user: ServerSessionUser): string {
	const payload: SessionPayload = {
		uid: user.uid,
		email: user.email,
		displayName: user.displayName,
		exp: Math.floor(Date.now() / 1000) + SESSION_MAX_AGE
	};
	const encoded = Buffer.from(JSON.stringify(payload)).toString('base64url');
	return `${encoded}.${sign(encoded)}`;
}

export function parseSessionValue(raw: string | undefined): ServerSessionUser | null {
	if (!raw || !SESSION_SECRET) return null;

	const [encoded, signature] = raw.split('.');
	if (!encoded || !signature) return null;

	let expected: string;
	try {
		expected = sign(encoded);
	} catch {
		return null;
	}

	const provided = Buffer.from(signature);
	const wanted = Buffer.from(expected);
	if (provided.length !== wanted.length || !timingSafeEqual(provided, wanted)) return null;

	try {
		const payload = JSON.parse(Buffer.from(encoded, 'base64url').toString('utf8')) as Partial<SessionPayload>;
		if (
			typeof payload.uid !== 'string' ||
			payload.uid === '' ||
			typeof payload.email !== 'string' ||
			typeof payload.displayName !== 'string' ||
			typeof payload.exp !== 'number' ||
			payload.exp < Math.floor(Date.now() / 1000)
		) {
			return null;
		}

		return { uid: payload.uid, email: payload.email, displayName: payload.displayName };
	} catch {
		return null;
	}
}

function cookieOptions(url: URL, maxAge: number) {
	return {
		path: '/',
		httpOnly: true,
		sameSite: 'lax' as const,
		secure: url.protocol === 'https:',
		maxAge
	};
}

export function setSessionCookie(cookies: Cookies, url: URL, user: ServerSessionUser): void {
	cookies.set(SESSION_COOKIE, createSessionValue(user), cookieOptions(url, SESSION_MAX_AGE));
}

export function clearSessionCookie(cookies: Cookies, url: URL): void {
	cookies.set(SESSION_COOKIE, '', cookieOptions(url, 0));
}

export function readSession(cookies: Cookies): ServerSessionUser | null {
	return parseSessionValue(cookies.get(SESSION_COOKIE));
}
