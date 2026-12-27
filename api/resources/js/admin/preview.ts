function escapeHtml(value: string): string {
	return value
		.replaceAll('&', '&amp;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;')
		.replaceAll('"', '&quot;');
}

function safeHref(href: string): string | null {
	const value = href.trim();
	const escaped = escapeHtml(value).replaceAll('"', '%22');

	if (/^(https?:\/\/|mailto:|\/|#)/i.test(value)) {
		return escaped;
	}

	return null;
}

/**
 * A small inline renderer for the live preview. The saved HTML is produced by
 * the server (CommonMark + the allowlist); this only needs bold, italic and
 * links, and always escapes the source first.
 */
export function inlinePreview(markdown: string): string {
	let html = escapeHtml(markdown);

	html = html
		.replace(/\r?\n+/g, ' ')
		.replace(/^#{1,6}\s+/g, '')
		.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
		.replace(/(^|[^*])\*([^*]+)\*(?!\*)/g, '$1<em>$2</em>')
		.replace(/`([^`]+)`/g, '<code>$1</code>')
		.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (_match, label: string, href: string) => {
			const target = safeHref(href);
			return target ? `<a href="${target}">${label}</a>` : label;
		});

	return html.trim();
}

/** Plain text for compact list rows. */
export function plainPreview(markdown: string): string {
	const text = markdown
		.replace(/!\[[^\]]*\]\([^)]*\)/g, '')
		.replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
		.replace(/[*_`~#>]/g, '')
		.replace(/\s+/g, ' ')
		.trim();

	return text === '' ? '' : text;
}
