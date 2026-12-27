<script lang="ts">
	import { cn } from './utils';

	type Size = 'xs' | 'sm' | 'md' | 'lg';

	let {
		src,
		alt = '',
		name,
		size = 'sm',
		href,
		class: className
	}: {
		src?: string;
		alt?: string;
		name?: string;
		size?: Size;
		href?: string;
		class?: string;
	} = $props();

	const sizes: Record<Size, string> = {
		xs: 'h-6 w-6 text-[10px]',
		sm: 'h-8 w-8 text-xs',
		md: 'h-12 w-12 text-sm',
		lg: 'h-16 w-16 text-base'
	};

	const initials = $derived(
		(name ?? alt ?? '')
			.split(/\s+/)
			.filter(Boolean)
			.slice(0, 2)
			.map((part) => part.charAt(0))
			.join('')
	);
</script>

{#snippet content()}
	{#if src}
		<img {src} {alt} class={cn('rounded-full object-cover', sizes[size], className)} loading="lazy" />
	{:else}
		<span
			class={cn(
				'inline-flex items-center justify-center rounded-full bg-primary-soft font-bold text-primary-deep',
				sizes[size],
				className
			)}
			aria-hidden={alt ? undefined : 'true'}
		>
			{initials}
		</span>
	{/if}
{/snippet}

{#if href}
	<a {href} class="inline-flex shrink-0" aria-label={alt || name}>{@render content()}</a>
{:else}
	{@render content()}
{/if}
