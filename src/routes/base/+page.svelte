<script lang="ts">
	import BookOpen from '@lucide/svelte/icons/book-open';
	import {
		Alert,
		AuthCard,
		Badge,
		BookCard,
		BookCover,
		BookGrid,
		BookShelf,
		Breadcrumb,
		Button,
		Card,
		CategoryHero,
		Checkbox,
		Chip,
		CollapsibleText,
		Container,
		Divider,
		EmptyState,
		Field,
		FilterMenu,
		Input,
		ListCard,
		ListHero,
		Pagination,
		PasswordInput,
		Price,
		ProductDetails,
		ProductFormatCard,
		Prose,
		RatingStars,
		Select,
		Spinner,
		SponsoredCard,
		Textarea,
		TrustPanel
	} from '#lib/base';
	import type { BookSummary, CoverBook, ListSummary, SponsoredItem } from '#lib/base';
	import { content, t } from '#lib/i18n';
	import { listRows, sponsoredTitles } from '#lib/data/home';

	const showcase = content.baseShowcase;

	const cards: BookSummary[] = listRows[0].books.slice(0, 5).map((book, i) => ({
		...book,
		href: '#',
		authors: showcase.author,
		format: i % 2 === 0 ? showcase.hardcover : showcase.paperback,
		price: showcase.price,
		compareAtPrice: showcase.compareAt,
		badge: i === 0 ? showcase.badge : undefined,
		status: (i === 2 ? 'preorder' : i === 3 ? 'backorder' : 'in-stock') as BookSummary['status']
	}));

	const shelfBooks: CoverBook[] = listRows[1].books.map((book) => ({ ...book, href: '#' }));

	const list: ListSummary = {
		title: showcase.listTitle,
		href: '#',
		curator: showcase.curator,
		curatorHref: '#',
		curatorIcon: listRows[0].curatorIcon,
		count: listRows[0].count,
		books: shelfBooks.slice(0, 3)
	};

	const sponsored: SponsoredItem = {
		...sponsoredTitles[0],
		href: '#',
		ctaLabel: t('sponsored.learnMore'),
		background: '#f3ece1'
	};

	const trustFeatures = showcase.features.map((text) => ({ text }));
	const payments = showcase.payments.map((name) => ({
		src: `https://placehold.co/37x25/ffffff/5c4a33?text=${name}`,
		alt: t('footer.paymentCardAlt')
	}));

	const colorTokens = [
		'primary',
		'primary-hover',
		'primary-deep',
		'espresso',
		'egg',
		'primary-soft',
		'green',
		'sale',
		'ink',
		'muted',
		'line',
		'surface'
	];

	let email = $state('');
	let password = $state('');
	let message = $state('');
	let format = $state('hardcover');
	let selectedFormats = $state<string[]>(['hardcover']);
	let remember = $state(true);
	let added = $state('');

	function handleAdd(book: BookSummary) {
		added = t('base.addedToCart', { title: book.title });
	}
</script>

<svelte:head>
	<title>{t('showcase.title')} · {t('brand')}</title>
	<meta name="description" content={t('showcase.intro')} />
</svelte:head>

<div class="bg-primary-tint py-12">
	<Container>
		<p class="text-sm font-bold text-primary">{t('brand')} · base</p>
		<h1 class="mt-2 font-serif text-3xl leading-tight font-bold text-ink lg:text-5xl">
			{t('showcase.title')}
		</h1>
		<p class="mt-4 max-w-2xl text-sm leading-loose text-muted lg:text-base">
			{t('showcase.intro')}
		</p>
	</Container>
</div>

