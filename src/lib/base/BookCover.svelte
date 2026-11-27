<script lang="ts">
	import { cn } from './utils';
	import { t } from '#lib/i18n';
	import Badge from './Badge.svelte';

	type Variant = 'tile' | 'shelf' | 'plain';

	let {
		src,
		title,
		href,
		variant = 'tile',
		badge,
		hover = true,
		class: className
	}: {
		src: string;
		title: string;
		href?: string;
		variant?: Variant;
		badge?: string;
		hover?: boolean;
		class?: string;
	} = $props();

	const alt = $derived(t('base.coverAlt', { title }));
</script>

{#if variant === 'tile'}
	<div
		class={cn(
			'group/cover relative flex h-[272px] w-full items-center justify-center rounded border border-line bg-surface p-4',
			className
		)}
	>
		{#if href}
			<a {href} class="absolute inset-0 z-10 rounded" aria-label={alt}></a>
		{/if}
		<span class="relative block">
			<img
				{src}
				alt={alt}
				width="167"
				height="250"
				loading="lazy"
				class={cn(
					'max-h-[250px] w-auto rounded-book transition-transform duration-200 ease-in-out',
					hover && href && 'group-hover/cover:scale-[1.025]'
				)}
			/>
			<span class="pointer-events-none absolute start-0 top-0 h-full w-[11px] rounded-book bg-gradient-to-r from-black/15 to-transparent"></span>
			<span class="pointer-events-none absolute end-0 top-0 h-full w-[11px] rounded-book bg-gradient-to-l from-black/15 to-transparent"></span>
		</span>
		{#if badge}
			<span class="absolute start-2 top-2 z-20">
				<Badge tone="sale">{badge}</Badge>
			</span>
		{/if}
	</div>
{:else if variant === 'shelf'}
	<a
		{href}
		class={cn('relative block rounded-book focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary', className)}
		aria-label={alt}
	>
		<img
			{src}
			alt={alt}
			loading="lazy"
			class="h-44 w-auto rounded-book shadow-cover lg:h-56"
		/>
		<span class="pointer-events-none absolute start-0 top-0 h-full w-[11px] rounded-book bg-gradient-to-r from-black/15 to-transparent"></span>
		<span class="pointer-events-none absolute end-0 top-0 h-full w-[11px] rounded-book bg-gradient-to-l from-black/15 to-transparent"></span>
		{#if badge}
			<span class="absolute start-1.5 top-1.5">
				<Badge tone="sale">{badge}</Badge>
			</span>
		{/if}
	</a>
{:else}
	<img {src} alt={alt} loading="lazy" class={cn('h-auto w-full rounded-book', className)} />
{/if}
