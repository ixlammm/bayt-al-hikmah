<script lang="ts">
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import type { User } from 'firebase/auth';
	import Alert from '#lib/base/Alert.svelte';
	import Badge from '#lib/base/Badge.svelte';
	import Button from '#lib/base/Button.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import Select from '#lib/base/Select.svelte';
	import Spinner from '#lib/base/Spinner.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t, type MessageKey } from '#lib/i18n';
	import { session, watchSession } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';
	import {
		createImport,
		fetchImports,
		fetchPoints,
		type ImportStatus,
		type StorePoints,
		type TelegramImport
	} from '#lib/store/imports';

	/** The last import list per account, so a revisit renders it before the API answers. */
	const listCache = new Map<string, { points: StorePoints; imports: TelegramImport[] }>();

	let points = $state<StorePoints | null>(null);
	let imports = $state<TelegramImport[]>([]);
	let loading = $state(true);
	let error = $state('');
	let channel = $state('');
	let limit = $state('30');
	let starting = $state(false);
	let loadedFor = $state('');

	const statusTones: Record<ImportStatus, 'neutral' | 'warning' | 'success' | 'sale'> = {
		queued: 'neutral',
		scraping: 'warning',
		extracting: 'warning',
		review: 'success',
		completed: 'success',
		failed: 'sale',
		cancelled: 'neutral'
	};

	const statusLabels = {
		queued: 'imports.status.queued',
		scraping: 'imports.status.scraping',
		extracting: 'imports.status.extracting',
		review: 'imports.status.review',
		completed: 'imports.status.completed',
		failed: 'imports.status.failed',
		cancelled: 'imports.status.cancelled'
	} satisfies Record<ImportStatus, MessageKey>;

	onMount(watchSession);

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
		limit = String(session.store.telegram_posts_per_import ?? 30);
		const cached = listCache.get(user.uid);
		if (cached) {
			// Show the previous list immediately, then fetch fresh data in the background.
			points = cached.points;
			imports = cached.imports;
			loading = false;
		}
		void load(user, !cached);
	});

	async function load(user: User, showSpinner: boolean) {
		if (showSpinner) loading = true;
		error = '';
		try {
			const [balance, history] = await Promise.all([fetchPoints(user), fetchImports(user)]);
			points = balance;
			imports = history.imports;
			listCache.set(user.uid, { points: balance, imports: history.imports });
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			loading = false;
		}
	}

	async function start(user: User) {
		if (!points) return;

		starting = true;
		error = '';
		try {
			const created = await createImport(user, channel, Number(limit));
			await goto(`/account/import/${created.import.id}`);
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			starting = false;
		}
	}

	function formatDate(value: string | null): string | null {
		if (!value) return null;
		const date = new Date(value);
		if (Number.isNaN(date.getTime())) return null;
		return new Intl.DateTimeFormat('ar', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
	}

	const canStart = $derived(
		!!points &&
			points.points_balance >= points.telegram_book_cost &&
			channel.trim().length > 0 &&
			!starting
	);
</script>

<svelte:head>
	<title>{t('imports.title')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="content">
		<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
			<div>
				<h1 class="font-serif text-3xl font-bold text-ink">{t('imports.title')}</h1>
				<p class="mt-1 max-w-2xl text-sm leading-relaxed text-muted">
					{t('imports.description')}
				</p>
			</div>
			<Button href="/account/books" variant="outline" shape="rounded">
				{t('sellerBooks.manage')}
			</Button>
		</div>

		{#if error}
			<Alert tone="error" class="mb-5">{error}</Alert>
		{/if}

		{#if loading || !session.store}
			<div class="flex justify-center py-16 text-muted">
				<Spinner size="lg" label={t('imports.loading')} />
			</div>
		{:else}
			<div class="mb-5 grid gap-4 sm:grid-cols-[1fr_auto]">
				<Card padding="lg">
					<p class="text-xs font-bold text-muted">{t('imports.pointsLabel')}</p>
					<p class="font-serif text-3xl font-bold text-ink">
						{t('imports.points', { count: points?.points_balance ?? 0 })}
					</p>
					<p class="mt-1 text-sm text-muted">
						{t('imports.cost', { count: points?.telegram_book_cost ?? 25 })}
					</p>
					<p class="mt-3 max-w-xl text-xs leading-relaxed text-muted">{t('imports.costHint')}</p>
				</Card>

				<Card padding="lg" class="sm:min-w-64">
					<form
						class="flex flex-col gap-4"
						onsubmit={(event) => {
							event.preventDefault();
							if (canStart && session.user) void start(session.user);
						}}
					>
						<Field label={t('imports.channel')} for="telegram-channel" hint={t('imports.channelHint')}>
							<Input
								id="telegram-channel"
								bind:value={channel}
								placeholder={t('imports.channelPlaceholder')}
								disabled={starting}
							/>
						</Field>
						<Field label={t('imports.posts')} for="telegram-limit" hint={t('imports.postsHint')}>
							<Select
								id="telegram-limit"
								bind:value={limit}
								options={Array.from(
									new Set(
										[10, 20, 30, 50].filter(
											(value) => value <= (session.store?.telegram_max_posts_per_import ?? 50)
										)
									)
								).map((value) => ({ label: String(value), value: String(value) }))}
								disabled={starting}
							/>
						</Field>
						<Button type="submit" shape="rounded" disabled={!canStart}>
							{starting ? t('imports.starting') : t('imports.start')}
						</Button>
						{#if points && points.points_balance < points.telegram_book_cost}
							<p class="text-xs text-sale">{t('imports.errors.noPoints')}</p>
						{/if}
					</form>
				</Card>
			</div>

			<Card padding="lg">
				<h2 class="mb-4 font-serif text-xl font-bold text-ink">{t('imports.history')}</h2>

				{#if imports.length === 0}
					<EmptyState title={t('imports.noHistory')} body={t('imports.description')} />
				{:else}
					<ul class="flex flex-col divide-y divide-line">
						{#each imports as item (item.id)}
							{@const date = formatDate(item.created_at)}
							<li class="flex flex-wrap items-center justify-between gap-3 py-3">
								<div class="min-w-0">
									<a
										href={`/account/import/${item.id}`}
										class="font-bold text-ink hover:text-primary-deep"
									>
										@{item.channel}
									</a>
									<p class="mt-0.5 text-xs text-muted">
										{t('imports.booksFound', { count: item.books_found })}
										{#if date}
											· {date}
										{/if}
									</p>
									{#if item.error}
										<p class="mt-1 max-w-xl text-xs text-sale">{item.error}</p>
									{/if}
								</div>
								<div class="flex shrink-0 items-center gap-2">
									<Badge tone={statusTones[item.status]}>{t(statusLabels[item.status])}</Badge>
									<a
										href={`/account/import/${item.id}`}
										class="text-sm font-bold text-primary-deep underline underline-offset-4"
									>
										{t('imports.open')}
									</a>
								</div>
							</li>
						{/each}
					</ul>
				{/if}
			</Card>
		{/if}
	</Container>
</main>

<Footer />
<CookieBanner />
