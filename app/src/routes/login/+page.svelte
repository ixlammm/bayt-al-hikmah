<script lang="ts">
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import Alert from '#lib/base/Alert.svelte';
	import AuthCard from '#lib/base/AuthCard.svelte';
	import Button from '#lib/base/Button.svelte';
	import Divider from '#lib/base/Divider.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import PasswordInput from '#lib/base/PasswordInput.svelte';
	import GoogleButton from '#lib/components/auth/GoogleButton.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';
	import { session, signInWithEmail, signInWithGoogle, sendResetEmail, watchSession } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';

	let email = $state('');
	let password = $state('');
	let errors = $state<{ email?: string; password?: string }>({});
	let formError = $state('');
	let submitting = $state(false);
	let googleLoading = $state(false);

	let resetMode = $state(false);
	let resetSent = $state('');
	let resetEmail = $state('');
	let resetSubmitting = $state(false);

	const emailPattern = /^[^@\s]+@[^@\s]+\.[^@\s]+$/;

	onMount(watchSession);

	$effect(() => {
		if (session.ready && session.signedIn && session.serverSynced) void goto('/account');
	});

	function validate() {
		const next: { email?: string; password?: string } = {};
		if (!email.trim()) next.email = t('auth.errors.required');
		else if (!emailPattern.test(email.trim())) next.email = t('auth.errors.emailInvalid');
		if (!password) next.password = t('auth.errors.required');
		return next;
	}

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		if (submitting) return;

		errors = validate();
		formError = '';
		if (Object.keys(errors).length > 0) return;

		submitting = true;
		try {
			await signInWithEmail(email, password);
			await goto('/account');
		} catch (error) {
			formError = t(authErrorMessage(error));
		} finally {
			submitting = false;
		}
	}

	async function handleGoogle() {
		if (submitting || googleLoading) return;

		formError = '';
		googleLoading = true;
		try {
			await signInWithGoogle();
			await goto('/account');
		} catch (error) {
			formError = t(authErrorMessage(error));
		} finally {
			googleLoading = false;
		}
	}

	async function handleReset(event: SubmitEvent) {
		event.preventDefault();
		if (resetSubmitting) return;

		resetSent = '';
		if (!resetEmail.trim() || !emailPattern.test(resetEmail.trim())) {
			formError = t('auth.errors.emailInvalid');
			return;
		}

		formError = '';
		resetSubmitting = true;
		try {
			await sendResetEmail(resetEmail);
			resetSent = resetEmail.trim();
		} catch (error) {
			formError = t(authErrorMessage(error));
		} finally {
			resetSubmitting = false;
		}
	}

	function openReset() {
		resetMode = true;
		resetEmail = email;
		resetSent = '';
		formError = '';
	}

	function backToLogin() {
		resetMode = false;
		formError = '';
	}
</script>

<svelte:head>
	<title>{t('auth.loginTitle')} · {t('brand')}</title>
	<meta name="description" content={t('auth.loginDescription')} />
</svelte:head>

{#if resetMode}
	<AuthCard title={t('auth.resetTitle')} description={t('auth.resetDescription')}>
		{#if formError}
			<Alert tone="error" title={t('auth.errorTitle')} class="mb-5">{formError}</Alert>
		{/if}
		{#if resetSent}
			<Alert tone="success" class="mb-5">{t('auth.resetSent', { email: resetSent })}</Alert>
		{/if}

		<form class="flex flex-col gap-5" novalidate onsubmit={handleReset}>
			<Field label={t('auth.email')} for="reset-email" required>
				<Input
					id="reset-email"
					type="email"
					bind:value={resetEmail}
					placeholder={t('auth.emailPlaceholder')}
					autocomplete="email"
					required
				/>
			</Field>

			<Button type="submit" shape="rounded" fullWidth disabled={resetSubmitting}>
				{resetSubmitting ? t('auth.submitting') : t('auth.sendReset')}
			</Button>
			<Button type="button" variant="ghost" fullWidth onclick={backToLogin}>
				{t('auth.resetBack')}
			</Button>
		</form>
	</AuthCard>
{:else}
	{#snippet footer()}
		<p>
			{t('auth.noAccount')}
			<a href="/register" class="font-bold text-primary-deep hover:underline">{t('auth.createAccount')}</a>
		</p>
	{/snippet}

	<AuthCard title={t('auth.loginTitle')} description={t('auth.loginDescription')} {footer}>
		{#if formError}
			<Alert tone="error" title={t('auth.errorTitle')} class="mb-5">{formError}</Alert>
		{/if}

		<form class="flex flex-col gap-5" novalidate onsubmit={handleSubmit}>
			<Field label={t('auth.email')} for="login-email" required error={errors.email}>
				<Input
					id="login-email"
					type="email"
					bind:value={email}
					placeholder={t('auth.emailPlaceholder')}
					autocomplete="email"
					required
					invalid={!!errors.email}
				/>
			</Field>

			<Field label={t('auth.password')} for="login-password" required error={errors.password}>
				<PasswordInput
					id="login-password"
					bind:value={password}
					placeholder={t('auth.passwordPlaceholder')}
					autocomplete="current-password"
					required
					invalid={!!errors.password}
				/>
			</Field>

			<div class="flex justify-end">
				<button
					type="button"
					class="cursor-pointer text-sm font-bold text-primary-deep hover:underline"
					onclick={openReset}
				>
					{t('auth.forgot')}
				</button>
			</div>

			<Button type="submit" shape="rounded" fullWidth disabled={submitting}>
				{submitting ? t('auth.submitting') : t('auth.submitLogin')}
			</Button>
		</form>

		<Divider label={t('auth.or')} class="my-5" />

		<GoogleButton
			label={t('auth.google')}
			loading={googleLoading}
			disabled={submitting}
			onclick={handleGoogle}
		/>
	</AuthCard>
{/if}

<Footer />
<CookieBanner />
