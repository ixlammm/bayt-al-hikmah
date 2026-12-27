import tailwindcss from '@tailwindcss/vite';
import adapter from '@sveltejs/adapter-node';
import { sveltekit } from '@sveltejs/kit/vite';
import { defineConfig } from 'vite';

export default defineConfig({
	server: {
		// Keep the dev server on 5173 when it restarts: `tailscale serve` holds the
		// wildcard address on the same port, which otherwise makes Vite fall back.
		strictPort: true,
		// Allow access through this machine's Tailscale name (`bun run dev:tailscale`)
		// and the Cloudflare dev route (bayt-al-hikmah.cronnest.com).
		allowedHosts: ['harpoon', '.ts.net', 'bayt-al-hikmah.cronnest.com']
	},
	plugins: [
		tailwindcss(),
		sveltekit({
			compilerOptions: {
				// Force runes mode for the project, except for libraries. Can be removed in svelte 6.
				runes: ({ filename }) =>
					filename.split(/[/\\]/).includes('node_modules') ? undefined : true,
				// Placeholder links are intentional in this frontend-only clone.
				warningFilter: (warning) =>
					!(warning.code === 'a11y_invalid_attribute' && warning.message.includes("'#'"))
			},

			// Node build for production. Dev runs through `bun run dev`.
			adapter: adapter()
		})
	]
});
