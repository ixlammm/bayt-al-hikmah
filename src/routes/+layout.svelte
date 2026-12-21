<script lang="ts">
	import { onMount, untrack } from 'svelte';
	import '../app.css';
	import type { LayoutData } from './$types';
	import { t } from '#lib/i18n';
	import TopHat from '#lib/components/TopHat.svelte';
	import Header from '#lib/components/Header.svelte';
	import { hydrateServerSession, hydrateSession, watchSession } from '#lib/auth/session.svelte';

	let { data, children }: { data: LayoutData; children: import('svelte').Snippet } = $props();

	untrack(() => {
		hydrateSession(data.sessionHint);
		hydrateServerSession(data.serverUser, data.store);
	});

	onMount(() => {
		watchSession();
		// Analytics is optional and heavy: load it after the page is interactive.
		void import('#lib/firebase/client').then((client) => client.initAnalytics());
	});
</script>

<TopHat messages={data.site?.topBar ?? []} />
<Header navItems={data.site?.nav ?? []} sessionHint={data.sessionHint} />

{#if data.needsChallenge}
	<iframe
		src="/__crowdsec/check"
		title={t('brand')}
		aria-hidden="true"
		tabindex="-1"
		style="position:fixed;bottom:0;inset-inline-start:0;width:1px;height:1px;opacity:0;pointer-events:none;border:0;z-index:-1"
	></iframe>
{/if}

{@render children()}
