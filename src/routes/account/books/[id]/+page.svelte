<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import type { User } from 'firebase/auth';
	import Alert from '#lib/base/Alert.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import Spinner from '#lib/base/Spinner.svelte';
	import BookForm from '#lib/components/store/BookForm.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import { session } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';
	import {
		fetchBook,
		fetchBookMeta,
		searchAuthors as findAuthors,
		updateBook,
		type SellerBook,
		type SellerBookMeta
	} from '#lib/store/books';

	let meta = $state<SellerBookMeta | null>(null);
	let book = $state<SellerBook | null>(null);
	let loading = $state(true);
	let loadError = $state('');
	let submitting = $state(false);
	let formError = $state('');
	let loadedId = '';

	const bookId = $derived(page.params.id ?? '');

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
		const id = bookId;
		if (!user || !id || loadedId === id) return;

		loadedId = id;
		void load(user, id);
	});

	async function load(user: User, id: string) {
		loading = true;
		loadError = '';
		try {
			[meta, book] = await Promise.all([fetchBookMeta(user), fetchBook(user, id)]);
		} catch (cause) {
			loadError = t(authErrorMessage(cause));
		} finally {
			loading = false;
		}
	}

	async function handleSubmit(form: FormData) {
		if (!session.user || !book) return;

		submitting = true;
		formError = '';
		try {
			await updateBook(session.user, book.id, form);
			await goto('/account/books');
		} catch (cause) {
			formError = t(authErrorMessage(cause));
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>{t('sellerBooks.editTitle')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="narrow">
		<h1 class="font-serif text-3xl font-bold text-ink">
			{book ? book.title : t('sellerBooks.editTitle')}
		</h1>
		<p class="mt-1 mb-6 text-sm text-muted">{t('sellerBooks.editDescription')}</p>

		{#if loadError}
			<Alert tone="error" class="mb-5">{loadError}</Alert>
		{/if}

		<Card padding="lg">
			{#if loading}
				<div class="flex justify-center py-16 text-muted">
					<Spinner size="lg" label={t('sellerBooks.loading')} />
				</div>
			{:else if meta && book}
				<BookForm
					{meta}
					{book}
					isTrusted={session.store?.is_trusted ?? false}
					submitting={submitting}
					error={formError}
					searchAuthors={(query) => findAuthors(session.user!, query)}
					onsubmit={handleSubmit}
				/>
			{/if}
		</Card>
	</Container>
</main>

<Footer />
<CookieBanner />
