<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		children,
		href,
		padding = 'md',
		tone = 'default',
		class: className
	}: {
		children: Snippet;
		href?: string;
		padding?: 'none' | 'sm' | 'md' | 'lg';
		tone?: 'default' | 'surface' | 'brand' | 'plain';
		class?: string;
	} = $props();

	const paddings = {
		none: '',
		sm: 'p-3',
		md: 'p-4',
		lg: 'p-6'
	};

	const tones = {
		default: 'border border-line bg-white',
		surface: 'border border-line bg-surface',
		brand: 'border border-primary-soft bg-primary-tint',
		plain: 'bg-white'
	};

	const classes = $derived(cn('rounded-card', paddings[padding], tones[tone], className));
</script>

{#if href}
	<a {href} class={classes}>
		{@render children()}
	</a>
{:else}
	<div class={classes}>
		{@render children()}
	</div>
{/if}
