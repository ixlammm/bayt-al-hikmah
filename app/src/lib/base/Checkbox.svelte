<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		checked = $bindable(false),
		name,
		id,
		value,
		label,
		description,
		disabled = false,
		class: className,
		children
	}: {
		checked?: boolean;
		name?: string;
		id?: string;
		value?: string;
		label?: string;
		description?: string;
		disabled?: boolean;
		class?: string;
		children?: Snippet;
	} = $props();
</script>

<label class={cn('flex cursor-pointer items-start gap-2.5', disabled && 'cursor-not-allowed opacity-60', className)}>
	<input
		bind:checked
		type="checkbox"
		{name}
		{id}
		{value}
		{disabled}
		class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-line accent-primary"
	/>
	{#if label || description || children}
		<span class="flex flex-col gap-0.5">
			{#if label}
				<span class="text-sm text-ink">{label}</span>
			{/if}
			{#if description}
				<span class="text-xs text-muted">{description}</span>
			{/if}
			{#if children}
				{@render children()}
			{/if}
		</span>
	{/if}
</label>
