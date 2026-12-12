<script lang="ts">
	import Field from '#lib/base/Field.svelte';
	import Select from '#lib/base/Select.svelte';
	import { t } from '#lib/i18n';
	import type { SellerBookMeta } from '#lib/store/books';

	let {
		meta,
		sectionId = $bindable(''),
		groupId = $bindable(''),
		categoryId = $bindable(''),
		disabled = false,
		invalid = false,
		idPrefix = 'book'
	}: {
		meta: SellerBookMeta;
		sectionId?: string;
		groupId?: string;
		categoryId?: string;
		disabled?: boolean;
		invalid?: boolean;
		idPrefix?: string;
	} = $props();

	const section = $derived(
		meta.category_sections.find((item) => String(item.id) === sectionId) ?? null
	);
	const titledGroups = $derived(
		section?.groups.filter((group) => (group.title ?? '').trim() !== '') ?? []
	);
	const needsGroup = $derived(titledGroups.length > 0);
	const availableCategories = $derived.by(() => {
		if (!section) return [];

		if (needsGroup) {
			return titledGroups.find((group) => String(group.id) === groupId)?.categories ?? [];
		}

		const untitled = section.groups
			.filter((group) => (group.title ?? '').trim() === '')
			.flatMap((group) => group.categories);

		return [...section.categories, ...untitled];
	});

	// Keep the dependent selects valid when a parent changes.
	$effect(() => {
		if (needsGroup) {
			if (!titledGroups.some((group) => String(group.id) === groupId)) {
				if (groupId !== '') groupId = '';
				if (categoryId !== '') categoryId = '';
			}
		} else if (groupId !== '') {
			groupId = '';
		}
	});

	$effect(() => {
		const ids = availableCategories.map((category) => String(category.id));
		if (categoryId !== '' && !ids.includes(categoryId)) categoryId = '';
	});
</script>

<Field
	label={t('sellerBooks.form.section')}
	for={`${idPrefix}-section`}
	required
>
	<Select
		id={`${idPrefix}-section`}
		bind:value={sectionId}
		options={meta.category_sections.map((item) => ({
			label: item.label,
			value: String(item.id)
		}))}
		placeholder={t('sellerBooks.form.sectionPlaceholder')}
		required
		{disabled}
		invalid={invalid && !categoryId}
	/>
</Field>

{#if needsGroup}
	<Field label={t('sellerBooks.form.group')} for={`${idPrefix}-group`} required>
		<Select
			id={`${idPrefix}-group`}
			bind:value={groupId}
			options={titledGroups.map((group) => ({
				label: group.title,
				value: String(group.id)
			}))}
			placeholder={t('sellerBooks.form.groupPlaceholder')}
			required
			{disabled}
			invalid={invalid && !categoryId}
		/>
	</Field>
{/if}

<Field
	label={t('sellerBooks.form.category')}
	for={`${idPrefix}-category`}
	required
	error={invalid ? t('sellerBooks.errors.categoryRequired') : undefined}
>
	<Select
		id={`${idPrefix}-category`}
		bind:value={categoryId}
		options={availableCategories.map((category) => ({
			label: category.name,
			value: String(category.id)
		}))}
		placeholder={t('sellerBooks.form.categoryPlaceholder')}
		required
		disabled={disabled || availableCategories.length === 0}
		invalid={invalid}
	/>
</Field>
