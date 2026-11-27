<script lang="ts">
	import type { Snippet } from 'svelte';
	import Plus from '@lucide/svelte/icons/plus';
	import Minus from '@lucide/svelte/icons/minus';
	import { cn } from './utils';
	import { t } from '#lib/i18n';

	let {
		children,
		collapsedHeight = 224,
		readMoreLabel = t('base.readMore'),
		readLessLabel = t('base.readLess'),
		class: className
	}: {
		children: Snippet;
		collapsedHeight?: number;
		readMoreLabel?: string;
		readLessLabel?: string;
		class?: string;
	} = $props();

	let expanded = $state(false);
	let content = $state<HTMLDivElement | null>(null);
	let fullHeight = $state(0);

	$effect(() => {
		if (content) fullHeight = content.scrollHeight;
	});

	const canCollapse = $derived(fullHeight > collapsedHeight);
	const isCollapsed = $derived(!expanded && canCollapse);
</script>

<div class={cn('relative', className)}>
	<div
		bind:this={content}
		class="overflow-hidden"
		style={isCollapsed ? `max-height: ${collapsedHeight}px` : undefined}
	>
		{@render children()}
	</div>

	{#if isCollapsed}
		<div class="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-white to-transparent"></div>
	{/if}
</div>

{#if canCollapse}
	<button
		type="button"
		class="mt-3 inline-flex w-fit cursor-pointer items-center gap-2 rounded-md bg-surface px-4 py-2 text-sm font-bold text-ink hover:bg-surface-strong"
		onclick={() => (expanded = !expanded)}
		aria-expanded={expanded}
	>
		{expanded ? readLessLabel : readMoreLabel}
		{#if expanded}
			<Minus class="h-4 w-4" aria-hidden="true" />
		{:else}
			<Plus class="h-4 w-4" aria-hidden="true" />
		{/if}
	</button>
{/if}
