<script lang="ts">
	import InlineInput from './InlineInput.svelte';
	import { t } from './i18n';
	import type { ItemNode, PromoField } from './menu-types';

	let {
		item,
		editing,
		onBegin,
		onCommit,
		onCancel,
		onRemove
	}: {
		item: ItemNode;
		editing: PromoField | null;
		onBegin: (field: PromoField) => void;
		onCommit: (value: string) => void;
		onCancel: () => void;
		onRemove: () => void;
	} = $props();

	const hasPromo = $derived(item.promo.title.trim() !== '' || item.promo.cta.trim() !== '');

	function begin(event: MouseEvent, field: PromoField): void {
		event.stopPropagation();
		onBegin(field);
	}

	function remove(event: MouseEvent): void {
		event.stopPropagation();
		onRemove();
	}
</script>

{#if !hasPromo && editing === null}
	<button type="button" class="sf-promo is-empty" onclick={() => onBegin('title')}>
		<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
			<path d="M8 3v10M3 8h10" />
		</svg>
		<span>{t('menu.promoEmpty')}</span>
	</button>
{:else}
	<div class="sf-promo" role="group" aria-label={t('menu.promoCard')}>
		<div class="sf-promo-tools">
			<button
				type="button"
				class="sf-tool"
				title={t('menu.promoLinkEdit')}
				aria-label={t('menu.promoLinkEdit')}
				onclick={(event) => begin(event, 'href')}
			>
				<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
					<path d="M6.5 9.5 9.5 6.5" />
					<path d="M7.2 4.6 8.4 3.4a2.8 2.8 0 0 1 4 4l-1.2 1.2" />
					<path d="m8.8 11.4-1.2 1.2a2.8 2.8 0 0 1-4-4l1.2-1.2" />
				</svg>
			</button>
			<button
				type="button"
				class="sf-tool is-danger"
				title={t('menu.promoRemove')}
				aria-label={t('menu.promoRemove')}
				onclick={remove}
			>
				<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
					<path d="M3 4.5h10M6.2 4.5V2.8h3.6v1.7M4.4 4.5l.6 9h6l.6-9" />
				</svg>
			</button>
		</div>

		<div class="sf-promo-body">
			{#if editing === 'title'}
				<InlineInput
					value={item.promo.title}
					placeholder={t('menu.promoTitle')}
					ariaLabel={t('menu.promoTitle')}
					direction="rtl"
					maxlength={150}
					allowEmpty
					onCommit={onCommit}
					onCancel={onCancel}
				/>
			{:else}
				<button
					type="button"
					class="sf-promo-field sf-promo-title"
					title={t('menu.promoTitle')}
					onclick={(event) => begin(event, 'title')}
				>
					{#if item.promo.title}
						{item.promo.title}
					{:else}
						<span class="sf-promo-placeholder">{t('menu.promoTitle')}</span>
					{/if}
				</button>
			{/if}

			{#if editing === 'text'}
				<InlineInput
					value={item.promo.text}
					placeholder={t('menu.promoText')}
					ariaLabel={t('menu.promoText')}
					direction="rtl"
					maxlength={255}
					allowEmpty
					onCommit={onCommit}
					onCancel={onCancel}
				/>
			{:else}
				<button
					type="button"
					class="sf-promo-field sf-promo-text"
					title={t('menu.promoText')}
					onclick={(event) => begin(event, 'text')}
				>
					{#if item.promo.text}
						{item.promo.text}
					{:else}
						<span class="sf-promo-placeholder">{t('menu.promoText')}</span>
					{/if}
				</button>
			{/if}
		</div>

		{#if editing === 'cta'}
			<InlineInput
				value={item.promo.cta}
				placeholder={t('menu.promoCta')}
				ariaLabel={t('menu.promoCta')}
				direction="rtl"
				maxlength={100}
				allowEmpty
				onCommit={onCommit}
				onCancel={onCancel}
			/>
		{:else}
			<button
				type="button"
				class="sf-promo-field sf-promo-cta"
				title={t('menu.promoCta')}
				onclick={(event) => begin(event, 'cta')}
			>
				{#if item.promo.cta}
					{item.promo.cta}
				{:else}
					<span class="sf-promo-placeholder">{t('menu.promoCta')}</span>
				{/if}
			</button>
		{/if}

		{#if editing === 'href'}
			<InlineInput
				value={item.promo.href}
				placeholder={t('menu.promoHref')}
				ariaLabel={t('menu.promoHref')}
				direction="ltr"
				maxlength={255}
				allowEmpty
				onCommit={onCommit}
				onCancel={onCancel}
			/>
		{/if}
	</div>
{/if}
