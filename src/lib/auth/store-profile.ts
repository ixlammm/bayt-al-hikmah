import type { User } from 'firebase/auth';
import { codedError } from './errors';
import type { StoreProfile, StoreProfileInput } from './types';

export type StorePayload = {
	name?: string;
	slug?: string;
	picture?: string | null;
	owner_name?: string;
	phone?: string;
	city?: string;
	description?: string;
	email?: string;
	is_trusted?: boolean;
	points_balance?: number;
	telegram_book_cost?: number;
	telegram_posts_per_import?: number;
	telegram_max_posts_per_import?: number;
	created_at?: string | null;
};

type StoreResponse = { store?: StorePayload | null };

/** Same-origin SvelteKit proxy in front of the Laravel store API. */
const ENDPOINT = '/api/store';

async function request(user: User, init: RequestInit, endpoint = ENDPOINT): Promise<Response> {
	const token = await user.getIdToken();

	return fetch(endpoint, {
		...init,
		headers: {
			...init.headers,
			accept: 'application/json',
			authorization: `Bearer ${token}`
		}
	});
}

export function normalizeStore(store: StorePayload): StoreProfile {
	return {
		name: store.name ?? '',
		slug: store.slug,
		picture: store.picture ?? null,
		ownerName: store.owner_name ?? '',
		phone: store.phone ?? '',
		city: store.city ?? '',
		description: store.description ?? '',
		email: store.email ?? '',
		is_trusted: store.is_trusted === true,
		points_balance: store.points_balance ?? 0,
		telegram_book_cost: store.telegram_book_cost ?? 25,
		telegram_posts_per_import: store.telegram_posts_per_import ?? 30,
		telegram_max_posts_per_import: store.telegram_max_posts_per_import ?? 50,
		createdAt: store.created_at ?? null
	};
}

/** Reads the store owned by a Firebase user, or `null` when none exists yet. */
export async function fetchStoreProfile(user: User): Promise<StoreProfile | null> {
	const response = await request(user, { method: 'GET' });

	if (response.status === 401) throw codedError('auth/not-signed-in');
	if (!response.ok) throw codedError('store/load-failed');

	const data = (await response.json()) as StoreResponse;
	return data.store ? normalizeStore(data.store) : null;
}

/** Creates the store for a Firebase user. The API rejects a second store with `409`. */
export async function saveStoreProfile(
	user: User,
	input: StoreProfileInput,
	picture: File | null = null
): Promise<StoreProfile> {
	const form = new FormData();
	form.set('name', input.name.trim());
	form.set('owner_name', input.ownerName.trim());
	form.set('phone', input.phone.trim());
	form.set('city', input.city.trim());
	form.set('description', input.description.trim());
	if (picture) form.set('picture', picture);

	const response = await request(user, { method: 'POST', body: form });

	if (response.status === 409) throw codedError('store/exists');
	if (response.status === 401) throw codedError('auth/not-signed-in');
	if (!response.ok) throw codedError('store/save-failed');

	const data = (await response.json()) as StoreResponse;
	if (!data.store) throw codedError('store/save-failed');

	return normalizeStore(data.store);
}

/** Replaces the store picture, or removes it when `picture` is `null`. */
export async function updateStorePicture(user: User, picture: File | null): Promise<StoreProfile> {
	const form = new FormData();
	if (picture) form.set('picture', picture);
	else form.set('remove_picture', '1');

	const response = await request(
		user,
		{ method: 'POST', body: form },
		`${ENDPOINT}/picture`
	);

	if (response.status === 401) throw codedError('auth/not-signed-in');
	if (!response.ok) throw codedError('store/picture-failed');

	const data = (await response.json()) as StoreResponse;
	if (!data.store) throw codedError('store/picture-failed');

	return normalizeStore(data.store);
}
