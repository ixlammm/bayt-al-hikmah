<script lang="ts">
	import BaseSponsoredCard from '#lib/base/SponsoredCard.svelte';
	import type { SponsoredItem } from '#lib/base';
	import type { SponsoredTitle } from '#lib/data/home';
	import { t } from '#lib/i18n';

	let { item }: { item: SponsoredTitle } = $props();

	const sponsored = $derived<SponsoredItem>({
		...item,
		href: '#',
		ctaLabel: t('sponsored.learnMore'),
		background: item.bg
	});
</script>

<BaseSponsoredCard item={sponsored} />
