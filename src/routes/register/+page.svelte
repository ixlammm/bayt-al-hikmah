<script lang="ts">
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import Alert from '#lib/base/Alert.svelte';
	import AuthCard from '#lib/base/AuthCard.svelte';
	import Button from '#lib/base/Button.svelte';
	import Checkbox from '#lib/base/Checkbox.svelte';
	import Divider from '#lib/base/Divider.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import PasswordInput from '#lib/base/PasswordInput.svelte';
	import GoogleButton from '#lib/components/auth/GoogleButton.svelte';
	import StoreFields from '#lib/components/auth/StoreFields.svelte';
	import StorePictureInput from '#lib/components/StorePictureInput.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import {
		completeStoreProfile,
		registerStore,
		registerStoreWithGoogle,
		session,
		signOut,
		watchSession
	} from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';
	import type { StoreProfileInput } from '#lib/auth/types';

	const emailPattern = /^[^@\s]+@[^@\s]+\.[^@\s]+$/;

	let store = $state<StoreProfileInput>({
		name: '',
		ownerName: '',
		phone: '',
		city: '',
		description: ''
	});
	let picture = $state<File | null>(null);
	let pictureError = $state('');
	let email = $state('');
	let password = $state('');
	let confirmation = $state('');
	let accepted = $state(false);

	let errors = $state<Record<string, string>>({});
	let formError = $state('');
	let submitting = $state(false);
	let googleLoading = $state(false);

	/** A signed-in account without a store (for example a Google account) completes its profile here. */
	const completing = $derived(session.ready && session.signedIn && session.store === null);

	onMount(watchSession);

	$effect(() => {
		if (session.ready && session.signedIn && session.serverSynced && session.store) {
			void goto('/account');
		}
	});

	function validateStore() {
		const next: Record<string, string> = {};
		if (!store.name.trim()) next.name = t('auth.errors.required');
		if (!store.ownerName.trim()) next.ownerName = t('auth.errors.required');
		if (!store.phone.trim()) next.phone = t('auth.errors.required');
		else if (!/^[+\d][\d\s()-]{6,}$/.test(store.phone.trim()))
			next.phone = t('auth.errors.phoneInvalid');
		if (!store.city.trim()) next.city = t('auth.errors.required');
		return next;
	}

	function validateAccount() {
		const next: Record<string, string> = { ...validateStore() };
		if (!email.trim()) next.email = t('auth.errors.required');
		else if (!emailPattern.test(email.trim())) next.email = t('auth.errors.emailInvalid');
		if (password.length < 8) next.password = t('auth.errors.passwordShort');
		if (confirmation !== password) next.confirmation = t('auth.errors.passwordMismatch');
		if (!accepted) next.terms = t('auth.errors.termsRequired');
		return next;
	}

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		if (submitting) return;

		errors = completing ? validateStore() : validateAccount();
		formError = '';
		if (Object.keys(errors).length > 0) return;

		if (pictureError) return;

		submitting = true;
		try {
			if (completing) await completeStoreProfile(store, picture);
			else await registerStore(email, password, store, picture);
			await goto('/account');
		} catch (error) {
			formError = t(authErrorMessage(error));
		} finally {
			submitting = false;
		}
	}

	async function handleGoogle() {
		if (submitting || googleLoading || completing) return;

		errors = validateStore();
		formError = '';
		if (Object.keys(errors).length > 0) return;

		if (pictureError) return;

		googleLoading = true;
		try {
			await registerStoreWithGoogle(store, picture);
			await goto('/account');
		} catch (error) {
			formError = t(authErrorMessage(error));
		} finally {
			googleLoading = false;
		}
	}

	async function handleSignOut() {
		await signOut();
		errors = {};
		formError = '';
	}
</script>

<svelte:head>
	<title>{completing ? t('auth.completeTitle') : t('auth.registerTitle')} · {t('brand')}</title>
	<meta
		name="description"
		content={completing ? t('auth.completeDescription') : t('auth.registerDescription')}
	/>
</svelte:head>

{#snippet footer()}
	<p>
		{t('auth.haveAccount')}
		<a href="/login" class="font-bold text-primary-deep hover:underline">{t('auth.signIn')}</a>
	</p>
{/snippet}

<AuthCard
	title={completing ? t('auth.completeTitle') : t('auth.registerTitle')}
	description={completing ? t('auth.completeDescription') : t('auth.registerDescription')}
	footer={completing ? undefined : footer}
>
	{#if completing}
		<p class="mb-5 text-sm text-muted">
			{t('auth.signedInAs', { name: session.displayName })}
			<button
				type="button"
				class="cursor-pointer font-bold text-primary-deep hover:underline"
				onclick={handleSignOut}
			>
				{t('auth.signOut')}
			</button>
		</p>
	{/if}

	{#if formError}
		<Alert tone="error" title={t('auth.errorTitle')} class="mb-5">{formError}</Alert>
	{/if}

	<form class="flex flex-col gap-5" novalidate onsubmit={handleSubmit}>
		<StorePictureInput
			bind:file={picture}
			bind:error={pictureError}
			disabled={submitting || googleLoading}
		/>

		<StoreFields bind:values={store} errors={errors} disabled={submitting} />

		{#if !completing}
			<Divider class="my-1" />

			<Field label={t('auth.email')} for="register-email" required error={errors.email}>
				<Input
					id="register-email"
					type="email"
					bind:value={email}
					placeholder={t('auth.emailPlaceholder')}
					autocomplete="email"
					required
					disabled={submitting}
					invalid={!!errors.email}
				/>
			</Field>

			<div class="grid gap-5 sm:grid-cols-2">
				<Field label={t('auth.password')} for="register-password" required error={errors.password}>
					<PasswordInput
						id="register-password"
						bind:value={password}
						placeholder={t('auth.passwordPlaceholder')}
						autocomplete="new-password"
						required
						invalid={!!errors.password}
					/>
				</Field>

				<Field
					label={t('auth.passwordConfirmation')}
					for="register-confirmation"
					required
					error={errors.confirmation}
				>
					<PasswordInput
						id="register-confirmation"
						bind:value={confirmation}
						placeholder={t('auth.passwordPlaceholder')}
						autocomplete="new-password"
						required
						invalid={!!errors.confirmation}
					/>
				</Field>
			</div>

			<div>
				<Checkbox bind:checked={accepted} label={t('auth.terms')} />
				{#if errors.terms}
					<p class="mt-1 text-xs text-sale">{errors.terms}</p>
				{/if}
			</div>
		{/if}

		<Button type="submit" shape="rounded" fullWidth disabled={submitting}>
			{submitting
				? t('auth.submitting')
				: completing
					? t('auth.submitComplete')
					: t('auth.submitRegister')}
		</Button>
	</form>

	{#if !completing}
		<Divider label={t('auth.or')} class="my-5" />

		<GoogleButton
			label={t('auth.googleRegister')}
			loading={googleLoading}
			disabled={submitting}
			onclick={handleGoogle}
		/>
	{/if}
</AuthCard>

<Footer />
<CookieBanner />