<Container class="pb-20">
	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.foundations')}</h2>

		<div class="grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
			{#each colorTokens as token}
				<div class="flex flex-col gap-2">
					<span
						class="h-16 w-full rounded-lg border border-line"
						style="background-color: var(--color-{token})"
					></span>
					<span class="text-[11px] font-bold text-muted">{token}</span>
				</div>
			{/each}
		</div>

		<div class="mt-8 grid gap-6 lg:grid-cols-2">
			<Card padding="lg">
				<p class="text-xs font-bold tracking-wide text-muted">font-serif</p>
				<p class="mt-1 font-serif text-3xl leading-tight font-bold text-ink">طلب العلم يبدأ بكتاب</p>
				<p class="mt-3 text-base leading-loose text-ink">
					يجمع كتابك طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين في مكان واحد.
				</p>
				<p class="mt-3 text-sm leading-relaxed text-muted">
					نص ثانوي للتوضيح والوصف، بخط أصغر ولون أهدأ.
				</p>
			</Card>

			<Card padding="lg">
				<p class="text-xs font-bold tracking-wide text-muted">Ratings · Prices · Dividers</p>
				<RatingStars value={4.8} count="(128)" label="4.8 / 5" class="mt-2" />
				<Price value={showcase.price} compareAt={showcase.compareAt} class="mt-4" size="lg" />
				<Divider label={t('mobileMenu.or')} class="my-5" />
				<p class="text-sm text-muted">{t('base.freeShipping')} · {t('base.returns')}</p>
			</Card>
		</div>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.actions')}</h2>

		<div class="flex flex-wrap items-center gap-3">
			<Button>{t('base.addToCart')}</Button>
			<Button variant="sale">{t('base.preOrder')}</Button>
			<Button variant="outline">{t('base.addToWishlist')}</Button>
			<Button variant="secondary">{t('base.format')}</Button>
			<Button variant="ghost">{t('base.clear')}</Button>
			<Button variant="link">{t('base.readMore')}</Button>
		</div>

		<div class="mt-5 flex flex-wrap items-center gap-3">
			<Button size="sm" variant="outline">{t('base.previous')}</Button>
			<Button size="md" variant="outline">{t('base.next')}</Button>
			<Button size="lg" variant="outline">{t('base.apply')}</Button>
			<Button size="xl" variant="sale">{t('base.addToCart')}</Button>
			<Button disabled>{t('base.clear')}</Button>
		</div>

		<div class="mt-6 flex flex-wrap items-center gap-2">
			<Badge>{t('base.format')}</Badge>
			<Badge tone="brand">{t('base.freeShipping')}</Badge>
			<Badge tone="sale">{showcase.badge}</Badge>
			<Badge tone="success">{t('base.sponsored')}</Badge>
			<Badge tone="warning">{t('base.backorder')}</Badge>
			<Badge tone="info">{t('base.preOrder')}</Badge>
			<Badge tone="outline">{t('base.productDetails')}</Badge>
		</div>

		<div class="mt-6 flex flex-wrap items-center gap-2">
			<Chip active>{t('base.format')}</Chip>
			<Chip>{showcase.hardcover}</Chip>
			<Chip count={12}>{showcase.paperback}</Chip>
			<Chip count={5}>{showcase.ebook}</Chip>
		</div>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.forms')}</h2>

		<Card padding="lg" class="max-w-3xl">
			<form class="grid gap-5 sm:grid-cols-2" onsubmit={(event) => event.preventDefault()}>
				<Field label={t('base.auth.email')} for="base-email" required class="sm:col-span-2">
					<Input
						id="base-email"
						type="email"
						bind:value={email}
						placeholder={t('showcase.emailPlaceholder')}
						autocomplete="email"
					/>
				</Field>

				<Field label={t('base.auth.password')} for="base-password">
					<PasswordInput id="base-password" bind:value={password} placeholder={t('showcase.passwordPlaceholder')} />
				</Field>

				<Field label={t('base.format')} for="base-format">
					<Select
						id="base-format"
						bind:value={format}
						options={showcase.formats.map((item) => ({ label: item.label, value: item.value }))}
					/>
				</Field>

				<Field label={t('base.message')} for="base-message" class="sm:col-span-2">
					<Textarea id="base-message" bind:value={message} rows={4} />
				</Field>

				<Checkbox bind:checked={remember} label={t('showcase.remember')} class="sm:col-span-2" />

				<div class="flex flex-wrap gap-3 sm:col-span-2">
					<Button type="submit">{t('base.apply')}</Button>
					<Button type="button" variant="outline">{t('base.clear')}</Button>
				</div>
			</form>
		</Card>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.books')}</h2>

		{#if added}
			<Alert tone="success" class="mb-6">{added}</Alert>
		{/if}

		<BookGrid label={t('showcase.bookGridLabel')}>
			{#each cards as book}
				<BookCard {book} onAdd={handleAdd} />
			{/each}
		</BookGrid>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.shelf')}</h2>

		<BookShelf
			title={showcase.listTitle}
			titleHref="#"
			curator={showcase.curator}
			curatorHref="#"
			curatorIcon={listRows[0].curatorIcon}
			viewAllHref="#"
			books={shelfBooks}
		/>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.cards')}</h2>

		<div class="grid gap-6 lg:grid-cols-2">
			<ListCard {list} />
			<SponsoredCard item={sponsored} />
		</div>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.heroes')}</h2>

		{#snippet crumbs()}
			<Breadcrumb
				items={[{ label: t('brand'), href: '/' }, { label: t('showcase.books') }]}
				label={t('showcase.heroes')}
			/>
		{/snippet}

		<CategoryHero
			title={showcase.categoryTitle}
			description={showcase.categoryDescription}
			breadcrumb={crumbs}
		/>

		<ListHero
			title={showcase.listTitle}
			description={showcase.listDescription}
			curator={showcase.curator}
			curatorHref="#"
			curatorIcon={listRows[0].curatorIcon}
			covers={shelfBooks}
			class="mt-8"
		/>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.filters')}</h2>

		<div class="flex flex-wrap items-center gap-3">
			<FilterMenu
				label={t('base.format')}
				options={showcase.formats}
				bind:selected={selectedFormats}
			/>
			<span class="text-sm text-muted">
				{selectedFormats.length.toString()} · {t('base.filters')}
			</span>
		</div>

		<Pagination page={2} pages={12} class="mt-8" />
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.product')}</h2>

		<div class="grid gap-8 lg:grid-cols-[300px_1fr] lg:gap-12">
			<div class="flex flex-col items-center gap-6 lg:sticky lg:top-44 lg:self-start">
				<div class="w-full max-w-[300px]">
					<BookCover
						src={cards[0].image}
						title={cards[0].title}
						href={cards[0].href}
						variant="plain"
					/>
				</div>
			</div>

			<div class="flex flex-col gap-6">
				<div>
					<h3 class="font-serif text-3xl leading-tight font-bold text-ink lg:text-4xl">
						{cards[0].title}
					</h3>
					<p class="mt-2 text-base text-ink lg:text-lg">{showcase.listDescription}</p>
					<p class="mt-2 text-sm text-primary-deep">{showcase.author}</p>
				</div>

				<div class="flex flex-col gap-3 sm:flex-row">
					<ProductFormatCard label={showcase.hardcover} price={showcase.price} compareAt={showcase.compareAt} selected />
					<ProductFormatCard label={showcase.paperback} price={showcase.price} status="backorder" />
					<ProductFormatCard label={showcase.ebook} price={showcase.price} />
				</div>

				<div class="grid gap-3 sm:grid-cols-2">
					<Button variant="sale" size="xl" onclick={() => handleAdd(cards[0])}>
						{t('base.addToCart')}
					</Button>
					<Button variant="outline" size="xl" href="#">{t('base.addToWishlist')}</Button>
				</div>

				<TrustPanel
					features={trustFeatures}
					{payments}
					paymentsLabel={t('footer.paymentsTitle')}
				/>

				<div>
					<h4 class="font-serif text-xl font-bold text-ink">{t('base.description')}</h4>
					<CollapsibleText class="mt-2">
						<Prose>
							{#each showcase.description as paragraph}
								<p>{paragraph}</p>
							{/each}
						</Prose>
					</CollapsibleText>
				</div>

				<ProductDetails rows={showcase.details} />
			</div>
		</div>
	</section>

	<section class="border-b border-line py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.auth')}</h2>

		{#snippet authFooter()}
			<a href="#" class="font-bold text-primary-deep hover:underline">{t('showcase.signup')}</a>
		{/snippet}

		<AuthCard
			title={showcase.authTitle}
			description={showcase.authDescription}
			footer={authFooter}
		>
			<form class="flex flex-col gap-5" onsubmit={(event) => event.preventDefault()}>
				<Field label={t('base.auth.email')} for="login-email" required>
					<Input
						id="login-email"
						type="email"
						bind:value={email}
						placeholder={t('showcase.emailPlaceholder')}
						autocomplete="email"
					/>
				</Field>

				<Field label={t('base.auth.password')} for="login-password" required>
					<PasswordInput
						id="login-password"
						bind:value={password}
						placeholder={t('showcase.passwordPlaceholder')}
					/>
				</Field>

				<div class="flex items-center justify-between gap-3">
					<Checkbox bind:checked={remember} label={t('showcase.remember')} />
					<a href="#" class="text-xs font-bold text-primary-deep hover:underline">{t('showcase.forgot')}</a>
				</div>

				<Button type="submit" fullWidth>{t('showcase.login')}</Button>
				<Divider label={t('mobileMenu.or')} />
				<Button variant="outline" href="#" fullWidth>{t('showcase.signup')}</Button>
			</form>
		</AuthCard>
	</section>

	<section class="py-10">
		<h2 class="mb-6 font-serif text-2xl font-bold text-ink">{t('showcase.states')}</h2>

		<div class="grid gap-4 lg:grid-cols-2">
			<Alert tone="info" title={t('base.freeShipping')}>{t('showcase.intro')}</Alert>
			<Alert tone="success" title={t('base.addedToCart', { title: cards[0].title })}>{showcase.listDescription}</Alert>
			<Alert tone="warning" title={t('base.backorder')}>{t('base.sponsoredTooltip')}</Alert>
			<Alert tone="error" title={t('base.auth.required')}>{t('showcase.emptyBody')}</Alert>
		</div>

		<div class="mt-8 flex flex-wrap items-center gap-6">
			<Spinner label={t('base.apply')} />
			<RatingStars value={4} count="(62)" label="4 / 5" />
			<Badge tone="outline">{t('base.productDetails')}</Badge>
		</div>

		{#snippet emptyIcon()}
			<BookOpen />
		{/snippet}

		<EmptyState
			title={t('showcase.emptyTitle')}
			body={t('showcase.emptyBody')}
			icon={emptyIcon}
			class="mt-6 rounded-lg border border-dashed border-line"
		>
			<Button variant="outline">{t('showcase.emptyAction')}</Button>
		</EmptyState>
	</section>
</Container>
