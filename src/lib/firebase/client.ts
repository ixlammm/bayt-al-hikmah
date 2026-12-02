import { browser } from '$app/env';
import { initializeApp, getApps, type FirebaseApp } from 'firebase/app';
import { getAuth, type Auth } from 'firebase/auth';
import { getFirestore, type Firestore } from 'firebase/firestore';
import { getAnalytics, isSupported } from 'firebase/analytics';
import {
	FIREBASE_API_KEY,
	FIREBASE_APP_ID,
	FIREBASE_AUTH_DOMAIN,
	FIREBASE_MEASUREMENT_ID,
	FIREBASE_MESSAGING_SENDER_ID,
	FIREBASE_PROJECT_ID,
	FIREBASE_STORAGE_BUCKET
} from '$app/env/public';

/** Web app configuration from the Firebase console. These values are public by design. */
export const firebaseConfig = {
	apiKey: FIREBASE_API_KEY,
	authDomain: FIREBASE_AUTH_DOMAIN,
	projectId: FIREBASE_PROJECT_ID,
	storageBucket: FIREBASE_STORAGE_BUCKET,
	messagingSenderId: FIREBASE_MESSAGING_SENDER_ID,
	appId: FIREBASE_APP_ID,
	measurementId: FIREBASE_MEASUREMENT_ID
};

let app: FirebaseApp | undefined;
let auth: Auth | undefined;
let db: Firestore | undefined;

/** The shared Firebase app. Only available in the browser, like the rest of the SDK. */
function firebaseApp(): FirebaseApp {
	if (!browser) {
		throw new Error('Firebase is only initialised in the browser.');
	}

	app ??= getApps()[0] ?? initializeApp(firebaseConfig);
	return app;
}

export function firebaseAuth(): Auth {
	auth ??= getAuth(firebaseApp());
	return auth;
}

export function firebaseDb(): Firestore {
	db ??= getFirestore(firebaseApp());
	return db;
}

/** Enables Google Analytics when the browser supports it. Safe to call more than once. */
export async function initAnalytics() {
	if (!browser || !FIREBASE_MEASUREMENT_ID) return;

	try {
		if (await isSupported()) getAnalytics(firebaseApp());
	} catch {
		// Analytics is optional: private modes and blockers can refuse it.
	}
}
