<script lang="ts">
	import Store from '@lucide/svelte/icons/store';
	import Badge from '#lib/base/Badge.svelte';
	import Card from '#lib/base/Card.svelte';
	import { t } from '#lib/i18n';
	import type { LibrarySummary } from '#lib/types/catalogue';

	let { library }: { library: LibrarySummary } = $props();
</script>

<Card
	href={`/stores/${library.slug}`}
	padding="none"
	class="flex h-full flex-col overflow-hidden transition-colors hover:border-primary/60"
>
	<div class="flex items-start gap-3 p-4">
		{#if library.picture}
			<img
				src={library.picture}
				alt={t('stores.pictureAlt', { name: library.name })}
				class="h-16 w-16 shrink-0 rounded-lg border border-line object-cover"
				loading="lazy"
			/>
		{:else}
			<span
				class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-primary-tint text-primary-deep"
				aria-hidden="true"
			>
				<Store class="h-7 w-7" strokeWidth={1.7} />
			</span>
		{/if}
		<div class="min-w-0 flex-1">
			<h3 class="line-clamp-2 font-serif text-lg leading-snug font-bold text-ink" dir="auto">
				{library.name}
			</h3>
			<div class="mt-1 flex flex-wrap items-center gap-1.5">
				{#if library.is_verified}
					<Badge tone="success">{t('stores.verified')}</Badge>
				{/if}
				{#if library.is_partner}
					<Badge tone="info">{t('stores.partner')}</Badge>
				{/if}
			</div>
			{#if library.has_physical_location && library.physical_location}
				<p class="mt-1 line-clamp-1 text-xs text-muted" dir="auto">{library.physical_location}</p>
			{/if}
		</div>
	</div>

	{#if library.description}
		<p class="line-clamp-3 px-4 pb-4 text-sm leading-relaxed text-muted" dir="auto">
			{library.description}
		</p>
	{/if}

	<div class="mt-auto flex items-center justify-between border-t border-line px-4 py-3 text-xs">
		<span class="text-muted">{t('stores.booksCount', { count: library.books_count })}</span>
		<span class="font-bold text-primary-deep">{t('stores.viewStore')}</span>
	</div>
</Card>
