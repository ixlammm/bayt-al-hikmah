import { API_URL, INTERNAL_API_SECRET } from '$app/env/private';
import { normalizeStore, type StorePayload } from '#lib/auth/store-profile';
import type { ServerSessionUser, StoreProfile } from '#lib/auth/types';
import type { SellerBook, SellerBookMeta } from '#lib/store/books';
import type { ImportList, TelegramImport } from '#lib/store/imports';
import type { SellerOrder } from '#lib/store/orders';

export class StoreApiError extends Error {
	constructor(
		readonly status: number,
		message = `Store API request failed with status ${status}.`
	) {
		super(message);
		this.name = 'StoreApiError';
	}
}

/** Calls the Laravel store API as the signed-in seller, from the SvelteKit server. */
export function storeApi(
	user: ServerSessionUser,
	path: string,
	init: RequestInit = {}
): Promise<Response> {
	const headers = new Headers(init.headers);
	headers.set('accept', 'application/json');
	headers.set('x-bayt-al-hikmah-internal-secret', INTERNAL_API_SECRET);
	headers.set('x-bayt-al-hikmah-uid', user.uid);
	if (user.email) headers.set('x-bayt-al-hikmah-email', user.email);

	return fetch(`${API_URL}/api/store${path}`, {
		...init,
		headers,
		signal: init.signal ?? AbortSignal.timeout(10_000)
	});
}

async function getJson<T>(user: ServerSessionUser, path: string): Promise<T> {
	const response = await storeApi(user, path);
	if (!response.ok) throw new StoreApiError(response.status);
	return (await response.json()) as T;
}

export async function serverFetchStore(user: ServerSessionUser): Promise<StoreProfile | null> {
	const data = await getJson<{ store?: StorePayload | null }>(user, '');
	return data.store ? normalizeStore(data.store) : null;
}

export async function serverFetchOrders(user: ServerSessionUser): Promise<SellerOrder[]> {
	const data = await getJson<{ orders?: SellerOrder[] }>(user, '/orders');
	return data.orders ?? [];
}

export async function serverFetchBooks(user: ServerSessionUser): Promise<SellerBook[]> {
	const data = await getJson<{ books?: SellerBook[] }>(user, '/books');
	return data.books ?? [];
}

export async function serverFetchBookMeta(user: ServerSessionUser): Promise<SellerBookMeta> {
	return getJson<SellerBookMeta>(user, '/books/meta');
}

export async function serverFetchBook(user: ServerSessionUser, id: string | number): Promise<SellerBook> {
	const data = await getJson<{ book?: SellerBook }>(user, `/books/${id}`);
	if (!data.book) throw new StoreApiError(404);
	return data.book;
}

export async function serverFetchImports(user: ServerSessionUser): Promise<ImportList> {
	return getJson<ImportList>(user, '/imports');
}

export type ServerImportDetail = {
	import: TelegramImport;
	points_balance: number;
	telegram_book_cost: number;
};

export async function serverFetchImport(
	user: ServerSessionUser,
	id: string | number
): Promise<ServerImportDetail> {
	return getJson<ServerImportDetail>(user, `/imports/${id}`);
}
