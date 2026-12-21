import { redirect } from '@sveltejs/kit';
import { serverFetchBookMeta } from '#lib/server/store-api';
import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ locals, parent }) => {
	if (!locals.user) throw redirect(303, '/login');

	const [metaResult, layout] = await Promise.all([
		serverFetchBookMeta(locals.user)
			.then((meta) => ({ meta, failed: false }))
			.catch(() => ({ meta: null, failed: true })),
		parent()
	]);

	if (!layout.store && !layout.storeFailed) throw redirect(303, '/register');

	return { ...metaResult, isTrusted: layout.store?.is_trusted ?? false };
};
