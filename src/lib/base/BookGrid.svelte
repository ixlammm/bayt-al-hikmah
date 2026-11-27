<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		children,
		label,
		class: className
	}: {
		children: Snippet;
		label: string;
		class?: string;
	} = $props();
</script>

<ul
	class={cn('grid grid-cols-1 gap-x-4 gap-y-8 sm:grid-cols-2 lg:grid-cols-5', className)}
	aria-label={label}
>
	{@render children()}
</ul>
