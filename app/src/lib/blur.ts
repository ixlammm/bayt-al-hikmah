/** Inline style that paints a tiny blur preview behind a loading cover image. */
export function blurStyle(blur?: string | null): string | undefined {
	if (!blur) return undefined;
	return `background-image:url("${blur}");background-size:cover;background-position:center;`;
}
