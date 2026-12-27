<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	type Tone = 'neutral' | 'brand' | 'sale' | 'success' | 'warning' | 'info' | 'outline';
	type Size = 'sm' | 'md';

	let {
		children,
		tone = 'neutral',
		size = 'sm',
		class: className
	}: {
		children: Snippet;
		tone?: Tone;
		size?: Size;
		class?: string;
	} = $props();

	const tones: Record<Tone, string> = {
		neutral: 'bg-surface text-ink',
		brand: 'bg-primary-tint text-primary-deep',
		sale: 'bg-sale text-white',
		success: 'bg-green text-white',
		warning: 'bg-warning-soft text-amber-800',
		info: 'bg-info-soft text-primary',
		outline: 'border border-line-strong bg-white text-ink'
	};

	const sizes: Record<Size, string> = {
		sm: 'px-2 py-0.5 text-[11px]',
		md: 'px-2.5 py-1 text-xs'
	};
</script>

<span
	class={cn(
		'inline-flex items-center gap-1 rounded-full leading-5 font-bold whitespace-nowrap',
		tones[tone],
		sizes[size],
		className
	)}
>
	{@render children()}
</span>
