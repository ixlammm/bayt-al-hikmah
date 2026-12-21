<script lang="ts">
	import { goto } from '$app/navigation';
	import { onDestroy, untrack } from 'svelte';
	import Check from '@lucide/svelte/icons/check';
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import type { User } from 'firebase/auth';
	import Alert from '#lib/base/Alert.svelte';
	import Badge from '#lib/base/Badge.svelte';
	import Button from '#lib/base/Button.svelte';
	import Card from '#lib/base/Card.svelte';
	import Container from '#lib/base/Container.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import Select from '#lib/base/Select.svelte';
	import Spinner from '#lib/base/Spinner.svelte';
	import Textarea from '#lib/base/Textarea.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import CategoryPicker from '#lib/components/store/CategoryPicker.svelte';
	import ImportAuthorRow from '#lib/components/store/ImportAuthorRow.svelte';
	import { t, type MessageKey } from '#lib/i18n';
	import { session, refreshStore } from '#lib/auth/session.svelte';
	import { authErrorMessage } from '#lib/auth/errors';
	import type { SellerBookMeta } from '#lib/store/books';
	import {
		cancelImport,
		confirmImport,
		fetchImport,
		searchAuthorOptions,
		type ConfirmBook,
		type EditableAuthor,
		type ImportCandidate,
		type ImportStatus,
		type TelegramImport
	} from '#lib/store/imports';
	import type { PageData } from './$types';

	type EditableCandidate = {
		id: number;
		message_id: number;
		message_url: string | null;
		source_text: string;
		cover: string | null;
		title: string;
		authors: EditableAuthor[];
		verifier: string;
		volumes: string;
		paperQuality: string;
		publisher: string;
		price: string;
		details: string;
		sectionId: string;
		groupId: string;
		categoryId: string;
		included: boolean;
		status: ImportCandidate['status'];
		bookId: number | null;
	};

	let { data }: { data: PageData } = $props();

	type ImportDetail = NonNullable<PageData['initial']>;

	const importId = $derived(data.id ?? '');

	let importData = $state<TelegramImport | null>(null);
	let meta = $state<SellerBookMeta | null>(null);
	let candidates = $state<EditableCandidate[]>([]);
	let pointsBalance = $state(0);
	let cost = $state(25);
	let error = $state(untrack(() => (data.failed ? t('imports.errors.loadFailed') : '')));
	let confirming = $state(false);
	let cancelling = $state(false);
	let createdBooks = $state<{ id: number; title: string }[]>([]);
	let destroyed = false;
	let expandedId = $state<number | null>(null);
	const authorSnapshots = new Map<number, string>();

	const statusLabels = {
		queued: 'imports.status.queued',
		scraping: 'imports.status.scraping',
		extracting: 'imports.status.extracting',
		review: 'imports.status.review',
		completed: 'imports.status.completed',
		failed: 'imports.status.failed',
		cancelled: 'imports.status.cancelled'
	} satisfies Record<ImportStatus, MessageKey>;

	const statusTones: Record<ImportStatus, 'neutral' | 'warning' | 'success' | 'sale'> = {
		queued: 'neutral',
		scraping: 'warning',
		extracting: 'warning',
		review: 'success',
		completed: 'success',
		failed: 'sale',
		cancelled: 'neutral'
	};

	const running = $derived(
		!!importData && ['queued', 'scraping', 'extracting'].includes(importData.status)
	);
	const selected = $derived(candidates.filter((candidate) => candidate.included));
	const categoryNames = $derived.by(() => {
		const names = new Map<string, string>();

		for (const section of meta?.category_sections ?? []) {
			for (const category of section.categories) {
				names.set(String(category.id), `${section.label} · ${category.name}`);
			}

			for (const group of section.groups) {
				const groupTitle = (group.title ?? '').trim();
				for (const category of group.categories) {
					names.set(
						String(category.id),
						`${section.label}${groupTitle ? ` · ${groupTitle}` : ''} · ${category.name}`
					);
				}
			}
		}

		return names;
	});

	const canConfirm = $derived(
		importData?.status === 'review' &&
			!confirming &&
			selected.length > 0 &&
			selected.every((candidate) => candidate.categoryId !== '' && candidate.title.trim() !== '')
	);

	onDestroy(() => {
		destroyed = true;
	});

	$effect(() => {
		const current = importData;
		if (!current) return;
		if (!['queued', 'scraping', 'extracting'].includes(current.status)) return;
		const user = session.user;
		if (!user) return;

		const timer = setTimeout(
			() => {
				if (!destroyed) void poll(user);
			},
			current.status === 'extracting' ? 1000 : 2000
		);
		return () => clearTimeout(timer);
	});

	async function poll(user: User) {
		if (destroyed || !importId) return;

		try {
			const next = await fetchImport(user, importId);
			apply(next);
		} catch {
			// Keep the last good state; the next poll can recover.
		}
	}

	function hydrateFromServer(initial: ImportDetail | null, bookMeta: SellerBookMeta | null) {
		meta = bookMeta;
		importData = initial?.import ?? null;
		pointsBalance = initial?.points_balance ?? 0;
		cost = initial?.telegram_book_cost ?? 25;
		authorSnapshots.clear();

		if (importData && ['extracting', 'review'].includes(importData.status)) {
			candidates = (importData.candidates ?? []).map((candidate) => editable(candidate));

			for (const candidate of candidates) {
				authorSnapshots.set(candidate.id, JSON.stringify(candidate.authors));
			}
		} else {
			candidates = [];
		}

		if (importData?.status === 'completed') {
			createdBooks = (importData.candidates ?? [])
				.filter((candidate) => candidate.book_id !== null)
				.map((candidate) => ({ id: candidate.book_id as number, title: candidate.title ?? '' }));
		} else {
			createdBooks = [];
		}
	}

	function mergeCandidates(incoming: ImportCandidate[]) {
		if (candidates.length === 0) {
			candidates = incoming.map((candidate) => editable(candidate));
			authorSnapshots.clear();

			for (const candidate of candidates) {
				authorSnapshots.set(candidate.id, JSON.stringify(candidate.authors));
			}

			return;
		}

		const byId = new Map(candidates.map((candidate) => [candidate.id, candidate]));
		let added = false;

		for (const raw of incoming) {
			const existing = byId.get(raw.id);

			if (!existing) {
				const next = editable(raw);
				candidates.push(next);
				byId.set(next.id, next);
				authorSnapshots.set(next.id, JSON.stringify(next.authors));
				added = true;

				continue;
			}

			if (raw.cover !== existing.cover) {
				existing.cover = raw.cover;
			}

			existing.status = raw.status;
			existing.bookId = raw.book_id;

			const serverAuthors = mapAuthors(raw);
			const snapshot = authorSnapshots.get(raw.id);

			// Do not overwrite author edits the owner already made while the
			// import was still running.
			if (snapshot === undefined || JSON.stringify(existing.authors) === snapshot) {
				existing.authors = serverAuthors;
				authorSnapshots.set(raw.id, JSON.stringify(serverAuthors));
			}
		}

		if (added) {
			candidates = [...candidates];
		}
	}

	function apply(data: {
		import: TelegramImport;
		points_balance: number;
		telegram_book_cost: number;
	}) {
		if (!data?.import) return;

		if (['extracting', 'review'].includes(data.import.status)) {
			mergeCandidates(data.import.candidates ?? []);
		}

		const nextCreatedBooks =
			data.import.status === 'completed'
				? (data.import.candidates ?? [])
						.filter((candidate) => candidate.book_id !== null)
						.map((candidate) => ({ id: candidate.book_id as number, title: candidate.title ?? '' }))
				: createdBooks;

		importData = data.import;
		pointsBalance = data.points_balance;
		cost = data.telegram_book_cost;
		createdBooks = nextCreatedBooks;
	}

	function toggleDetails(id: number) {
		expandedId = expandedId === id ? null : id;
	}

	function toggleInclude(candidate: EditableCandidate, event: MouseEvent) {
		const target = event.target as HTMLElement | null;

		if (target?.closest('[data-no-toggle], a, button, input, select, textarea, label, summary, details')) return;

		candidate.included = !candidate.included;
	}

	function authorsLabel(candidate: EditableCandidate): string {
		return candidate.authors
			.map((author) => author.linked_name ?? author.name)
			.filter(Boolean)
			.join('، ');
	}

	function categoryPath(categoryId: number | null): { sectionId: string; groupId: string } {
		if (!meta || categoryId === null) return { sectionId: '', groupId: '' };

		for (const section of meta.category_sections) {
			const group = section.groups.find((item) =>
				item.categories.some((category) => category.id === categoryId)
			);

			if (group) {
				return {
					sectionId: String(section.id),
					groupId: (group.title ?? '').trim() !== '' ? String(group.id) : ''
				};
			}

			if (section.categories.some((category) => category.id === categoryId)) {
				return { sectionId: String(section.id), groupId: '' };
			}
		}

		return { sectionId: '', groupId: '' };
	}

	function mapAuthors(candidate: ImportCandidate): EditableAuthor[] {
		return (candidate.authors ?? []).map((author) => ({
			name: author.name,
			author_id: author.matched?.id ?? null,
			linked_name: author.matched?.display_name ?? null,
			status: author.status
		}));
	}

	function editable(candidate: ImportCandidate): EditableCandidate {
		return {
			id: candidate.id,
			message_id: candidate.message_id,
			message_url: candidate.message_url,
			source_text: candidate.source_text,
			cover: candidate.cover,
			title: candidate.title ?? '',
			authors: mapAuthors(candidate),
			verifier: candidate.verifier ?? '',
			volumes: String(candidate.volumes_count ?? 1),
			paperQuality: candidate.paper_quality ?? '',
			publisher: candidate.publisher ?? '',
			price: candidate.price !== null && candidate.price !== undefined ? String(candidate.price) : '',
			details: candidate.details ?? '',
			...categoryPath(candidate.category?.id ?? null),
			categoryId: candidate.category ? String(candidate.category.id) : '',
			included: candidate.status === 'extracted',
			status: candidate.status,
			bookId: candidate.book_id
		};
	}

	function payload(): ConfirmBook[] {
		return selected.map((candidate) => ({
			id: candidate.id,
			title: candidate.title.trim(),
			category_id: Number(candidate.categoryId),
			authors: candidate.authors
				.map((author) => ({
					name: (author.linked_name ?? author.name).trim(),
					author_id: author.author_id
				}))
				.filter((author) => author.name !== '' || author.author_id !== null),
			volumes_count: Math.max(1, Number(candidate.volumes) || 1),
			paper_quality: candidate.paperQuality || null,
			verifier: candidate.verifier.trim() || null,
			publisher: candidate.publisher.trim() || null,
			price:
				candidate.price.trim() === '' || Number.isNaN(Number(candidate.price))
					? null
					: Math.max(0, Math.round(Number(candidate.price))),
			details: candidate.details.trim() || null
		}));
	}

	async function confirm(user: User) {
		if (!canConfirm) {
			error = running ? t('imports.extractingHint') : t('imports.categoryRequired');
			return;
		}
		if (!importId) {
			error = t('imports.errors.loadFailed');
			return;
		}

		confirming = true;
		error = '';

		try {
			const result = await confirmImport(user, importId, payload());
			createdBooks = result.books;
			pointsBalance = result.points_balance;
			importData = result.import;
			await refreshStore();
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			confirming = false;
		}
	}

	async function cancel(user: User) {
		if (!importId) {
			error = t('imports.errors.loadFailed');
			return;
		}

		cancelling = true;
		error = '';

		try {
			await cancelImport(user, importId);
			await goto('/account/import');
		} catch (cause) {
			error = t(authErrorMessage(cause));
		} finally {
			cancelling = false;
		}
	}

	function formatDate(value: string | null): string | null {
		if (!value) return null;
		const date = new Date(value);
		if (Number.isNaN(date.getTime())) return null;
		return new Intl.DateTimeFormat('ar', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
	}

	untrack(() => hydrateFromServer(data.initial, data.meta));
	let appliedData = untrack(() => data);
	$effect(() => {
		if (data === appliedData) return;
		appliedData = data;
		error = data.failed ? t('imports.errors.loadFailed') : '';
		if (data.initial || data.failed) hydrateFromServer(data.initial, data.meta);
	});
</script>

<svelte:head>
	<title>{t('imports.title')} · {t('brand')}</title>
	<meta name="robots" content="noindex" />
</svelte:head>

<main class="min-h-[60vh] bg-surface px-4 py-10">
	<Container size="content">
		<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
			<div>
				<div class="flex flex-wrap items-center gap-2">
					<h1 class="font-serif text-3xl font-bold text-ink">@{importData?.channel ?? '…'}</h1>
					{#if importData}
						<Badge tone={statusTones[importData.status]}>
							{t(statusLabels[importData.status])}
						</Badge>
					{/if}
				</div>
				{#if importData}
					<p class="mt-1 text-sm text-muted">
						{t('imports.postsScanned', { count: importData.posts_scanned })}
						· {t('imports.booksFound', { count: importData.books_found })}
						· {t('imports.pointsSpent', { count: importData.points_spent })}
					</p>
				{/if}
			</div>
			<div class="flex flex-wrap gap-2">
				<Button href="/account/import" variant="outline" shape="rounded">
					{t('imports.back')}
				</Button>
				<Button href="/account/books" variant="outline" shape="rounded">
					{t('sellerBooks.manage')}
				</Button>
			</div>
		</div>

		{#if error}
			<Alert tone="error" class="mb-5">{error}</Alert>
		{/if}

		{#if !importData && !error}
			<div class="flex justify-center py-16 text-muted">
				<Spinner size="lg" label={t('imports.loading')} />
			</div>
		{:else if importData}
			{#if importData.error && importData.status !== 'review'}
				<Alert tone="warning" class="mb-5">{importData.error}</Alert>
			{/if}

			{#if importData.limit_reached}
				<Alert tone="warning" class="mb-5">{t('imports.limitReached')}</Alert>
			{/if}

			{#if importData.failed_posts > 0 && importData.status === 'review'}
				<Alert tone="warning" class="mb-5">
					{t('imports.partial', { count: importData.failed_posts })}
				</Alert>
			{/if}

			{#if running && candidates.length === 0}
				<Card padding="lg">
					<div class="flex flex-col items-center gap-4 py-8 text-center">
						<Spinner size="lg" label={t('imports.loading')} />
						<div>
							<p class="font-serif text-xl font-bold text-ink">
								{t(statusLabels[importData.status])}
							</p>
							<p class="mt-1 max-w-md text-sm text-muted">
								{importData.status === 'scraping'
									? t('imports.progress.scraping')
									: t('imports.progress.extracting')}
							</p>
							<p class="mt-2 text-xs text-muted">{t('imports.progress.hint')}</p>
						</div>
						{#if importData.status === 'queued' && session.user}
							<Button
								variant="outline"
								shape="rounded"
								disabled={cancelling}
								onclick={() => cancel(session.user!)}
							>
								{cancelling ? t('imports.cancelling') : t('imports.cancel')}
							</Button>
						{/if}
					</div>
				</Card>
			{:else if importData.status === 'failed' || importData.status === 'cancelled'}
				<Card padding="lg">
					<div class="flex flex-col items-center gap-3 py-8 text-center">
						<p class="font-serif text-xl font-bold text-ink">
							{t(statusLabels[importData.status])}
						</p>
						{#if importData.error}
							<p class="max-w-md text-sm text-muted">{importData.error}</p>
						{/if}
						<Button href="/account/import" shape="rounded">{t('imports.another')}</Button>
					</div>
				</Card>
			{:else if createdBooks.length > 0 || importData.status === 'completed'}
				<Card padding="lg">
					<div class="flex flex-col items-center gap-4 py-6 text-center">
						<Badge tone="success">{t('imports.successTitle')}</Badge>
						<p class="max-w-lg text-sm leading-relaxed text-muted">{t('imports.successBody')}</p>
						<div class="flex flex-wrap justify-center gap-2">
							<Button href="/account/books" shape="rounded">{t('imports.viewBooks')}</Button>
							<Button href="/account/import" variant="outline" shape="rounded">
								{t('imports.another')}
							</Button>
						</div>
					</div>

					{#if createdBooks.length > 0}
						<ul class="mt-4 divide-y divide-line border-t border-line">
							{#each createdBooks as book (book.id)}
								<li class="flex items-center justify-between gap-3 py-2">
									<a
										href={`/account/books/${book.id}`}
										class="min-w-0 truncate text-sm font-bold text-ink hover:text-primary-deep"
									>
										{book.title}
									</a>
									<a
										href={`/account/books/${book.id}`}
										class="shrink-0 text-xs font-bold text-primary-deep underline underline-offset-4"
									>
										{t('sellerBooks.edit')}
									</a>
								</li>
							{/each}
						</ul>
					{/if}
				</Card>
			{:else if candidates.length === 0}
				<Card padding="lg">
					<div class="flex flex-col items-center gap-3 py-10 text-center">
						<p class="font-serif text-xl font-bold text-ink">{t('imports.empty')}</p>
						<Button href="/account/import" shape="rounded">{t('imports.another')}</Button>
					</div>
				</Card>
			{:else}
				<div class="flex flex-col gap-4">
					{#if running}
						<Card padding="md">
							<div class="flex items-center gap-3">
								<Spinner label={t('imports.loading')} />
								<div>
									<p class="font-serif text-lg font-bold text-ink">
										{t(statusLabels[importData.status])}
									</p>
									<p class="text-sm text-muted">{t('imports.streamingHint')}</p>
								</div>
							</div>
						</Card>
					{/if}

					<div>
						<h2 class="font-serif text-2xl font-bold text-ink">{t('imports.reviewTitle')}</h2>
						<p class="mt-1 max-w-2xl text-sm text-muted">{t('imports.reviewDescription')}</p>
					</div>

					{#each candidates as candidate (candidate.id)}
						{@const needsCategory = candidate.included && candidate.categoryId === ''}
						<div
							class="cursor-pointer"
							role="checkbox"
							aria-checked={candidate.included}
							tabindex="0"
							aria-label={candidate.title || t('imports.include')}
							onclick={(event) => toggleInclude(candidate, event)}
							onkeydown={(event) => {
								if (event.target !== event.currentTarget) return;
								if (event.key === 'Enter' || event.key === ' ') {
									event.preventDefault();
									candidate.included = !candidate.included;
								}
							}}
						>
							<Card
								padding="md"
								class={needsCategory ? 'ring-2 ring-amber-300' : candidate.included ? 'ring-2 ring-primary/20' : 'opacity-60'}
							>
								<div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
									<span
										class={candidate.included
											? 'flex h-6 w-6 items-center justify-center rounded-full bg-primary-deep text-white'
											: 'flex h-6 w-6 items-center justify-center rounded-full border border-line text-transparent'}
										aria-hidden="true"
									>
										<Check class="h-4 w-4" />
									</span>
									{#if candidate.message_url}
										<a
											href={candidate.message_url}
											target="_blank"
											rel="noreferrer"
											class="text-xs font-bold text-primary-deep underline underline-offset-4"
										>
											{t('imports.source')}
										</a>
									{/if}
								</div>

							{#if needsCategory}
								<div class="mb-3" data-no-toggle>
									<Alert tone="warning" title={t('imports.needsAttentionTitle')}>
										{t('imports.needsAttentionBody')}
									</Alert>
								</div>
							{/if}

							<div class="flex items-start gap-3">
								{#if candidate.cover}
									<img
										src={candidate.cover}
										alt={candidate.title}
										class="h-28 w-20 shrink-0 rounded border border-line object-cover"
									/>
								{:else}
									<div
										class="flex h-28 w-20 shrink-0 items-center justify-center rounded border border-line bg-surface text-center text-[10px] text-muted"
									>
										{t('imports.cover')}
									</div>
								{/if}

								<div class="min-w-0 flex-1">
									<h3
										class="line-clamp-2 font-serif text-lg leading-snug font-bold text-ink"
										dir="auto"
									>
										{candidate.title || t('imports.titleField')}
									</h3>

									{#if authorsLabel(candidate)}
										<p class="mt-1 line-clamp-2 text-sm text-ink/80" dir="auto">
											{authorsLabel(candidate)}
										</p>
									{/if}

									<p
										class={needsCategory ? 'mt-1 text-xs font-bold text-amber-800' : 'mt-1 text-xs text-muted'}
										dir="auto"
									>
										{categoryNames.get(candidate.categoryId) ?? t('imports.chooseCategory')}
									</p>

									<div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
										{#if Number(candidate.volumes) > 1}
											<span>{t('imports.volumes')}: {candidate.volumes}</span>
										{/if}
										{#if candidate.paperQuality}
											<span>{candidate.paperQuality}</span>
										{/if}
										{#if candidate.verifier}
											<span>{t('imports.verifier')}: {candidate.verifier}</span>
										{/if}
										{#if candidate.publisher}
											<span>{candidate.publisher}</span>
										{/if}
										{#if candidate.price}
											<span>{t('imports.price', { price: candidate.price })}</span>
										{/if}
									</div>

								</div>
							</div>

							<div class="mt-3 flex justify-end">
								<Button
									variant={needsCategory ? 'primary' : 'secondary'}
									size="sm"
									shape="rounded"
									onclick={() => toggleDetails(candidate.id)}
								>
									<span class="inline-flex items-center gap-1.5">
										{needsCategory
											? t('imports.chooseCategory')
											: expandedId === candidate.id
												? t('imports.hideDetails')
												: t('imports.editDetails')}
										<ChevronDown
											class={expandedId === candidate.id
												? 'h-4 w-4 rotate-180 transition-transform'
												: 'h-4 w-4 transition-transform'}
											aria-hidden="true"
										/>
									</span>
								</Button>
							</div>
							{#if expandedId === candidate.id}
								<div class="mt-4 border-t border-line pt-4" data-no-toggle>
									<div class="grid gap-5 sm:grid-cols-2">
										<Field
											label={t('sellerBooks.form.title')}
											for={`title-${candidate.id}`}
											required
											class="sm:col-span-2"
										>
											<Input
												id={`title-${candidate.id}`}
												bind:value={candidate.title}
												placeholder={t('sellerBooks.form.titlePlaceholder')}
												required
											/>
										</Field>

										<CategoryPicker
											meta={meta!}
											bind:sectionId={candidate.sectionId}
											bind:groupId={candidate.groupId}
											bind:categoryId={candidate.categoryId}
											invalid={candidate.included && candidate.categoryId === ''}
											idPrefix={`import-${candidate.id}`}
										/>

										<Field
											label={t('sellerBooks.form.volumes')}
											for={`volumes-${candidate.id}`}
											required
										>
											<Input
												id={`volumes-${candidate.id}`}
												type="number"
												bind:value={candidate.volumes}
												required
											/>
										</Field>

										<Field
											label={t('sellerBooks.form.authors')}
											for={`authors-${candidate.id}`}
											hint={t('sellerBooks.form.authorsHint')}
											class="sm:col-span-2"
										>
											{#if candidate.authors.length === 0}
												<p class="text-xs text-muted">{t('imports.unmatched')}</p>
											{:else}
												<div class="grid gap-2 sm:grid-cols-2">
													{#each candidate.authors as author, authorIndex}
														<ImportAuthorRow
															bind:author={candidate.authors[authorIndex]}
															search={(query) => (session.user ? searchAuthorOptions(session.user, query) : Promise.resolve([]))}
														/>
													{/each}
												</div>
											{/if}
										</Field>

										<Field
											label={t('sellerBooks.form.paperQuality')}
											for={`paper-${candidate.id}`}
										>
											<Select
												id={`paper-${candidate.id}`}
												bind:value={candidate.paperQuality}
												options={(meta?.paper_qualities ?? []).map((quality) => ({
													label: quality,
													value: quality
												}))}
												placeholder={t('sellerBooks.form.paperQualityPlaceholder')}
											/>
										</Field>

										<Field
											label={t('sellerBooks.form.verifier')}
											for={`verifier-${candidate.id}`}
										>
											<Input
												id={`verifier-${candidate.id}`}
												bind:value={candidate.verifier}
												placeholder={t('sellerBooks.form.verifierPlaceholder')}
											/>
										</Field>

										<Field
											label={t('sellerBooks.form.publisher')}
											for={`publisher-${candidate.id}`}
										>
											<Input
												id={`publisher-${candidate.id}`}
												bind:value={candidate.publisher}
												placeholder={t('sellerBooks.form.publisherPlaceholder')}
											/>
										</Field>

										<Field
											label={t('sellerBooks.form.price')}
											for={`price-${candidate.id}`}
											hint={t('sellerBooks.form.priceHint')}
										>
											<Input
												id={`price-${candidate.id}`}
												type="number"
												bind:value={candidate.price}
												placeholder={t('sellerBooks.form.pricePlaceholder')}
											/>
										</Field>

										<Field
											label={t('sellerBooks.form.details')}
											for={`details-${candidate.id}`}
											hint={t('sellerBooks.form.detailsHint')}
											class="sm:col-span-2"
										>
											<Textarea
												id={`details-${candidate.id}`}
												bind:value={candidate.details}
												placeholder={t('sellerBooks.form.detailsPlaceholder')}
												rows={7}
											/>
										</Field>
									</div>

									{#if candidate.source_text}
										<details class="mt-4 text-xs text-muted">
											<summary class="cursor-pointer font-bold text-muted">
												{t('imports.source')}
											</summary>
											<p class="mt-2 whitespace-pre-line leading-relaxed">{candidate.source_text}</p>
										</details>
									{/if}
								</div>
							{/if}

						</Card>
						</div>
					{/each}

					{#if selected.length > 0 && selected.some((candidate) => candidate.categoryId === '')}
						<Alert tone="warning">{t('imports.categoryRequired')}</Alert>
					{/if}

					<div class="sticky bottom-4 z-10">
						<Card padding="md">
							<div class="flex flex-wrap items-center justify-between gap-3">
								<div>
									<p class="text-sm font-bold text-ink">
										{t('imports.selected', { count: selected.length, total: candidates.length })}
									</p>
									<p class="text-xs text-muted">
										{t('imports.cost', { count: cost })} · {t('imports.points', { count: pointsBalance })}
									</p>
									<p class="text-xs text-muted">
										{running ? t('imports.extractingHint') : t('imports.confirmHint')}
									</p>
								</div>
								<Button
									shape="rounded"
									disabled={!canConfirm}
									onclick={() => (session.user ? confirm(session.user) : undefined)}
								>
									{confirming
										? t('imports.confirming')
										: running
											? t('imports.confirmLocked')
											: t('imports.confirm')}
								</Button>
							</div>
						</Card>
					</div>
				</div>
			{/if}
		{/if}
	</Container>
</main>

<Footer />
<CookieBanner />
