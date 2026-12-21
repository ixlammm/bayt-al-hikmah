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

<main class="min-h-[60vh] bg-surface px-4 py-12">
	<Container size="narrow">
		<h1 class="mb-6 font-serif text-3xl font-bold text-ink">{t('auth.accountTitle')}</h1>

		{#if !session.ready}
			<div class="flex justify-center py-16 text-muted">
				<Spinner size="lg" label={t('auth.loading')} />
			</div>
		{:else if !session.signedIn}
			<Card padding="lg">
				<EmptyState title={t('auth.signedOutTitle')} body={t('auth.signedOutBody')}>
					<Button href="/login" shape="rounded">{t('auth.goToLogin')}</Button>
				</EmptyState>
			</Card>
		{:else if !session.store}
			<Card padding="lg">
				<EmptyState title={t('auth.noStoreTitle')} body={t('auth.noStoreBody')}>
					<Button href="/register" shape="rounded">{t('auth.completeCta')}</Button>
				</EmptyState>
			</Card>
		{:else}
			<Card padding="lg">
				<div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-6">
					<div class="flex min-w-0 flex-1 flex-col gap-4">
						<div class="flex flex-wrap items-center gap-5">
							<StorePictureInput
								bind:file={pictureFile}
								bind:error={pictureError}
								currentUrl={session.store.picture}
								disabled={savingPicture}
								onremove={handleRemovePicture}
							/>
							<div class="min-w-0">
								<h2 class="truncate font-serif text-2xl font-bold text-ink">{session.store.name}</h2>
								<p class="text-sm text-muted">{session.store.email}</p>
								{#if session.store.is_trusted}
									<span class="mt-1 inline-flex">
										<Badge tone="success">{t('sellerBooks.trusted')}</Badge>
									</span>
								{/if}
							</div>
						</div>
						{#if pictureFile}
							<div class="flex flex-wrap items-center gap-2">
								<Button
									type="button"
									shape="rounded"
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
									disabled={savingPicture}
									onclick={() => (pictureFile = null)}
								>
									{t('auth.cancel')}
								</Button>
							</div>
						{/if}
						{#if pictureNotice}
							<Alert tone="success" class="max-w-md">{pictureNotice}</Alert>
						{/if}
					</div>
					<div class="flex flex-wrap gap-2">
						<Button href="/account/books" shape="rounded">{t('sellerBooks.manage')}</Button>
						<Button href="/account/orders" variant="outline" shape="rounded">
							{t('orders.title')}
						</Button>
						<Button variant="outline" shape="rounded" onclick={handleSignOut}>
							<LogOut class="h-4 w-4" strokeWidth={1.8} />
							{t('auth.signOut')}
						</Button>
					</div>
				</div>

				<h3 class="mt-6 mb-3 text-sm font-bold text-ink">{t('auth.storeDetails')}</h3>
				<dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
					<div>
						<dt class="text-muted">{t('auth.fieldOwner')}</dt>
						<dd class="font-bold text-ink">{session.store.ownerName}</dd>
					</div>
					<div>
						<dt class="text-muted">{t('auth.fieldPhone')}</dt>
						<dd class="font-bold text-ink" dir="auto">{session.store.phone}</dd>
					</div>
					<div>
						<dt class="text-muted">{t('auth.fieldCity')}</dt>
						<dd class="font-bold text-ink">{session.store.city}</dd>
					</div>
					<div>
						<dt class="text-muted">{t('auth.fieldEmail')}</dt>
						<dd class="font-bold text-ink" dir="ltr">{session.store.email}</dd>
					</div>
					{#if session.store.description}
						<div class="sm:col-span-2">
							<dt class="text-muted">{t('auth.fieldDescription')}</dt>
							<dd class="leading-relaxed text-ink">{session.store.description}</dd>
						</div>
					{/if}
					{#if formatDate(session.store.createdAt)}
						<div>
							<dt class="text-muted">{t('auth.registeredOn')}</dt>
							<dd class="font-bold text-ink">{formatDate(session.store.createdAt)}</dd>
						</div>
					{/if}
				</dl>

				<div
					class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-line bg-surface p-4"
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
				</div>
			</Card>
		{/if}
	</Container>
</main>

<Footer />
<CookieBanner />
