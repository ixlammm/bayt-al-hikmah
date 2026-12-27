<script lang="ts">
	import Badge from '#lib/base/Badge.svelte';
	import Input from '#lib/base/Input.svelte';
	import { t } from '#lib/i18n';
	import type { EditableAuthor } from '#lib/store/imports';

	let {
		author = $bindable(),
		search
	}: {
		author: EditableAuthor;
		search: (query: string) => Promise<{ id: number; name: string }[]>;
	} = $props();

	let open = $state(false);
	let query = $state('');
	let results = $state<{ id: number; name: string }[]>([]);
	let searching = $state(false);
	let latest = 0;

	$effect(() => {
		const term = query.trim();
		const request = ++latest;

		if (term.length < 2) {
			results = [];
			searching = false;
			return;
		}

		searching = true;
		const handle = setTimeout(async () => {
			try {
				const found = await search(term);
				if (request === latest) results = found;
			} catch {
				if (request === latest) results = [];
			} finally {
				if (request === latest) searching = false;
			}
		}, 200);

		return () => clearTimeout(handle);
	});

	function choose(option: { id: number; name: string }) {
		author.author_id = option.id;
		author.linked_name = option.name;
		author.name = option.name;
		author.status = 'matched';
		open = false;
		query = '';
		results = [];
	}

	function unlink() {
		author.author_id = null;
		author.linked_name = null;
		author.status = 'unmatched';
		open = false;
	}
</script>

<div class="rounded-lg border border-line bg-white p-3">
	<div class="flex flex-wrap items-center gap-2">
		{#if author.author_id}
			<span class="min-w-0 flex-1 truncate text-sm font-bold text-ink">
				{author.linked_name ?? author.name}
			</span>
		{:else}
			<Input bind:value={author.name} class="min-w-0 flex-1" />
		{/if}

		{#if author.status === 'matched' && author.author_id}
			<Badge tone="success">{t('imports.matched', { name: author.linked_name ?? author.name })}</Badge>
		{:else if author.status === 'review' && author.author_id}
			<Badge tone="warning">{t('imports.needsReview')}</Badge>
		{:else}
			<Badge tone="neutral">{t('imports.unmatched')}</Badge>
		{/if}
	</div>

	<div class="mt-2 flex flex-wrap gap-3 text-xs font-bold">
		<button type="button" class="text-primary-deep underline underline-offset-4" onclick={() => (open = !open)}>
			{t('imports.searchAuthor')}
		</button>
		{#if author.author_id}
			<button type="button" class="text-muted underline underline-offset-4" onclick={unlink}>
				{t('imports.unlinkAuthor')}
			</button>
		{/if}
	</div>

	{#if open}
		<div class="mt-3 flex flex-col gap-2">
			<Input bind:value={query} placeholder={t('imports.searchAuthor')} />

			{#if searching}
				<p class="text-xs text-muted">{t('imports.searching')}</p>
			{:else if query.trim().length >= 2 && results.length === 0}
				<p class="text-xs text-muted">{t('imports.noAuthorResults')}</p>
			{:else if results.length > 0}
				<ul class="max-h-48 overflow-y-auto rounded-lg border border-line">
					{#each results as option (option.id)}
						<li>
							<button
								type="button"
								class="w-full border-b border-line px-3 py-2 text-start text-sm text-ink last:border-b-0 hover:bg-surface"
								onclick={() => choose(option)}
							>
								{option.name}
							</button>
						</li>
					{/each}
				</ul>
			{/if}

			<button type="button" class="text-start text-xs text-muted underline underline-offset-4" onclick={unlink}>
				{t('imports.unmatched')}
			</button>
		</div>
	{/if}
</div>
