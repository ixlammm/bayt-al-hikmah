<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		children,
		size = 'page',
		class: className
	}: {
		children: Snippet;
		size?: 'narrow' | 'content' | 'page' | 'wide';
		class?: string;
	} = $props();

	const sizes = {
		narrow: 'max-w-3xl',
		content: 'max-w-[1048px]',
		page: 'max-w-[1314px]',
		wide: 'max-w-[1440px]'
	};
</script>

<div class={cn('mx-auto w-full px-3 sm:px-4 lg:px-8', sizes[size], className)}>
	{@render children()}
</div>
