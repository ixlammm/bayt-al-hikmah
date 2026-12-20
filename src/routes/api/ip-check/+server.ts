import { IPGUARD_URL } from '$app/env/private';
import { json } from '@sveltejs/kit';
import { queryIpGuard } from '#lib/server/security/ipguard';
import type { RequestHandler } from './$types';

/** Diagnostic endpoint: returns ipguard's verdict for this request (CF headers included). */
export const GET: RequestHandler = async (event) => {
	if (!IPGUARD_URL) {
		return json({ error: 'ipguard_not_configured' }, { status: 503 });
	}
	const { verdict, error } = await queryIpGuard(event, { url: IPGUARD_URL });
	if (!verdict) {
		return json({ error: 'ipguard_unavailable', message: error }, { status: 502 });
	}
	return json(verdict);
};
