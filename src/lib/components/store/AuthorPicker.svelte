<script lang="ts">
	import { onDestroy } from 'svelte';
	import X from '@lucide/svelte/icons/x';
	import { t } from '#lib/i18n';

	let {
		value = $bindable([]),
		id,
		placeholder,
		disabled = false,
		search
	}: {
		value?: string[];
		id?: string;
		placeholder?: string;
		disabled?: boolean;
		search: (query: string) => Promise<string[]>;
	} = $props();

	let query = $state('');
	let suggestions = $state<string[]>([]);
	let open = $state(false);
	let loading = $state(false);
	let activeIndex = $state(-1);
	let timer: ReturnType<typeof setTimeout> | undefined;
	let latestRequest = 0;

	function normalize(name: string): string {
		return name.trim().replace(/\s+/g, ' ').toLocaleLowerCase('ar');
	}

	function add(name: string) {
		const clean = name.trim().replace(/\s+/g, ' ');
		if (!clean) return;

		if (!value.some((author) => normalize(author) === normalize(clean))) {
			value = [...value, clean];
		}

		query = '';
		suggestions = [];
		open = false;
		activeIndex = -1;
	}

	function remove(name: string) {
		value = value.filter((author) => author !== name);
	}

	function onInput() {
		const term = query.trim();
		open = true;
		activeIndex = -1;

		clearTimeout(timer);
		if (term.length < 2) {
			suggestions = [];
			loading = false;
			return;
		}

		const request = ++latestRequest;
		loading = true;

		timer = setTimeout(async () => {
			try {
				const found = await search(term);
				if (request !== latestRequest) return;
				suggestions = found.filter(
					(name) => !value.some((author) => normalize(author) === normalize(name))
				);
			} catch {
				suggestions = [];
			} finally {
				if (request === latestRequest) loading = false;
			}
		}, 200);
	}

	function onKeydown(event: KeyboardEvent) {
		if (event.isComposing) return;

		if (event.key === 'ArrowDown') {
			event.preventDefault();
			open = true;
			activeIndex = suggestions.length ? (activeIndex + 1) % suggestions.length : -1;
			return;
		}

		if (event.key === 'ArrowUp') {
			event.preventDefault();
			activeIndex = suggestions.length
				? (activeIndex - 1 + suggestions.length) % suggestions.length
				: -1;
			return;
		}

		if (event.key === 'Escape') {
			open = false;
			activeIndex = -1;
			return;
		}

		if (event.key === 'Enter') {
			event.preventDefault();
			if (open && activeIndex >= 0 && suggestions[activeIndex]) add(suggestions[activeIndex]);
			else add(query);
			return;
		}

		if (event.key === ',' || event.key === '،') {
			event.preventDefault();
			add(query);
		}
	}

	function onBlur() {
		if (query.trim()) add(query);
		open = false;
		activeIndex = -1;
	}

	onDestroy(() => clearTimeout(timer));
</script>

<div class="relative">
	<div
		class="flex min-h-11 w-full flex-wrap items-center gap-1.5 rounded-lg border border-line bg-white p-1.5 text-sm transition-colors focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20"
		class:bg-surface={disabled}
		class:cursor-not-allowed={disabled}
	>
		{#each value as author (author)}
			<span
				class="inline-flex max-w-full items-center gap-1 rounded-full bg-primary-tint px-2.5 py-1 text-xs font-bold text-primary-deep"
			>
				<span class="truncate" dir="auto">{author}</span>
				<button
					type="button"
					class="flex h-4 w-4 shrink-0 cursor-pointer items-center justify-center rounded-full text-primary-deep/70 hover:bg-primary-soft hover:text-primary-deep"
					aria-label={t('sellerBooks.form.removeAuthor', { name: author })}
					onmousedown={(event) => event.preventDefault()}
					onclick={() => remove(author)}
				>
					<X class="h-3 w-3" aria-hidden="true" />
				</button>
			</span>
		{/each}

		<input
			{id}
			type="text"
			bind:value={query}
			{placeholder}
			{disabled}
			role="combobox"
			aria-autocomplete="list"
			aria-controls="book-author-suggestions"
			aria-expanded={open ? 'true' : 'false'}
			autocomplete="off"
			class="h-8 min-w-[9rem] flex-1 border-0 bg-transparent px-1 text-sm text-ink outline-none placeholder:text-muted disabled:cursor-not-allowed"
			oninput={onInput}
			onkeydown={onKeydown}
			onfocus={() => (open = query.trim().length >= 2)}
			onblur={onBlur}
		/>
	</div>

	{#if open && query.trim().length >= 2}
		<ul
			id="book-author-suggestions"
			class="absolute inset-x-0 top-full z-30 mt-1 max-h-56 overflow-y-auto rounded-lg border border-line bg-white py-1 shadow-card"
			role="listbox"
		>
			{#if loading}
				<li class="px-3 py-2 text-xs text-muted">{t('sellerBooks.form.searchingAuthors')}</li>
			{:else if suggestions.length === 0}
				<li class="px-3 py-2 text-xs text-muted">{t('sellerBooks.form.noAuthorResults')}</li>
			{:else}
				{#each suggestions as suggestion, index (suggestion)}
					<li role="option" aria-selected={activeIndex === index}>
						<button
							type="button"
							class="flex w-full cursor-pointer items-center px-3 py-2 text-start text-sm text-ink hover:bg-surface"
							class:bg-surface={activeIndex === index}
							onmousedown={(event) => event.preventDefault()}
							onclick={() => add(suggestion)}
						>
							{suggestion}
						</button>
					</li>
				{/each}
			{/if}
		</ul>
	{/if}
</div>
