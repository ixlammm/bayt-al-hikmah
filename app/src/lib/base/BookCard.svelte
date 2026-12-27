<script lang="ts">
	import ShoppingCart from '@lucide/svelte/icons/shopping-cart';
	import CalendarDays from '@lucide/svelte/icons/calendar-days';
	import BookCover from './BookCover.svelte';
	import Button from './Button.svelte';
	import Price from './Price.svelte';
	import { cn } from './utils';
	import type { BookSummary } from './types';
	import { t } from '#lib/i18n';

	let {
		book,
		onAdd,
		class: className
	}: {
		book: BookSummary;
		onAdd?: (book: BookSummary) => void;
		class?: string;
	} = $props();

	const isPreorder = $derived(book.status === 'preorder');
	const ctaLabel = $derived(isPreorder ? t('base.preOrder') : t('base.addToCart'));
	let CtaIcon = $derived(isPreorder ? CalendarDays : ShoppingCart);
</script>

<li class={cn('grid list-none grid-cols-1 items-baseline gap-x-4', className)}>
	<article class="flex h-full flex-col">
		<BookCover src={book.image} blur={book.blur} title={book.title} href={book.href} badge={book.badge} />

		<a href={book.href} class="mt-2 block">
			<h3 class="line-clamp-3 text-[16px] leading-tight font-bold tracking-tight text-ink hover:underline">
				{book.title}{#if book.subtitle}<span class="font-normal">: {book.subtitle}</span>{/if}
			</h3>
		</a>

		<div class="mt-1 flex-1">
			{#if book.authors}
				<p class="line-clamp-2 text-sm text-ink/80">{book.authors}</p>
			{/if}
			{#if book.format}
				<p class="mt-1 text-sm text-ink/80">{book.format}</p>
			{/if}
			{#if book.status === 'backorder'}
				<p class="mt-1 text-sm text-sale">{t('base.backorder')}</p>
			{/if}
			<Price class="my-2" value={book.price} compareAt={book.compareAtPrice} />
		</div>

		<Button
			variant="sale"
			size="xl"
			fullWidth
			onclick={() => onAdd?.(book)}
			aria-label={`${ctaLabel}: ${book.title}`}
		>
			<CtaIcon class="h-5 w-5" strokeWidth={2} aria-hidden="true" />
			<span>{ctaLabel}</span>
		</Button>
	</article>
</li>
