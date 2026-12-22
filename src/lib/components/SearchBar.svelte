<script lang="ts">
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import BookOpen from '@lucide/svelte/icons/book-open';
	import SearchField from '#lib/base/SearchField.svelte';
	import { cn } from '#lib/base/utils';
	import { blurStyle } from '#lib/blur';
	import { t } from '#lib/i18n';
	import type { SearchSuggestion } from '#lib/types/catalogue';

	let { mobile = false }: { mobile?: boolean } = $props();

	const listboxId = $derived(mobile ? 'search-suggestions-mobile' : 'search-suggestions-desktop');

	let query = $state('');
	let focused = $state(false);
	let open = $state(false);
	let loading = $state(false);
	let suggestions = $state<SearchSuggestion[]>([]);
	let activeIndex = $state(-1);

	const cache = new Map<string, SearchSuggestion[]>();

	$effect(() => {
		query = page.url.pathname === '/search' ? (page.url.searchParams.get('q') ?? '') : '';
	});

	$effect(() => {
		const term = query.trim();

		if (!focused || term.length < 2) {
			open = false;
			loading = false;
			suggestions = [];
			activeIndex = -1;
			return;
		}

		const cached = cache.get(term);
		if (cached) {
			suggestions = cached;
			loading = false;
			open = true;
			activeIndex = -1;
			return;
		}

		const controller = new AbortController();
		suggestions = [];
		loading = true;
		open = true;
		activeIndex = -1;

		const timer = setTimeout(async () => {
			try {
				const response = await fetch(`/api/search/suggestions?q=${encodeURIComponent(term)}`, {
					headers: { accept: 'application/json' },
					signal: controller.signal
				});
				if (!response.ok) throw new Error('Search suggestions unavailable');
				const payload = (await response.json()) as { suggestions?: SearchSuggestion[] };
				if (controller.signal.aborted) return;
				const next = (payload.suggestions ?? []).slice(0, 3);
				cache.set(term, next);
				suggestions = next;
			} catch {
				if (!controller.signal.aborted) suggestions = [];
			} finally {
				if (!controller.signal.aborted) loading = false;
			}
		}, 220);

		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	});

	const dropdownOpen = $derived(open && focused && query.trim().length >= 2);
	const activeId = $derived(
		dropdownOpen && activeIndex >= 0 ? `${listboxId}-option-${activeIndex}` : undefined
	);

	function closeSuggestions() {
		open = false;
		activeIndex = -1;
	}

	function handleInput(event: Event) {
		query = (event.currentTarget as HTMLInputElement).value;
	}

	function handleFocus() {
		focused = true;
	}

	function handleFocusOut(event: FocusEvent) {
		const wrapper = event.currentTarget as HTMLElement;
		const next = event.relatedTarget as Node | null;
		if (!next || !wrapper.contains(next)) {
			focused = false;
			open = false;
			activeIndex = -1;
		}
	}

	function handleSubmit() {
		closeSuggestions();
	}

	function selectSuggestion(suggestion: SearchSuggestion) {
		closeSuggestions();
		void goto(`/books/${suggestion.id}`);
	}

	function handleKeydown(event: KeyboardEvent) {
		if (event.isComposing) return;

		if (event.key === 'ArrowDown') {
			if (!open && suggestions.length === 0) return;
			event.preventDefault();
			open = true;
			if (suggestions.length > 0) {
				activeIndex = (activeIndex + 1) % suggestions.length;
			}
			return;
		}

		if (event.key === 'ArrowUp') {
			if (!open && suggestions.length === 0) return;
			event.preventDefault();
			open = true;
			if (suggestions.length > 0) {
				activeIndex = (activeIndex - 1 + suggestions.length) % suggestions.length;
			}
			return;
		}

		if (event.key === 'Escape') {
			if (open) {
				event.preventDefault();
				closeSuggestions();
			}
			return;
		}

		if (event.key === 'Enter') {
			if (open && activeIndex >= 0 && suggestions[activeIndex]) {
				event.preventDefault();
				selectSuggestion(suggestions[activeIndex]);
			} else {
				closeSuggestions();
			}
		}
	}
</script>

