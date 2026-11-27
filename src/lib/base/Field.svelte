<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		label,
		for: htmlFor,
		hint,
		error,
		required = false,
		children,
		class: className
	}: {
		label: string;
		for?: string;
		hint?: string;
		error?: string;
		required?: boolean;
		children: Snippet;
		class?: string;
	} = $props();
</script>

<div class={cn('flex flex-col gap-1.5', className)}>
	<label for={htmlFor} class="text-sm font-bold text-ink">
		{label}
		{#if required}
			<span class="text-sale" aria-hidden="true">*</span>
		{/if}
	</label>
	{@render children()}
	{#if error}
		<p class="text-xs text-sale">{error}</p>
	{:else if hint}
		<p class="text-xs text-muted">{hint}</p>
	{/if}
</div>
