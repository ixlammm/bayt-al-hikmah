/** A compact book record shared by the book cards, shelves and grids. */
export type BookSummary = {
	title: string;
	subtitle?: string;
	authors?: string;
	format?: string;
	price: string;
	compareAtPrice?: string;
	image: string;
	blur?: string | null;
	href: string;
	/** Optional flag rendered on the cover, e.g. a sale or pre-order marker. */
	badge?: string;
	status?: 'in-stock' | 'preorder' | 'backorder';
};

/** The smallest book shape needed to render a cover. */
export type CoverBook = {
	title: string;
	image: string;
	blur?: string | null;
	href: string;
};

export type ListSummary = {
	title: string;
	href: string;
	curator: string;
	curatorHref?: string;
	curatorIcon?: string;
	count: number;
	books: CoverBook[];
};

export type SponsoredItem = {
	title: string;
	heading: string;
	body: string;
	image: string;
	blur?: string | null;
	href: string;
	ctaLabel: string;
	background?: string;
};

export type FilterOption = {
	label: string;
	value: string;
	count?: number;
};

export type TrustFeature = {
	text: string;
	icon?: string;
};

export type DetailRow = {
	label: string;
	value: string;
};

export type BreadcrumbItem = {
	label: string;
	href?: string;
};

export type PaginationItem = number | 'ellipsis';
