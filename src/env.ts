import { defineEnvVars } from '@sveltejs/kit/env';

const fallback = (value: string | undefined, fallback: string) => value || fallback;

export const variables = defineEnvVars({
	API_URL: {
		description: 'Base URL of the Laravel backend that serves /api/site and the /admin panel.',
		schema: (value) => (value ? value.replace(/\/$/, '') : 'http://localhost:8000')
	},
	FIREBASE_API_KEY: {
		description: 'Firebase web API key (public).',
		public: true,
		schema: (value) => fallback(value, 'AIzaSyAwBtct-R9xj4lhlxJitVSUkNeSCb0v7IQ')
	},
	FIREBASE_AUTH_DOMAIN: {
		description: 'Firebase Authentication domain (public).',
		public: true,
		schema: (value) => fallback(value, 'ta3alam-dz.firebaseapp.com')
	},
	FIREBASE_PROJECT_ID: {
		description: 'Firebase project id (public).',
		public: true,
		schema: (value) => fallback(value, 'ta3alam-dz')
	},
	FIREBASE_STORAGE_BUCKET: {
		description: 'Firebase Storage bucket (public).',
		public: true,
		schema: (value) => fallback(value, 'ta3alam-dz.firebasestorage.app')
	},
	FIREBASE_MESSAGING_SENDER_ID: {
		description: 'Firebase Cloud Messaging sender id (public).',
		public: true,
		schema: (value) => fallback(value, '588069137598')
	},
	FIREBASE_APP_ID: {
		description: 'Firebase web app id (public).',
		public: true,
		schema: (value) => fallback(value, '1:588069137598:web:32905cb08a18fe897642ef')
	},
	FIREBASE_MEASUREMENT_ID: {
		description: 'Google Analytics measurement id for Firebase Analytics (public, optional).',
		public: true,
		schema: (value) => fallback(value, 'G-4CQ57NSVRK')
	}
});
