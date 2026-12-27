<script lang="ts">
	import BookCover from './BookCover.svelte';
	import SectionHeader from './SectionHeader.svelte';
	import { cn } from './utils';
	import { t } from '#lib/i18n';
	import type { CoverBook } from './types';

	let {
		books,
		title,
		titleHref,
		curator,
		curatorHref,
		curatorIcon,
		viewAllHref,
		viewAllLabel,
		class: className
	}: {
		books: CoverBook[];
		title: string;
		titleHref?: string;
		curator?: string;
		curatorHref?: string;
		curatorIcon?: string;
		viewAllHref?: string;
		viewAllLabel?: string;
		class?: string;
	} = $props();

	let scroller = $state<HTMLDivElement | null>(null);

	function scrollPhysical(direction: number) {
		scroller?.scrollBy({
			left: direction * Math.max(300, scroller.clientWidth * 0.8),
			behavior: 'smooth'
		});
	}

	const label = $derived(t('base.viewAll', { count: books.length }));
</script>

<section class={cn('flex w-full flex-col', className)}>
	<SectionHeader
		{title}
		{titleHref}
		{curator}
		{curatorHref}
		{curatorIcon}
		{viewAllHref}
		viewAllLabel={viewAllLabel ?? label}
		onPrev={() => scrollPhysical(1)}
		onNext={() => scrollPhysical(-1)}
	/>

	<div class="relative flex w-full items-center">
		<div
			bind:this={scroller}
			class="no-scrollbar flex w-full items-center gap-x-2 overflow-x-auto scroll-smooth py-3"
		>
			{#each books as book}
				<div class="flex w-auto flex-shrink-0 rounded-book">
					<BookCover src={book.image} blur={book.blur} title={book.title} href={book.href} variant="shelf" />
				</div>
			{/each}
		</div>
	</div>
</section>
