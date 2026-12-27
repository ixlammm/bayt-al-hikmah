<script lang="ts">
	import { getContext, untrack } from 'svelte';
	import { createDraggable, createDroppable } from '@dnd-kit/svelte';
	import InlineInput from './InlineInput.svelte';
	import { t } from './i18n';
	import type { ItemNode, MenuEditor } from './menu-types';

	let { item }: { item: ItemNode } = $props();

	const editor = getContext<MenuEditor>('menu-editor');

	const node = untrack(() => ({ kind: 'item' as const, uid: item.uid }));
	const { attach, attachHandle, isDragging, draggable } = createDraggable({
		id: `drag-item-${node.uid}`,
		data: { node }
	});
	const { attach: attachDrop } = createDroppable({ id: `drop-item-${node.uid}`, data: { node } });

	$effect(() => {
		draggable.data = { node: { kind: 'item', uid: item.uid } };
	});

	const side = $derived(editor.dropSide(item.uid));
	const open = $derived(editor.isOpen(item.uid));
	const selected = $derived(editor.isSelected('item', item.uid));
	const renaming = $derived(editor.isRenaming('item', item.uid));
</script>

<div
	class="sf-item"
	class:is-open={open}
	class:is-selected={selected}
	class:is-hidden={!item.visible}
	class:is-dragging={isDragging}
	class:is-drop-before={side === 'before'}
	class:is-drop-after={side === 'after'}
	class:is-drop-into={side === 'into'}
	{@attach attach}
	{@attach attachDrop}
>

	<div class="sf-item-row">
		{#if renaming}
			<InlineInput
				value={item.label}
				placeholder={t('menu.newItemPlaceholder')}
				ariaLabel={t('menu.name')}
				onCommit={editor.commitInline}
				onCancel={editor.cancelInline}
			/>
		{:else}
			<button
				type="button"
				class="sf-trigger"
				aria-haspopup="true"
				aria-expanded={open}
				onclick={() => editor.openItem(item.uid)}
			>
				{#if !item.visible}
					<svg
						class="sf-hidden-mark"
						viewBox="0 0 16 16"
						fill="none"
						stroke="currentColor"
						stroke-width="1.4"
						aria-hidden="true"
					>
						<path d="M1.5 8s2.4-4 6.5-4 6.5 4 6.5 4-2.4 4-6.5 4S1.5 8 1.5 8Z" />
						<path d="m2.5 2.5 11 11" />
					</svg>
				{/if}
				<span class="sf-item-label">{item.label || t('menu.untitledItem')}</span>
				{#if item.groups.length > 0}
					<span class="sf-caret" aria-hidden="true"></span>
				{/if}
			</button>
		{/if}
	</div>

	<div class="sf-item-halo">
		<button
			type="button"
			class="sf-tool"
			title={t('menu.drag')}
			aria-label={t('menu.drag')}
			{@attach attachHandle}
		>
			<svg viewBox="0 0 10 16" fill="currentColor" aria-hidden="true">
				<circle cx="3" cy="3" r="1.15" />
				<circle cx="7" cy="3" r="1.15" />
				<circle cx="3" cy="8" r="1.15" />
				<circle cx="7" cy="8" r="1.15" />
				<circle cx="3" cy="13" r="1.15" />
				<circle cx="7" cy="13" r="1.15" />
			</svg>
		</button>
		<button
			type="button"
			class="sf-tool"
			title={item.visible ? t('menu.hideItem') : t('menu.showItem')}
			aria-label={item.visible ? t('menu.hideItem') : t('menu.showItem')}
			aria-pressed={!item.visible}
			onclick={() => editor.toggleVisible(item.uid)}
		>
			{#if item.visible}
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
			class="sf-tool"
			title={t('menu.rename')}
			aria-label={t('menu.rename')}
			onclick={() => editor.beginRename('item', item.uid)}
		>
			<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
				<path d="m10.8 2.2 3 3L5.2 13.8l-3.5.5.5-3.5 8.6-8.6Z" />
			</svg>
		</button>
		<button
			type="button"
			class="sf-tool is-danger"
			title={t('common.delete')}
			aria-label={t('common.delete')}
			onclick={() => editor.removeItem(item.uid)}
		>
			<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
				<path d="M3 4.5h10M6.2 4.5V2.8h3.6v1.7M4.4 4.5l.6 9h6l.6-9" />
			</svg>
		</button>
	</div>

</div>
