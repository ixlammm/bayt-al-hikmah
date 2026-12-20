<script lang="ts">
	import Badge from '#lib/base/Badge.svelte';
	import BookCover from '#lib/base/BookCover.svelte';
	import { t } from '#lib/i18n';
	import type { CategoryBook } from '#lib/types/catalogue';

	let { book }: { book: CategoryBook } = $props();

	const authors = $derived(book.authors.length ? book.authors.join(t('category.authorSeparator')) : '');
</script>

<li class="grid list-none grid-cols-1 items-stretch">
	<article
		class="flex h-full flex-col rounded-card border border-line bg-white p-3 transition-shadow hover:shadow-card"
	>
		{#if book.cover}
			<BookCover src={book.cover} title={book.title} href={`/books/${book.id}`} />
		{:else}
			<a
				href={`/books/${book.id}`}
				class="flex h-[240px] w-full items-center justify-center rounded border border-line bg-surface p-6 text-center"
			>
				<span class="line-clamp-4 font-serif text-lg leading-snug font-bold text-primary-deep" dir="auto">
					{book.title}
				</span>
			</a>
		{/if}

		<div class="mt-3 flex flex-1 flex-col">
			<a href={`/books/${book.id}`} class="block">
				<h3
					class="line-clamp-2 text-[16px] leading-tight font-bold tracking-tight text-ink hover:underline"
					dir="auto"
				>
					{book.title}
				</h3>
			</a>

			{#if authors}
				<p class="mt-1 line-clamp-2 text-sm text-ink/80" dir="auto">{authors}</p>
			{/if}

			<div class="mt-3 flex flex-wrap items-center justify-between gap-2">
				{#if book.price !== null}
					<span class="font-serif text-lg font-bold text-primary-deep">
						{t('category.price', { price: book.price })}
					</span>
				{/if}
				{#if book.quantity > 0}
					<Badge tone="success">{t('book.inStock', { count: book.quantity })}</Badge>
				{:else}
					<Badge tone="sale">{t('book.outOfStock')}</Badge>
				{/if}
			</div>

			{#if book.volumes_count > 0 || book.paper_quality || book.verifier || book.publisher}
				<dl
					class="mt-3 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 rounded-lg border border-line bg-surface px-3 py-2.5 text-xs"
				>
					{#if book.volumes_count > 0}
						<dt class="text-muted">{t('category.labels.volumes')}</dt>
						<dd class="text-end font-bold text-ink/90">{book.volumes_count}</dd>
					{/if}
					{#if book.paper_quality}
						<dt class="text-muted">{t('category.labels.paperQuality')}</dt>
						<dd class="text-end font-bold text-ink/90" dir="auto">{book.paper_quality}</dd>
					{/if}
					{#if book.verifier}
						<dt class="text-muted">{t('category.labels.verifier')}</dt>
						<dd class="text-end font-bold text-ink/90" dir="auto">{book.verifier}</dd>
					{/if}
					{#if book.publisher}
						<dt class="text-muted">{t('category.labels.publisher')}</dt>
						<dd class="text-end font-bold text-ink/90" dir="auto">{book.publisher}</dd>
					{/if}
				</dl>
			{/if}

			{#if book.library}
				<div class="mt-auto flex flex-wrap items-center gap-1.5 border-t border-line pt-3">
					<a
						href={`/stores/${book.library.slug}`}
						class="text-xs font-bold text-ink hover:text-primary-deep hover:underline"
						dir="auto"
					>
						{t('category.libraryLabel', { name: book.library.name })}
					</a>
					{#if book.library.is_verified}
						<Badge tone="success">{t('category.verifiedLibrary')}</Badge>
					{/if}
					{#if book.library.is_partner}
						<Badge tone="info">{t('category.partnerLibrary')}</Badge>
					{/if}
				</div>
			{/if}
		</div>
	</article>
</li>
