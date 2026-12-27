import { API_URL } from '$app/env/private';
import { json } from '@sveltejs/kit';
import type { RequestEvent } from '@sveltejs/kit';

/**
 * Forwards a same-origin seller request to the Laravel store API. The browser
 * keeps the Firebase ID token; the backend verifies it.
 */
export async function proxyStore(event: RequestEvent, path: string): Promise<Response> {
	const authorization = event.request.headers.get('authorization');
	if (!authorization) {
		return json({ message: 'Unauthenticated.' }, { status: 401 });
	}

	const method = event.request.method;
	const contentType = event.request.headers.get('content-type');
	const body = method === 'GET' || method === 'HEAD' ? undefined : await event.request.arrayBuffer();
	const hasBody = body !== undefined && body.byteLength > 0;

	const suffix = path ? `/${path}` : '';

	let response: Response;
	try {
		response = await fetch(`${API_URL}/api/store${suffix}${event.url.search}`, {
			method,
			headers: {
				accept: 'application/json',
				authorization,
				...(hasBody && contentType ? { 'content-type': contentType } : {})
			},
			body: hasBody ? body : undefined,
			signal: AbortSignal.timeout(30000)
		});
	} catch {
		return json({ message: 'Store API unavailable.' }, { status: 502 });
	}

	return new Response(await response.text(), {
		status: response.status,
		headers: { 'content-type': response.headers.get('content-type') ?? 'application/json' }
	});
}
