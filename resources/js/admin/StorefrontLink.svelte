<script lang="ts">
	import { getContext, untrack } from 'svelte';
	import { createDraggable, createDroppable } from '@dnd-kit/svelte';
	import InlineInput from './InlineInput.svelte';
	import { t } from './i18n';
	import type { LinkNode, MenuEditor } from './menu-types';

	let { link }: { link: LinkNode } = $props();

	const editor = getContext<MenuEditor>('menu-editor');

	const node = untrack(() => ({ kind: 'link' as const, uid: link.uid }));
	const { attach, attachHandle, isDragging } = createDraggable({
		id: `drag-link-${node.uid}`,
		data: { node }
	});
	const { attach: attachDrop } = createDroppable({ id: `drop-link-${node.uid}`, data: { node } });

	const side = $derived(editor.dropSide(link.uid));
	const selected = $derived(editor.isSelected('link', link.uid));
	const renaming = $derived(editor.isRenaming('link', link.uid));
</script>

<li
	class="sf-link"
	class:is-selected={selected}
	class:is-dragging={isDragging}
	class:is-drop-before={side === 'before'}
	class:is-drop-after={side === 'after'}
	class:is-drop-into={side === 'into'}
	{@attach attach}
	{@attach attachDrop}
>
	<div class="sf-link-row">
		{#if renaming}
			<InlineInput
				value={link.label}
				placeholder={t('menu.newLinkPlaceholder')}
				ariaLabel={t('menu.newLinkPlaceholder')}
				onCommit={editor.commitInline}
				onCancel={editor.cancelInline}
			/>
		{:else}
			<button type="button" class="sf-link-label" onclick={() => editor.selectLink(link.uid)}>
				{link.label}
			</button>
		{/if}

		<div class="sf-link-tools">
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
				title={t('menu.rename')}
				aria-label={t('menu.rename')}
				onclick={() => editor.beginRename('link', link.uid)}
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
				onclick={() => editor.removeLink(link.uid)}
			>
				<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
					<path d="M3 4.5h10M6.2 4.5V2.8h3.6v1.7M4.4 4.5l.6 9h6l.6-9" />
				</svg>
			</button>
		</div>
	</div>
</li>
