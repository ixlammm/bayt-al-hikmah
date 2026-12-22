import { redirect } from '@sveltejs/kit';
import { StoreApiError, serverFetchBooks, serverFetchImports } from '#lib/server/store-api';
import { pickReadyImport } from '#lib/store/imports';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals }) => {
	if (!locals.user) throw redirect(303, '/login');

	const [booksResult, importsResult] = await Promise.allSettled([
		serverFetchBooks(locals.user),
		serverFetchImports(locals.user)
	]);

	if (booksResult.status === 'rejected') {
		if (booksResult.reason instanceof StoreApiError && booksResult.reason.status === 403) {
			throw redirect(303, '/register');
		}

		return {
			books: [],
			failed: true,
			readyImport:
				importsResult.status === 'fulfilled'
					? pickReadyImport(importsResult.value.imports)
					: null
		};
	}

	return {
		books: booksResult.value,
		failed: false,
		readyImport:
			importsResult.status === 'fulfilled'
				? pickReadyImport(importsResult.value.imports)
				: null
	};
};