<div
	class={cn('relative w-full', mobile ? '' : 'max-w-[500px]')}
	onfocusout={handleFocusOut}
>
	<SearchField
		size={mobile ? 'sm' : 'lg'}
		bind:value={query}
		name="q"
		action="/search"
		placeholder={t('search.placeholder')}
		label={t('search.label')}
		submitLabel={t('search.submit')}
		autocomplete="off"
		inputRole="combobox"
		ariaAutocomplete="list"
		ariaExpanded={dropdownOpen}
		ariaControls={dropdownOpen ? listboxId : undefined}
		ariaActivedescendant={activeId}
		oninput={handleInput}
		onkeydown={handleKeydown}
		onfocus={handleFocus}
		onsubmit={handleSubmit}
	/>

	{#if dropdownOpen}
		<div
			class="absolute inset-x-0 top-[calc(100%+0.5rem)] z-50 overflow-hidden rounded-2xl border border-line bg-white shadow-card"
		>
			<ul
				id={listboxId}
				role="listbox"
				aria-label={t('search.suggestionsLabel')}
				aria-busy={loading}
				class="max-h-[min(70vh,24rem)] overflow-y-auto"
			>
				{#if loading}
					<li class="sr-only" role="status">{t('search.suggestionsLoading')}</li>
					{#each Array(3) as _}
						<li role="presentation" aria-hidden="true" class="flex items-center gap-3 px-3 py-2.5">
							<span class="block h-14 w-10 shrink-0 animate-pulse rounded border border-line bg-primary-soft"></span>
							<span class="min-w-0 flex-1 space-y-2">
								<span class="block h-3.5 w-2/3 animate-pulse rounded bg-primary-soft"></span>
								<span class="block h-3 w-1/3 animate-pulse rounded bg-primary-soft/70"></span>
							</span>
						</li>
					{/each}
				{:else if suggestions.length === 0}
					<li class="px-4 py-3 text-sm text-muted" role="status">
						{t('search.suggestionsEmpty')}
					</li>
				{:else}
					{#each suggestions as suggestion, index (suggestion.id)}
						<li role="presentation">
							<a
								id={`${listboxId}-option-${index}`}
								href={`/books/${suggestion.id}`}
								role="option"
								aria-selected={activeIndex === index}
								onmousedown={(event) => event.preventDefault()}
								onclick={closeSuggestions}
								onmouseenter={() => (activeIndex = index)}
								class={cn(
									'flex items-center gap-3 px-3 py-2.5 text-start transition-colors',
									activeIndex === index ? 'bg-primary-tint' : 'hover:bg-primary-tint'
								)}
							>
								<span class="relative block h-14 w-10 shrink-0 overflow-hidden rounded border border-line bg-surface">
									{#if suggestion.cover}
										<img
											src={suggestion.cover}
											alt=""
											loading="lazy"
											style={blurStyle(suggestion.cover_blur)}
											class="h-full w-full object-cover"
										/>
									{:else}
										<span class="flex h-full w-full items-center justify-center text-muted">
											<BookOpen class="h-4 w-4" strokeWidth={1.7} />
										</span>
									{/if}
								</span>
								<span class="min-w-0 flex-1">
									<span class="block truncate text-sm font-bold text-ink" dir="auto">
										{suggestion.title}
									</span>
									{#if suggestion.authors.length > 0 || suggestion.library}
										<span class="mt-0.5 block truncate text-xs text-muted" dir="auto">
											{suggestion.authors.length > 0
												? suggestion.authors.join(t('category.authorSeparator'))
												: suggestion.library?.name}
										</span>
									{/if}
								</span>
							</a>
						</li>
					{/each}
				{/if}
			</ul>
			<a
				href={`/search?q=${encodeURIComponent(query.trim())}`}
				onmousedown={(event) => event.preventDefault()}
				onclick={closeSuggestions}
				class="flex items-center justify-between gap-2 border-t border-line bg-primary-tint px-4 py-2.5 text-xs font-bold text-primary-deep transition-colors hover:bg-primary-soft"
			>
				{t('search.viewAllSuggestions')}
			</a>
		</div>
	{/if}
</div>
