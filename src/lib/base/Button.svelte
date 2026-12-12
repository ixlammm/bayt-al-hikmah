<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	type Variant = 'primary' | 'sale' | 'outline' | 'secondary' | 'ghost' | 'link';
	type Size = 'sm' | 'md' | 'lg' | 'xl';
	type Shape = 'pill' | 'rounded' | 'square';

	type Props = {
		href?: string;
		type?: 'button' | 'submit' | 'reset';
		variant?: Variant;
		size?: Size;
		shape?: Shape;
		fullWidth?: boolean;
		disabled?: boolean;
		class?: string;
		children: Snippet;
		onclick?: (event: MouseEvent) => void;
		'aria-label'?: string;
		'aria-busy'?: boolean;
		name?: string;
		value?: string;
		title?: string;
		target?: string;
		rel?: string;
	};

	let {
		href,
		type = 'button',
		variant = 'primary',
		size = 'md',
		shape = 'pill',
		fullWidth = false,
		disabled = false,
		class: className,
		children,
		...rest
	}: Props = $props();

	const variants: Record<Variant, string> = {
		primary: 'bg-primary-deep text-white hover:bg-[#463627]',
		sale: 'bg-sale text-white hover:opacity-90',
		outline:
			'border border-line-strong bg-white text-ink hover:border-primary/60 hover:bg-primary-tint',
		secondary: 'bg-surface text-ink hover:bg-surface-strong',
		ghost: 'text-ink hover:bg-surface',
		link: 'text-ink underline underline-offset-4 hover:text-primary-deep'
	};

	const sizes: Record<Size, string> = {
		sm: 'h-9 px-4 text-xs',
		md: 'h-11 px-5 text-sm',
		lg: 'h-12 px-6 text-sm',
		xl: 'h-[52px] px-4 text-sm'
	};

	const shapes: Record<Shape, string> = {
		pill: 'rounded-full',
		rounded: 'rounded-lg',
		square: 'rounded-md'
	};

	const classes = $derived(
		cn(
			'inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 font-bold whitespace-nowrap transition-colors select-none',
			'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
			'disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50',
			variants[variant],
			sizes[size],
			shapes[shape],
			fullWidth && 'w-full',
			className
		)
	);
</script>

{#if href}
	<a {href} class={classes} {...rest}>
		{@render children()}
	</a>
{:else}
	<button {type} {disabled} class={classes} {...rest}>
		{@render children()}
	</button>
{/if}
