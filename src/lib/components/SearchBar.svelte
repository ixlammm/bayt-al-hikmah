<script lang="ts">
	import SearchField from '#lib/base/SearchField.svelte';
	import { t } from '#lib/i18n';

	let { mobile = false }: { mobile?: boolean } = $props();
</script>

<SearchField
	size={mobile ? 'sm' : 'lg'}
	placeholder={t('search.placeholder')}
	label={t('search.label')}
	submitLabel={t('search.submit')}
	action="/"
	class={mobile ? '' : 'max-w-[500px]'}
/>
