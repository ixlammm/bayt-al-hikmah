<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		title,
		description,
		breadcrumb,
		class: className
	}: {
		title: string;
		description?: string;
		breadcrumb?: Snippet;
		class?: string;
	} = $props();
</script>

<header
	class={cn(
		'relative flex w-full items-center overflow-hidden rounded bg-surface px-6 py-10 lg:min-h-[11rem] lg:px-10',
		className
	)}
>
	<div class="flex flex-col gap-3">
		{#if breadcrumb}
			{@render breadcrumb()}
		{/if}
		<h1 class="text-start font-serif text-3xl leading-tight font-bold text-primary-deep lg:text-5xl">
			{title}
		</h1>
		{#if description}
			<p class="max-w-2xl text-sm leading-relaxed text-muted">{description}</p>
		{/if}
	</div>
</header>
