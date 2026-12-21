<script lang="ts">
	import { goto } from '$app/navigation';
	import Alert from '#lib/base/Alert.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import BookForm from '#lib/components/store/BookForm.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import { session } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';
	import { searchAuthors as findAuthors, updateBook } from '#lib/store/books';
	import type { PageData } from './$types';

	let { data }: { data: PageData } = $props();

	const meta = $derived(data.meta);
	const book = $derived(data.book);
	const loadError = $derived(data.failed ? t('sellerBooks.errors.loadFailed') : '');
	let submitting = $state(false);
	let formError = $state('');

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
			{#if meta && book}
				<BookForm
					{meta}
					{book}
					isTrusted={data.isTrusted}
					{submitting}
					error={formError}
					searchAuthors={(query) =>
						session.user ? findAuthors(session.user, query) : Promise.resolve([])}
					onsubmit={handleSubmit}
				/>
			{/if}
		</Card>
	</Container>
</main>

<Footer />
<CookieBanner />
