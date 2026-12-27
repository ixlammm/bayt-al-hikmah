import type { User } from 'firebase/auth';
import { codedError } from '#lib/auth/errors';

export type ImportStatus =
	| 'queued'
	| 'scraping'
	| 'extracting'
	| 'review'
	| 'completed'
	| 'failed'
	| 'cancelled';

export type AuthorCandidate = {
	id: number;
	display_name: string;
	score: number;
};

export type AuthorMatch = {
	name: string;
	status: 'matched' | 'review' | 'unmatched';
	matched: {
		id: number;
		display_name: string;
		confidence: number;
		reason: string | null;
	} | null;
	candidates: AuthorCandidate[];
};

export type SourceMatch = {
	store: string;
	store_identifier: string;
	product_id: string;
	title: string;
	url: string | null;
	image_url: string;
	price: number | null;
	currency: string | null;
	score: number;
	inliers: number;
	good_matches: number;
	inlier_ratio: number;
	correlation: number;
	coverage: number;
	area_fraction: number;
	quality?: number;
	width?: number;
	height?: number;
};

export type ImportCandidate = {
	id: number;
	message_id: number;
	book_index: number;
	message_url: string | null;
	posted_at: string | null;
	source_text: string;
	title: string | null;
	authors: AuthorMatch[];
	verifier: string | null;
	volumes_count: number;
	paper_quality: string | null;
	publisher: string | null;
	price: number | null;
	details: string | null;
	category: { id: number; name: string; slug: string } | null;
	cover: string | null;
	source_match?: SourceMatch | null;
	status: 'extracted' | 'imported' | 'skipped';
	book_id: number | null;
};

export type TelegramImport = {
	id: number;
	channel: string;
	status: ImportStatus;
	requested_limit: number;
	posts_scanned: number;
	books_found: number;
	imported_count: number;
	points_spent: number;
	failed_posts: number;
	limit_reached: boolean;
	error: string | null;
	created_at: string | null;
	started_at: string | null;
	finished_at: string | null;
	candidates?: ImportCandidate[];
};

export type EditableAuthor = {
	name: string;
	author_id: number | null;
	linked_name: string | null;
	status: 'matched' | 'review' | 'unmatched';
};

export type PointsTransaction = {
	id: number;
	points: number;
	reason: string;
	note: string | null;
	created_at: string | null;
};

export type StorePoints = {
	points_balance: number;
	telegram_book_cost: number;
	transactions: PointsTransaction[];
};

export type ImportList = {
	imports: TelegramImport[];
	points_balance: number;
	telegram_book_cost: number;
};

export type ReadyImportNotice = {
	id: number;
	channel: string;
	books_found: number;
};

/** Newest import waiting for the owner's review, if any. */
export function pickReadyImport(imports: TelegramImport[] | undefined): ReadyImportNotice | null {
	const ready = (imports ?? [])
		.filter((item) => item.status === 'review')
		.sort((a, b) => b.id - a.id)[0];

	return ready
		? { id: ready.id, channel: ready.channel, books_found: ready.books_found }
		: null;
}

export type ConfirmBook = {
	id: number;
	title: string;
	category_id: number;
	authors: { name: string; author_id: number | null }[];
	volumes_count: number;
	paper_quality: string | null;
	verifier: string | null;
	publisher: string | null;
	price: number | null;
	details: string | null;
};

const ENDPOINT = '/api/store';

async function authRequest(user: User, path: string, init: RequestInit = {}): Promise<Response> {
	const token = await user.getIdToken();

	return fetch(`${ENDPOINT}${path}`, {
		...init,
		headers: {
			...init.headers,
			accept: 'application/json',
			authorization: `Bearer ${token}`
		}
	});
}

function importError(data: { code?: string }): never {
	switch (data.code) {
		case 'invalid_channel':
			throw codedError('imports/invalid-channel');
		case 'no_points':
			throw codedError('imports/no-points');
		case 'import_running':
			throw codedError('imports/running');
		case 'too_many_imports':
			throw codedError('imports/too-many');
		case 'import_already_read':
			throw codedError('imports/already-read');
		case 'no_store':
			throw codedError('imports/no-store');
		default:
			throw codedError('imports/create-failed');
	}
}

export async function fetchPoints(user: User): Promise<StorePoints> {
	const response = await authRequest(user, '/points');
	if (!response.ok) throw codedError('imports/load-failed');

	return (await response.json()) as StorePoints;
}

/** Author choices with ids for the import review's relink control. */
export async function searchAuthorOptions(
	user: User,
	query: string
): Promise<{ id: number; name: string }[]> {
	const response = await authRequest(user, `/authors?q=${encodeURIComponent(query)}`);
	if (!response.ok) return [];

	const data = (await response.json()) as { authors?: { id: number; name: string }[] };
	return data.authors ?? [];
}

export async function fetchImports(user: User): Promise<ImportList> {
	const response = await authRequest(user, '/imports');
	if (!response.ok) throw codedError('imports/load-failed');

	return (await response.json()) as ImportList;
}

export async function createImport(
	user: User,
	channel: string,
	limit: number
): Promise<{ import: TelegramImport; points_balance: number }> {
	const response = await authRequest(user, '/imports', {
		method: 'POST',
		headers: { 'content-type': 'application/json' },
		body: JSON.stringify({ channel: channel.trim(), limit })
	});

	if (!response.ok) {
		const data = (await response.json().catch(() => ({}))) as { code?: string };
		importError(data);
	}

	return (await response.json()) as { import: TelegramImport; points_balance: number };
}

export async function fetchImport(
	user: User,
	id: string | number
): Promise<{
	import: TelegramImport;
	points_balance: number;
	telegram_book_cost: number;
}> {
	const response = await authRequest(user, `/imports/${id}`);
	if (!response.ok) throw codedError('imports/load-failed');

	return (await response.json()) as {
		import: TelegramImport;
		points_balance: number;
		telegram_book_cost: number;
	};
}

export async function confirmImport(
	user: User,
	id: string | number,
	books: ConfirmBook[]
): Promise<{
	books: { id: number; title: string }[];
	import: TelegramImport;
	points_balance: number;
}> {
	const response = await authRequest(user, `/imports/${id}/confirm`, {
		method: 'POST',
		headers: { 'content-type': 'application/json' },
		body: JSON.stringify({ books })
	});

	if (!response.ok) throw codedError('imports/confirm-failed');

	return (await response.json()) as {
		books: { id: number; title: string }[];
		import: TelegramImport;
		points_balance: number;
	};
}

export async function cancelImport(user: User, id: string | number): Promise<void> {
	const response = await authRequest(user, `/imports/${id}`, { method: 'DELETE' });

	if (!response.ok) {
		const data = (await response.json().catch(() => ({}))) as { code?: string };
		importError(data);
	}
}
