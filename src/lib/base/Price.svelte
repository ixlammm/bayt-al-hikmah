<script lang="ts">
	import { cn } from './utils';

	let {
		value,
		compareAt,
		size = 'md',
		class: className
	}: {
		value: string;
		compareAt?: string;
		size?: 'sm' | 'md' | 'lg';
		class?: string;
	} = $props();

	const sizes = {
		sm: 'text-sm',
		md: 'text-base',
		lg: 'text-lg'
	};
</script>

<p class={cn('flex flex-wrap items-baseline gap-x-1.5', sizes[size], className)}>
	<span class="font-bold text-ink">{value}</span>
	{#if compareAt}
		<s class="text-sm font-normal text-muted">{compareAt}</s>
	{/if}
</p>
