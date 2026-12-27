<script lang="ts">
	import ChevronLeft from '@lucide/svelte/icons/chevron-left';
	import ChevronRight from '@lucide/svelte/icons/chevron-right';
	import type { PaginationItem } from './types';
	import { cn } from './utils';
	import { t } from '#lib/i18n';

	let {
		page,
		pages,
		hrefFor = (target: number) => `?page=${target}`,
		label = t('base.pagination.label'),
		previousLabel = t('base.pagination.previous'),
		nextLabel = t('base.pagination.next'),
		class: className
	}: {
		page: number;
		pages: number;
		hrefFor?: (page: number) => string;
		label?: string;
		previousLabel?: string;
		nextLabel?: string;
		class?: string;
	} = $props();

	const items = $derived.by<PaginationItem[]>(() => {
		if (pages <= 7) {
			return Array.from({ length: pages }, (_, i) => i + 1);
		}

		const visible = [...new Set([1, pages, page - 1, page, page + 1])]
			.filter((value) => value >= 1 && value <= pages)
			.sort((a, b) => a - b);

		const result: PaginationItem[] = [];
		let previous = 0;
		for (const value of visible) {
			if (previous && value - previous > 1) result.push('ellipsis');
			result.push(value);
			previous = value;
		}
		return result;
	});

	const itemClass =
		'inline-flex h-9 min-w-9 items-center justify-center rounded-full border px-3 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';
</script>

<nav aria-label={label} class={cn('flex w-full justify-center', className)}>
	<ul class="flex flex-wrap items-center justify-center gap-1.5">
		<li>
			{#if page > 1}
				<a href={hrefFor(page - 1)} aria-label={previousLabel} class={cn(itemClass, 'border-line bg-white text-ink hover:bg-surface')}>
					<ChevronRight class="h-4 w-4" aria-hidden="true" />
					<span class="hidden sm:inline">{previousLabel}</span>
				</a>
			{:else}
				<span aria-disabled="true" class={cn(itemClass, 'border-line bg-surface text-muted')}>
					<ChevronRight class="h-4 w-4" aria-hidden="true" />
					<span class="hidden sm:inline">{previousLabel}</span>
				</span>
			{/if}
		</li>

		{#each items as item}
			<li>
				{#if item === 'ellipsis'}
					<span class="inline-flex h-9 min-w-9 items-center justify-center text-muted" aria-hidden="true">…</span>
				{:else if item === page}
					<span
						aria-current="page"
						class={cn(itemClass, 'border-primary bg-primary-tint font-bold text-primary-deep')}
					>
						{item}
					</span>
				{:else}
					<a href={hrefFor(item)} class={cn(itemClass, 'border-transparent bg-white text-ink hover:bg-surface')} aria-label={String(item)}>
						{item}
					</a>
				{/if}
			</li>
		{/each}

		<li>
			{#if page < pages}
				<a href={hrefFor(page + 1)} aria-label={nextLabel} class={cn(itemClass, 'border-line bg-white text-ink hover:bg-surface')}>
					<span class="hidden sm:inline">{nextLabel}</span>
					<ChevronLeft class="h-4 w-4" aria-hidden="true" />
				</a>
			{:else}
				<span aria-disabled="true" class={cn(itemClass, 'border-line bg-surface text-muted')}>
					<span class="hidden sm:inline">{nextLabel}</span>
					<ChevronLeft class="h-4 w-4" aria-hidden="true" />
				</span>
			{/if}
		</li>
	</ul>
</nav>
