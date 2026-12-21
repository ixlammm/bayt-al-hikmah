import { browser } from '$app/env';
import type { User } from 'firebase/auth';
import { codedError } from './errors';
import { SESSION_HINT_COOKIE, type SessionHint } from './session-hint';
import type { StoreProfile, StoreProfileInput } from './types';

let currentUser = $state<User | null>(null);
let currentStore = $state<StoreProfile | null>(null);
let ready = $state(false);
let watching = false;

/** Last rendered name from the hint cookie, shown until Firebase resolves. */
let hintSignedIn = $state(false);
let hintName = $state('');
let writtenHint = '';

/** The store just written by this tab, so an older profile read cannot clobber it. */
let savedLocally: { uid: string; store: StoreProfile } | null = null;

/** Reactive sign-in state shared by the header, the auth pages and the account page. */
export const session = {
	get user(): User | null {
		return currentUser;
	},
	get store(): StoreProfile | null {
		return currentStore;
	},
	/** True once Firebase has reported the persisted session (or the lack of one). */
	get ready(): boolean {
		return ready;
	},
	get signedIn(): boolean {
		return currentUser !== null || (!ready && hintSignedIn);
	},
	get displayName(): string {
		return (
			currentStore?.name ||
			(ready ? '' : hintName) ||
			currentUser?.displayName ||
			currentUser?.email ||
			''
		);
	}
};

function writeHintCookie(hint: SessionHint | null) {
	const serialized = hint ? JSON.stringify(hint) : '';
	if (serialized === writtenHint) return;
	writtenHint = serialized;

	if (!browser) return;

	const secure = location.protocol === 'https:' ? '; Secure' : '';
	document.cookie = hint
		? `${SESSION_HINT_COOKIE}=${encodeURIComponent(serialized)}; Path=/; Max-Age=2592000; SameSite=Lax${secure}`
		: `${SESSION_HINT_COOKIE}=; Path=/; Max-Age=0; SameSite=Lax${secure}`;
}

/** Mirrors the resolved account/store name into the hint cookie for the next page load. */
function syncHint() {
	if (!currentUser) {
		if (browser) {
			hintSignedIn = false;
			hintName = '';
		}
		writeHintCookie(null);
		return;
	}

	const name = currentStore?.name || currentUser.displayName || currentUser.email || '';
	writeHintCookie(name ? { signedIn: true, name } : null);
}

/** Seeds the client state from the cookie the server rendered with, before hydration. */
export function hydrateSession(hint: SessionHint | null) {
	if (!browser || ready || currentUser || !hint) return;

	hintSignedIn = true;
	hintName = hint.name;
	writtenHint = JSON.stringify(hint);
}

// Firebase is imported lazily so the first paint does not wait for the auth SDK bundle.
async function authSdk() {
	const [sdk, client] = await Promise.all([
		import('firebase/auth'),
		import('#lib/firebase/client')
	]);
	return { sdk, auth: client.firebaseAuth() };
}

let storeRequest: { uid: string; promise: Promise<StoreProfile | null> } | null = null;

async function loadStore(user: User): Promise<StoreProfile | null> {
	const uid = user.uid;

	// A token refresh fires onAuthStateChanged again. Reuse the request in flight
	// instead of starting a second one, and keep the store that is already shown.
	if (storeRequest?.uid === uid) return storeRequest.promise;

	const request = (async () => {
		try {
			const { fetchStoreProfile } = await import('./store-profile');
			const fetched = await fetchStoreProfile(user);
			if (currentUser?.uid !== uid) return currentStore;
			currentStore = fetched ?? (savedLocally?.uid === uid ? savedLocally.store : null);
			return currentStore;
		} catch {
			// The store API being down must not block signing in, and a refresh that
			// fails must keep the store data the account pages are already showing.
			return currentStore;
		}
	})();

	storeRequest = { uid, promise: request };

	try {
		return await request;
	} finally {
		if (storeRequest?.promise === request) storeRequest = null;
	}
}

async function persistStore(
	user: User,
	input: StoreProfileInput,
	picture: File | null = null
): Promise<StoreProfile> {
	try {
		const { saveStoreProfile } = await import('./store-profile');
		return await saveStoreProfile(user, input, picture);
	} catch (error) {
		if (typeof error === 'object' && error !== null && 'code' in error) throw error;
		throw codedError('store/save-failed');
	}
}

