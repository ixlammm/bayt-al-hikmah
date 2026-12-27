<script lang="ts">
	import Store from '@lucide/svelte/icons/store';
	import Layers from '@lucide/svelte/icons/layers';
	import Badge from '#lib/base/Badge.svelte';
	import { blurStyle } from '#lib/blur';
	import { t } from '#lib/i18n';
	import type { CategoryBook } from '#lib/types/catalogue';

	let { book, source }: { book: CategoryBook; source?: { name: string; slug: string } | null } = $props();

	const authors = $derived(book.authors.length ? book.authors.join(t('category.authorSeparator')) : '');
</script>

<li class="flex h-full w-full list-none">
	<article
		class="group flex h-full w-full flex-col overflow-hidden rounded-card border border-line bg-white transition-shadow hover:shadow-card"
	>
		<div class="relative aspect-[2/3] w-full shrink-0 overflow-hidden bg-surface">
			{#if book.cover}
				<img
					src={book.cover}
					alt={t('base.coverAlt', { title: book.title })}
					loading="lazy"
					style={blurStyle(book.cover_blur)}
					class="h-full w-full object-cover transition-transform duration-300 ease-out group-hover:scale-[1.03]"
				/>
				<a
					href={`/books/${book.id}`}
					class="absolute inset-0 z-10"
					aria-label={t('base.coverAlt', { title: book.title })}
				></a>
			{:else}
				<a
					href={`/books/${book.id}`}
					class="flex h-full w-full items-center justify-center p-5 text-center"
				>
					<span class="line-clamp-4 font-serif text-lg leading-snug font-bold text-primary-deep" dir="auto">
						{book.title}
					</span>
				</a>
			{/if}

			{#if book.library}
				<a
					href={`/stores/${book.library.slug}`}
					class="absolute inset-x-0 top-0 z-20 flex items-center gap-2 bg-gradient-to-b from-black/70 via-black/30 to-transparent px-3 pt-2.5 pb-8"
				>
					{#if book.library.picture}
						<img
							src={book.library.picture}
							alt=""
							class="h-7 w-7 shrink-0 rounded-full object-cover ring-2 ring-white/80"
							loading="lazy"
						/>
					{:else}
						<span
							class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-white/25 text-white ring-2 ring-white/80"
							aria-hidden="true"
						>
							<Store class="h-4 w-4" strokeWidth={1.8} />
						</span>
					{/if}
					<span
						class="min-w-0 truncate text-xs font-bold text-white drop-shadow-[0_1px_2px_rgba(0,0,0,0.65)]"
						dir="auto"
					>
						{book.library.name}
					</span>
				</a>
			{/if}

			{#if source}
				<a
					href={`/${source.slug}`}
					title={t('base.shelfFrom', { name: source.name })}
					class="absolute bottom-2 start-2 z-20 inline-flex max-w-[calc(100%-1rem)] items-center gap-1 rounded-full border border-line bg-white/95 px-2 py-0.5 text-[11px] font-bold text-primary-deep shadow-sm transition-colors hover:bg-white"
				>
					<Layers class="h-3 w-3 shrink-0" strokeWidth={2} aria-hidden="true" />
					<span class="truncate">{t('base.shelfFrom', { name: source.name })}</span>
				</a>
			{/if}
		</div>

		<div class="flex flex-1 flex-col gap-1.5 p-3">
			<a href={`/books/${book.id}`} class="block">
				<h3
					class="line-clamp-2 min-h-[2.75em] text-[15px] leading-snug font-bold tracking-tight text-ink hover:underline"
					dir="auto"
				>
					{book.title}
				</h3>
			</a>

			<p class="line-clamp-1 min-h-6 text-xs leading-6 text-muted" dir="auto">{authors}</p>

			<div class="mt-auto flex items-center justify-between gap-2 border-t border-line pt-2.5">
				<div class="min-w-0">
					{#if book.price !== null}
						<span class="block text-[10px] leading-none text-muted">{t('category.priceLabel')}</span>
						<span class="mt-1 block font-serif text-base leading-tight font-bold whitespace-nowrap text-primary-deep">
							{t('category.priceValue', { price: book.price })}
						</span>
					{:else}
						<span class="block text-xs text-muted">{t('book.priceTbd')}</span>
					{/if}
				</div>
				{#if book.quantity > 0}
					<Badge tone="success" class="shrink-0">{t('category.stockAvailable', { count: book.quantity })}</Badge>
				{:else}
					<Badge tone="sale" class="shrink-0">{t('category.outOfStock')}</Badge>
				{/if}
			</div>
		</div>
	</article>
</li>
