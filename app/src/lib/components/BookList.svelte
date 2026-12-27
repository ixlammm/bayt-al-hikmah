<script lang="ts">
	import BookShelf from '#lib/base/BookShelf.svelte';
	import type { CoverBook } from '#lib/base';
	import type { ListRow } from '#lib/data/home';

	let { list }: { list: ListRow } = $props();

	const books = $derived<CoverBook[]>(list.books.map((book) => ({ ...book, href: '#' })));
</script>

<div class="col-span-1 my-3 flex w-full flex-col lg:col-span-2 lg:my-0">
	<BookShelf
		title={list.title}
		titleHref="#"
		curator={list.curator}
		curatorHref="#"
		curatorIcon={list.curatorIcon}
		viewAllHref="#"
		{books}
	/>
</div>
