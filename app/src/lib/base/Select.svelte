<script lang="ts">
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import { cn } from './utils';

	let {
		value = $bindable(''),
		options,
		name,
		id,
		placeholder,
		required = false,
		disabled = false,
		invalid = false,
		class: className
	}: {
		value?: string;
		options: { label: string; value: string }[];
		name?: string;
		id?: string;
		placeholder?: string;
		required?: boolean;
		disabled?: boolean;
		invalid?: boolean;
		class?: string;
	} = $props();
</script>

<div class={cn('relative flex w-full items-center', className)}>
	<select
		bind:value
		{name}
		{id}
		{required}
		{disabled}
		aria-invalid={invalid || undefined}
		class={cn(
			'h-11 w-full appearance-none rounded-lg border bg-white px-3 pe-10 text-sm text-ink transition-colors outline-none',
			'focus:border-primary focus:ring-2 focus:ring-primary/20',
			'disabled:cursor-not-allowed disabled:bg-surface disabled:text-muted',
			invalid ? 'border-sale' : 'border-line'
		)}
	>
		{#if placeholder}
			<option value="" disabled>{placeholder}</option>
		{/if}
		{#each options as option}
			<option value={option.value}>{option.label}</option>
		{/each}
	</select>
	<ChevronDown class="pointer-events-none absolute end-3 h-4 w-4 text-muted" aria-hidden="true" />
</div>
