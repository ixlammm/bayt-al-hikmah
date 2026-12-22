<script lang="ts">
	import { blurStyle } from '#lib/blur';
	import Alert from '#lib/base/Alert.svelte';
	import Badge from '#lib/base/Badge.svelte';
	import Breadcrumb from '#lib/base/Breadcrumb.svelte';
	import Button from '#lib/base/Button.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import ProductDetails from '#lib/base/ProductDetails.svelte';
	import Prose from '#lib/base/Prose.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	const book = $derived(data.book);

	let available = $state(0);
	let quantity = $state('1');
	let fullName = $state('');
	let phone = $state('');
	let submitting = $state(false);
	let error = $state('');
	let fieldErrors = $state<{ quantity?: string; fullName?: string; phone?: string }>({});
	let success = $state<{ id: number; total_price: number; customer_phone: string } | null>(null);

	$effect(() => {
		available = book.quantity;
	});

	const purchasable = $derived(book.price !== null && available > 0);
	const total = $derived(
		book.price !== null && Number.isFinite(Number(quantity)) ? book.price * Number(quantity) : null
	);
	const authors = $derived(
		book.authors.length ? book.authors.join(t('category.authorSeparator')) : ''
	);

	const detailRows = $derived.by(() => {
		const rows: { label: string; value: string }[] = [];
		if (book.volumes_count > 0) {
			rows.push({ label: t('book.detailsRows.volumes'), value: String(book.volumes_count) });
		}
		if (book.paper_quality) {
			rows.push({ label: t('book.detailsRows.paperQuality'), value: book.paper_quality });
		}
		if (book.verifier) {
			rows.push({ label: t('book.detailsRows.verifier'), value: book.verifier });
		}
		if (book.publisher) {
			rows.push({ label: t('book.detailsRows.publisher'), value: book.publisher });
		}
		rows.push({ label: t('book.detailsRows.quantity'), value: String(available) });
		if (book.price !== null) {
			rows.push({ label: t('book.detailsRows.price'), value: t('book.price', { price: book.price }) });
		}
		if (book.library) {
			rows.push({ label: t('book.detailsRows.store'), value: book.library.name });
		}
		return rows;
	});

	async function buy() {
		const next: { quantity?: string; fullName?: string; phone?: string } = {};
		const qty = Number(quantity);
		const name = fullName.trim();
		const phoneValue = phone.trim();

		if (!Number.isInteger(qty) || qty < 1 || qty > available) {
			next.quantity =
				available > 0 ? t('book.errors.quantityRange', { max: available }) : t('book.outOfStock');
		}
		if (name.length < 2) next.fullName = t('book.errors.nameRequired');
		if (!/^[0-9\u0660-\u0669\u06F0-\u06F9+\s().\-]{6,}$/.test(phoneValue)) {
			next.phone = t('book.errors.phoneInvalid');
		}

		fieldErrors = next;
		if (Object.keys(next).length > 0) return;

		submitting = true;
		error = '';
		success = null;

		try {
			const response = await fetch('/api/orders', {
				method: 'POST',
				headers: { accept: 'application/json', 'content-type': 'application/json' },
				body: JSON.stringify({
					book_id: book.id,
					quantity: qty,
					customer_name: name,
					customer_phone: phoneValue
				})
			});
			const payload = (await response.json().catch(() => null)) as {
				order?: { id: number; total_price: number; customer_phone: string };
				remaining_quantity?: number;
				errors?: Record<string, string[]>;
			} | null;

			if (response.status === 201 && payload?.order) {
				available = payload.remaining_quantity ?? Math.max(0, available - qty);
				success = payload.order;
				quantity = '1';
				fullName = '';
				phone = '';
				return;
			}

			if (response.status === 422 && payload?.errors) {
				const mapped: { quantity?: string; fullName?: string; phone?: string } = {};
				if (payload.errors.quantity) mapped.quantity = t('book.errors.quantityInvalid');
				if (payload.errors.customer_name) mapped.fullName = t('book.errors.nameRequired');
				if (payload.errors.customer_phone) mapped.phone = t('book.errors.phoneInvalid');
				fieldErrors = mapped;
				if (Object.keys(mapped).length === 0) error = t('book.notAvailable');
				return;
			}

			if (response.status === 429) error = t('book.errors.tooMany');
			else if (response.status === 403) error = t('book.errors.blocked');
			else error = t('book.errors.failed');
		} catch {
			error = t('book.errors.failed');
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>{t('book.title', { title: book.title })}</title>
	<meta name="description" content={book.details ?? book.title} />
</svelte:head>

<main class="w-full flex-grow bg-surface">
	<Container size="page" class="flex flex-col gap-6 py-6">
		<Breadcrumb
			items={[{ label: t('category.home'), href: '/' }, { label: book.title }]}
			label={t('category.breadcrumbLabel')}
		/>

		<div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,320px)_minmax(0,1fr)]">
			<div class="w-full max-w-[320px] justify-self-center lg:justify-self-start">
				<div class="relative aspect-[2/3] w-full overflow-hidden rounded-card border border-line bg-surface">
					{#if book.cover}
						<img
							src={book.cover}
							alt={t('base.coverAlt', { title: book.title })}
							style={blurStyle(book.cover_blur)}
							class="h-full w-full object-cover"
						/>
					{:else}
						<div class="flex h-full w-full items-center justify-center p-6 text-center">
							<span class="font-serif text-xl leading-snug font-bold text-primary-deep" dir="auto">
								{book.title}
							</span>
						</div>
					{/if}
				</div>
				{#if book.library}
					<Card padding="md" class="mt-4">
						<p class="text-xs font-bold text-muted">{t('book.store')}</p>
						<p class="mt-1 font-serif text-lg font-bold text-primary-deep" dir="auto">
							{book.library.name}
						</p>
						<div class="mt-1 flex flex-wrap gap-1.5">
							{#if book.library.is_verified}
								<Badge tone="success">{t('stores.verified')}</Badge>
							{/if}
							{#if book.library.is_partner}
								<Badge tone="info">{t('stores.partner')}</Badge>
							{/if}
						</div>
						<Button
							href={`/stores/${book.library.slug}`}
							variant="outline"
							size="sm"
							shape="rounded"
							class="mt-3"
						>
							{t('book.viewStore')}
						</Button>
					</Card>
				{/if}
			</div>

			<div class="flex min-w-0 flex-col gap-6">
				<div class="flex flex-col gap-3">
					<h1 class="font-serif text-3xl leading-snug font-bold text-ink lg:text-4xl" dir="auto">
						{book.title}
					</h1>
					{#if authors}
						<p class="text-base text-ink/80" dir="auto">{authors}</p>
					{/if}
					<div class="flex flex-wrap items-center gap-2">
						{#if book.price !== null}
							<span class="font-serif text-2xl font-bold text-primary-deep">
								{t('book.price', { price: book.price })}
							</span>
						{:else}
							<span class="text-sm font-bold text-muted">{t('book.priceTbd')}</span>
						{/if}
						{#if available > 0}
							<Badge tone="success">{t('book.inStock', { count: available })}</Badge>
						{:else}
							<Badge tone="sale">{t('book.outOfStock')}</Badge>
						{/if}
					</div>
					{#if book.categories.length}
						<ul class="flex flex-wrap items-center gap-2" aria-label={t('book.categoriesLabel')}>
							{#each book.categories as category}
								<li>
									<a
										href={`/${category.slug}`}
										class="inline-flex rounded-full border border-line bg-white px-3 py-1 text-xs font-bold text-ink transition-colors hover:border-primary/60 hover:text-primary-deep"
									>
										{category.name}
									</a>
								</li>
							{/each}
						</ul>
					{/if}
				</div>

				{#if book.details_html}
					<section class="flex flex-col gap-2">
						<h2 class="font-serif text-xl font-bold text-ink">{t('book.details')}</h2>
						<Prose>{@html book.details_html}</Prose>
					</section>
				{/if}

				<Card padding="lg">
					<ProductDetails rows={detailRows} title={t('book.detailsLabel')} />
				</Card>

				<Card padding="lg" class="border-primary-soft bg-primary-tint">
					<h2 class="font-serif text-xl font-bold text-primary-deep">{t('book.purchaseTitle')}</h2>
					<p class="mt-1 text-sm leading-relaxed text-muted">{t('book.purchaseHint')}</p>

					{#if success}
						<Alert tone="success" title={t('book.successTitle')} class="mt-4">
							{t('book.successBody', {
								id: success.id,
								total: success.total_price,
								phone: success.customer_phone
							})}
						</Alert>
					{/if}

					{#if error}
						<Alert tone="error" class="mt-4">{error}</Alert>
					{/if}

					{#if !purchasable}
						<Alert tone="warning" class="mt-4">{t('book.notAvailable')}</Alert>
					{/if}

					<form
						class="mt-5 flex flex-col gap-4"
						novalidate
						onsubmit={(event) => {
							event.preventDefault();
							void buy();
						}}
					>
						<div class="grid gap-4 sm:grid-cols-2">
							<Field
								label={t('book.quantity')}
								for="order-quantity"
								required
								error={fieldErrors.quantity}
							>
								<Input
									id="order-quantity"
									type="number"
									bind:value={quantity}
									min={1}
									max={Math.max(1, available)}
									step={1}
									inputmode="numeric"
									required
									disabled={submitting || !purchasable}
									invalid={!!fieldErrors.quantity}
								/>
							</Field>

							<Field
								label={t('book.fullName')}
								for="order-name"
								required
								error={fieldErrors.fullName}
							>
								<Input
									id="order-name"
									bind:value={fullName}
									placeholder={t('book.fullNamePlaceholder')}
									autocomplete="name"
									required
									disabled={submitting || !purchasable}
									invalid={!!fieldErrors.fullName}
								/>
							</Field>

							<Field
								label={t('book.phone')}
								for="order-phone"
								required
								error={fieldErrors.phone}
								class="sm:col-span-2"
							>
								<Input
									id="order-phone"
									type="tel"
									bind:value={phone}
									placeholder={t('book.phonePlaceholder')}
									autocomplete="tel"
									inputmode="tel"
									required
									disabled={submitting || !purchasable}
									invalid={!!fieldErrors.phone}
								/>
							</Field>
						</div>

						<div class="flex flex-wrap items-center justify-between gap-4 border-t border-line pt-4">
							{#if total !== null}
								<p class="font-serif text-lg font-bold text-primary-deep">
									{t('book.total', { total })}
								</p>
							{/if}
							<Button
								type="submit"
								size="lg"
								shape="rounded"
								disabled={submitting || !purchasable}
							>
								{submitting ? t('book.submitting') : t('book.submit')}
							</Button>
						</div>
					</form>
				</Card>
			</div>
		</div>
	</Container>
</main>

<Footer />
<CookieBanner />
