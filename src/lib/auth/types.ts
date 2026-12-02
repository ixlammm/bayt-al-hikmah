import type { Timestamp } from 'firebase/firestore';

/** The store details an owner fills in when they register. */
export type StoreProfileInput = {
	name: string;
	ownerName: string;
	phone: string;
	city: string;
	description: string;
};

/** A store document in the `stores` Firestore collection, keyed by the owner's auth uid. */
export type StoreProfile = StoreProfileInput & {
	email: string;
	createdAt?: Timestamp | null;
	updatedAt?: Timestamp | null;
};
