import { createPublicKey, verify as verifySignature } from 'node:crypto';
import { FIREBASE_PROJECT_ID } from '$app/env/public';
import type { ServerSessionUser } from '#lib/auth/types';

const CERTIFICATES_URL =
	'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
const CERTIFICATES_TTL_MS = 60 * 60 * 1000;

type CertificateCache = {
	fetchedAt: number;
	certificates: Record<string, string>;
};

const globalCache = globalThis as unknown as {
	__baytAlHikmahFirebaseCerts?: CertificateCache;
};

function decodeSegment(segment: string): string {
	const padded = segment.replace(/-/g, '+').replace(/_/g, '/');
	const remainder = padded.length % 4;
	return Buffer.from(remainder ? padded + '='.repeat(4 - remainder) : padded, 'base64').toString(
		'utf8'
	);
}

async function certificates(fresh = false): Promise<Record<string, string>> {
	const cached = globalCache.__baytAlHikmahFirebaseCerts;

	if (!fresh && cached && Date.now() - cached.fetchedAt < CERTIFICATES_TTL_MS) {
		return cached.certificates;
	}

	const response = await fetch(CERTIFICATES_URL, { signal: AbortSignal.timeout(5000) });
	if (!response.ok) throw new Error('Firebase certificates are unavailable.');

	const json = (await response.json()) as unknown;
	if (!json || typeof json !== 'object' || Array.isArray(json)) {
		throw new Error('Firebase certificates response was malformed.');
	}

	const entries = Object.entries(json as Record<string, unknown>).filter(
		(entry): entry is [string, string] => typeof entry[1] === 'string'
	);
	if (entries.length === 0) throw new Error('Firebase certificates response was empty.');

	const next = { fetchedAt: Date.now(), certificates: Object.fromEntries(entries) };
	globalCache.__baytAlHikmahFirebaseCerts = next;
	return next.certificates;
}

/**
 * Verifies a Firebase Authentication ID token against Google's RS256
 * certificates and this project's issuer/audience, mirroring the Laravel
 * IdTokenVerifier so the SvelteKit server can open its own session.
 */
export async function verifyFirebaseIdToken(token: string): Promise<ServerSessionUser> {
	const segments = token.split('.');
	if (segments.length !== 3) throw new Error('Malformed token.');

	const [encodedHeader, encodedPayload, encodedSignature] = segments;
	const header = JSON.parse(decodeSegment(encodedHeader)) as Record<string, unknown>;
	const claims = JSON.parse(decodeSegment(encodedPayload)) as Record<string, unknown>;

	if (header.alg !== 'RS256' || typeof header.kid !== 'string' || header.kid === '') {
		throw new Error('Unsupported token header.');
	}

	let certs = await certificates();
	let certificate = certs[header.kid];
	if (!certificate) {
		certs = await certificates(true);
		certificate = certs[header.kid];
	}
	if (!certificate) throw new Error('Unknown signing key.');

	const verified = verifySignature(
		'RSA-SHA256',
		Buffer.from(`${encodedHeader}.${encodedPayload}`),
		createPublicKey(certificate),
		Buffer.from(encodedSignature, 'base64url')
	);
	if (!verified) throw new Error('Bad signature.');

	const projectId = FIREBASE_PROJECT_ID;
	if (claims.aud !== projectId) throw new Error('Wrong audience.');
	if (claims.iss !== `https://securetoken.google.com/${projectId}`) throw new Error('Wrong issuer.');

	const uid = claims.sub;
	if (typeof uid !== 'string' || uid === '') throw new Error('Missing subject.');

	const now = Math.floor(Date.now() / 1000);
	if (typeof claims.exp !== 'number' || claims.exp < now) throw new Error('Expired token.');
	if (typeof claims.iat !== 'number' || claims.iat > now + 60) {
		throw new Error('Token issued in the future.');
	}

	const email = typeof claims.email === 'string' ? claims.email : '';
	const displayName =
		typeof claims.name === 'string' && claims.name.trim() !== ''
			? claims.name.trim()
			: email || uid;

	return { uid, email, displayName };
}
