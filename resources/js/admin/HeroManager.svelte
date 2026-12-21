<script lang="ts">
	import { onMount } from 'svelte';
	import { ApiError, apiGet, apiPut } from './api';
	import HeroEditableField from './HeroEditableField.svelte';
	import { t, type MessageKey } from './i18n';

	let {
		dataUrl,
		saveUrl,
		booksUrl
	}: { dataUrl: string; saveUrl: string; booksUrl: string } = $props();

	type HeroTheme = 'sage' | 'festive' | 'winter';
	type TextField = 'eyebrow' | 'title' | 'subtitle' | 'cta' | 'note' | 'href';

	type BookNode = {
		uid: string;
		bookId: number;
		title: string;
		imageUrl: string | null;
		shop: string;
		color: string;
		rotation: number;
	};

	type BookOption = {
		id: number;
		title: string;
		cover: string | null;
		shop: string;
	};

	type SlideNode = {
		uid: string;
		id: number | null;
		theme: HeroTheme;
		eyebrow: string;
		title: string;
		subtitle: string;
		note: string;
		cta: string;
		href: string;
		visible: boolean;
		books: BookNode[];
	};

	type PayloadBook = {
		id?: number | null;
		book_id?: number | null;
		title?: string | null;
		image?: string | null;
		shop?: string | null;
		color?: string | null;
		rotation?: number | null;
	};

	type PayloadSlide = {
		id?: number | null;
		theme?: string | null;
		eyebrow?: string | null;
		title?: string | null;
		subtitle?: string | null;
		note?: string | null;
		cta?: string | null;
		href?: string | null;
		is_visible?: boolean | null;
		books?: PayloadBook[];
	};

	type DataResponse = {
		slides: PayloadSlide[];
		saved_at?: string;
	};

	type ThemeOption = {
		labelKey: MessageKey;
		bg: string;
		text: string;
		sub: string;
		eyebrow: string;
		buttonBg: string;
		buttonText: string;
		shelf: string;
		glow: string;
		accent: string;
	};

	const THEME_ORDER: HeroTheme[] = ['sage', 'festive', 'winter'];

	const THEMES: Record<HeroTheme, ThemeOption> = {
		sage: {
			labelKey: 'hero.themes.sage',
			bg: 'linear-gradient(120deg,#f8fbf2 0%,#eef4e3 45%,#d9e7c7 100%)',
			text: '#2e4728',
			sub: '#41593a',
			eyebrow: '#6b8a4b',
			buttonBg: '#3f5f35',
			buttonText: '#ffffff',
			shelf: '#b7cba2',
			glow: 'rgba(255,255,255,0.55)',
			accent: '#a8c389'
		},
		festive: {
			labelKey: 'hero.themes.festive',
			bg: 'linear-gradient(120deg,#0e352e 0%,#14453a 55%,#0a2b25 100%)',
			text: '#fbf2dc',
			sub: '#e8dcc0',
			eyebrow: '#e7c777',
			buttonBg: '#e9c46a',
			buttonText: '#123c34',
			shelf: '#e9c46a',
			glow: 'rgba(255,214,138,0.18)',
			accent: '#e9c46a'
		},
		winter: {
			labelKey: 'hero.themes.winter',
			bg: 'linear-gradient(120deg,#f4fafe 0%,#e3f1f8 50%,#cee6f1 100%)',
			text: '#26526a',
			sub: '#356a85',
			eyebrow: '#5e8fa6',
			buttonBg: '#de2454',
			buttonText: '#ffffff',
			shelf: '#a9cddd',
			glow: 'rgba(255,255,255,0.65)',
			accent: '#8ec1d8'
		}
	};

	const BOOK_COLORS = [
		'#e9ddcb',
		'#d8c7ae',
		'#f1e7d8',
		'#cbb79d',
		'#e3d4bf',
		'#f5ede1',
		'#a8c389',
		'#bfd3b0',
		'#e9c46a',
		'#d9a78b',
		'#8fb3c7',
		'#5c4a33'
	];
	const TURNS = [-6, 3, -3, 6];
	const MAX_BOOKS = 6;

	let sequence = 0;
	const uid = (prefix: string) => `${prefix}-${++sequence}`;

	let slides = $state<SlideNode[]>([]);
	let activeUid = $state<string | null>(null);
	let selectedBookUid = $state<string | null>(null);
	let editingField = $state<{ slideUid: string; field: TextField } | null>(null);
	let rotationDrag = $state<{
		uid: string;
		centerX: number;
		centerY: number;
		startAngle: number;
		startRotation: number;
		pointerId: number;
	} | null>(null);

	let picker = $state<{ mode: 'add' | 'replace'; bookUid: string | null } | null>(null);
	let bookQuery = $state('');
	let bookOptions = $state<BookOption[]>([]);
	let booksLoading = $state(false);
	let booksError = $state<string | null>(null);
	let bookRequestId = 0;
	let searchTimer: ReturnType<typeof setTimeout> | null = null;

	let loading = $state(true);
	let saving = $state(false);
	let dirty = $state(false);
	let savedAt = $state<string | null>(null);
	let error = $state<string | null>(null);

	let bookElements: Record<string, HTMLElement> = {};

	const active = $derived(slides.find((slide) => slide.uid === activeUid) ?? null);
	const selectedBook = $derived(active?.books.find((book) => book.uid === selectedBookUid) ?? null);
	const theme = $derived(THEMES[active?.theme ?? 'sage']);
	const visibleCount = $derived(slides.filter((slide) => slide.visible).length);
	const currentBookId = $derived.by(() => {
		if (!active || !picker || picker.mode !== 'replace') return null;

		return active.books.find((book) => book.uid === picker?.bookUid)?.bookId ?? null;
	});

	onMount(load);

	async function load(): Promise<void> {
		loading = true;
		error = null;

		try {
			const data = await apiGet<DataResponse>(dataUrl);
			slides = fromPayload(data.slides ?? []);
			activeUid = slides[0]?.uid ?? null;
			resetEditing();
			dirty = false;
			savedAt = null;
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('hero.loadFailed');
		} finally {
			loading = false;
		}
	}

	function normalizeTheme(value: string | null | undefined): HeroTheme {
		return value === 'festive' || value === 'winter' || value === 'sage' ? value : 'sage';
	}

	function fromPayload(payload: PayloadSlide[]): SlideNode[] {
		return payload.map((slide) => ({
			uid: uid('slide'),
			id: slide.id ?? null,
			theme: normalizeTheme(slide.theme),
			eyebrow: slide.eyebrow ?? '',
			title: slide.title ?? '',
			subtitle: slide.subtitle ?? '',
			note: slide.note ?? '',
			cta: slide.cta ?? '',
			href: slide.href ?? '',
			visible: slide.is_visible ?? true,
			books: (slide.books ?? []).flatMap((book) =>
				book.book_id
					? [
							{
								uid: uid('book'),
								bookId: book.book_id,
								title: book.title ?? '',
								imageUrl: book.image ?? null,
								shop: book.shop ?? '',
								color: book.color ?? '#e9ddcb',
								rotation: book.rotation ?? 0
							}
						]
					: []
			)
		}));
	}

	function toPayload() {
		return slides.map((slide) => ({
			theme: slide.theme,
			eyebrow: slide.eyebrow.trim(),
			title: slide.title.trim(),
			subtitle: slide.subtitle.trim(),
			note: slide.note.trim(),
			cta: slide.cta.trim(),
			href: slide.href.trim(),
			is_visible: slide.visible,
			books: slide.books.map((book) => ({
				book_id: book.bookId,
				color: book.color,
				rotation: Math.round(book.rotation)
			}))
		}));
	}

	function markDirty(): void {
		dirty = true;
		savedAt = null;
	}

	function resetEditing(): void {
		editingField = null;
		selectedBookUid = null;
		rotationDrag = null;
		closePicker();
	}

	function findBook(bookUid: string): BookNode | null {
		for (const slide of slides) {
			const book = slide.books.find((candidate) => candidate.uid === bookUid);

			if (book) return book;
		}

		return null;
	}

	/* Slides. */

	function selectSlide(slideUid: string): void {
		if (activeUid === slideUid) return;

		activeUid = slideUid;
		resetEditing();
	}

	function addSlide(): void {
		const slide: SlideNode = {
			uid: uid('slide'),
			id: null,
			theme: THEME_ORDER[slides.length % THEME_ORDER.length],
			eyebrow: '',
			title: '',
			subtitle: '',
			note: '',
			cta: '',
			href: '#',
			visible: true,
			books: []
		};

		slides.push(slide);
		activeUid = slide.uid;
		resetEditing();
		editingField = { slideUid: slide.uid, field: 'title' };
		markDirty();
	}

	function removeSlide(slide: SlideNode): void {
		const title = slide.title.trim() || t('hero.untitledSlide');

		if (!window.confirm(t('hero.deleteSlideConfirm', { title }))) return;

		const index = slides.findIndex((candidate) => candidate.uid === slide.uid);

		if (index < 0) return;

		slides.splice(index, 1);

		if (activeUid === slide.uid) {
			const next = slides[index] ?? slides[index - 1] ?? null;

			activeUid = next?.uid ?? null;
			resetEditing();
		}

		markDirty();
	}

	function moveSlide(index: number, direction: -1 | 1): void {
		const target = index + direction;

		if (index < 0 || target < 0 || target >= slides.length) return;

		const [moved] = slides.splice(index, 1);
		slides.splice(target, 0, moved);
		markDirty();
	}

	function toggleSlideVisible(slide: SlideNode): void {
		slide.visible = !slide.visible;
		markDirty();
	}

	function setTheme(next: HeroTheme): void {
		if (!active || active.theme === next) return;

		active.theme = next;
		markDirty();
	}

	/* Editable slide copy. */

	function isEditing(field: TextField): boolean {
		return editingField?.slideUid === active?.uid && editingField.field === field;
	}

	function startField(field: TextField): void {
		if (!active) return;

		closePicker();
		editingField = { slideUid: active.uid, field };
	}

	function doneField(): void {
		editingField = null;
	}

	function updateField(field: TextField, value: string): void {
		if (!active) return;

		active[field] = value;
		markDirty();
	}

	/* Book picker popup. */

	function openBookPicker(book: BookNode): void {
		if (picker?.mode === 'replace' && picker.bookUid === book.uid) {
			closePicker();

			return;
		}

		startPicker('replace', book.uid);
	}

	function startPicker(mode: 'add' | 'replace', bookUid: string | null): void {
		if (!active) return;
		if (mode === 'add' && active.books.length >= MAX_BOOKS) return;

		editingField = null;
		rotationDrag = null;
		selectedBookUid = bookUid;
		picker = { mode, bookUid };
		bookQuery = '';
		bookOptions = [];
		booksError = null;
		loadBooks('');
	}

	function closePicker(): void {
		bookRequestId += 1;

		if (searchTimer) {
			clearTimeout(searchTimer);
			searchTimer = null;
		}

		picker = null;
		bookQuery = '';
		bookOptions = [];
		booksError = null;
		booksLoading = false;
	}

	async function loadBooks(query: string): Promise<void> {
		const requestId = ++bookRequestId;
		booksLoading = true;
		booksError = null;

		try {
			const queryString = query === '' ? '' : `?q=${encodeURIComponent(query)}`;
			const data = await apiGet<{ books: BookOption[] }>(`${booksUrl}${queryString}`);

			if (requestId !== bookRequestId) return;

			bookOptions = data.books ?? [];
		} catch (cause) {
			if (requestId !== bookRequestId) return;

			bookOptions = [];
			booksError = cause instanceof ApiError ? cause.first : t('hero.booksLoadFailed');
		} finally {
			if (requestId === bookRequestId) booksLoading = false;
		}
	}

	function onBookQueryInput(value: string): void {
		bookQuery = value;

		if (searchTimer) clearTimeout(searchTimer);

		searchTimer = setTimeout(() => {
			searchTimer = null;
			loadBooks(bookQuery.trim());
		}, 220);
	}

	function chooseBook(option: BookOption): void {
		if (!active || !picker) return;

		if (picker.mode === 'add') {
			if (active.books.length >= MAX_BOOKS) {
				closePicker();

				return;
			}

			const index = active.books.length;
			const book: BookNode = {
				uid: uid('book'),
				bookId: option.id,
				title: option.title,
				imageUrl: option.cover,
				shop: option.shop,
				color: BOOK_COLORS[index % BOOK_COLORS.length],
				rotation: TURNS[index % TURNS.length]
			};

			active.books.push(book);
			selectedBookUid = book.uid;
		} else {
			const book = active.books.find((candidate) => candidate.uid === picker?.bookUid);

			if (book) {
				book.bookId = option.id;
				book.title = option.title;
				book.imageUrl = option.cover;
				book.shop = option.shop;
				selectedBookUid = book.uid;
			}
		}

		markDirty();
		closePicker();
	}

	/* Shelf books. */

	function addBook(): void {
		startPicker('add', null);
	}

	function removeBook(book: BookNode): void {
		if (!active) return;

		if (!window.confirm(t('hero.deleteBookConfirm', { title: book.title }))) return;

		active.books = active.books.filter((candidate) => candidate.uid !== book.uid);

		if (selectedBookUid === book.uid) selectedBookUid = null;
		if (rotationDrag?.uid === book.uid) rotationDrag = null;
		if (picker?.bookUid === book.uid) closePicker();

		markDirty();
	}

	function setBookColor(book: BookNode, color: string): void {
		book.color = color.toLowerCase();
		markDirty();
	}

	/* Rotating a book with the floating handle. */

	function startRotate(event: PointerEvent, book: BookNode): void {
		event.preventDefault();
		event.stopPropagation();

		const element = bookElements[book.uid];

		if (!element) return;

		const rect = element.getBoundingClientRect();
		const centerX = rect.left + rect.width / 2;
		const centerY = rect.top + rect.height / 2;

		closePicker();
		editingField = null;
		selectedBookUid = book.uid;
		rotationDrag = {
			uid: book.uid,
			centerX,
			centerY,
			startAngle: (Math.atan2(event.clientY - centerY, event.clientX - centerX) * 180) / Math.PI,
			startRotation: book.rotation,
			pointerId: event.pointerId
		};
	}

	function handleRotateMove(event: PointerEvent): void {
		const drag = rotationDrag;

		if (!drag || event.pointerId !== drag.pointerId) return;

		const book = findBook(drag.uid);

		if (!book) return;

		const angle = (Math.atan2(event.clientY - drag.centerY, event.clientX - drag.centerX) * 180) / Math.PI;
		const next = Math.max(-60, Math.min(60, drag.startRotation + (angle - drag.startAngle)));
		const rounded = Math.round(next);

		if (book.rotation !== rounded) {
			book.rotation = rounded;
			markDirty();
		}
	}

	function handleRotateEnd(event: PointerEvent): void {
		if (rotationDrag && event.pointerId === rotationDrag.pointerId) {
			rotationDrag = null;
		}
	}

	function trackBook(node: HTMLElement, bookUid: string) {
		bookElements[bookUid] = node;

		return {
			destroy() {
				delete bookElements[bookUid];
			}
		};
	}

	function readableText(color: string): string {
		let hex = color.replace('#', '');

		if (hex.length === 3) {
			hex = hex
				.split('')
				.map((part) => part + part)
				.join('');
		}

		const r = Number.parseInt(hex.slice(0, 2), 16) || 0;
		const g = Number.parseInt(hex.slice(2, 4), 16) || 0;
		const b = Number.parseInt(hex.slice(4, 6), 16) || 0;
		const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

		return luminance > 0.6 ? '#2f261b' : '#fbf2dc';
	}

	function focusInput(node: HTMLInputElement): void {
		node.focus();
		node.select();
	}

	function handleWindowKeydown(event: KeyboardEvent): void {
		if (event.key !== 'Escape') return;

		if (rotationDrag) {
			rotationDrag = null;
		} else if (picker) {
			closePicker();
		} else if (editingField) {
			editingField = null;
		}
	}

	/* Saving. */

	async function save(): Promise<void> {
		if (saving) return;

		const untitled = slides.find((slide) => slide.title.trim() === '');

		if (untitled) {
			activeUid = untitled.uid;
			editingField = { slideUid: untitled.uid, field: 'title' };
			rotationDrag = null;
			closePicker();
			error = t('hero.titleRequired');

			return;
		}

		const activeIndexBefore = slides.findIndex((slide) => slide.uid === activeUid);
		const selectedBookIndex = active?.books.findIndex((book) => book.uid === selectedBookUid) ?? -1;

		saving = true;
		error = null;

		try {
			const data = await apiPut<DataResponse>(saveUrl, { slides: toPayload() });

			slides = fromPayload(data.slides ?? []);

			const nextIndex = activeIndexBefore >= 0 ? Math.min(activeIndexBefore, slides.length - 1) : 0;
			const nextActive = slides[nextIndex] ?? null;

			activeUid = nextActive?.uid ?? null;
			selectedBookUid =
				selectedBookIndex >= 0 ? (nextActive?.books[selectedBookIndex]?.uid ?? null) : null;
			editingField = null;
			rotationDrag = null;
			closePicker();
			dirty = false;
			savedAt = data.saved_at ?? new Date().toISOString();
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('hero.saveFailed');
		} finally {
			saving = false;
		}
	}

	function discard(): void {
		if (dirty && !window.confirm(t('common.discard') + '?')) return;

		load();
	}

	$effect(() => {
		if (!dirty) return;

		const handler = (event: BeforeUnloadEvent) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener('beforeunload', handler);

		return () => window.removeEventListener('beforeunload', handler);
	});
