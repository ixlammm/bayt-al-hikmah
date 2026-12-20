/** Shapes returned by `GET /api/categories/{slug}` on the Laravel backend. */
export type CategorySummary = {
	name: string;
	slug: string;
	description: string | null;
	books_count: number;
};

export type CategoryBookLibrary = {
	name: string;
	slug: string;
	picture: string | null;
	is_verified: boolean;
	is_partner: boolean;
	has_physical_location: boolean;
};

export type BookIndexNode = {
	title: string;
	children: BookIndexNode[];
};

export type CategoryBook = {
	id: number;
	title: string;
	volumes_count: number;
	paper_quality: string | null;
	verifier: string | null;
	publisher: string | null;
	price: number | null;
	details: string | null;
	details_html: string;
	index: BookIndexNode[];
	cover: string | null;
	images: string[];
	authors: string[];
	categories: { name: string; slug: string }[];
	library: CategoryBookLibrary | null;
};

export type CategoryPage = {
	category: CategorySummary;
	books: CategoryBook[];
	meta: {
		current_page: number;
		last_page: number;
		per_page: number;
		total: number;
	};
};
