<script lang="ts">
	import CategoryHero from '#lib/base/CategoryHero.svelte';
	import Breadcrumb from '#lib/base/Breadcrumb.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Pagination from '#lib/base/Pagination.svelte';
	import LibraryCard from '#lib/components/LibraryCard.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	const libraries = $derived(data.page.libraries);
	const meta = $derived(data.page.meta);
	const hrefFor = $derived((page: number) => (page === 1 ? '/stores' : `/stores?page=${page}`));
</script>

{#snippet breadcrumb()}
	<Breadcrumb
		items={[{ label: t('category.home'), href: '/' }, { label: t('stores.title') }]}
		label={t('stores.breadcrumbLabel')}
	/>
{/snippet}

<svelte:head>
	<title>{t('stores.title')} · {t('brand')}</title>
	<meta name="description" content={t('stores.description')} />
</svelte:head>

<main class="w-full flex-grow">
	<div class="mx-auto flex w-full max-w-[1314px] flex-col gap-6 px-4 py-6 lg:px-8">
		<CategoryHero title={t('stores.title')} description={t('stores.description')} {breadcrumb} />

		<div class="flex flex-wrap items-center justify-between gap-3">
			<h2 class="font-serif text-xl font-bold text-primary-deep">{t('stores.title')}</h2>
			<p class="text-sm text-muted">{t('stores.count', { count: meta.total })}</p>
		</div>

		{#if libraries.length}
			<ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label={t('stores.gridLabel')}>
				{#each libraries as library (library.id)}
					<li class="list-none">
						<LibraryCard {library} />
					</li>
				{/each}
			</ul>

			{#if meta.last_page > 1}
				<Pagination
					page={meta.current_page}
					pages={meta.last_page}
					{hrefFor}
					label={t('stores.paginationLabel')}
					previousLabel={t('stores.previous')}
					nextLabel={t('stores.next')}
				/>
			{/if}
		{:else}
			<EmptyState
				title={t('stores.emptyTitle')}
				body={t('stores.emptyBody')}
				class="rounded border border-line bg-surface"
			/>
		{/if}
	</div>
</main>

<Footer />
<CookieBanner />
