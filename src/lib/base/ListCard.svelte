<script lang="ts">
	import { cn } from './utils';
	import { t } from '#lib/i18n';
	import type { ListSummary } from './types';

	let {
		list,
		class: className
	}: {
		list: ListSummary;
		class?: string;
	} = $props();

	const rotations = ['-7deg', '0deg', '7deg'];
</script>

<section
	class={cn(
		'my-3 flex flex-col overflow-hidden rounded border border-line bg-white lg:my-0 lg:flex-row',
		className
	)}
>
	<a
		href={list.href}
		aria-label={list.title}
		class="flex items-center justify-center overflow-hidden bg-surface-strong px-6 py-8 lg:w-1/2"
	>
		{#each list.books.slice(0, 3) as book, i}
			<span
				class="relative shrink-0"
				class:-ms-10={i > 0}
				style="transform: rotate({rotations[i]}); z-index: {i === 1 ? 3 : 2};"
			>
				<img
					src={book.image}
					alt={t('base.coverAlt', { title: book.title })}
					width="107"
					height="160"
					loading="lazy"
					class="h-40 w-auto rounded shadow-cover"
				/>
			</span>
		{/each}
	</a>

	<div class="flex flex-1 flex-col p-4 lg:w-1/2 lg:p-6">
		<a href={list.href} aria-label={list.title}>
			<h2 class="font-serif text-xl leading-snug font-bold text-ink lg:text-2xl">
				{list.title}
			</h2>
		</a>

		<div class="mt-3 flex items-center justify-between gap-3 lg:mt-4 lg:flex-1 lg:flex-col lg:items-start">
			{#if list.curatorHref}
				<a href={list.curatorHref} aria-label={list.curator} class="flex items-center gap-2">
					{#if list.curatorIcon}
						<img
							src={list.curatorIcon}
							alt=""
							width="24"
							height="24"
							class="h-6 w-6 rounded-full object-cover"
							loading="lazy"
						/>
					{/if}
					<p class="text-sm text-muted">{t('base.curatedBy', { curator: list.curator })}</p>
				</a>
			{:else}
				<div class="flex items-center gap-2">
					{#if list.curatorIcon}
						<img
							src={list.curatorIcon}
							alt=""
							width="24"
							height="24"
							class="h-6 w-6 rounded-full object-cover"
							loading="lazy"
						/>
					{/if}
					<p class="text-sm text-muted">{t('base.curatedBy', { curator: list.curator })}</p>
				</div>
			{/if}

			<a href={list.href} aria-label={list.title} class="shrink-0">
				<span class="border-b-2 border-primary pb-0.5 text-base whitespace-nowrap text-ink">
					{t('base.viewAll', { count: list.count })}
				</span>
			</a>
		</div>
	</div>
</section>
