<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		children,
		class: className
	}: {
		children: Snippet;
		class?: string;
	} = $props();
</script>

<div
	class={cn(
		'text-sm leading-loose text-ink',
		'[&_a]:underline [&_a]:underline-offset-4 [&_a:hover]:text-primary-deep',
		'[&_b]:font-bold [&_strong]:font-bold',
		'[&_p]:mb-4 [&_p:last-child]:mb-0',
		'[&_ul]:mb-4 [&_ul]:list-disc [&_ul]:ps-5',
		'[&_ol]:mb-4 [&_ol]:list-decimal [&_ol]:ps-5',
		'[&_i]:italic',
		className
	)}
>
	{@render children()}
</div>
