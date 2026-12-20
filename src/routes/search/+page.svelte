<script lang="ts">
	import Alert from '#lib/base/Alert.svelte';
	import BookGrid from '#lib/base/BookGrid.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import SearchField from '#lib/base/SearchField.svelte';
	import CatalogueBookCard from '#lib/components/CatalogueBookCard.svelte';
	import LibraryCard from '#lib/components/LibraryCard.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	let query = $state('');
	$effect(() => {
		query = data.q;
	});

	const results = $derived(data.results);
	const total = $derived(
		results.meta.books_total + results.meta.libraries_total + results.meta.categories_total
	);
</script>

<svelte:head>
	<title>
		{data.q ? t('search.resultsFor', { query: data.q }) : t('search.title')} · {t('brand')}
	</title>
	<meta name="description" content={t('search.label')} />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-8 lg:py-10">
	<div class="mx-auto flex w-full max-w-[1048px] flex-col gap-8">
		<div class="flex flex-col items-start gap-4">
			<h1 class="font-serif text-3xl font-bold text-primary-deep">{t('search.heading')}</h1>
			<SearchField
				bind:value={query}
				name="q"
				action="/search"
				size="lg"
				placeholder={t('search.placeholder')}
				label={t('search.label')}
				submitLabel={t('search.submit')}
				class="max-w-2xl bg-white"
			/>
		</div>

		{#if data.unavailable}
			<Alert tone="error">{t('search.unavailable')}</Alert>
		{:else if !data.q}
			<EmptyState
				title={t('search.emptyQueryTitle')}
				body={t('search.emptyQueryBody')}
				class="rounded border border-line bg-white"
			/>
		{:else}
			<p class="text-sm text-muted">
				{t('search.resultsFor', { query: data.q })} · {t('search.resultsCount', { count: total })}
			</p>

			{#if total === 0}
				<EmptyState
					title={t('search.emptyTitle')}
					body={t('search.emptyBody', { query: data.q })}
					class="rounded border border-line bg-white"
				/>
			{:else}
				{#if results.categories.length}
					<section class="flex flex-col gap-3">
						<h2 class="font-serif text-xl font-bold text-primary-deep">
							{t('search.categoriesHeading')}
						</h2>
						<ul class="flex flex-wrap gap-2">
							{#each results.categories as category}
								<li>
									<a
										href={`/${category.slug}`}
										class="inline-flex rounded-full border border-line bg-white px-4 py-2 text-sm font-bold text-ink transition-colors hover:border-primary/60 hover:text-primary-deep"
									>
										{category.name}
									</a>
								</li>
							{/each}
						</ul>
					</section>
				{/if}

				{#if results.libraries.length}
					<section class="flex flex-col gap-4">
						<h2 class="font-serif text-xl font-bold text-primary-deep">
							{t('search.librariesHeading')}
						</h2>
						<ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
							{#each results.libraries as library (library.id)}
								<li class="list-none">
									<LibraryCard {library} />
								</li>
							{/each}
						</ul>
					</section>
				{/if}

				{#if results.books.length}
					<section class="flex flex-col gap-4">
						<h2 class="font-serif text-xl font-bold text-primary-deep">
							{t('search.booksHeading')}
						</h2>
						<BookGrid label={t('search.resultsFor', { query: data.q })}>
							{#each results.books as book (book.id)}
								<CatalogueBookCard {book} />
							{/each}
						</BookGrid>
					</section>
				{/if}
			{/if}
		{/if}
	</div>
</main>

<Footer />
<CookieBanner />
