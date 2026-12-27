import { API_URL } from '$app/env/private';
import { error } from '@sveltejs/kit';
import { t } from '#lib/i18n';
import type { CategoryBook } from '#lib/types/catalogue';
import type { PageServerLoad } from './$types';

/** Loads one published book for its detail and guest purchase page. */
export const load: PageServerLoad = async ({ fetch, params }) => {
	if (!/^\d+$/.test(params.id)) {
		error(404, t('book.notFoundTitle'));
	}

	try {
		const response = await fetch(`${API_URL}/api/books/${params.id}`, {
			signal: AbortSignal.timeout(4000)
		});

		if (response.status === 404) {
			error(404, t('book.notFoundTitle'));
		}

		if (!response.ok) {
			error(502, t('book.unavailableTitle'));
		}

		const data = (await response.json()) as { book?: CategoryBook };
		if (!data.book) error(502, t('book.unavailableTitle'));

		return { book: data.book };
	} catch (cause) {
		if (cause && typeof cause === 'object' && 'status' in cause) throw cause;
		error(502, t('book.unavailableTitle'));
	}
};
