<script lang="ts">
	import Badge from '#lib/base/Badge.svelte';
	import BookCover from '#lib/base/BookCover.svelte';
	import { t } from '#lib/i18n';
	import type { CategoryBook } from '#lib/types/catalogue';

	let { book }: { book: CategoryBook } = $props();

	const authors = $derived(book.authors.length ? book.authors.join(t('category.authorSeparator')) : '');
</script>

<li class="grid list-none grid-cols-1 items-baseline">
	<article class="flex h-full flex-col">
		{#if book.cover}
			<BookCover src={book.cover} title={book.title} href={`/books/${book.id}`} />
		{:else}
			<a
				href={`/books/${book.id}`}
				class="flex h-[272px] w-full items-center justify-center rounded border border-line bg-surface p-6 text-center"
			>
				<span class="line-clamp-4 font-serif text-lg leading-snug font-bold text-primary-deep" dir="auto">
					{book.title}
				</span>
			</a>
		{/if}

		<h3 class="mt-2 line-clamp-3 text-[16px] leading-tight font-bold tracking-tight text-ink" dir="auto">
			<a href={`/books/${book.id}`} class="hover:underline">{book.title}</a>
		</h3>

		{#if authors}
			<p class="mt-1 line-clamp-2 text-sm text-ink/80" dir="auto">{authors}</p>
		{/if}

		<div class="mt-2 flex flex-1 flex-col gap-1.5 text-sm text-ink/80" dir="auto">
			{#if book.volumes_count > 0}
				<span>{t('category.volumes', { count: book.volumes_count })}</span>
			{/if}
			{#if book.paper_quality}
				<span>{t('category.paperQuality', { value: book.paper_quality })}</span>
			{/if}
			{#if book.verifier}
				<span>{t('category.verifier', { value: book.verifier })}</span>
			{/if}
			{#if book.publisher}
				<span>{t('category.publisher', { value: book.publisher })}</span>
			{/if}
			{#if book.price !== null}
				<span class="font-bold text-primary-deep">{t('category.price', { price: book.price })}</span>
			{/if}
			{#if book.quantity > 0}
				<span>{t('category.quantity', { count: book.quantity })}</span>
			{:else}
				<span class="font-bold text-sale">{t('category.outOfStock')}</span>
			{/if}
		</div>

		{#if book.library}
			<div class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-line pt-3 text-xs text-muted">
				<span class="font-bold text-ink" dir="auto">{t('category.libraryLabel', { name: book.library.name })}</span>
				{#if book.library.is_verified}
					<Badge tone="success">{t('category.verifiedLibrary')}</Badge>
				{/if}
				{#if book.library.is_partner}
					<Badge tone="info">{t('category.partnerLibrary')}</Badge>
				{/if}
			</div>
		{/if}
	</article>
</li>
