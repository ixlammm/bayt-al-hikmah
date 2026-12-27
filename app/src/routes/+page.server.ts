import { API_URL } from '$app/env/private';
import type { HomePage } from '#lib/types/catalogue';
import type { PageServerLoad } from './$types';

/** Loads the newest published books and category shelves for the home page. */
export const load: PageServerLoad = async ({ fetch }) => {
	const empty: HomePage = { hero: null, books: [], shelves: [] };

	try {
		const response = await fetch(`${API_URL}/api/home`, {
			signal: AbortSignal.timeout(3000)
		});

		if (!response.ok) return { home: empty };

		const data = (await response.json()) as Partial<HomePage>;
		return {
			home: {
				hero: Array.isArray(data.hero) ? data.hero : null,
				books: Array.isArray(data.books) ? data.books : [],
				shelves: Array.isArray(data.shelves) ? data.shelves : []
			}
		};
	} catch {
		return { home: empty };
	}
};
