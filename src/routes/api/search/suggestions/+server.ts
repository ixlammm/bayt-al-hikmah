import { API_URL } from '$app/env/private';
import { json } from '@sveltejs/kit';
import type { RequestHandler } from './$types';

const empty = (query: string) => ({ query, suggestions: [] });

/** Same-origin proxy for the top search bar's instant book suggestions. */
export const GET: RequestHandler = async ({ url, fetch }) => {
	const q = (url.searchParams.get('q') ?? '').trim().slice(0, 120);
	if (!q) return json(empty(''));

	try {
		const response = await fetch(`${API_URL}/api/search/suggestions?q=${encodeURIComponent(q)}`, {
			headers: { accept: 'application/json' },
			signal: AbortSignal.timeout(4000)
		});

		if (!response.ok) return json(empty(q), { status: 502 });

		return json(await response.json());
	} catch {
		return json(empty(q), { status: 502 });
	}
};
