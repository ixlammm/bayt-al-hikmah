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
	physical_location?: string | null;
};

export type BookIndexNode = {
	title: string;
	children: BookIndexNode[];
};

export type CategoryBook = {
	id: number;
	title: string;
	volumes_count: number;
	quantity: number;
	paper_quality: string | null;
	verifier: string | null;
	publisher: string | null;
	price: number | null;
	details: string | null;
	details_html: string;
	index: BookIndexNode[];
	cover: string | null;
	cover_blur?: string | null;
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

export type PageMeta = {
	current_page: number;
	last_page: number;
	per_page: number;
	total: number;
};

export type LibrarySummary = {
	id: number;
	name: string;
	slug: string;
	description: string | null;
	picture: string | null;
	banner: string | null;
	has_physical_location: boolean;
	physical_location: string | null;
	is_verified: boolean;
	is_partner: boolean;
	books_count: number;
};

export type LibraryLink = {
	url: string;
	platform: string | null;
	label: string | null;
};

export type LibraryDetail = LibrarySummary & {
	phone: string | null;
	email: string | null;
	show_contact_details: boolean;
	links: LibraryLink[];
};

export type LibraryPage = {
	library: LibraryDetail;
	books: CategoryBook[];
	meta: PageMeta;
};

export type LibraryListPage = {
	libraries: LibrarySummary[];
	meta: PageMeta;
};

export type SearchSuggestion = {
	id: number;
	title: string;
	cover: string | null;
	cover_blur?: string | null;
	authors: string[];
	library: { name: string; slug: string } | null;
};

export type SearchResults = {
	query: string;
	books: CategoryBook[];
	libraries: LibrarySummary[];
	categories: { name: string; slug: string; description: string | null }[];
	meta: { books_total: number; libraries_total: number; categories_total: number };
};

export type ShelfSuggestion = CategoryBook & {
	shelf?: { name: string; slug: string } | null;
};

export type HomeShelf = {
	category: CategorySummary;
	books: CategoryBook[];
	suggestions?: ShelfSuggestion[];
};

export type HeroSlideBook = {
	id: number;
	title: string;
	image: string | null;
	image_blur?: string | null;
	color: string | null;
	rotation: number | null;
	href: string;
	library: { name: string; slug: string } | null;
};

export type HeroSlideData = {
	id: number;
	theme: 'sage' | 'festive' | 'winter';
	eyebrow: string | null;
	title: string;
	subtitle: string | null;
	note: string | null;
	cta: string | null;
	href: string;
	books: HeroSlideBook[];
};

export type HomePage = {
	hero: HeroSlideData[] | null;
	books: CategoryBook[];
	shelves: HomeShelf[];
};
