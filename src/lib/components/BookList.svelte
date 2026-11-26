<script lang="ts">
	import ChevronLeft from '@lucide/svelte/icons/chevron-left';
	import ChevronRight from '@lucide/svelte/icons/chevron-right';
	import type { ListRow } from '#lib/data/home';
	import { t } from '#lib/i18n';

	let { list }: { list: ListRow } = $props();

	let scroller: HTMLDivElement;

	function scrollPhysical(direction: number) {
		scroller?.scrollBy({ left: direction * Math.max(300, scroller.clientWidth * 0.8), behavior: 'smooth' });
	}
</script>

<div class="col-span-1 my-3 flex w-full flex-col lg:col-span-2 lg:my-0">
	<div class="flex items-center px-4 lg:px-0">
		<a href="#" aria-label={t('list.linkToList', { title: list.title })}>
			<h2 class="me-2 mb-2 font-serif text-xl leading-snug font-bold lg:mb-0 lg:text-2xl">{list.title}</h2>
		</a>
	</div>

	<div class="flex items-center gap-2 self-stretch px-4 lg:px-0">
		<div class="flex flex-1 items-center">
			<a href="#" aria-label={t('list.linkToCurator', { curator: list.curator })} class="flex items-center gap-2">
				<img
					src={list.curatorIcon}
					alt=""
					width="24"
					height="24"
					class="h-6 w-6 rounded-full object-cover"
					loading="lazy"
				/>
				<p class="text-sm text-[#444]">{t('list.curatedBy', { curator: list.curator })}</p>
			</a>
		</div>
		<div class="ms-auto flex items-center gap-2">
			<a href="#" aria-label={t('list.linkToAll', { title: list.title })}>
				<p class="border-b border-primary text-base whitespace-nowrap">{t('list.viewAll', { count: list.count })}</p>
			</a>
			<button
				class="hidden flex-col items-center justify-center rounded-full border border-solid border-gray-300 p-2 hover:bg-gray-50 lg:flex"
				aria-label={t('list.previous')}
				onclick={() => scrollPhysical(1)}
			>
				<ChevronRight class="h-6 w-6" strokeWidth={1.5} />
			</button>
			<button
				class="hidden flex-col items-center justify-center rounded-full border border-solid border-gray-300 p-2 hover:bg-gray-50 lg:flex"
				aria-label={t('list.next')}
				onclick={() => scrollPhysical(-1)}
			>
				<ChevronLeft class="h-6 w-6" strokeWidth={1.5} />
			</button>
		</div>
	</div>

	<div class="relative flex w-full items-center">
		<div
			bind:this={scroller}
			class="no-scrollbar flex w-full items-center gap-x-2 overflow-x-auto scroll-smooth px-4 py-3 lg:px-0"
		>
			{#each list.books as book}
				<div class="flex w-auto flex-shrink-0 rounded-[4px]">
					<a
						href="#"
						class="relative rounded-[4px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
						aria-label={t('list.linkToBook', { title: book.title })}
					>
						<img
							src={book.image}
							alt={t('list.bookCoverAlt', { title: book.title })}
							loading="lazy"
							class="h-44 w-auto rounded-[4px] shadow-md lg:h-56"
						/>
						<div
							class="pointer-events-none absolute top-0 start-0 h-full w-[11px] rounded-[4px] bg-gradient-to-l from-[rgba(0,0,0,0.15)] to-transparent"
						></div>
						<div
							class="pointer-events-none absolute top-0 end-0 h-full w-[11px] rounded-[4px] bg-gradient-to-r from-[rgba(0,0,0,0.15)] to-transparent"
						></div>
					</a>
				</div>
			{/each}
		</div>
	</div>
</div>
