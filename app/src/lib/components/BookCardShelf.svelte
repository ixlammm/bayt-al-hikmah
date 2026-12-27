<script lang="ts">
	import SectionHeader from '#lib/base/SectionHeader.svelte';
	import { cn } from '#lib/base/utils';
	import CatalogueBookCard from './CatalogueBookCard.svelte';
	import { t } from '#lib/i18n';
	import type { CategoryBook, ShelfSuggestion } from '#lib/types/catalogue';

	let {
		books,
		suggestions = [],
		title,
		titleHref,
		viewAllHref,
		viewAllLabel,
		class: className
	}: {
		books: CategoryBook[];
		suggestions?: ShelfSuggestion[];
		title: string;
		titleHref?: string;
		viewAllHref?: string;
		viewAllLabel?: string;
		class?: string;
	} = $props();

	let scroller = $state<HTMLDivElement | null>(null);
	let overflowing = $state(false);
	let suggestionLimit = $state<number | null>(null);
	const visibleSuggestions = $derived(
		suggestions.slice(0, suggestionLimit ?? suggestions.length)
	);

	$effect(() => {
		if (!scroller) return;
		const measure = () => {
			const available = scroller!.clientWidth;
			const card = scroller!.firstElementChild as HTMLElement | null;
			const cardWidth = card?.offsetWidth ?? 0;
			const style = getComputedStyle(scroller!);
			const gap = parseFloat(style.columnGap || style.gap) || 16;
			const ownWidth =
				books.length * cardWidth + Math.max(0, books.length - 1) * gap;

			if (!cardWidth || available <= ownWidth) {
				suggestionLimit = 0;
			} else {
				suggestionLimit = Math.max(0, Math.floor((available - ownWidth) / (cardWidth + gap)));
			}

			overflowing = scroller!.scrollWidth > scroller!.clientWidth + 1;
		};
		measure();
		const observer = new ResizeObserver(measure);
		observer.observe(scroller);
		return () => observer.disconnect();
	});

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
		{viewAllHref}
		viewAllLabel={viewAllLabel ?? label}
		onPrev={overflowing ? () => scrollPhysical(1) : undefined}
		onNext={overflowing ? () => scrollPhysical(-1) : undefined}
	/>

	{#if books.length === 0}
		<p class="py-6 text-sm text-muted">{t('category.emptyTitle')}</p>
	{:else}
		<div class="relative flex w-full items-center">
			<div
				bind:this={scroller}
				class="no-scrollbar flex w-full items-stretch gap-4 overflow-x-auto scroll-smooth py-3"
			>
				{#each books as book (book.id)}
					<div class="flex w-[180px] shrink-0 sm:w-[210px] lg:w-[237px]">
						<ul class="flex w-full">
							<CatalogueBookCard {book} />
						</ul>
					</div>
				{/each}

				{#each visibleSuggestions as book (book.id)}
					<div class="flex w-[180px] shrink-0 sm:w-[210px] lg:w-[237px]">
						<ul class="flex w-full">
							<CatalogueBookCard {book} source={book.shelf} />
						</ul>
					</div>
				{/each}
			</div>
		</div>
	{/if}
</section>
