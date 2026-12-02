<script lang="ts">
	import { goto } from '$app/navigation';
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
		createBook,
		fetchBookMeta,
		searchAuthors as findAuthors,
		type SellerBookMeta
	} from '#lib/store/books';

	let meta = $state<SellerBookMeta | null>(null);
	let loading = $state(true);
	let loadError = $state('');
	let submitting = $state(false);
	let formError = $state('');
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
		loadError = '';
		try {
			meta = await fetchBookMeta(user);
		} catch (cause) {
			loadError = t(authErrorMessage(cause));
		} finally {
			loading = false;
		}
	}

	async function handleSubmit(form: FormData) {
		if (!session.user) return;

		submitting = true;
		formError = '';
		try {
			await createBook(session.user, form);
			await goto('/account/books');
		} catch (cause) {
			formError = t(authErrorMessage(cause));
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>{t('sellerBooks.newTitle')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="narrow">
		<h1 class="font-serif text-3xl font-bold text-ink">{t('sellerBooks.newTitle')}</h1>
		<p class="mt-1 mb-6 text-sm text-muted">{t('sellerBooks.newDescription')}</p>

		{#if loadError}
			<Alert tone="error" class="mb-5">{loadError}</Alert>
		{/if}

		<Card padding="lg">
			{#if loading}
				<div class="flex justify-center py-16 text-muted">
					<Spinner size="lg" label={t('sellerBooks.loading')} />
				</div>
			{:else if meta}
				<BookForm
					{meta}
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
