<script lang="ts">
	import type { ListRow } from '#lib/data/home';
	import { t } from '#lib/i18n';

	let { list }: { list: ListRow } = $props();

	const rotations = ['-7deg', '0deg', '7deg'];
</script>

<section class="my-3 flex flex-col overflow-hidden rounded border border-solid border-zinc-200 bg-white lg:my-0 lg:flex-row">
	<a
		href="#"
		aria-label={t('list.linkToList', { title: list.title })}
		class="flex items-center justify-center overflow-hidden bg-[#E1E0E6] px-6 py-8 lg:w-1/2"
	>
		{#each list.books.slice(0, 3) as book, i}
			<span
				class="relative shrink-0"
				class:-ms-10={i > 0}
				style="transform: rotate({rotations[i]}); z-index: {i === 1 ? 3 : 2};"
			>
				<img
					src={book.image}
					alt={t('list.bookCoverAlt', { title: book.title })}
					width="107"
					height="160"
					loading="lazy"
					class="h-40 w-auto rounded shadow-[0px_6px_16px_rgba(44,41,59,0.4)]"
				/>
			</span>
		{/each}
	</a>

	<div class="flex flex-1 flex-col p-4 lg:w-1/2 lg:p-6">
		<a href="#" aria-label={t('list.linkToList', { title: list.title })}>
			<h2 class="font-serif text-xl leading-snug font-bold lg:text-2xl">
				{list.title}
			</h2>
		</a>

		<div class="mt-3 flex items-center justify-between gap-3 lg:mt-4 lg:flex-1 lg:flex-col lg:items-start">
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
			<a href="#" aria-label={t('list.linkToList', { title: list.title })} class="shrink-0">
				<span class="border-b-2 border-primary pb-0.5 text-base whitespace-nowrap">
					{t('list.viewAll', { count: list.count })}
				</span>
			</a>
		</div>
	</div>
</section>
