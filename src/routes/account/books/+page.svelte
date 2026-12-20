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
	import {
		cachedBooks,
		deleteBook,
		fetchBooks,
		rememberBooks,
		updateBookStatus,
		type BookStatus,
		type SellerBook
	} from '#lib/store/books';

	let books = $state<SellerBook[]>([]);
	let loading = $state(true);
	let error = $state('');
	let deleting = $state<number | null>(null);
	let updating = $state<number | null>(null);
	let loadedFor = '';

	const statusKeys = {
		draft: 'sellerBooks.statuses.draft',
		under_review: 'sellerBooks.statuses.under_review',
		published: 'sellerBooks.statuses.published'
	} as const;

	const statusTones: Record<BookStatus, 'neutral' | 'warning' | 'success'> = {
		draft: 'neutral',
		under_review: 'warning',
		published: 'success'
	};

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
		const cached = cachedBooks(user.uid);
		if (cached) {
			// Show the previous list immediately, then fetch fresh data in the background.
			books = cached;
			loading = false;
		}
		void load(user, !cached);
	});

	async function load(user: User, showSpinner: boolean) {
		if (showSpinner) loading = true;
		error = '';
		try {
			books = await fetchBooks(user);
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			loading = false;
		}
	}

	async function toggleStatus(book: SellerBook) {
		if (!session.user) return;

		updating = book.id;
		error = '';
		try {
			const updated = await updateBookStatus(
				session.user,
				book.id,
				book.status === 'draft' ? 'published' : 'draft'
			);
			books = rememberBooks(
				session.user.uid,
				books.map((item) => (item.id === book.id ? updated : item))
			);
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			updating = null;
		}
	}

	async function remove(book: SellerBook) {
		if (!session.user) return;
		if (!confirm(t('sellerBooks.deleteConfirm', { title: book.title }))) return;

		deleting = book.id;
		error = '';
		try {
			await deleteBook(session.user, book.id);
			books = rememberBooks(
				session.user.uid,
				books.filter((item) => item.id !== book.id)
			);
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			deleting = null;
		}
	}
</script>

<svelte:head>
	<title>{t('sellerBooks.title')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="content">
		<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
			<div>
				<h1 class="font-serif text-3xl font-bold text-ink">{t('sellerBooks.title')}</h1>
				<p class="mt-1 text-sm text-muted">{t('sellerBooks.description')}</p>
			</div>
			<div class="flex flex-wrap gap-2">
				<Button href="/account/import" variant="outline" shape="rounded">
					{t('imports.title')}
				</Button>
				<Button href="/account/books/new" shape="rounded">{t('sellerBooks.add')}</Button>
			</div>
		</div>

		{#if error}
			<Alert tone="error" class="mb-5">{error}</Alert>
		{/if}

		{#if loading}
			<div class="flex justify-center py-16 text-muted">
				<Spinner size="lg" label={t('sellerBooks.loading')} />
			</div>
		{:else if books.length === 0}
			<Card padding="lg">
				<EmptyState title={t('sellerBooks.emptyTitle')} body={t('sellerBooks.emptyBody')}>
					<div class="flex flex-wrap gap-2">
						<Button href="/account/import" variant="outline" shape="rounded">
							{t('imports.title')}
						</Button>
						<Button href="/account/books/new" shape="rounded">{t('sellerBooks.add')}</Button>
					</div>
				</EmptyState>
			</Card>
		{:else}
			<p class="mb-3 text-xs font-bold text-muted">
				{t('sellerBooks.count', { count: books.length })}
			</p>

			<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
				{#each books as book (book.id)}
					<Card padding="none" class="flex flex-col overflow-hidden">
						<div class="flex min-w-0 flex-1 gap-4 p-4">
							<a href={`/account/books/${book.id}`} class="shrink-0">
								<img
									src={book.cover || 'https://placehold.co/200x300/f7f3eb/736b61?text=Book'}
									alt={book.title}
									class="h-[132px] w-[88px] rounded border border-line object-cover"
								/>
							</a>
							<div class="min-w-0 flex-1">
								<a
									href={`/account/books/${book.id}`}
									class="line-clamp-2 font-serif text-lg leading-snug font-bold text-ink hover:text-primary-deep"
								>
									{book.title}
								</a>
								<p class="mt-1 truncate text-xs text-muted">
									{book.authors.length
										? book.authors.join(t('category.authorSeparator'))
										: t('sellerBooks.unnamedAuthor')}
								</p>
								<div class="mt-2 flex flex-wrap items-center gap-2">
									<Badge tone={statusTones[book.status]}>{t(statusKeys[book.status])}</Badge>
									{#if book.category}
										<span class="text-xs font-bold text-primary-deep">{book.category.name}</span>
									{/if}
									{#if book.price !== null}
										<span class="text-xs font-bold text-ink">
											{t('sellerBooks.priceValue', { price: book.price })}
										</span>
									{/if}
								</div>
								<p class="mt-1 text-xs text-muted">
									{t('sellerBooks.volumesValue', { count: book.volumes_count })} ·
									{t('sellerBooks.quantityValue', { count: book.quantity })}
								</p>
								{#if book.review_message}
									<p class="mt-2 rounded bg-sale/5 px-2 py-1 text-xs leading-relaxed text-sale">
										{book.review_message}
									</p>
								{/if}
							</div>
						</div>

						<div class="flex flex-wrap items-center justify-end gap-2 border-t border-line p-3">
							<Button
								variant="ghost"
								size="sm"
								shape="rounded"
								disabled={updating === book.id || deleting === book.id}
								onclick={() => toggleStatus(book)}
							>
								{updating === book.id
									? t('sellerBooks.updating')
									: book.status === 'draft'
										? t('sellerBooks.publish')
										: t('sellerBooks.toDraft')}
							</Button>
							<Button href={`/account/books/${book.id}`} variant="outline" size="sm" shape="rounded">
								{t('sellerBooks.edit')}
							</Button>
							<Button
								variant="ghost"
								size="sm"
								shape="rounded"
								disabled={deleting === book.id}
								onclick={() => remove(book)}
							>
								{deleting === book.id ? t('sellerBooks.form.submitting') : t('sellerBooks.delete')}
							</Button>
						</div>
					</Card>
				{/each}
			</div>
		{/if}
	</Container>
</main>

<Footer />
<CookieBanner />