</script>

<svelte:window onpointermove={handleRotateMove} onpointerup={handleRotateEnd} onpointercancel={handleRotateEnd} onkeydown={handleWindowKeydown} />

{#if loading}
	<div class="manager-loading">{t('hero.loading')}</div>
{:else}
	{#if error}
		<div class="alert alert-error manager-error" role="alert">{error}</div>
	{/if}

	<div class="hero-layout">
		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{t('hero.editorTitle')}</h2>
					<p class="panel-desc">{t('hero.editorDesc')}</p>
				</div>
				<div class="panel-actions">
					{#if dirty}
						<span class="badge badge-warning">{t('common.unsaved')}</span>
					{:else if savedAt}
						<span class="badge badge-success">{t('common.saved')}</span>
					{/if}
					<button type="button" class="btn btn-primary btn-sm" onclick={save} disabled={saving || !dirty}>
						{saving ? t('common.saving') : t('common.save')}
					</button>
					<button type="button" class="btn btn-ghost btn-sm" onclick={discard} disabled={saving || !dirty}>
						{t('common.discard')}
					</button>
				</div>
			</div>

			<div class="panel-body hero-stage">
				{#if active}
					<div class="hero-preview-wrap">
						<div
							class="hero-preview"
							dir="rtl"
							aria-label={t('hero.previewLabel')}
							style="background: {theme.bg}; --hero-text: {theme.text}; --hero-sub: {theme.sub}; --hero-eyebrow: {theme.eyebrow}; --hero-button-bg: {theme.buttonBg}; --hero-button-text: {theme.buttonText};"
						>
							<div class="hero-preview-bg" aria-hidden="true">
								<span class="hero-glow" style="background: {theme.glow}"></span>
								<span class="hero-accent" style="background: {theme.accent}"></span>
							</div>

							<div class="hero-preview-content">
								<div class="hero-copy">
									<div class="hero-copy-line hero-copy-eyebrow">
										<HeroEditableField
											value={active.eyebrow}
											placeholder={t('hero.fieldEyebrow')}
											fieldLabel={t('hero.fieldEyebrow')}
											editing={isEditing('eyebrow')}
											class="hero-eyebrow"
											maxlength={150}
											onEdit={() => startField('eyebrow')}
											onInput={(value) => updateField('eyebrow', value)}
											onDone={doneField}
										/>
									</div>

									<div class="hero-copy-line hero-copy-title">
										<HeroEditableField
											value={active.title}
											placeholder={t('hero.fieldTitle')}
											fieldLabel={t('hero.fieldTitle')}
											editing={isEditing('title')}
											class="hero-headline"
											maxlength={200}
											onEdit={() => startField('title')}
											onInput={(value) => updateField('title', value)}
											onDone={doneField}
										/>
									</div>

									<div class="hero-copy-line hero-copy-subtitle">
										<HeroEditableField
											value={active.subtitle}
											placeholder={t('hero.fieldSubtitle')}
											fieldLabel={t('hero.fieldSubtitle')}
											editing={isEditing('subtitle')}
											class="hero-subtitle"
											maxlength={300}
											onEdit={() => startField('subtitle')}
											onInput={(value) => updateField('subtitle', value)}
											onDone={doneField}
										/>
									</div>

									<div class="hero-cta-wrap">
										<HeroEditableField
											value={active.cta}
											placeholder={t('hero.fieldCta')}
											fieldLabel={t('hero.fieldCta')}
											editing={isEditing('cta')}
											class="hero-cta"
											maxlength={100}
											onEdit={() => startField('cta')}
											onInput={(value) => updateField('cta', value)}
											onDone={doneField}
										/>
										<div class="hero-cta-tools">
											<button
												type="button"
												class="hero-tool"
												title={t('hero.editUrl')}
												aria-label={t('hero.editUrl')}
												onclick={() => startField('href')}
											>
												<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
													<path d="M6.5 9.5 9.5 6.5" />
													<path d="M7.2 4.6 8.4 3.4a2.8 2.8 0 0 1 4 4l-1.2 1.2" />
													<path d="m8.8 11.4-1.2 1.2a2.8 2.8 0 0 1-4-4l1.2-1.2" />
												</svg>
											</button>
										</div>
									</div>

									{#if isEditing('href')}
										<div class="hero-href-editor">
											<HeroEditableField
												value={active.href}
												placeholder={t('hero.hrefPlaceholder')}
												fieldLabel={t('hero.fieldHref')}
												editing
												direction="ltr"
												class="hero-href-field"
												maxlength={255}
												onEdit={() => startField('href')}
												onInput={(value) => updateField('href', value)}
												onDone={doneField}
											/>
											<span class="hero-href-hint">{t('hero.hrefHelp')}</span>
										</div>
									{/if}

									<div class="hero-copy-line hero-copy-note">
										<HeroEditableField
											value={active.note}
											placeholder={t('hero.fieldNote')}
											fieldLabel={t('hero.fieldNote')}
											editing={isEditing('note')}
											class="hero-note"
											maxlength={150}
											onEdit={() => startField('note')}
											onInput={(value) => updateField('note', value)}
											onDone={doneField}
										/>
									</div>
								</div>

								<div class="hero-shelf">
									<div class="hero-shelf-bar" style="background: {theme.shelf}"></div>
									<div class="hero-shelf-books">
										{#each active.books as book, bookIndex (book.uid)}
											<div
												class="hero-book-wrap"
												class:is-selected={selectedBookUid === book.uid}
												style="z-index: {active.books.length - bookIndex}"
											>
												<div class="hero-book-tools">
													<button
														type="button"
														class="hero-tool"
														title={t('hero.changeBook')}
														aria-label={t('hero.changeBook')}
														onclick={() => openBookPicker(book)}
													>
														<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
															<path d="M8 4.2c-1.2-1-3-1.4-5-1.4v8.6c2 0 3.8.4 5 1.4 1.2-1 3-1.4 5-1.4V2.8c-2 0-3.8.4-5 1.4Z" />
															<path d="M8 4.2v8.6" />
														</svg>
													</button>
													<button
														type="button"
														class="hero-tool is-danger"
														title={t('common.delete')}
														aria-label={t('common.delete')}
														onclick={() => removeBook(book)}
													>
														<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
															<path d="M3 4.5h10M6.2 4.5V2.8h3.6v1.7M4.4 4.5l.6 9h6l.6-9" />
														</svg>
													</button>
												</div>

												<button
													type="button"
													class="hero-rotate-handle"
													class:is-dragging={rotationDrag?.uid === book.uid}
													title={t('hero.rotateBook')}
													aria-label={t('hero.rotateBook')}
													onpointerdown={(event) => startRotate(event, book)}
												>
													<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
														<path d="M13.5 8a5.5 5.5 0 1 1-1.7-3.97" />
														<path d="M13.5 2.8v3.4h-3.4" />
													</svg>
												</button>

												<button
													type="button"
													class="hero-book"
													title={book.shop ? `${book.title} — ${book.shop}` : book.title}
													aria-label={t('hero.changeBook')}
													style="background: {book.color}; transform: rotate({book.rotation}deg);"
													use:trackBook={book.uid}
													onclick={() => openBookPicker(book)}
												>
													{#if book.imageUrl}
														<img src={book.imageUrl} alt={book.title} draggable="false" />
													{:else}
														<span class="hero-book-title" dir="auto" style="color: {readableText(book.color)}">
															{book.title}
														</span>
													{/if}
												</button>
											</div>
										{/each}

										{#if active.books.length < MAX_BOOKS}
											<button
												type="button"
												class="hero-add-book"
												title={t('hero.bookLimit', { max: MAX_BOOKS })}
												aria-label={t('hero.addBook')}
												onclick={addBook}
											>
												<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
													<path d="M8 3v10M3 8h10" />
												</svg>
												<span>{t('hero.addBook')}</span>
											</button>
										{/if}
									</div>
								</div>
							</div>
						</div>

						<div class="hero-dots" aria-label={t('hero.slides')}>
							{#each slides as slide, index (slide.uid)}
								<button
									type="button"
									class="hero-dot"
									class:is-active={slide.uid === activeUid}
									title={t('hero.goToSlide', { index: index + 1 })}
									aria-label={t('hero.goToSlide', { index: index + 1 })}
									aria-current={slide.uid === activeUid}
									onclick={() => selectSlide(slide.uid)}
								></button>
							{/each}
						</div>

						{#if picker}
							<div
								class="hero-picker-overlay"
								role="presentation"
								onclick={(event) => {
									if (event.target === event.currentTarget) closePicker();
								}}
							>
								<div class="hero-book-picker" role="dialog" aria-modal="true" aria-label={t('hero.bookPickerTitle')}>
									<div class="hero-picker-head">
										<div>
											<div class="hero-picker-title">
												{picker.mode === 'add' ? t('hero.chooseBook') : t('hero.changeBook')}
											</div>
											<div class="hero-picker-sub">{t('hero.bookPickerHelp')}</div>
										</div>
										<button
											type="button"
											class="hero-tool"
											title={t('common.cancel')}
											aria-label={t('common.cancel')}
											onclick={closePicker}
										>
											✕
										</button>
									</div>

									<div class="hero-picker-search">
										<input
											class="input"
											type="search"
											value={bookQuery}
											placeholder={t('hero.searchBooksPlaceholder')}
											aria-label={t('hero.searchBooks')}
											use:focusInput
											oninput={(event) => onBookQueryInput(event.currentTarget.value)}
										/>
									</div>

									<div class="hero-picker-body">
										{#if booksLoading}
											<div class="hero-picker-state">{t('hero.loadingBooks')}</div>
										{:else if booksError}
											<div class="hero-picker-state is-error">{booksError}</div>
										{:else if bookOptions.length === 0}
											<div class="hero-picker-state">{t('hero.noBooksFound')}</div>
										{:else}
											<ul class="hero-picker-list">
												{#each bookOptions as option, index (option.id)}
													<li>
														<button
															type="button"
															class="hero-picker-row"
															class:is-current={currentBookId === option.id}
															onclick={() => chooseBook(option)}
														>
															{#if option.cover}
																<img class="hero-picker-thumb" src={option.cover} alt="" loading="lazy" />
															{:else}
																<span
																	class="hero-picker-thumb hero-picker-thumb-empty"
																	style="background: {BOOK_COLORS[(option.id + index) % BOOK_COLORS.length]}"
																	aria-hidden="true"
																>
																	{option.title.slice(0, 1)}
																</span>
															{/if}
															<span class="hero-picker-meta">
																<span class="hero-picker-name" dir="auto">{option.title}</span>
																{#if option.shop}
																	<span class="hero-picker-shop" dir="auto">{option.shop}</span>
																{/if}
															</span>
														</button>
													</li>
												{/each}
											</ul>
										{/if}
									</div>
								</div>
							</div>
						{/if}
					</div>
				{:else}
					<div class="hero-empty">
						<p>{t('hero.emptySlides')}</p>
						<button type="button" class="btn btn-secondary btn-sm" onclick={addSlide}>
							+ {t('hero.addFirstSlide')}
						</button>
					</div>
				{/if}
			</div>

			<div class="panel-foot">
				<span>{t('hero.footMeta', { visible: visibleCount, total: slides.length })}</span>
				<span>{t('hero.footNote')}</span>
			</div>
		</section>

		<aside class="hero-rail">
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{t('hero.slides')}</h2>
						<p class="panel-desc">{t('hero.slidesHelp')}</p>
					</div>
					<div class="panel-actions">
						<button type="button" class="btn btn-secondary btn-sm" onclick={addSlide}>
							+ {t('hero.addSlide')}
						</button>
					</div>
				</div>

				<div class="panel-body flush">
					<ul class="message-list">
						{#each slides as slide, index (slide.uid)}
							<li>
								<div
									class="message-row"
									class:is-selected={slide.uid === activeUid}
									role="button"
									tabindex="0"
									onclick={() => selectSlide(slide.uid)}
									onkeydown={(event) => {
										if (event.key === 'Enter' || event.key === ' ') {
											event.preventDefault();
											selectSlide(slide.uid);
										}
									}}
								>
									<span
										class="hero-slide-thumb"
										style="background: {THEMES[slide.theme].bg}"
										aria-hidden="true"
									></span>
									<div class="message-row-main">
										<div class="message-row-text" dir="auto">
											{slide.title.trim() || t('hero.untitledSlide')}
										</div>
										<div class="message-row-meta">
											<span class="badge" class:badge-success={slide.visible} class:badge-muted={!slide.visible}>
												{slide.visible ? t('common.visible') : t('common.hidden')}
											</span>
											<span>#{index + 1}</span>
										</div>
									</div>
									<div class="message-row-tools" onclick={(event) => event.stopPropagation()}>
										<button
											type="button"
											title={t('common.moveUp')}
											aria-label={t('common.moveUp')}
											disabled={index === 0}
											onclick={() => moveSlide(index, -1)}
										>
											↑
										</button>
										<button
											type="button"
											title={t('common.moveDown')}
											aria-label={t('common.moveDown')}
											disabled={index === slides.length - 1}
											onclick={() => moveSlide(index, 1)}
										>
											↓
										</button>
										<button
											type="button"
											title={slide.visible ? t('hero.hideSlide') : t('hero.showSlide')}
											aria-label={slide.visible ? t('hero.hideSlide') : t('hero.showSlide')}
											aria-pressed={!slide.visible}
											onclick={() => toggleSlideVisible(slide)}
										>
											{#if slide.visible}
												<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
													<path d="M1.5 8s2.4-4 6.5-4 6.5 4 6.5 4-2.4 4-6.5 4S1.5 8 1.5 8Z" />
													<circle cx="8" cy="8" r="1.9" />
												</svg>
											{:else}
												<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
													<path d="M1.5 8s2.4-4 6.5-4 6.5 4 6.5 4-2.4 4-6.5 4S1.5 8 1.5 8Z" />
													<path d="m2.5 2.5 11 11" />
												</svg>
											{/if}
										</button>
										<button
											type="button"
											class="danger"
											title={t('common.delete')}
											aria-label={t('common.delete')}
											onclick={() => removeSlide(slide)}
										>
											✕
										</button>
									</div>
								</div>
							</li>
						{:else}
							<li class="empty-state">{t('hero.emptySlides')}</li>
						{/each}
					</ul>
				</div>
			</section>

			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{t('hero.slideSettings')}</h2>
						<p class="panel-desc">{t('hero.themeHelp')}</p>
					</div>
				</div>
				<div class="panel-body">
					{#if active}
						<div class="form-stack">
							<div class="field">
								<span class="field-label">{t('hero.theme')}</span>
								<div class="hero-theme-options">
									{#each THEME_ORDER as option (option)}
										<button
											type="button"
											class="hero-theme-option"
											class:is-active={active.theme === option}
											aria-pressed={active.theme === option}
											onclick={() => setTheme(option)}
										>
											<span class="hero-theme-swatch" style="background: {THEMES[option].bg}"></span>
											<span>{t(THEMES[option].labelKey)}</span>
										</button>
									{/each}
								</div>
							</div>

							<label class="checkbox">
								<input type="checkbox" checked={active.visible} onchange={() => toggleSlideVisible(active)} />
								{t('hero.showOnSite')}
							</label>
						</div>
					{:else}
						<p class="muted">{t('hero.emptySlides')}</p>
					{/if}
				</div>
			</section>

			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{t('hero.selectedBook')}</h2>
						<p class="panel-desc">{t('hero.selectedBookHint')}</p>
					</div>
				</div>
				<div class="panel-body">
					{#if selectedBook}
						{@const book = selectedBook}
						<div class="form-stack">
							<div class="hero-selected-book">
								{#if book.imageUrl}
									<img class="hero-book-cover" src={book.imageUrl} alt="" />
								{:else}
									<div
										class="hero-book-cover hero-book-cover-fallback"
										style="background: {book.color}; color: {readableText(book.color)}"
									>
										<span dir="auto">{book.title}</span>
									</div>
								{/if}
								<div class="hero-selected-meta">
									<div class="cell-main" dir="auto">{book.title}</div>
									{#if book.shop}
										<div class="cell-sub" dir="auto">{book.shop}</div>
									{/if}
								</div>
							</div>

							<div class="field">
								<span class="field-label">{t('hero.bookColor')}</span>
								<div class="hero-color-grid">
									{#each BOOK_COLORS as color (color)}
										<button
											type="button"
											class="hero-swatch"
											class:is-active={book.color.toLowerCase() === color}
											style="background: {color}"
											title={t('hero.colorSwatch', { color })}
											aria-label={t('hero.colorSwatch', { color })}
											onclick={() => setBookColor(book, color)}
										></button>
									{/each}
								</div>
								<label class="hero-color-custom">
									<span>{t('hero.customColor')}</span>
									<input
										type="color"
										value={book.color}
										aria-label={t('hero.customColor')}
										oninput={(event) => setBookColor(book, event.currentTarget.value)}
									/>
								</label>
								<span class="field-hint">{t('hero.bookColorHelp')}</span>
							</div>

							<div class="hero-selected-actions">
								<button type="button" class="btn btn-secondary btn-sm" onclick={() => startPicker('replace', book.uid)}>
									{t('hero.changeBook')}
								</button>
								<button type="button" class="btn btn-danger btn-sm" onclick={() => removeBook(book)}>
									{t('common.delete')}
								</button>
							</div>
						</div>
					{:else}
						<p class="muted">{t('hero.noBookSelected')}</p>
					{/if}
				</div>
			</section>
		</aside>
	</div>
{/if}
