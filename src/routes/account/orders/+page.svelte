<script lang="ts">
	import { goto } from '$app/navigation';
	import type { User } from 'firebase/auth';
	import Alert from '#lib/base/Alert.svelte';
	import Badge from '#lib/base/Badge.svelte';
	import Button from '#lib/base/Button.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Spinner from '#lib/base/Spinner.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import { session } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';
	import { fetchOrders, type SellerOrder } from '#lib/store/orders';

	let orders = $state<SellerOrder[]>([]);
	let loading = $state(true);
	let error = $state('');
	let loadedFor = '';

	$effect(() => {
		if (!session.ready) return;
		if (!session.signedIn) {
			void goto('/login');
			return;
		}
		if (!session.store) {
			void goto('/register');
			return;
		}

		const user = session.user;
		if (!user || loadedFor === user.uid) return;

		loadedFor = user.uid;
		void load(user);
	});

	async function load(user: User) {
		loading = true;
		error = '';
		try {
			orders = await fetchOrders(user);
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			loading = false;
		}
	}

	function formatDate(value: string | null): string {
		if (!value) return '';
		const date = new Date(value);
		if (Number.isNaN(date.getTime())) return '';
		return new Intl.DateTimeFormat('ar', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
	}
</script>

<svelte:head>
	<title>{t('orders.title')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="content">
		<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
			<div>
				<h1 class="font-serif text-3xl font-bold text-ink">{t('orders.title')}</h1>
				<p class="mt-1 text-sm text-muted">{t('orders.description')}</p>
			</div>
			<div class="flex flex-wrap gap-2">
				<Button href="/account" variant="outline" shape="rounded">
					{t('orders.backToAccount')}
				</Button>
				<Button href="/account/books" shape="rounded">{t('orders.manageBooks')}</Button>
			</div>
		</div>

		{#if error}
			<Alert tone="error" class="mb-5">{error}</Alert>
		{/if}

		{#if loading}
			<div class="flex justify-center py-16 text-muted">
				<Spinner size="lg" label={t('orders.loading')} />
			</div>
		{:else if orders.length === 0}
			<Card padding="lg">
				<EmptyState title={t('orders.emptyTitle')} body={t('orders.emptyBody')} />
			</Card>
		{:else}
			<p class="mb-3 text-xs font-bold text-muted">
				{t('orders.count', { count: orders.length })}
			</p>

			<div class="flex flex-col gap-4">
				{#each orders as order (order.id)}
					<Card padding="none" class="overflow-hidden">
						<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line bg-surface px-4 py-3">
							<div class="flex flex-wrap items-center gap-2">
								<span class="font-serif text-lg font-bold text-ink">
									{t('orders.orderNumber', { id: order.id })}
								</span>
								<Badge tone={order.status === 'new' ? 'info' : 'neutral'}>
									{order.status === 'new' ? t('orders.statuses.new') : order.status}
								</Badge>
							</div>
							<span class="text-xs text-muted">{formatDate(order.created_at)}</span>
						</div>

						<div class="flex flex-wrap gap-4 p-4">
							{#if order.book?.cover}
								<img
									src={order.book.cover}
									alt={order.book_title}
									class="h-[110px] w-[73px] shrink-0 rounded border border-line object-cover"
									loading="lazy"
								/>
							{/if}
							<div class="min-w-[220px] flex-1">
								<p class="text-xs font-bold text-muted">{t('orders.book')}</p>
								{#if order.book_id}
									<a
										href={`/books/${order.book_id}`}
										class="mt-0.5 block font-serif text-lg leading-snug font-bold text-ink hover:text-primary-deep"
										dir="auto"
									>
										{order.book_title}
									</a>
								{:else}
									<p class="mt-0.5 font-serif text-lg leading-snug font-bold text-ink" dir="auto">
										{order.book_title}
									</p>
								{/if}
								<p class="mt-1 text-sm text-ink/80">
									{t('orders.quantity')}: {order.quantity}
								</p>
								<p class="text-xs text-muted">
									{t('orders.unitPrice', { price: order.unit_price })}
								</p>
							</div>

							<div class="min-w-[180px] flex-1">
								<p class="text-xs font-bold text-muted">{t('orders.customer')}</p>
								<p class="mt-0.5 font-bold text-ink" dir="auto">{order.customer_name}</p>
								<p class="mt-0.5 text-xs font-bold text-muted">{t('orders.phone')}</p>
								<a
									href={`tel:${order.customer_phone}`}
									class="text-sm font-bold text-primary-deep hover:underline"
									dir="ltr"
								>
									{order.customer_phone}
								</a>
							</div>

							<div class="min-w-[140px] text-end">
								<p class="font-serif text-xl font-bold text-primary-deep">
									{t('orders.total', { total: order.total_price })}
								</p>
							</div>
						</div>
					</Card>
				{/each}
			</div>
		{/if}
	</Container>
</main>

<Footer />
<CookieBanner />
