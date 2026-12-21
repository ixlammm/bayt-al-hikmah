import { redirect } from '@sveltejs/kit';
import { StoreApiError, serverFetchBook, serverFetchBookMeta } from '#lib/server/store-api';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals, params, parent }) => {
	if (!locals.user) throw redirect(303, '/login');

	const id = params.id ?? '';
	const [result, layout] = await Promise.all([
		Promise.all([serverFetchBookMeta(locals.user), serverFetchBook(locals.user, id)])
			.then(([meta, book]) => ({ meta, book, failed: false, forbidden: false }))
			.catch((error: unknown) => {
				if (error instanceof StoreApiError && error.status === 403) {
					return { meta: null, book: null, failed: false, forbidden: true };
				}
				return { meta: null, book: null, failed: true, forbidden: false };
			}),
		parent()
	]);

	if (result.forbidden || (!layout.store && !layout.storeFailed)) {
		throw redirect(303, '/register');
	}

	return {
		meta: result.meta,
		book: result.book,
		failed: result.failed,
		isTrusted: layout.store?.is_trusted ?? false
	};
};
