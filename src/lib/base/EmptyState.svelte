<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		title,
		body,
		icon,
		children,
		class: className
	}: {
		title: string;
		body?: string;
		icon?: Snippet;
		children?: Snippet;
		class?: string;
	} = $props();
</script>

<div class={cn('flex flex-col items-center justify-center px-6 py-14 text-center', className)}>
	{#if icon}
		<span class="mb-4 text-muted [&_svg]:h-10 [&_svg]:w-10">
			{@render icon()}
		</span>
	{/if}
	<h2 class="font-serif text-xl font-bold text-ink">{title}</h2>
	{#if body}
		<p class="mt-2 max-w-md text-sm leading-relaxed text-muted">{body}</p>
	{/if}
	{#if children}
		<div class="mt-5">{@render children()}</div>
	{/if}
</div>
