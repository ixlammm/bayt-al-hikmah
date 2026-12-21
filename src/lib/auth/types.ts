/** The verified seller identity carried by the server session cookie. */
export type ServerSessionUser = {
	uid: string;
	email: string;
	displayName: string;
};

/** The store details an owner fills in when they register. */
export type StoreProfileInput = {
	name: string;
	ownerName: string;
	phone: string;
	city: string;
	description: string;
};

/** A `libraries` row owned by the signed-in Firebase account, as returned by the API. */
export type StoreProfile = StoreProfileInput & {
	slug?: string;
	picture: string | null;
	email: string;
	is_trusted: boolean;
	points_balance: number;
	telegram_book_cost: number;
	telegram_posts_per_import: number;
	telegram_max_posts_per_import: number;
	createdAt?: string | null;
};
