import { redirect } from '@sveltejs/kit';
import {
	StoreApiError,
	serverFetchBookMeta,
	serverFetchImport
} from '#lib/server/store-api';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals, params, parent }) => {
	if (!locals.user) throw redirect(303, '/login');

	const id = params.id ?? '';
	const [result, layout] = await Promise.all([
		Promise.all([serverFetchImport(locals.user, id), serverFetchBookMeta(locals.user)])
			.then(([initial, meta]) => ({ initial, meta, failed: false, forbidden: false }))
			.catch((error: unknown) => {
				if (error instanceof StoreApiError && error.status === 403) {
					return { initial: null, meta: null, failed: false, forbidden: true };
				}
				return { initial: null, meta: null, failed: true, forbidden: false };
			}),
		parent()
	]);

	if (result.forbidden || (!layout.store && !layout.storeFailed)) {
		throw redirect(303, '/register');
	}

	return { id, initial: result.initial, meta: result.meta, failed: result.failed };
};
