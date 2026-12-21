import { redirect } from '@sveltejs/kit';
import { StoreApiError, serverFetchOrders } from '#lib/server/store-api';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals }) => {
	if (!locals.user) throw redirect(303, '/login');

	try {
		const orders = await serverFetchOrders(locals.user);
		return { orders, failed: false };
	} catch (error) {
		if (error instanceof StoreApiError && error.status === 403) throw redirect(303, '/register');
		return { orders: [], failed: true };
	}
};
