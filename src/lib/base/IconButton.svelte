<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	type Size = 'sm' | 'md' | 'lg';

	let {
		label,
		children,
		size = 'md',
		variant = 'outline',
		disabled = false,
		class: className,
		onclick
	}: {
		label: string;
		children: Snippet;
		size?: Size;
		variant?: 'outline' | 'ghost' | 'solid';
		disabled?: boolean;
		class?: string;
		onclick?: (event: MouseEvent) => void;
	} = $props();

	const sizes: Record<Size, string> = {
		sm: 'h-8 w-8 [&_svg]:h-4 [&_svg]:w-4',
		md: 'h-10 w-10 [&_svg]:h-5 [&_svg]:w-5',
		lg: 'h-12 w-12 [&_svg]:h-6 [&_svg]:w-6'
	};

	const variants = {
		outline: 'border border-line-strong bg-white text-ink hover:bg-surface',
		ghost: 'text-ink hover:bg-surface',
		solid: 'bg-primary text-espresso hover:bg-primary-hover'
	};
</script>

<button
	type="button"
	aria-label={label}
	title={label}
	{disabled}
	{onclick}
	class={cn(
		'inline-flex cursor-pointer items-center justify-center rounded-full transition-colors',
		'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
		'disabled:pointer-events-none disabled:opacity-50',
		sizes[size],
		variants[variant],
		className
	)}
>
	{@render children()}
</button>
