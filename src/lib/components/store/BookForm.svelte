<script lang="ts">
	import { onDestroy } from 'svelte';
	import ImagePlus from '@lucide/svelte/icons/image-plus';
	import X from '@lucide/svelte/icons/x';
	import Alert from '#lib/base/Alert.svelte';
	import Button from '#lib/base/Button.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import Select from '#lib/base/Select.svelte';
	import Textarea from '#lib/base/Textarea.svelte';
	import AuthorPicker from '#lib/components/store/AuthorPicker.svelte';
import CategoryPicker from '#lib/components/store/CategoryPicker.svelte';
	import { t } from '#lib/i18n';
	import { blurStyle } from '#lib/blur';
	import type { SellerBook, SellerBookMeta } from '#lib/store/books';

	let {
		meta,
		book = null,
		isTrusted = false,
		submitting = false,
		error = '',
		searchAuthors,
		onsubmit
	}: {
		meta: SellerBookMeta;
		book?: SellerBook | null;
		isTrusted?: boolean;
		submitting?: boolean;
		error?: string;
		searchAuthors: (query: string) => Promise<string[]>;
		onsubmit: (form: FormData) => void | Promise<void>;
	} = $props();

	let title = $state('');
	let sectionId = $state('');
	let groupId = $state('');
	let categoryId = $state('');
	let authors = $state<string[]>([]);
	let volumes = $state('1');
	let quantity = $state('1');
	let paperQuality = $state('');
	let verifier = $state('');
	let publisher = $state('');
	let price = $state('');
	let details = $state('');
	let pending = $state<'save' | 'publish' | null>(null);
	let initialized = $state(false);

	// The edit page mounts this form after loading the book, so seed the fields once.
	$effect(() => {
		if (initialized) return;
		initialized = true;
		if (!book) return;

		title = book.title;
		authors = [...book.authors];
		volumes = String(book.volumes_count);
		quantity = String(book.quantity ?? 1);
		paperQuality = book.paper_quality ?? '';
		verifier = book.verifier ?? '';
		publisher = book.publisher ?? '';
		price = book.price !== null ? String(book.price) : '';
		details = book.details ?? '';

		const category = book.category;
		if (!category) return;

		for (const candidate of meta.category_sections) {
			const group = candidate.groups.find((item) =>
				item.categories.some((itemCategory) => itemCategory.id === category.id)
			);

			if (group || candidate.categories.some((itemCategory) => itemCategory.id === category.id)) {
				sectionId = String(candidate.id);
				groupId = group && (group.title ?? '').trim() !== '' ? String(group.id) : '';
				categoryId = String(category.id);
				break;
			}
		}
	});

	let selectedFiles = $state<File[]>([]);
	let previewUrls = $state<string[]>([]);
	let removedImages = $state<number[]>([]);
	let dragActive = $state(false);
	let fileInput = $state<HTMLInputElement | null>(null);
	let errors = $state<{
		title?: string;
		category?: string;
		volumes?: string;
		quantity?: string;
		price?: string;
		images?: string;
	}>({});

	const maxImages = 5;
	const maxBytes = 4 * 1024 * 1024;

	const remainingImages = $derived(
		(book?.images.length ?? 0) - removedImages.length + selectedFiles.length
	);

	function toggleRemove(id: number) {
		removedImages = removedImages.includes(id)
			? removedImages.filter((imageId) => imageId !== id)
			: [...removedImages, id];
	}

	function clearPreviews() {
		previewUrls.forEach((url) => URL.revokeObjectURL(url));
		previewUrls = [];
	}

	function acceptFiles(files: File[]) {
		if (files.some((file) => !file.type.startsWith('image/'))) {
			errors = { ...errors, images: t('sellerBooks.errors.imageType') };
			selectedFiles = [];
			clearPreviews();
			return;
		}

		if (files.some((file) => file.size > maxBytes)) {
			errors = { ...errors, images: t('sellerBooks.errors.imageTooLarge') };
			selectedFiles = [];
			clearPreviews();
			return;
		}

		if ((book?.images.length ?? 0) - removedImages.length + files.length > maxImages) {
			errors = { ...errors, images: t('sellerBooks.errors.tooManyImages') };
			selectedFiles = [];
			clearPreviews();
			return;
		}

		errors = { ...errors, images: undefined };
		clearPreviews();
		selectedFiles = files;
		previewUrls = files.map((file) => URL.createObjectURL(file));
	}

	function handleFileInput(event: Event) {
		const input = event.currentTarget as HTMLInputElement;
		acceptFiles(Array.from(input.files ?? []));
	}

	function handleDrop(event: DragEvent) {
		event.preventDefault();
		dragActive = false;
		acceptFiles(Array.from(event.dataTransfer?.files ?? []));
	}

	function removeSelected(index: number) {
		const next = selectedFiles.filter((_, itemIndex) => itemIndex !== index);
		if (fileInput) fileInput.value = '';
		acceptFiles(next);
	}

	onDestroy(clearPreviews);

	$effect(() => {
		if (!submitting) pending = null;
	});

	function handleSubmit(event: SubmitEvent) {
		event.preventDefault();

		const next: {
			title?: string;
			category?: string;
			volumes?: string;
			quantity?: string;
			price?: string;
			images?: string;
		} = {};
		const volumeCount = Number(volumes);
		const quantityValue = quantity.trim() === '' ? 1 : Number(quantity);
		const priceValue = price.trim() === '' ? null : Number(price);

		if (!title.trim()) next.title = t('sellerBooks.errors.titleRequired');
		if (!categoryId) next.category = t('sellerBooks.errors.categoryRequired');
		if (!Number.isInteger(volumeCount) || volumeCount < 1 || volumeCount > 100) {
			next.volumes = t('sellerBooks.errors.volumesInvalid');
		}
		if (!Number.isInteger(quantityValue) || quantityValue < 0 || quantityValue > 100000) {
			next.quantity = t('sellerBooks.errors.quantityInvalid');
		}
		if (priceValue !== null && (!Number.isInteger(priceValue) || priceValue < 0 || priceValue > 999999999)) {
			next.price = t('sellerBooks.errors.priceInvalid');
		}
		if (remainingImages > maxImages) next.images = t('sellerBooks.errors.tooManyImages');

		errors = next;
		if (Object.keys(next).length > 0) return;

		const submitter = event.submitter as HTMLButtonElement | null;
		const intent = submitter?.value === 'published' ? 'publish' : 'save';
		const saveStatus = book?.status === 'draft' ? 'draft' : 'published';

		pending = intent;

		const form = new FormData();
		form.set('status', intent === 'publish' ? 'published' : saveStatus);
		form.set('title', title.trim());
		form.set('category_id', categoryId);
		form.set('volumes_count', String(volumeCount));
		form.set('quantity', String(quantityValue));
		if (paperQuality) form.set('paper_quality', paperQuality);
		if (verifier.trim()) form.set('verifier', verifier.trim());
		if (publisher.trim()) form.set('publisher', publisher.trim());
		if (priceValue !== null) form.set('price', String(priceValue));
		if (details.trim()) form.set('details', details.trim());

		for (const name of authors) form.append('authors[]', name);
		for (const file of selectedFiles) form.append('images[]', file);
		for (const id of removedImages) form.append('remove_images[]', String(id));

		void onsubmit(form);
	}
