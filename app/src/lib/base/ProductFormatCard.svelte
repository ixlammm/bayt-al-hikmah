<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';
	import { t } from '#lib/i18n';

	let {
		label,
		price,
		compareAt,
		href,
		selected = false,
		status,
		icon,
		class: className
	}: {
		label: string;
		price: string;
		compareAt?: string;
		href?: string;
		selected?: boolean;
		status?: 'backorder' | 'preorder' | 'in-stock';
		icon?: Snippet;
		class?: string;
	} = $props();
</script>

{#snippet content()}
	<div class="flex items-start justify-between gap-1">
		<div class="flex items-center gap-1.5">
			{#if icon}
				<span class="text-ink [&_svg]:h-4 [&_svg]:w-4">
					{@render icon()}
				</span>
			{/if}
			<h3 class="text-sm font-bold text-ink">{label}</h3>
		</div>
	</div>
	<div class="pt-2">
		<div class="flex flex-wrap items-baseline gap-x-1.5">
			<span class="text-sm font-bold text-ink">{price}</span>
			{#if compareAt}
				<s class="text-sm text-muted">{compareAt}</s>
			{/if}
		</div>
		{#if status === 'backorder'}
			<p class="mt-1 text-sm text-sale">{t('base.backorder')}</p>
		{:else if status === 'preorder'}
			<p class="mt-1 text-sm text-primary-deep">{t('base.preOrder')}</p>
		{/if}
	</div>
{/snippet}

{#if href}
	<a
		{href}
		class={cn(
			'relative flex min-w-0 flex-1 basis-0 flex-col rounded-md border p-2 transition-colors sm:flex-none sm:basis-auto sm:px-4 sm:py-3',
			selected ? 'border-primary bg-primary-tint' : 'border-line hover:border-line-strong',
			className
		)}
		aria-current={selected ? 'true' : undefined}
	>
		{@render content()}
	</a>
{:else}
	<div
		class={cn(
			'relative flex min-w-0 flex-1 basis-0 flex-col rounded-md border p-2 transition-colors sm:flex-none sm:basis-auto sm:px-4 sm:py-3',
			selected ? 'border-primary bg-primary-tint' : 'border-line',
			className
		)}
	>
		{@render content()}
	</div>
{/if}
