<script lang="ts">
	import Alert from '#lib/base/Alert.svelte';
	import Button from '#lib/base/Button.svelte';
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import Select from '#lib/base/Select.svelte';
	import Textarea from '#lib/base/Textarea.svelte';
	import { t } from '#lib/i18n';
	import type { SellerBook, SellerBookMeta } from '#lib/store/books';

	let {
		meta,
		book = null,
		submitting = false,
		error = '',
		onsubmit
	}: {
		meta: SellerBookMeta;
		book?: SellerBook | null;
		submitting?: boolean;
		error?: string;
		onsubmit: (form: FormData) => void | Promise<void>;
	} = $props();

	let title = $state('');
	let categoryId = $state('');
	let authors = $state('');
	let volumes = $state('1');
	let paperQuality = $state('');
	let verifier = $state('');
	let details = $state('');
	let initialized = $state(false);

	// The edit page mounts this form after loading the book, so seed the fields once.
	$effect(() => {
		if (initialized || !book) return;

		title = book.title;
		categoryId = book.category ? String(book.category.id) : '';
		authors = book.authors.join('، ');
		volumes = String(book.volumes_count);
		paperQuality = book.paper_quality ?? '';
		verifier = book.verifier ?? '';
		details = book.details ?? '';
		initialized = true;
	});

	let selectedFiles = $state<File[]>([]);
	let removedImages = $state<number[]>([]);
	let errors = $state<{ title?: string; category?: string; volumes?: string; images?: string }>({});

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

	function handleFiles(event: Event) {
		const input = event.currentTarget as HTMLInputElement;
		const files = Array.from(input.files ?? []);

		if (files.some((file) => !file.type.startsWith('image/'))) {
			errors = { ...errors, images: t('sellerBooks.errors.imageType') };
			selectedFiles = [];
			return;
		}

		if (files.some((file) => file.size > maxBytes)) {
			errors = { ...errors, images: t('sellerBooks.errors.imageTooLarge') };
			selectedFiles = [];
			return;
		}

		if ((book?.images.length ?? 0) - removedImages.length + files.length > maxImages) {
			errors = { ...errors, images: t('sellerBooks.errors.tooManyImages') };
			selectedFiles = [];
			return;
		}

		errors = { ...errors, images: undefined };
		selectedFiles = files;
	}

	function handleSubmit(event: SubmitEvent) {
		event.preventDefault();

		const next: { title?: string; category?: string; volumes?: string; images?: string } = {};
		const volumeCount = Number(volumes);

		if (!title.trim()) next.title = t('sellerBooks.errors.titleRequired');
		if (!categoryId) next.category = t('sellerBooks.errors.categoryRequired');
		if (!Number.isInteger(volumeCount) || volumeCount < 1 || volumeCount > 100) {
			next.volumes = t('sellerBooks.errors.volumesInvalid');
		}
		if (remainingImages > maxImages) next.images = t('sellerBooks.errors.tooManyImages');

		errors = next;
		if (Object.keys(next).length > 0) return;

		const form = new FormData();
		form.set('title', title.trim());
		form.set('category_id', categoryId);
		form.set('volumes_count', String(volumeCount));
		if (paperQuality) form.set('paper_quality', paperQuality);
		if (verifier.trim()) form.set('verifier', verifier.trim());
		if (details.trim()) form.set('details', details.trim());

		for (const name of authors
			.split(/[,،\n]+/)
			.map((value) => value.trim())
			.filter(Boolean)) {
			form.append('authors[]', name);
		}

		for (const file of selectedFiles) form.append('images[]', file);
		for (const id of removedImages) form.append('remove_images[]', String(id));

		void onsubmit(form);
	}
</script>

<form class="flex flex-col gap-6" novalidate onsubmit={handleSubmit}>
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

		<Field label={t('sellerBooks.form.category')} for="book-category" required error={errors.category}>
			<Select
				id="book-category"
				bind:value={categoryId}
				options={meta.categories.map((category) => ({ label: category.name, value: String(category.id) }))}
				placeholder={t('sellerBooks.form.categoryPlaceholder')}
				required
				disabled={submitting}
				invalid={!!errors.category}
			/>
		</Field>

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
			label={t('sellerBooks.form.authors')}
			for="book-authors"
			hint={t('sellerBooks.form.authorsHint')}
			class="sm:col-span-2"
		>
			<Input
				id="book-authors"
				bind:value={authors}
				placeholder={t('sellerBooks.form.authorsPlaceholder')}
				disabled={submitting}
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

	<div class="flex flex-col gap-3 border-t border-line pt-6">
		<h2 class="text-sm font-bold text-ink">{t('sellerBooks.form.images')}</h2>
		<p class="text-xs text-muted">{t('sellerBooks.form.imagesHint')}</p>

		{#if book?.images.length}
			<div>
				<p class="mb-2 text-xs font-bold text-muted">{t('sellerBooks.form.currentImages')}</p>
				<div class="flex flex-wrap gap-3">
					{#each book.images as image (image.id)}
						<div class="relative">
							<img
								src={image.url || 'https://placehold.co/200x300/f7f3eb/736b61?text=Book'}
								alt=""
								class="h-28 w-20 rounded border border-line object-cover"
							/>
							<button
								type="button"
								class="absolute end-1 top-1 cursor-pointer rounded-full px-2 py-0.5 text-[11px] font-bold {removedImages.includes(
									image.id
								)
									? 'bg-green text-white'
									: 'bg-white/90 text-sale'}"
								onclick={() => toggleRemove(image.id)}
							>
								{removedImages.includes(image.id)
									? t('sellerBooks.form.cancel')
									: t('sellerBooks.form.removeImage')}
							</button>
						</div>
					{/each}
				</div>
			</div>
		{/if}

		<div>
			<label for="book-images" class="mb-2 block text-sm font-bold text-ink">
				{t('sellerBooks.form.chooseImages')}
			</label>
			<input
				id="book-images"
				type="file"
				accept="image/*"
				multiple
				disabled={submitting}
				class="block w-full cursor-pointer text-sm text-muted file:me-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-primary file:px-4 file:py-2 file:text-sm file:font-bold file:text-espresso"
				onchange={handleFiles}
			/>
			{#if errors.images}
				<p class="mt-1 text-xs text-sale">{errors.images}</p>
			{:else}
				<p class="mt-1 text-xs text-muted">
					{selectedFiles.length
						? selectedFiles.map((file) => file.name).join('، ')
						: t('sellerBooks.form.noFiles')}
				</p>
			{/if}
		</div>
	</div>

	<div class="flex flex-wrap gap-3 border-t border-line pt-5">
		<Button type="submit" shape="rounded" disabled={submitting}>
			{submitting
				? t('sellerBooks.form.submitting')
				: book
					? t('sellerBooks.form.save')
					: t('sellerBooks.form.create')}
		</Button>
		<Button href="/account/books" variant="outline" shape="rounded">
			{t('sellerBooks.form.cancel')}
		</Button>
	</div>
</form>
