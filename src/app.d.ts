// See https://svelte.dev/docs/kit/types#app.d.ts
// for information about these interfaces
declare global {
	namespace App {
		// interface Error {}
		interface Locals {
			/** Set by the security handle when a page must solve the bot challenge in the background. */
			appsecChallenge?: boolean;
			/** The seller identity carried by the signed session cookie. */
			user?: import('$lib/auth/types').ServerSessionUser | null;
		}
		// interface PageData {}
		// interface PageState {}
		// interface Platform {}
	}
}

export {};
