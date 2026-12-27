<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		value = $bindable(''),
		type = 'text',
		name,
		id,
		placeholder,
		autocomplete,
		required = false,
		disabled = false,
		invalid = false,
		min,
		max,
		step,
		inputmode,
		leading,
		trailing,
		class: className
	}: {
		value?: string;
		type?: 'text' | 'email' | 'password' | 'search' | 'tel' | 'url' | 'number';
		name?: string;
		id?: string;
		placeholder?: string;
		autocomplete?:
			| 'email'
			| 'current-password'
			| 'new-password'
			| 'name'
			| 'organization'
			| 'tel'
			| 'address-level2'
			| 'street-address'
			| 'postal-code'
			| 'off'
			| 'on';
		required?: boolean;
		disabled?: boolean;
		invalid?: boolean;
		min?: string | number;
		max?: string | number;
		step?: string | number;
		inputmode?: 'numeric' | 'tel' | 'text' | 'email' | 'search';
		leading?: Snippet;
		trailing?: Snippet;
		class?: string;
	} = $props();
</script>

<div class={cn('relative flex w-full items-center', className)}>
	{#if leading}
		<span class="pointer-events-none absolute start-3 flex text-muted [&_svg]:h-4 [&_svg]:w-4">
			{@render leading()}
		</span>
	{/if}
	<input
		bind:value
		{type}
		{name}
		{id}
		{placeholder}
		{autocomplete}
		{required}
		{disabled}
		{min}
		{max}
		{step}
		{inputmode}
		aria-invalid={invalid || undefined}
		class={cn(
			'h-11 w-full rounded-lg border bg-white px-3 text-sm text-ink transition-colors outline-none',
			'placeholder:text-muted focus:border-primary focus:ring-2 focus:ring-primary/20',
			'disabled:cursor-not-allowed disabled:bg-surface disabled:text-muted',
			invalid ? 'border-sale' : 'border-line',
			leading && 'ps-9',
			trailing && 'pe-11'
		)}
	/>
	{#if trailing}
		<span class="absolute end-1 flex items-center">
			{@render trailing()}
		</span>
	{/if}
</div>
