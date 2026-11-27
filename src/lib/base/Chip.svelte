<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		children,
		active = false,
		count,
		onclick,
		class: className
	}: {
		children: Snippet;
		active?: boolean;
		count?: number;
		onclick?: (event: MouseEvent) => void;
		class?: string;
	} = $props();
</script>

<button
	type="button"
	aria-pressed={active}
	{onclick}
	class={cn(
		'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full border px-4 text-sm whitespace-nowrap transition-colors',
		'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
		active
			? 'border-primary bg-primary-tint font-bold text-primary-deep'
			: 'border-line bg-white text-ink hover:border-line-strong hover:bg-surface',
		className
	)}
>
	{@render children()}
	{#if count !== undefined}
		<span class="text-xs text-muted">({count})</span>
	{/if}
</button>
