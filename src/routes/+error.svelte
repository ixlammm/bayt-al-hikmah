<script lang="ts">
	import { page } from '$app/state';
	import EmptyState from '#lib/base/EmptyState.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { t } from '#lib/i18n';

	const notFound = $derived(page.status === 404);
</script>

<svelte:head>
	<title>{notFound ? t('errors.notFoundTitle') : t('errors.title')}</title>
</svelte:head>

<main class="flex w-full flex-grow items-center justify-center px-4 py-16">
	<EmptyState
		title={notFound ? t('errors.notFoundTitle') : t('errors.title')}
		body={notFound ? t('errors.notFoundBody') : t('errors.body')}
	>
		<a
			href="/"
			class="inline-flex items-center rounded-full bg-primary-deep px-6 py-2.5 text-sm font-bold text-white transition-opacity hover:opacity-80"
		>
			{t('errors.backHome')}
		</a>
	</EmptyState>
</main>

<Footer />
<CookieBanner />