</script>

<form class="flex flex-col gap-6" novalidate onsubmit={handleSubmit}>
	{#if book?.status === 'under_review'}
		<Alert tone="warning" title={t('sellerBooks.reviewPendingTitle')}>
			{t('sellerBooks.reviewPendingBody')}
		</Alert>
	{:else if book?.status === 'draft' && book.review_message}
		<Alert tone="error" title={t('sellerBooks.reviewRejectedTitle')}>
			{book.review_message}
		</Alert>
	{/if}

	{#if error}
		<Alert tone="error" title={t('sellerBooks.errors.saveFailed')}>{error}</Alert>
	{/if}

	<div class="grid gap-5 sm:grid-cols-2">
		<Field label={t('sellerBooks.form.title')} for="book-title" required error={errors.title} class="sm:col-span-2">
			<Input
				id="book-title"
				bind:value={title}
				placeholder={t('sellerBooks.form.titlePlaceholder')}
				required
				disabled={submitting}
				invalid={!!errors.title}
			/>
		</Field>

		<CategoryPicker
			meta={meta}
			bind:sectionId
			bind:groupId
			bind:categoryId
			disabled={submitting}
			invalid={!!errors.category}
			idPrefix="book"
		/>

		<Field label={t('sellerBooks.form.volumes')} for="book-volumes" required error={errors.volumes}>
			<Input
				id="book-volumes"
				type="number"
				bind:value={volumes}
				required
				disabled={submitting}
				invalid={!!errors.volumes}
			/>
		</Field>

		<Field
			label={t('sellerBooks.form.quantity')}
			for="book-quantity"
			hint={t('sellerBooks.form.quantityHint')}
			error={errors.quantity}
		>
			<Input
				id="book-quantity"
				type="number"
				bind:value={quantity}
				placeholder={t('sellerBooks.form.quantityPlaceholder')}
				min={0}
				max={100000}
				step={1}
				inputmode="numeric"
				disabled={submitting}
				invalid={!!errors.quantity}
			/>
		</Field>

		<Field
			label={t('sellerBooks.form.authors')}
			for="book-authors"
			hint={t('sellerBooks.form.authorsHint')}
			class="sm:col-span-2"
		>
			<AuthorPicker
				id="book-authors"
				bind:value={authors}
				placeholder={t('sellerBooks.form.authorsPlaceholder')}
				disabled={submitting}
				search={searchAuthors}
			/>
		</Field>

		<Field label={t('sellerBooks.form.paperQuality')} for="book-paper">
			<Select
				id="book-paper"
				bind:value={paperQuality}
				options={meta.paper_qualities.map((quality) => ({ label: quality, value: quality }))}
				placeholder={t('sellerBooks.form.paperQualityPlaceholder')}
				disabled={submitting}
			/>
		</Field>

		<Field label={t('sellerBooks.form.verifier')} for="book-verifier">
			<Input
				id="book-verifier"
				bind:value={verifier}
				placeholder={t('sellerBooks.form.verifierPlaceholder')}
				disabled={submitting}
			/>
		</Field>

		<Field label={t('sellerBooks.form.publisher')} for="book-publisher">
			<Input
				id="book-publisher"
				bind:value={publisher}
				placeholder={t('sellerBooks.form.publisherPlaceholder')}
				disabled={submitting}
			/>
		</Field>

		<Field
			label={t('sellerBooks.form.price')}
			for="book-price"
			hint={t('sellerBooks.form.priceHint')}
			error={errors.price}
		>
			<Input
				id="book-price"
				type="number"
				bind:value={price}
				placeholder={t('sellerBooks.form.pricePlaceholder')}
				disabled={submitting}
				invalid={!!errors.price}
			/>
		</Field>

		<Field
			label={t('sellerBooks.form.details')}
			for="book-details"
			hint={t('sellerBooks.form.detailsHint')}
			class="sm:col-span-2"
		>
			<Textarea
				id="book-details"
				bind:value={details}
				placeholder={t('sellerBooks.form.detailsPlaceholder')}
				rows={7}
				disabled={submitting}
			/>
		</Field>
	</div>

	<div class="flex flex-col gap-4 border-t border-line pt-6">
		<div class="flex flex-wrap items-start justify-between gap-2">
			<div>
				<h2 class="text-sm font-bold text-ink">{t('sellerBooks.form.images')}</h2>
				<p class="text-xs text-muted">{t('sellerBooks.form.imagesHint')}</p>
			</div>
			<span class="rounded-full bg-surface px-2.5 py-1 text-xs font-bold text-muted">
				{t('sellerBooks.form.imageCount', { count: remainingImages, max: maxImages })}
			</span>
		</div>

		{#if book?.images.length}
			<div class="flex flex-wrap gap-3">
				{#each book.images as image, imageIndex (image.id)}
					<div
						class="relative aspect-[2/3] w-24 overflow-hidden rounded-lg border border-line bg-surface transition-opacity"
						class:opacity-40={removedImages.includes(image.id)}
					>
						<img
							src={image.url || 'https://placehold.co/200x300/eef6f7/0b5a66?text=Book'}
							alt=""
							style={imageIndex === 0 ? blurStyle(book.cover_blur) : undefined}
							class="h-full w-full object-cover"
						/>
						<button
							type="button"
							class="absolute end-1 top-1 flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-espresso/80 text-white hover:bg-espresso"
							aria-label={removedImages.includes(image.id)
								? t('sellerBooks.form.keepImage')
								: t('sellerBooks.form.removeImage')}
							onclick={() => toggleRemove(image.id)}
						>
							{#if removedImages.includes(image.id)}
								<span class="text-xs font-bold">↺</span>
							{:else}
								<X class="h-3.5 w-3.5" aria-hidden="true" />
							{/if}
						</button>
					</div>
				{/each}
			</div>
		{/if}

		{#if selectedFiles.length}
			<div class="flex flex-wrap gap-3">
				{#each selectedFiles as file, index (file.name + file.size)}
					<div class="relative aspect-[2/3] w-24 overflow-hidden rounded-lg border border-line bg-surface">
						<img src={previewUrls[index]} alt="" class="h-full w-full object-cover" />
						<button
							type="button"
							class="absolute end-1 top-1 flex h-6 w-6 cursor-pointer items-center justify-center rounded-full bg-espresso/80 text-white hover:bg-espresso"
							aria-label={t('sellerBooks.form.removeImage')}
							onclick={() => removeSelected(index)}
						>
							<X class="h-3.5 w-3.5" aria-hidden="true" />
						</button>
					</div>
				{/each}
			</div>
		{/if}

		<div
			class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed px-4 py-8 text-center transition-colors"
			class:border-primary={dragActive}
			class:bg-primary-tint={dragActive}
			class:border-line-strong={!dragActive}
			class:bg-white={!dragActive}
			role="button"
			tabindex="0"
			onclick={() => fileInput?.click()}
			onkeydown={(event) => {
				if (event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					fileInput?.click();
				}
			}}
			ondragover={(event) => {
				event.preventDefault();
				dragActive = true;
			}}
			ondragleave={() => (dragActive = false)}
			ondrop={handleDrop}
		>
			<span class="flex h-10 w-10 items-center justify-center rounded-full bg-primary-tint text-primary-deep">
				<ImagePlus class="h-5 w-5" aria-hidden="true" />
			</span>
			<p class="text-sm font-bold text-ink">{t('sellerBooks.form.dropImages')}</p>
			<p class="text-xs text-muted">{t('sellerBooks.form.browseImages')}</p>
			<input
				bind:this={fileInput}
				id="book-images"
				type="file"
				accept="image/*"
				multiple
				disabled={submitting}
				class="sr-only"
				onchange={handleFileInput}
			/>
		</div>

		{#if errors.images}
			<p class="text-xs text-sale">{errors.images}</p>
		{/if}
	</div>

	<div class="border-t border-line pt-5">
		<div class="flex flex-wrap gap-3">
			<Button
				type="submit"
				name="intent"
				value="draft"
				variant="outline"
				shape="rounded"
				disabled={submitting}
			>
				{pending === 'save' && submitting
					? t('sellerBooks.form.submitting')
					: t('sellerBooks.form.save')}
			</Button>
			<Button type="submit" name="intent" value="published" shape="rounded" disabled={submitting}>
				{pending === 'publish' && submitting
					? t('sellerBooks.form.submitting')
					: t('sellerBooks.form.saveAndPublish')}
			</Button>
		</div>
		<p class="mt-3 text-xs leading-relaxed text-muted">
			{isTrusted
				? t('sellerBooks.form.saveHintTrusted')
				: t('sellerBooks.form.saveHintReview')}
		</p>
	</div>
</form>
