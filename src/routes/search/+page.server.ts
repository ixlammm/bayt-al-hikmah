import { API_URL } from '$app/env/private';
import type { SearchResults } from '#lib/types/catalogue';
import type { PageServerLoad } from './$types';

const empty = (query: string): SearchResults => ({
	query,
	books: [],
	libraries: [],
	categories: [],
	meta: { books_total: 0, libraries_total: 0, categories_total: 0 }
});

/** Smart storefront search across books, stores and categories. */
export const load: PageServerLoad = async ({ fetch, url }) => {
	const q = (url.searchParams.get('q') ?? '').trim();

	if (!q) {
		return { q, results: empty(q), unavailable: false };
	}

	try {
		const response = await fetch(`${API_URL}/api/search?q=${encodeURIComponent(q)}`, {
			signal: AbortSignal.timeout(5000)
		});

		if (!response.ok) {
			return { q, results: empty(q), unavailable: true };
		}

		return { q, results: (await response.json()) as SearchResults, unavailable: false };
	} catch {
		return { q, results: empty(q), unavailable: true };
	}
};
