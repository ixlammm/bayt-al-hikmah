import { defineConfig } from 'vite';
import { svelte } from '@sveltejs/vite-plugin-svelte';

export default defineConfig({
	base: '/build/',
	// public/ is served by Laravel directly; copying it into public/build would only
	// duplicate shell assets (and choke on the dangling public/storage symlink).
	publicDir: false,
	plugins: [svelte()],
	build: {
		manifest: 'manifest.json',
		outDir: 'public/build',
		emptyOutDir: true,
		rollupOptions: {
			input: 'resources/js/admin/main.ts'
		}
	}
});
