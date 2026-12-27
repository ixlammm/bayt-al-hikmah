<script lang="ts">
	import Star from '@lucide/svelte/icons/star';
	import { cn } from './utils';

	let {
		value,
		max = 5,
		count,
		label,
		class: className
	}: {
		value: number;
		max?: number;
		count?: string;
		label?: string;
		class?: string;
	} = $props();
</script>

<div class={cn('flex flex-wrap items-center gap-2', className)} aria-label={label ?? `${value} / ${max}`}>
	<span class="flex items-center gap-0.5 text-primary" aria-hidden="true">
		{#each Array(max) as _, i}
			<Star
				class={cn('h-4 w-4', i < Math.round(value) ? 'fill-primary' : 'fill-none text-line-strong')}
				strokeWidth={1.5}
			/>
		{/each}
	</span>
	{#if count}
		<span class="text-xs text-muted">{count}</span>
	{/if}
</div>
