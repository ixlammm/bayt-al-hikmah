import { API_URL } from '$app/env/private';
import { error } from '@sveltejs/kit';
import { t } from '#lib/i18n';
import type { CategoryPage } from '#lib/types/catalogue';
import type { PageServerLoad } from './$types';

/** Loads one category page: the category and the books it filters. */
export const load: PageServerLoad = async ({ fetch, params, url }) => {
	const page = url.searchParams.get('page') ?? '1';

	try {
		const response = await fetch(
			`${API_URL}/api/categories/${encodeURIComponent(params.slug)}?page=${encodeURIComponent(page)}`,
			{ signal: AbortSignal.timeout(3000) }
		);

		if (response.status === 404) {
			error(404, t('category.notFoundTitle'));
		}

		if (!response.ok) {
			error(502, t('category.unavailableTitle'));
		}

		return { page: (await response.json()) as CategoryPage };
	} catch (cause) {
		if (cause && typeof cause === 'object' && 'status' in cause) {
			throw cause;
		}

		error(502, t('category.unavailableTitle'));
	}
};
