import { API_URL } from '$app/env/private';
import { error } from '@sveltejs/kit';
import { t } from '#lib/i18n';
import type { LibraryPage } from '#lib/types/catalogue';
import type { PageServerLoad } from './$types';

/** Loads one store page with its published books. */
export const load: PageServerLoad = async ({ fetch, params, url }) => {
	const page = url.searchParams.get('page') ?? '1';

	try {
		const response = await fetch(
			`${API_URL}/api/libraries/${encodeURIComponent(params.slug)}?page=${encodeURIComponent(page)}`,
			{ signal: AbortSignal.timeout(4000) }
		);

		if (response.status === 404) {
			error(404, t('stores.notFoundTitle'));
		}

		if (!response.ok) {
			error(502, t('stores.unavailableTitle'));
		}

		return { page: (await response.json()) as LibraryPage };
	} catch (cause) {
		if (cause && typeof cause === 'object' && 'status' in cause) throw cause;
		error(502, t('stores.unavailableTitle'));
	}
};
