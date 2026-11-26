import { defineConfig } from 'vite';
import { svelte } from '@sveltejs/vite-plugin-svelte';

export default defineConfig({
	base: '/build/',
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
