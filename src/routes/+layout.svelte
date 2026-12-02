<script lang="ts">
	import { onMount } from 'svelte';
	import '../app.css';
	import type { LayoutData } from './$types';
	import TopHat from '#lib/components/TopHat.svelte';
	import Header from '#lib/components/Header.svelte';
	import { watchSession } from '#lib/auth/session.svelte';

	let { data, children }: { data: LayoutData; children: import('svelte').Snippet } = $props();

	onMount(() => {
		watchSession();
		// Analytics is optional and heavy: load it after the page is interactive.
		void import('#lib/firebase/client').then((client) => client.initAnalytics());
	});
</script>

<TopHat messages={data.site.topBar} />
<Header navItems={data.site.nav} />

{@render children()}
