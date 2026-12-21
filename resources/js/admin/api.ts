import { t } from './i18n';

export class ApiError extends Error {
	errors: Record<string, string[]>;

	constructor(message: string, errors: Record<string, string[]> = {}) {
		super(message);
		this.name = 'ApiError';
		this.errors = errors;
	}

	/** The first validation message, for a compact alert. */
	get first(): string {
		const first = Object.values(this.errors)[0];

		return first?.[0] ?? this.message;
	}
}

function csrfToken(): string {
	return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/**
 * Laravel builds absolute URLs with the scheme it sees behind the proxy, which
 * can be http while the page is served over https. Keep same-host requests
 * relative so the browser uses the page's own protocol and never blocks them
 * as mixed content.
 */
function resolveUrl(url: string): string {
	if (!url) return url;

	try {
		const resolved = new URL(url, window.location.href);

		if (resolved.host !== window.location.host) return url;

		return resolved.pathname + resolved.search + resolved.hash;
	} catch {
		return url;
	}
}

async function send<T>(response: Response): Promise<T> {
	if (response.status === 401 || response.status === 419) {
		throw new ApiError(t('common.sessionExpired'));
	}

	const data = await response.json().catch(() => null);

	if (!response.ok) {
		throw new ApiError(data?.message ?? t('common.requestFailed'), data?.errors ?? {});
	}

	return data as T;
}

async function request<T>(method: string, url: string, body?: unknown): Promise<T> {
	const response = await fetch(resolveUrl(url), {
		method,
		credentials: 'same-origin',
		headers: {
			Accept: 'application/json',
			'Content-Type': 'application/json',
			'X-CSRF-TOKEN': csrfToken(),
			'X-Requested-With': 'XMLHttpRequest'
		},
		body: body === undefined ? undefined : JSON.stringify(body)
	});

	return send<T>(response);
}

export const apiGet = <T>(url: string) => request<T>('GET', url);
export const apiPut = <T>(url: string, body: unknown) => request<T>('PUT', url, body);
export const apiDelete = <T>(url: string, body: unknown) => request<T>('DELETE', url, body);

export async function apiUpload<T>(url: string, form: FormData): Promise<T> {
	const response = await fetch(resolveUrl(url), {
		method: 'POST',
		credentials: 'same-origin',
		headers: {
			Accept: 'application/json',
			'X-CSRF-TOKEN': csrfToken(),
			'X-Requested-With': 'XMLHttpRequest'
		},
		body: form
	});

	return send<T>(response);
}
