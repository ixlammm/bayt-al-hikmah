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
	email: string;
	is_trusted: boolean;
	createdAt?: string | null;
};
