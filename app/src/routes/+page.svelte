<script lang="ts">
	import HeroCarousel from '#lib/components/HeroCarousel.svelte';
	import BookCardShelf from '#lib/components/BookCardShelf.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import SellerBanner from '#lib/components/SellerBanner.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import { heroSlides as fallbackHeroSlides, type HeroSlide } from '#lib/data/home';
	import { t } from '#lib/i18n';
	import { session } from '#lib/auth/session.svelte';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	const home = $derived(data.home);
	const hasStore = $derived(Boolean(data.store || session.store));
	const hero = $derived<HeroSlide[]>(
		data.home.hero === null
			? fallbackHeroSlides
			: data.home.hero.map((slide) => ({
					theme: slide.theme,
					eyebrow: slide.eyebrow ?? '',
					title: slide.title,
					subtitle: slide.subtitle ?? '',
					note: slide.note ?? undefined,
					cta: slide.cta ?? '',
					href: slide.href || '#',
					books: slide.books.map((book) => ({
						id: book.id,
						title: book.title,
						image: book.image,
						blur: book.image_blur,
						color: book.color,
						rotation: book.rotation,
						href: book.href,
						shop: book.library?.name ?? ''
					}))
				}))
	);
</script>

<svelte:head>
	<title>{t('page.title')}</title>
	<meta name="description" content={t('page.description')} />
</svelte:head>

<main class="w-full flex-grow">
	{#if hero.length}
		<HeroCarousel slides={hero} />
	{/if}

	<div
		class="flex w-full flex-shrink-0 flex-col items-center overflow-x-clip lg:mx-auto lg:min-h-screen lg:max-w-[1314px] lg:gap-6 lg:p-6 lg:px-8 lg:pt-3"
	>
		<div class="flex w-full flex-col items-center lg:max-w-[1250px]">
			<div class="grid h-full w-full grid-cols-1 gap-4 lg:grid-cols-2 lg:gap-x-6 lg:gap-y-10">
				{#if !hasStore}
					<SellerBanner />
				{/if}

				{#if home.books.length}
					<div class="col-span-1 my-3 flex w-full flex-col px-4 lg:col-span-2 lg:my-0 lg:px-0">
						<BookCardShelf title={t('home.latest')} books={home.books} />
					</div>
				{/if}

				{#each home.shelves as shelf (shelf.category.slug)}
					{#if shelf.books.length}
						<div class="col-span-1 my-3 flex w-full flex-col px-4 lg:col-span-2 lg:my-0 lg:px-0">
							<BookCardShelf
								title={shelf.category.name}
								titleHref={`/${shelf.category.slug}`}
								viewAllHref={`/${shelf.category.slug}`}
								books={shelf.books}
								suggestions={shelf.suggestions}
							/>
						</div>
					{/if}
				{/each}

				{#if home.books.length === 0 && home.shelves.length === 0}
					<div class="col-span-1 w-full px-4 lg:col-span-2 lg:px-0">
						<EmptyState
							title={t('home.emptyTitle')}
							body={t('home.emptyBody')}
							class="rounded border border-line bg-surface"
						/>
					</div>
				{/if}
			</div>
		</div>

		<section class="w-full px-4 pt-4 pb-12 text-black md:w-2/3 lg:px-0">
			<h1 class="mb-4 font-serif text-2xl leading-snug font-bold lg:text-3xl">
				{t('page.heading')}
			</h1>
			<p class="mb-4 text-[16px] leading-loose text-gray-700 last:mb-0">
				{@html t('page.intro')}
			</p>
			<p class="mb-4 text-[16px] leading-loose text-gray-700 last:mb-0">
				{@html t('page.seller')}
			</p>
			<p class="mb-4 text-[16px] leading-loose text-gray-700 last:mb-0">
				{t('page.apps')}
			</p>
		</section>
	</div>
</main>

<Footer />
<CookieBanner />
