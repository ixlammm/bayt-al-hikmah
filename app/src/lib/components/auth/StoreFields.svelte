<script lang="ts">
	import Field from '#lib/base/Field.svelte';
	import Input from '#lib/base/Input.svelte';
	import Textarea from '#lib/base/Textarea.svelte';
	import { t } from '#lib/i18n';
	import type { StoreProfileInput } from '#lib/auth/types';

	let {
		values = $bindable(),
		errors = {},
		disabled = false
	}: {
		values: StoreProfileInput;
		errors?: Partial<Record<keyof StoreProfileInput, string>>;
		disabled?: boolean;
	} = $props();
</script>

<div class="grid gap-5 sm:grid-cols-2">
	<Field label={t('auth.storeName')} for="store-name" required error={errors.name}>
		<Input
			id="store-name"
			name="storeName"
			bind:value={values.name}
			placeholder={t('auth.storeNamePlaceholder')}
			autocomplete="organization"
			required
			disabled={disabled}
			invalid={!!errors.name}
		/>
	</Field>

	<Field label={t('auth.ownerName')} for="store-owner" required error={errors.ownerName}>
		<Input
			id="store-owner"
			name="ownerName"
			bind:value={values.ownerName}
			placeholder={t('auth.ownerNamePlaceholder')}
			autocomplete="name"
			required
			disabled={disabled}
			invalid={!!errors.ownerName}
		/>
	</Field>

	<Field label={t('auth.phone')} for="store-phone" required error={errors.phone}>
		<Input
			id="store-phone"
			name="phone"
			type="tel"
			bind:value={values.phone}
			placeholder={t('auth.phonePlaceholder')}
			autocomplete="tel"
			required
			disabled={disabled}
			invalid={!!errors.phone}
		/>
	</Field>

	<Field label={t('auth.city')} for="store-city" required error={errors.city}>
		<Input
			id="store-city"
			name="city"
			bind:value={values.city}
			placeholder={t('auth.cityPlaceholder')}
			autocomplete="address-level2"
			required
			disabled={disabled}
			invalid={!!errors.city}
		/>
	</Field>

	<Field
		label={t('auth.description')}
		for="store-description"
		hint={t('auth.descriptionHint')}
		class="sm:col-span-2"
	>
		<Textarea
			id="store-description"
			name="description"
			bind:value={values.description}
			placeholder={t('auth.descriptionPlaceholder')}
			rows={3}
			disabled={disabled}
		/>
	</Field>
</div>