/** Starts the Firebase session listener once, on the client. */
export function watchSession() {
	if (!browser || watching) return;
	watching = true;

	// Sandboxed previews and blocked storage can delay the persisted session indefinitely;
	// show the signed-out state rather than a spinner that never ends.
	const fallback = setTimeout(() => (ready = true), 4000);

	void (async () => {
		const { sdk, auth } = await authSdk();
		sdk.onAuthStateChanged(auth, async (user) => {
			clearTimeout(fallback);

			if (savedLocally && savedLocally.uid !== user?.uid) savedLocally = null;

			// Token refresh and a repeated sign-in report the same account. Keep the
			// loaded store in that case so account pages do not flash back to "loading"
			// (or bounce through the registration page) on every auth event.
			if (currentUser?.uid !== user?.uid) currentStore = null;
			currentUser = user;

			if (user) {
				await loadStore(user);
			}

			ready = true;
			syncHint();
		});
	})().catch(() => {
		// Bad configuration or a blocked SDK must not leave the account page loading forever.
		clearTimeout(fallback);
		ready = true;
		syncHint();
	});
}

export async function signInWithEmail(email: string, password: string) {
	const { sdk, auth } = await authSdk();
	const credential = await sdk.signInWithEmailAndPassword(auth, email.trim(), password);
	currentUser = credential.user;
	ready = true;
	await loadStore(credential.user);
	syncHint();
}

export async function signInWithGoogle() {
	const { sdk, auth } = await authSdk();
	const provider = new sdk.GoogleAuthProvider();
	provider.setCustomParameters({ prompt: 'select_account' });

	const credential = await sdk.signInWithPopup(auth, provider);
	currentUser = credential.user;
	ready = true;
	await loadStore(credential.user);
	syncHint();
}

export async function sendResetEmail(email: string) {
	const { sdk, auth } = await authSdk();
	await sdk.sendPasswordResetEmail(auth, email.trim());
}

/** Creates the account and its store profile in one step (email/password registration). */
export async function registerStore(
	email: string,
	password: string,
	input: StoreProfileInput,
	picture: File | null = null
): Promise<StoreProfile> {
	const { sdk, auth } = await authSdk();
	const credential = await sdk.createUserWithEmailAndPassword(auth, email.trim(), password);

	await sdk.updateProfile(credential.user, { displayName: input.ownerName.trim() });
	const store = await persistStore(credential.user, input, picture);

	savedLocally = { uid: credential.user.uid, store };
	currentUser = credential.user;
	currentStore = store;
	ready = true;
	syncHint();
	return store;
}

/**
 * Registration with Google: the store details typed on the form are written once the popup
 * returns. An account that already owns a store is sent back to the login page instead.
 */
export async function registerStoreWithGoogle(
	input: StoreProfileInput,
	picture: File | null = null
): Promise<StoreProfile> {
	const { sdk, auth } = await authSdk();
	const provider = new sdk.GoogleAuthProvider();
	provider.setCustomParameters({ prompt: 'select_account' });

	const credential = await sdk.signInWithPopup(auth, provider);
	const user = credential.user;

	const { fetchStoreProfile } = await import('./store-profile');
	const existing = await fetchStoreProfile(user).catch(() => null);
	if (existing) throw codedError('store/exists');

	await sdk.updateProfile(user, { displayName: input.ownerName.trim() });
	const store = await persistStore(user, input, picture);

	savedLocally = { uid: user.uid, store };
	currentUser = user;
	currentStore = store;
	ready = true;
	syncHint();
	return store;
}

/** Adds the store profile to an account that signed in with Google but has none yet. */
export async function completeStoreProfile(
	input: StoreProfileInput,
	picture: File | null = null
): Promise<StoreProfile> {
	const user = currentUser;
	if (!user) throw codedError('auth/not-signed-in');

	const store = await persistStore(user, input, picture);
	savedLocally = { uid: user.uid, store };
	currentStore = store;
	syncHint();
	return store;
}

/** Replaces or removes the store's picture from the account page. */
export async function changeStorePicture(picture: File | null): Promise<StoreProfile> {
	const user = currentUser;
	if (!user) throw codedError('auth/not-signed-in');

	const { updateStorePicture } = await import('./store-profile');
	const store = await updateStorePicture(user, picture);
	savedLocally = { uid: user.uid, store };
	currentStore = store;
	syncHint();
	return store;
}

/** Re-reads the store profile after points or books change in another screen. */
export async function refreshStore(): Promise<StoreProfile | null> {
	const user = currentUser;
	if (!user) return null;

	const store = await loadStore(user);
	currentStore = store;
	syncHint();
	return store;
}

export async function signOut() {
	const { sdk, auth } = await authSdk();
	await sdk.signOut(auth);
	savedLocally = null;
	currentUser = null;
	currentStore = null;
	ready = true;
	syncHint();
}
