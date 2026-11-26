<script lang="ts">
	import '../app.css';
	import type { LayoutData } from './$types';
	import TopHat from '#lib/components/TopHat.svelte';
	import Header from '#lib/components/Header.svelte';

	let { data, children }: { data: LayoutData; children: import('svelte').Snippet } = $props();
</script>

<TopHat messages={data.site.topBar} />
<Header navItems={data.site.nav} />

{@render children()}
