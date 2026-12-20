<script lang="ts">
	import { page } from '$app/state';
	import SearchField from '#lib/base/SearchField.svelte';
	import { t } from '#lib/i18n';

	let { mobile = false }: { mobile?: boolean } = $props();
	let query = $state('');

	$effect(() => {
		query = page.url.pathname === '/search' ? (page.url.searchParams.get('q') ?? '') : '';
	});
</script>

<SearchField
	size={mobile ? 'sm' : 'lg'}
	bind:value={query}
	name="q"
	action="/search"
	placeholder={t('search.placeholder')}
	label={t('search.label')}
	submitLabel={t('search.submit')}
	class={mobile ? '' : 'max-w-[500px]'}
/>
