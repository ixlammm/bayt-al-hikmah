<script lang="ts">
	import { cn } from './utils';

	let {
		label,
		class: className
	}: {
		label?: string;
		class?: string;
	} = $props();
</script>

<div
	class={cn('flex items-center gap-3', className)}
	role="separator"
	aria-orientation="horizontal"
>
	<span class="h-px flex-1 bg-line"></span>
	{#if label}
		<span class="text-xs font-bold text-muted">{label}</span>
		<span class="h-px flex-1 bg-line"></span>
	{/if}
</div>
