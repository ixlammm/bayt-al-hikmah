import { doc, getDoc, serverTimestamp, setDoc } from 'firebase/firestore';
import { firebaseDb } from '#lib/firebase/client';
import type { StoreProfile, StoreProfileInput } from './types';

const STORES_COLLECTION = 'stores';

/** Reads the store profile owned by a Firebase user, or `null` when none exists yet. */
export async function fetchStoreProfile(uid: string): Promise<StoreProfile | null> {
	const snapshot = await getDoc(doc(firebaseDb(), STORES_COLLECTION, uid));
	if (!snapshot.exists()) return null;

	const data = snapshot.data();
	return {
		name: String(data.name ?? ''),
		ownerName: String(data.ownerName ?? ''),
		phone: String(data.phone ?? ''),
		city: String(data.city ?? ''),
		description: String(data.description ?? ''),
		email: String(data.email ?? ''),
		createdAt: data.createdAt ?? null,
		updatedAt: data.updatedAt ?? null
	};
}

/**
 * Writes the store profile to `stores/{uid}`. `isNew` records the creation time on the first
 * save; later saves merge the editable fields and keep the original timestamp.
 */
export async function saveStoreProfile(
	uid: string,
	email: string,
	input: StoreProfileInput,
	isNew: boolean
): Promise<StoreProfile> {
	const reference = doc(firebaseDb(), STORES_COLLECTION, uid);
	const data = {
		name: input.name.trim(),
		ownerName: input.ownerName.trim(),
		phone: input.phone.trim(),
		city: input.city.trim(),
		description: input.description.trim(),
		email,
		...(isNew ? { createdAt: serverTimestamp() } : {}),
		updatedAt: serverTimestamp()
	};

	await setDoc(reference, data, { merge: true });
	return {
		name: data.name,
		ownerName: data.ownerName,
		phone: data.phone,
		city: data.city,
		description: data.description,
		email
	};
}
