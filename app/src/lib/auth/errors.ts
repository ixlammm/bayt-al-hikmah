import type { MessageKey } from '#lib/i18n';

/** Firebase error codes mapped to the locale keys shown to the user. */
const messages: Record<string, MessageKey> = {
	'auth/invalid-email': 'auth.errors.invalidEmail',
	'auth/user-disabled': 'auth.errors.userDisabled',
	'auth/user-not-found': 'auth.errors.userNotFound',
	'auth/wrong-password': 'auth.errors.wrongPassword',
	'auth/invalid-credential': 'auth.errors.invalidCredential',
	'auth/invalid-login-credentials': 'auth.errors.invalidCredential',
	'auth/email-already-in-use': 'auth.errors.emailInUse',
	'auth/weak-password': 'auth.errors.weakPassword',
	'auth/too-many-requests': 'auth.errors.tooManyRequests',
	'auth/popup-closed-by-user': 'auth.errors.popupClosed',
	'auth/cancelled-popup-request': 'auth.errors.popupClosed',
	'auth/popup-blocked': 'auth.errors.popupBlocked',
	'auth/account-exists-with-different-credential': 'auth.errors.accountExists',
	'auth/operation-not-allowed': 'auth.errors.operationNotAllowed',
	'auth/network-request-failed': 'auth.errors.network',
	'auth/requires-recent-login': 'auth.errors.recentLogin',
	'permission-denied': 'auth.errors.permissionDenied',
	'unavailable': 'auth.errors.network',
	'auth/not-signed-in': 'auth.errors.notSignedIn',
	'auth/session-failed': 'auth.errors.sessionFailed',
	'store/load-failed': 'auth.errors.network',
	'store/exists': 'auth.errors.storeExists',
	'store/save-failed': 'auth.errors.storeSaveFailed',
	'store/picture-failed': 'auth.errors.pictureFailed',
	'books/load-failed': 'sellerBooks.errors.loadFailed',
	'books/save-failed': 'sellerBooks.errors.saveFailed',
	'books/delete-failed': 'sellerBooks.errors.deleteFailed',
	'books/no-store': 'sellerBooks.errors.noStore',
	'imports/load-failed': 'imports.errors.loadFailed',
	'imports/create-failed': 'imports.errors.createFailed',
	'imports/confirm-failed': 'imports.errors.confirmFailed',
	'imports/cancel-failed': 'imports.errors.cancelFailed',
	'imports/invalid-channel': 'imports.errors.invalidChannel',
	'imports/no-points': 'imports.errors.noPoints',
	'imports/running': 'imports.errors.running',
	'imports/already-read': 'imports.errors.alreadyRead',
	'imports/too-many': 'imports.errors.tooMany',
	'imports/no-store': 'imports.errors.noStore',
	'orders/load-failed': 'orders.errors.loadFailed',
	'orders/no-store': 'sellerBooks.errors.noStore'
};

function errorCode(error: unknown): string {
	if (typeof error === 'object' && error !== null && 'code' in error) {
		return String((error as { code: unknown }).code);
	}
	return '';
}

/** The locale key describing a thrown Firebase/store error, with a generic fallback. */
export function authErrorMessage(error: unknown): MessageKey {
	return messages[errorCode(error)] ?? 'auth.errors.generic';
}

/** Creates a Firebase-shaped error so callers can throw their own coded failures. */
export function codedError(code: keyof typeof messages): Error & { code: string } {
	return Object.assign(new Error(code), { code });
}
