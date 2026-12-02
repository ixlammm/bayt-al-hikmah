import { API_URL } from '$app/env/private';
import { json } from '@sveltejs/kit';
import type { RequestEvent, RequestHandler } from './$types';

/**
 * Same-origin proxy for the seller's store API. The browser keeps the Firebase
 * ID token and sends it here; the Laravel backend verifies it.
 */
async function forward(event: RequestEvent, method: 'GET' | 'POST'): Promise<Response> {
	const authorization = event.request.headers.get('authorization');
	if (!authorization) {
		return json({ message: 'Unauthenticated.' }, { status: 401 });
	}

	const body = method === 'POST' ? await event.request.text() : undefined;

	let response: Response;
	try {
		response = await fetch(`${API_URL}/api/store`, {
			method,
			headers: {
				accept: 'application/json',
				authorization,
				...(body ? { 'content-type': 'application/json' } : {})
			},
			body,
			signal: AbortSignal.timeout(10000)
		});
	} catch {
		return json({ message: 'Store API unavailable.' }, { status: 502 });
	}

	return new Response(await response.text(), {
		status: response.status,
		headers: { 'content-type': response.headers.get('content-type') ?? 'application/json' }
	});
}

export const GET: RequestHandler = (event) => forward(event, 'GET');
export const POST: RequestHandler = (event) => forward(event, 'POST');
