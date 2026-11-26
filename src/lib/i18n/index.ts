import { content, ui } from './locales/ar';

export { content };

export const locale = 'ar' as const;
export const dir = 'rtl' as const;

type Leaves<T> = {
	[K in keyof T & string]: T[K] extends string ? K : `${K}.${Leaves<T[K]>}`;
}[keyof T & string];

/** Every dot-separated path to a string in the active dictionary, e.g. `'header.signIn'`. */
export type MessageKey = Leaves<typeof ui>;

export type MessageParams = Record<string, string | number>;

/** Replaces `{name}` placeholders in a message with the matching param. */
export function format(template: string, params: MessageParams = {}): string {
	return template.replace(/\{(\w+)\}/g, (match, key: string) =>
		key in params ? String(params[key]) : match
	);
}

function lookup(path: string): string | undefined {
	const value = path
		.split('.')
		.reduce<unknown>((node, part) => (node as Record<string, unknown> | undefined)?.[part], ui);
	return typeof value === 'string' ? value : undefined;
}

/**
 * Translates a UI key, interpolating `{placeholders}` when params are given.
 * Unknown keys return the key itself so a missing message is visible, not silent.
 */
export function t(key: MessageKey, params?: MessageParams): string {
	const message = lookup(key);
	if (message === undefined) return key;
	return params ? format(message, params) : message;
}
