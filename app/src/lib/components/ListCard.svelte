<script lang="ts">
	import BaseListCard from '#lib/base/ListCard.svelte';
	import type { ListSummary } from '#lib/base';
	import type { ListRow } from '#lib/data/home';

	let { list }: { list: ListRow } = $props();

	const summary = $derived<ListSummary>({
		...list,
		href: '#',
		curatorHref: '#',
		books: list.books.map((book) => ({ ...book, href: '#' }))
	});
</script>

<BaseListCard list={summary} />
