import { redirect } from '@sveltejs/kit';
import { StoreApiError, serverFetchImports } from '#lib/server/store-api';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals }) => {
	if (!locals.user) throw redirect(303, '/login');

	try {
		const initial = await serverFetchImports(locals.user);
		return { initial, failed: false };
	} catch (error) {
		if (error instanceof StoreApiError && error.status === 403) throw redirect(303, '/register');
		return {
			initial: { imports: [], points_balance: 0, telegram_book_cost: 25 },
			failed: true
		};
	}
};
