import { redirect } from '@sveltejs/kit';
import { serverFetchImports } from '#lib/server/store-api';
import { pickReadyImport } from '#lib/store/imports';
import type { PageServerLoad } from './$types';

/** The store itself is loaded in parallel by the layout server load. */
export const load: PageServerLoad = async ({ locals }) => {
	if (!locals.user) throw redirect(303, '/login');

	let readyImport = null;

	try {
		const data = await serverFetchImports(locals.user);
		readyImport = pickReadyImport(data.imports);
	} catch {
		// A missing store or unavailable import list should not break the account page.
	}

	return { readyImport };
};
