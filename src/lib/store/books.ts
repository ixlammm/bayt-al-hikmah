import type { User } from 'firebase/auth';
import { codedError } from '#lib/auth/errors';

export type BookStatus = 'draft' | 'under_review' | 'published';

export type SellerBookCategory = { id: number; name: string; slug: string };

export type SellerBook = {
	id: number;
	title: string;
	category: SellerBookCategory | null;
	authors: string[];
	volumes_count: number;
	quantity: number;
	paper_quality: string | null;
	verifier: string | null;
	publisher: string | null;
	price: number | null;
	details: string | null;
	status: BookStatus;
	review_message: string | null;
	reviewed_at: string | null;
	cover: string | null;
	cover_blur?: string | null;
	images: { id: number; url: string | null }[];
	created_at: string | null;
};

export type SellerCategoryGroup = {
	id: number;
	title: string;
	categories: SellerBookCategory[];
};

export type SellerCategorySection = {
	id: number;
	label: string;
	groups: SellerCategoryGroup[];
	categories: SellerBookCategory[];
};

export type SellerBookMeta = {
	category_sections: SellerCategorySection[];
	paper_qualities: string[];
};

async function authRequest(user: User, path: string, init: RequestInit = {}): Promise<Response> {
	const token = await user.getIdToken();

	return fetch(path, {
		...init,
		headers: {
			...init.headers,
			accept: 'application/json',
			authorization: `Bearer ${token}`
		}
	});
}

/** The last book list per account, so a revisit renders it before the API answers. */
const booksByUser = new Map<string, SellerBook[]>();

export function cachedBooks(uid: string): SellerBook[] | null {
	return booksByUser.get(uid) ?? null;
}

export function rememberBooks(uid: string, books: SellerBook[]): SellerBook[] {
	booksByUser.set(uid, books);
	return books;
}

/** Reads the store's books; the in-page list keeps the last result for instant revisits. */
export async function fetchBooks(user: User): Promise<SellerBook[]> {
	const response = await authRequest(user, '/api/store/books');
	if (!response.ok) throw codedError('books/load-failed');

	const data = (await response.json()) as { books?: SellerBook[] };
	return rememberBooks(user.uid, data.books ?? []);
}

export async function fetchBookMeta(user: User): Promise<SellerBookMeta> {
	const response = await authRequest(user, '/api/store/books/meta');
	if (!response.ok) throw codedError('books/load-failed');

	return (await response.json()) as SellerBookMeta;
}

/** Author names matching the query, for the book form's picker. */
export async function searchAuthors(user: User, query: string): Promise<string[]> {
	const response = await authRequest(user, `/api/store/authors?q=${encodeURIComponent(query)}`);
	if (!response.ok) return [];

	const data = (await response.json()) as { authors?: { id: number; name: string }[] };
	return (data.authors ?? []).map((author) => author.name);
}

export async function fetchBook(user: User, id: string | number): Promise<SellerBook> {
	const response = await authRequest(user, `/api/store/books/${id}`);
	if (!response.ok) throw codedError('books/load-failed');

	const data = (await response.json()) as { book?: SellerBook };
	if (!data.book) throw codedError('books/load-failed');

	return data.book;
}

async function saveBook(user: User, id: number | null, form: FormData): Promise<SellerBook> {
	if (id !== null) form.set('_method', 'PUT');

	const response = await authRequest(user, id === null ? '/api/store/books' : `/api/store/books/${id}`, {
		method: 'POST',
		body: form
	});

	if (response.status === 403) throw codedError('books/no-store');
	if (!response.ok) throw codedError('books/save-failed');

	const data = (await response.json()) as { book?: SellerBook };
	if (!data.book) throw codedError('books/save-failed');

	return data.book;
}

export function createBook(user: User, form: FormData): Promise<SellerBook> {
	return saveBook(user, null, form);
}

export function updateBook(user: User, id: number, form: FormData): Promise<SellerBook> {
	return saveBook(user, id, form);
}

/** Switches a book between a private draft and publishing (which may need review). */
export async function updateBookStatus(
	user: User,
	id: number,
	status: 'draft' | 'published'
): Promise<SellerBook> {
	const response = await authRequest(user, `/api/store/books/${id}/status`, {
		method: 'POST',
		headers: { 'content-type': 'application/json' },
		body: JSON.stringify({ status })
	});

	if (response.status === 403) throw codedError('books/no-store');
	if (!response.ok) throw codedError('books/save-failed');

	const data = (await response.json()) as { book?: SellerBook };
	if (!data.book) throw codedError('books/save-failed');

	return data.book;
}

export async function deleteBook(user: User, id: number): Promise<void> {
	const response = await authRequest(user, `/api/store/books/${id}`, { method: 'DELETE' });

	if (!response.ok) throw codedError('books/delete-failed');
}
