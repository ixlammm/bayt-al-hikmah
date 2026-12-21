<script lang="ts">
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import LogOut from '@lucide/svelte/icons/log-out';
	import Alert from '#lib/base/Alert.svelte';
	import Badge from '#lib/base/Badge.svelte';
	import Button from '#lib/base/Button.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Spinner from '#lib/base/Spinner.svelte';
	import StorePictureInput from '#lib/components/StorePictureInput.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import { changeStorePicture, session, signOut, watchSession } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';

	onMount(watchSession);

	let pictureFile = $state<File | null>(null);
	let pictureError = $state('');
	let pictureNotice = $state('');
	let savingPicture = $state(false);

	async function handleSavePicture() {
		if (!pictureFile || savingPicture) return;

		savingPicture = true;
		pictureNotice = '';
		pictureError = '';
		try {
			await changeStorePicture(pictureFile);
			pictureFile = null;
			pictureNotice = t('auth.pictureSaved');
		} catch (error) {
			pictureError = t(authErrorMessage(error));
		} finally {
			savingPicture = false;
		}
	}

	async function handleRemovePicture() {
		if (savingPicture) return;

		savingPicture = true;
		pictureNotice = '';
		pictureError = '';
		try {
			await changeStorePicture(null);
			pictureNotice = t('auth.pictureSaved');
		} catch (error) {
			pictureError = t(authErrorMessage(error));
		} finally {
			savingPicture = false;
		}
	}

	function formatDate(value?: string | null): string | null {
		if (!value) return null;
		const date = new Date(value);
		if (Number.isNaN(date.getTime())) return null;
		return new Intl.DateTimeFormat('ar', { dateStyle: 'long' }).format(date);
	}

	async function handleSignOut() {
		await signOut();
		await goto('/');
	}
</script>

<svelte:head>
	<title>{t('auth.accountTitle')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="content">
		<div class="mb-6">
			<h1 class="font-serif text-3xl font-bold text-ink">{t('auth.accountTitle')}</h1>
			<p class="mt-1 text-sm text-muted">{t('auth.accountDescription')}</p>
		</div>

		{#if !session.ready}
			<div class="flex justify-center py-16 text-muted">
				<Spinner size="lg" label={t('auth.loading')} />
			</div>
		{:else if !session.signedIn}
			<div class="max-w-xl">
				<Card padding="lg">
					<EmptyState title={t('auth.signedOutTitle')} body={t('auth.signedOutBody')}>
						<Button href="/login" shape="rounded">{t('auth.goToLogin')}</Button>
					</EmptyState>
				</Card>
			</div>
		{:else if !session.store}
			<div class="max-w-xl">
				<Card padding="lg">
					<EmptyState title={t('auth.noStoreTitle')} body={t('auth.noStoreBody')}>
						<Button href="/register" shape="rounded">{t('auth.completeCta')}</Button>
					</EmptyState>
				</Card>
			</div>
		{:else}
			<div class="grid gap-5 md:grid-cols-[minmax(220px,280px)_minmax(0,1fr)] md:items-start">
				<Card padding="md" class="flex flex-col items-center gap-3 text-center">
					<div class="w-full min-w-0">
						<h2 class="truncate font-serif text-xl font-bold text-ink">{session.store.name}</h2>
						<p class="break-all text-xs text-muted" dir="ltr">{session.store.email}</p>
						{#if session.store.is_trusted}
							<span class="mt-1 inline-flex">
								<Badge tone="success">{t('sellerBooks.trusted')}</Badge>
							</span>
						{/if}
					</div>

					<StorePictureInput
						layout="sidebar"
						bind:file={pictureFile}
						bind:error={pictureError}
						currentUrl={session.store.picture}
						disabled={savingPicture}
						onremove={handleRemovePicture}
					/>

					{#if pictureFile}
						<div class="flex w-full flex-col gap-2">
							<Button
								type="button"
								shape="rounded"
								size="sm"
								fullWidth
								disabled={savingPicture}
								aria-busy={savingPicture}
								onclick={handleSavePicture}
							>
								{savingPicture ? t('auth.savingPicture') : t('auth.savePicture')}
							</Button>
							<Button
								type="button"
								variant="outline"
								shape="rounded"
								size="sm"
								fullWidth
								disabled={savingPicture}
								onclick={() => (pictureFile = null)}
							>
								{t('auth.cancel')}
							</Button>
						</div>
					{/if}

					{#if pictureNotice}
						<Alert tone="success" class="w-full text-start">{pictureNotice}</Alert>
					{/if}

					<div class="mt-1 flex w-full flex-col gap-2 border-t border-line pt-4">
						<Button href="/account/books" shape="rounded" fullWidth>
							{t('sellerBooks.manage')}
						</Button>
						<Button href="/account/orders" variant="outline" shape="rounded" fullWidth>
							{t('orders.title')}
						</Button>
					</div>

					<Button variant="ghost" shape="rounded" fullWidth onclick={handleSignOut}>
						<LogOut class="h-4 w-4" strokeWidth={1.8} />
						{t('auth.signOut')}
					</Button>
				</Card>

				<div class="flex min-w-0 flex-col gap-5">
					<Card padding="lg">
						<h3 class="mb-4 text-sm font-bold text-ink">{t('auth.storeDetails')}</h3>
						<dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
							<div>
								<dt class="text-xs text-muted">{t('auth.fieldOwner')}</dt>
								<dd class="mt-0.5 font-bold text-ink">{session.store.ownerName}</dd>
							</div>
							<div>
								<dt class="text-xs text-muted">{t('auth.fieldPhone')}</dt>
								<dd class="mt-0.5 font-bold text-ink">
									<span dir="ltr">{session.store.phone}</span>
								</dd>
							</div>
							<div>
								<dt class="text-xs text-muted">{t('auth.fieldCity')}</dt>
								<dd class="mt-0.5 font-bold text-ink">{session.store.city}</dd>
							</div>
							{#if formatDate(session.store.createdAt)}
								<div>
									<dt class="text-xs text-muted">{t('auth.registeredOn')}</dt>
									<dd class="mt-0.5 font-bold text-ink">{formatDate(session.store.createdAt)}</dd>
								</div>
							{/if}
							<div class="sm:col-span-2">
								<dt class="text-xs text-muted">{t('auth.fieldEmail')}</dt>
								<dd class="mt-0.5 font-bold break-all text-ink">
									<span dir="ltr">{session.store.email}</span>
								</dd>
							</div>
							{#if session.store.description}
								<div class="sm:col-span-2">
									<dt class="text-xs text-muted">{t('auth.fieldDescription')}</dt>
									<dd class="mt-0.5 leading-relaxed text-ink">{session.store.description}</dd>
								</div>
							{/if}
						</dl>
					</Card>

					<Card
						padding="md"
						tone="surface"
						class="flex flex-wrap items-center justify-between gap-4"
					>
						<div>
							<p class="text-xs font-bold text-muted">{t('imports.pointsLabel')}</p>
							<p class="font-serif text-2xl font-bold text-ink">
								{t('imports.points', { count: session.store.points_balance })}
							</p>
							<p class="text-xs text-muted">
								{t('imports.cost', { count: session.store.telegram_book_cost })}
							</p>
						</div>
						<Button href="/account/import" shape="rounded">{t('imports.title')}</Button>
					</Card>
				</div>
			</div>
		{/if}
	</Container>
</main>

<Footer />
<CookieBanner />
