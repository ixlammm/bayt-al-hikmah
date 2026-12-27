<script lang="ts">
	import ChevronLeft from '@lucide/svelte/icons/chevron-left';
	import type { BreadcrumbItem } from './types';
	import { cn } from './utils';

	let {
		items,
		label,
		class: className
	}: {
		items: BreadcrumbItem[];
		label: string;
		class?: string;
	} = $props();
</script>

<nav aria-label={label} class={cn('flex w-full overflow-x-auto overflow-y-hidden', className)}>
	<ol class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
		{#each items as item, i}
			<li class="flex items-center gap-1.5">
				{#if item.href && i < items.length - 1}
					<a href={item.href} class="transition-colors hover:text-primary-deep hover:underline">
						{item.label}
					</a>
				{:else}
					<span class={i === items.length - 1 ? 'font-bold text-ink' : ''} aria-current={i === items.length - 1 ? 'page' : undefined}>
						{item.label}
					</span>
				{/if}
				{#if i < items.length - 1}
					<ChevronLeft class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
				{/if}
			</li>
		{/each}
	</ol>
</nav>
