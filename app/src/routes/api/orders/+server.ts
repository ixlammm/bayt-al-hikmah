import { API_URL } from '$app/env/private';
import { json } from '@sveltejs/kit';
import type { RequestHandler } from './$types';

/**
 * Same-origin guest checkout proxy. ipguard runs in the security hook for
 * POST /api/orders; the Cloudflare client headers are forwarded so the Laravel
 * ipguard middleware and CrowdSec logs see the real visitor too.
 */
export const POST: RequestHandler = async ({ request }) => {
	const body = await request.text();
	if (body.length === 0 || body.length > 20_000) {
		return json({ message: 'Invalid request body.' }, { status: 400 });
	}

	const headers = new Headers({
		accept: 'application/json',
		'content-type': 'application/json'
	});
	for (const name of ['cf-connecting-ip', 'cf-ipcountry', 'x-real-ip', 'x-forwarded-for']) {
		const value = request.headers.get(name);
		if (value) headers.set(name, value);
	}

	let response: Response;
	try {
		response = await fetch(`${API_URL}/api/orders`, {
			method: 'POST',
			headers,
			body,
			signal: AbortSignal.timeout(15_000)
		});
	} catch {
		return json({ message: 'Orders API unavailable.' }, { status: 502 });
	}

	return new Response(await response.text(), {
		status: response.status,
		headers: { 'content-type': response.headers.get('content-type') ?? 'application/json' }
	});
};
