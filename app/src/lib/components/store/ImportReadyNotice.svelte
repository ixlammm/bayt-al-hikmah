<script lang="ts">
	import Badge from '#lib/base/Badge.svelte';
	import Button from '#lib/base/Button.svelte';
	import Card from '#lib/base/Card.svelte';
	import { t } from '#lib/i18n';
	import type { ReadyImportNotice } from '#lib/store/imports';

	let {
		readyImport,
		class: className = ''
	}: {
		readyImport: ReadyImportNotice;
		class?: string;
	} = $props();
</script>

<Card padding="md" class={`mb-5 border-green/20 bg-green/5 ${className}`}>
	<div class="flex flex-wrap items-center justify-between gap-3">
		<div class="min-w-0">
			<div class="flex flex-wrap items-center gap-2">
				<Badge tone="success">{t('imports.readyNoticeBadge')}</Badge>
				<p class="font-serif text-lg font-bold text-ink">@{readyImport.channel}</p>
			</div>
			<p class="mt-1 text-sm text-muted">
				{t('imports.readyNoticeBody', {
					channel: readyImport.channel,
					count: readyImport.books_found
				})}
			</p>
		</div>
		<Button href={`/account/import/${readyImport.id}`} shape="rounded" size="sm">
			{t('imports.reviewNow')}
		</Button>
	</div>
</Card>
