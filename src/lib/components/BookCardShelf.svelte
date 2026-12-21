<script lang="ts">
	import SectionHeader from '#lib/base/SectionHeader.svelte';
	import { cn } from '#lib/base/utils';
	import CatalogueBookCard from './CatalogueBookCard.svelte';
	import { t } from '#lib/i18n';
	import type { CategoryBook } from '#lib/types/catalogue';

	let {
		books,
		title,
		titleHref,
		viewAllHref,
		viewAllLabel,
		class: className
	}: {
		books: CategoryBook[];
		title: string;
		titleHref?: string;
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
		{viewAllHref}
		viewAllLabel={viewAllLabel ?? label}
		onPrev={() => scrollPhysical(1)}
		onNext={() => scrollPhysical(-1)}
		prevDisabled={books.length === 0}
		nextDisabled={books.length === 0}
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
			</div>
		</div>
	{/if}
</section>
