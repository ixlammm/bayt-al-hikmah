<script lang="ts">
	import Camera from '@lucide/svelte/icons/camera';
	import Store from '@lucide/svelte/icons/store';
	import Trash2 from '@lucide/svelte/icons/trash-2';
	import Button from '#lib/base/Button.svelte';
	import { t } from '#lib/i18n';

	let {
		file = $bindable(null),
		currentUrl = null,
		error = $bindable(''),
		disabled = false,
		layout = 'row',
		onremove
	}: {
		file?: File | null;
		currentUrl?: string | null;
		error?: string;
		disabled?: boolean;
		layout?: 'row' | 'sidebar';
		onremove?: () => void | Promise<void>;
	} = $props();

	const maxBytes = 4 * 1024 * 1024;
	const acceptedTypes = ['image/png', 'image/jpeg', 'image/webp'];

	let fileInput = $state<HTMLInputElement | null>(null);
	let previewUrl = $state('');

	$effect(() => {
		if (!file) {
			previewUrl = '';
			return;
		}

		const url = URL.createObjectURL(file);
		previewUrl = url;
		return () => URL.revokeObjectURL(url);
	});

	const preview = $derived(previewUrl || currentUrl || '');

	function handleChange(event: Event) {
		const input = event.currentTarget as HTMLInputElement;
		const selected = input.files?.[0] ?? null;
		input.value = '';
		if (!selected) return;

		error = '';
		if (!acceptedTypes.includes(selected.type)) {
			error = t('auth.errors.pictureType');
			return;
		}
		if (selected.size > maxBytes) {
			error = t('auth.errors.pictureTooLarge');
			return;
		}

		file = selected;
	}

	async function handleRemove() {
		error = '';
		if (file) {
			file = null;
			return;
		}
		if (onremove) await onremove();
	}
</script>

{#snippet previewImage(circleClass: string)}
	<div class={circleClass}>
		{#if preview}
			<img src={preview} alt={t('auth.storePicturePreview')} class="h-full w-full object-cover" />
		{:else}
			<span class="flex h-full w-full items-center justify-center text-primary-deep" aria-hidden="true">
				<Store class="h-8 w-8" strokeWidth={1.7} />
			</span>
		{/if}
	</div>
{/snippet}

{#if layout === 'sidebar'}
	<div class="flex w-full flex-col items-center gap-3 text-center">
		<div class="relative">
			<button
				type="button"
				class="block h-20 w-20 cursor-pointer overflow-hidden rounded-full border border-line bg-primary-tint disabled:cursor-default disabled:opacity-60"
				aria-label={preview ? t('auth.changePicture') : t('auth.choosePicture')}
				{disabled}
				onclick={() => fileInput?.click()}
			>
				{@render previewImage('h-full w-full')}
			</button>
			<span
				class="pointer-events-none absolute -bottom-0.5 -start-0.5 flex h-7 w-7 items-center justify-center rounded-full border-2 border-white bg-primary-deep text-white"
				aria-hidden="true"
			>
				<Camera class="h-3.5 w-3.5" strokeWidth={1.8} />
			</span>
		</div>

		<Button
			type="button"
			variant="outline"
			shape="rounded"
			size="sm"
			fullWidth
			{disabled}
			onclick={() => fileInput?.click()}
		>
			{preview ? t('auth.changePicture') : t('auth.choosePicture')}
		</Button>

		{#if preview}
			<button
				type="button"
				class="cursor-pointer text-xs text-muted underline underline-offset-2 hover:text-ink disabled:cursor-default disabled:opacity-50"
				{disabled}
				onclick={handleRemove}
			>
				{t('auth.removePicture')}
			</button>
		{/if}

		<p class="text-[11px] leading-relaxed text-muted">{t('auth.storePictureHint')}</p>

		{#if error}
			<p class="text-xs text-sale" role="alert">{error}</p>
		{/if}

		<input
			bind:this={fileInput}
			type="file"
			accept="image/png,image/jpeg,image/webp"
			{disabled}
			class="sr-only"
			onchange={handleChange}
			aria-label={t('auth.storePicture')}
		/>
	</div>
{:else}
	<div class="flex flex-col gap-1.5">
		<p class="text-sm font-bold text-ink">{t('auth.storePicture')}</p>

		<div class="flex items-center gap-4">
			{@render previewImage('h-20 w-20 shrink-0 overflow-hidden rounded-full border border-line bg-primary-tint')}

			<div class="flex min-w-0 flex-col gap-2">
				<div class="flex flex-wrap gap-2">
					<Button
						type="button"
						variant="outline"
						shape="rounded"
						size="sm"
						{disabled}
						onclick={() => fileInput?.click()}
					>
						{preview ? t('auth.changePicture') : t('auth.choosePicture')}
					</Button>
					{#if preview}
						<Button
							type="button"
							variant="ghost"
							shape="rounded"
							size="sm"
							{disabled}
							onclick={handleRemove}
						>
							<Trash2 class="h-4 w-4" strokeWidth={1.8} aria-hidden="true" />
							{t('auth.removePicture')}
						</Button>
					{/if}
				</div>
				<p class="text-xs leading-relaxed text-muted">{t('auth.storePictureHint')}</p>
			</div>
		</div>

		{#if error}
			<p class="text-xs text-sale" role="alert">{error}</p>
		{/if}

		<input
			bind:this={fileInput}
			type="file"
			accept="image/png,image/jpeg,image/webp"
			{disabled}
			class="sr-only"
			onchange={handleChange}
			aria-label={t('auth.storePicture')}
		/>
	</div>
{/if}
