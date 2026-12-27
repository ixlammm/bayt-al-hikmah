<script lang="ts">
	import Store from '@lucide/svelte/icons/store';
	import Badge from '#lib/base/Badge.svelte';
	import BookGrid from '#lib/base/BookGrid.svelte';
	import Breadcrumb from '#lib/base/Breadcrumb.svelte';
	import Card from '#lib/base/Card.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Pagination from '#lib/base/Pagination.svelte';
	import CatalogueBookCard from '#lib/components/CatalogueBookCard.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	const library = $derived(data.page.library);
	const books = $derived(data.page.books);
	const meta = $derived(data.page.meta);
	const hrefFor = $derived((page: number) =>
		page === 1 ? `/stores/${library.slug}` : `/stores/${library.slug}?page=${page}`
	);
</script>

<svelte:head>
	<title>{library.name} · {t('brand')}</title>
	<meta name="description" content={library.description ?? t('stores.description')} />
</svelte:head>

<main class="w-full flex-grow">
	<div class="mx-auto flex w-full max-w-[1314px] flex-col gap-6 px-4 py-6 lg:px-8">
		<Card padding="none" class="overflow-hidden">
			{#if library.banner}
				<img
					src={library.banner}
					alt=""
					class="h-36 w-full object-cover sm:h-48"
					loading="eager"
				/>
			{:else}
				<div class="h-16 w-full bg-primary-tint sm:h-24"></div>
			{/if}
			<div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start sm:p-6">
				{#if library.picture}
					<img
						src={library.picture}
						alt={t('stores.pictureAlt', { name: library.name })}
						class="-mt-14 h-20 w-20 shrink-0 rounded-xl border-4 border-white object-cover shadow-sm sm:-mt-16 sm:h-24 sm:w-24"
					/>
				{:else}
					<span
						class="-mt-14 flex h-20 w-20 shrink-0 items-center justify-center rounded-xl border-4 border-white bg-primary-tint text-primary-deep shadow-sm sm:-mt-16 sm:h-24 sm:w-24"
						aria-hidden="true"
					>
						<Store class="h-9 w-9" strokeWidth={1.7} />
					</span>
				{/if}
				<div class="min-w-0 flex-1">
					<Breadcrumb
						items={[
							{ label: t('stores.home'), href: '/' },
							{ label: t('stores.title'), href: '/stores' },
							{ label: library.name }
						]}
						label={t('stores.breadcrumbLabel')}
					/>
					<h1 class="mt-2 font-serif text-3xl leading-tight font-bold text-primary-deep" dir="auto">
						{library.name}
					</h1>
					<div class="mt-2 flex flex-wrap items-center gap-1.5">
						{#if library.is_verified}
							<Badge tone="success">{t('stores.verified')}</Badge>
						{/if}
						{#if library.is_partner}
							<Badge tone="info">{t('stores.partner')}</Badge>
						{/if}
						<span class="text-xs text-muted">{t('stores.booksCount', { count: library.books_count })}</span>
					</div>
					{#if library.description}
						<p class="mt-3 max-w-3xl text-sm leading-loose text-ink/80" dir="auto">
							{library.description}
						</p>
					{/if}
				</div>
			</div>

			{#if (library.has_physical_location && library.physical_location) || (library.show_contact_details && (library.phone || library.email)) || library.links.length}
				<div class="grid gap-4 border-t border-line p-5 text-sm sm:grid-cols-2 lg:grid-cols-3 sm:p-6">
					{#if library.has_physical_location && library.physical_location}
						<div>
							<p class="text-xs font-bold text-muted">{t('stores.location')}</p>
							<p class="mt-1 text-ink" dir="auto">{library.physical_location}</p>
						</div>
					{/if}
					{#if library.show_contact_details && (library.phone || library.email)}
						<div>
							<p class="text-xs font-bold text-muted">{t('stores.contact')}</p>
							{#if library.phone}
								<p class="mt-1 text-ink">
									<a href={`tel:${library.phone}`} class="hover:underline" dir="ltr">{library.phone}</a>
								</p>
							{/if}
							{#if library.email}
								<p class="mt-1 text-ink">
									<a href={`mailto:${library.email}`} class="hover:underline" dir="ltr">{library.email}</a>
								</p>
							{/if}
						</div>
					{/if}
					{#if library.links.length}
						<div>
							<p class="text-xs font-bold text-muted">{t('stores.links')}</p>
							<ul class="mt-1 flex flex-wrap gap-2">
								{#each library.links as link}
									<li>
										<a
											href={link.url}
											target="_blank"
											rel="noopener noreferrer"
											class="text-xs font-bold text-primary-deep underline underline-offset-4 hover:text-primary"
											dir="ltr"
										>
											{link.label || link.platform || t('stores.website')}
										</a>
									</li>
								{/each}
							</ul>
						</div>
					{/if}
				</div>
			{/if}
		</Card>

		<div class="flex flex-wrap items-center justify-between gap-3">
			<h2 class="font-serif text-xl font-bold text-primary-deep">{t('stores.booksHeading')}</h2>
			<p class="text-sm text-muted">{t('stores.booksCount', { count: meta.total })}</p>
		</div>

		{#if books.length}
			<BookGrid label={t('stores.booksGridLabel', { name: library.name })}>
				{#each books as book (book.id)}
					<CatalogueBookCard {book} />
				{/each}
			</BookGrid>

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
				title={t('stores.emptyBooksTitle')}
				body={t('stores.emptyBooksBody')}
				class="rounded border border-line bg-surface"
			/>
		{/if}
	</div>
</main>

<Footer />
<CookieBanner />
