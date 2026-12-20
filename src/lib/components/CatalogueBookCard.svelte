<script lang="ts">
	import Store from '@lucide/svelte/icons/store';
	import Badge from '#lib/base/Badge.svelte';
	import { t } from '#lib/i18n';
	import type { CategoryBook } from '#lib/types/catalogue';

	let { book }: { book: CategoryBook } = $props();

	const authors = $derived(book.authors.length ? book.authors.join(t('category.authorSeparator')) : '');
</script>

<li class="grid list-none grid-cols-1 items-stretch">
	<article
		class="group flex h-full flex-col overflow-hidden rounded-card border border-line bg-white transition-shadow hover:shadow-card"
	>
		<div class="relative aspect-[2/3] w-full overflow-hidden bg-surface">
			{#if book.cover}
				<img
					src={book.cover}
					alt={t('base.coverAlt', { title: book.title })}
					loading="lazy"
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
		</div>

		<div class="flex flex-1 flex-col gap-1.5 p-3">
			<a href={`/books/${book.id}`} class="block">
				<h3
					class="line-clamp-2 text-[15px] leading-snug font-bold tracking-tight text-ink hover:underline"
					dir="auto"
				>
					{book.title}
				</h3>
			</a>

			{#if authors}
				<p class="line-clamp-1 text-xs text-muted" dir="auto">{authors}</p>
			{/if}

			<div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2.5">
				{#if book.price !== null}
					<span class="font-serif text-base font-bold text-primary-deep">
						{t('category.price', { price: book.price })}
					</span>
				{/if}
				{#if book.quantity > 0}
					<Badge tone="success">{t('book.inStock', { count: book.quantity })}</Badge>
				{:else}
					<Badge tone="sale">{t('book.outOfStock')}</Badge>
				{/if}
			</div>
		</div>
	</article>
</li>
