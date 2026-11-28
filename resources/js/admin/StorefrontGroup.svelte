<script lang="ts">
	import { getContext, untrack } from 'svelte';
	import { createDraggable, createDroppable } from '@dnd-kit/svelte';
	import InlineInput from './InlineInput.svelte';
	import StorefrontLink from './StorefrontLink.svelte';
	import { t } from './i18n';
	import type { GroupNode, MenuEditor } from './menu-types';

	let { group }: { group: GroupNode } = $props();

	const editor = getContext<MenuEditor>('menu-editor');

	const node = untrack(() => ({ kind: 'group' as const, uid: group.uid }));
	const { attach, attachHandle, isDragging } = createDraggable({
		id: `drag-group-${node.uid}`,
		data: { node }
	});
	const { attach: attachDrop } = createDroppable({ id: `drop-group-${node.uid}`, data: { node } });

	const side = $derived(editor.dropSide(group.uid));
	const renaming = $derived(editor.isRenaming('group', group.uid));
	const creating = $derived(editor.isCreatingLink(group.uid));
</script>

<div
	class="sf-group"
	class:is-dragging={isDragging}
	class:is-drop-before={side === 'before'}
	class:is-drop-after={side === 'after'}
	class:is-drop-into={side === 'into'}
	{@attach attach}
	{@attach attachDrop}
>
	<div class="sf-group-head">
		{#if renaming}
			<InlineInput
				value={group.title}
				placeholder={t('menu.groupTitlePlaceholder')}
				ariaLabel={t('menu.groupTitlePlaceholder')}
				allowEmpty
				onCommit={editor.commitInline}
				onCancel={editor.cancelInline}
			/>
		{:else}
			<h4 class="sf-group-title" class:is-untitled={!group.title}>
				{group.title || t('menu.untitledGroup')}
			</h4>
		{/if}

		<div class="sf-group-tools">
			<button
				type="button"
				class="sf-tool"
				title={t('menu.addLink')}
				aria-label={t('menu.addLink')}
				onclick={() => editor.beginAddLink(group.uid)}
			>
				<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
					<path d="M8 3.5v9M3.5 8h9" />
				</svg>
			</button>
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
				onclick={() => editor.beginRename('group', group.uid)}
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
				onclick={() => editor.removeGroup(group.uid)}
			>
				<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
					<path d="M3 4.5h10M6.2 4.5V2.8h3.6v1.7M4.4 4.5l.6 9h6l.6-9" />
				</svg>
			</button>
		</div>
	</div>

	<ul class="sf-links">
		{#each group.links as link (link.uid)}
			<StorefrontLink {link} />
		{/each}

		{#if creating}
			<li class="sf-link is-draft">
				<InlineInput
					placeholder={t('menu.newLinkPlaceholder')}
					ariaLabel={t('menu.newLinkPlaceholder')}
					onCommit={editor.commitInline}
					onCancel={editor.cancelInline}
				/>
			</li>
		{:else if group.links.length === 0}
			<li class="sf-links-empty">{t('menu.emptyGroup')}</li>
		{/if}
	</ul>
</div>
