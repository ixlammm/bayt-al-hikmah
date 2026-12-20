<script lang="ts">
	import CategoryHero from '#lib/base/CategoryHero.svelte';
	import Breadcrumb from '#lib/base/Breadcrumb.svelte';
	import BookGrid from '#lib/base/BookGrid.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Pagination from '#lib/base/Pagination.svelte';
	import CatalogueBookCard from '#lib/components/CatalogueBookCard.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	const category = $derived(data.page.category);
	const books = $derived(data.page.books);
	const meta = $derived(data.page.meta);

	const hrefFor = $derived((page: number) =>
		page === 1 ? `/${category.slug}` : `/${category.slug}?page=${page}`
	);
</script>

{#snippet breadcrumb()}
	<Breadcrumb
		items={[{ label: t('category.home'), href: '/' }, { label: category.name }]}
		label={t('category.breadcrumbLabel')}
	/>
{/snippet}

<svelte:head>
	<title>{t('category.title', { name: category.name })}</title>
	<meta
		name="description"
		content={category.description ?? t('category.description', { name: category.name })}
	/>
</svelte:head>

<main class="w-full flex-grow">
	<div class="mx-auto flex w-full max-w-[1314px] flex-col gap-6 px-4 py-6 lg:px-8">
		<CategoryHero
			title={category.name}
			description={category.description ?? t('category.description', { name: category.name })}
			{breadcrumb}
		/>

		<div class="flex flex-wrap items-center justify-between gap-3">
			<h2 class="font-serif text-xl font-bold text-primary-deep">
				{t('category.heading')}
			</h2>
			<p class="text-sm text-muted">{t('category.bookCount', { count: meta.total })}</p>
		</div>

		{#if books.length}
			<BookGrid label={t('category.gridLabel', { name: category.name })}>
				{#each books as book (book.id)}
					<CatalogueBookCard {book} />
				{/each}
			</BookGrid>

			{#if meta.last_page > 1}
				<Pagination
					page={meta.current_page}
					pages={meta.last_page}
					{hrefFor}
					label={t('category.paginationLabel')}
					previousLabel={t('category.previous')}
					nextLabel={t('category.next')}
				/>
			{/if}
		{:else}
			<EmptyState
				title={t('category.emptyTitle')}
				body={t('category.emptyBody')}
				class="rounded border border-line bg-surface"
			/>
		{/if}
	</div>
</main>

<Footer />
<CookieBanner />
