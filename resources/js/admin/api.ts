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

async function request<T>(method: string, url: string, body?: unknown): Promise<T> {
	const response = await fetch(url, {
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

	if (response.status === 401 || response.status === 419) {
		throw new ApiError(t('common.sessionExpired'));
	}

	const data = await response.json().catch(() => null);

	if (!response.ok) {
		throw new ApiError(data?.message ?? t('common.requestFailed'), data?.errors ?? {});
	}

	return data as T;
}

export const apiGet = <T>(url: string) => request<T>('GET', url);
export const apiPut = <T>(url: string, body: unknown) => request<T>('PUT', url, body);
