<script lang="ts">
	import { cn } from './utils';
	import { t } from '#lib/i18n';
	import { blurStyle } from '#lib/blur';
	import Badge from './Badge.svelte';

	type Variant = 'tile' | 'shelf' | 'plain';

	let {
		src,
		blur,
		title,
		href,
		variant = 'tile',
		badge,
		hover = true,
		class: className
	}: {
		src: string;
		blur?: string | null;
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
		<span class="relative block h-[240px] w-[160px] max-w-full">
			<img
				{src}
				alt={alt}
				width="160"
				height="240"
				loading="lazy"
				style={blurStyle(blur)}
				class={cn(
					'h-full w-full rounded-book object-cover transition-transform duration-200 ease-in-out',
					hover && href && 'group-hover/cover:scale-[1.025]'
				)}
			/>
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
			style={blurStyle(blur)}
			class="h-44 w-[118px] rounded-book object-cover shadow-cover lg:h-56 lg:w-[150px]"
		/>
		{#if badge}
			<span class="absolute start-1.5 top-1.5">
				<Badge tone="sale">{badge}</Badge>
			</span>
		{/if}
	</a>
{:else}
	<img {src} alt={alt} loading="lazy" style={blurStyle(blur)} class={cn('h-auto w-full rounded-book', className)} />
{/if}
