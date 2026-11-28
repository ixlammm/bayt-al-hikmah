<script lang="ts">
	import { onMount } from 'svelte';
	import { SvGrid, renderSnippet, type GridColumns } from '@svgrid/grid';
	import { DragDropProvider, DragOverlay } from '@dnd-kit/svelte';
	import { t } from './i18n';
	import IndexDragHandle from './IndexDragHandle.svelte';
	import IndexRowDroppable from './IndexRowDroppable.svelte';
	import type { IndexDropSide, IndexRow } from './index-types';

	let {
		initial = '[]',
		inputId = 'book-index-input'
	}: { initial?: string; inputId?: string } = $props();

	type Node = { uid: string; parentUid: string | null; title: string };
	type TreeNode = { title: string; children: TreeNode[] };

	let sequence = 0;
	const uid = () => `index-${++sequence}`;

	let nodes = $state<Node[]>([]);
	let expanded = $state<Record<string, boolean>>({});
	let activeRow = $state<IndexRow | null>(null);
	let gridShell: HTMLDivElement | undefined;
	let input: HTMLInputElement | null = null;
	let dropHint = $state<{
		targetId: string;
		side: IndexDropSide;
		top: number;
		left: number;
		width: number;
		height: number;
	} | null>(null);

	const rows = $derived<IndexRow[]>(
		nodes.map((node) => ({
			id: node.uid,
			uid: node.uid,
			parentUid: node.parentUid,
			title: node.title
		}))
	);

	const gridHeight = $derived(Math.min(640, Math.max(170, rows.length * 44 + 48)));
	const payload = $derived(JSON.stringify(buildTree(null)));

	onMount(() => {
		try {
			nodes = fromTree(JSON.parse(initial));
		} catch {
			nodes = [];
		}

		expanded = Object.fromEntries(nodes.map((node) => [node.uid, true]));
		input = document.getElementById(inputId) as HTMLInputElement | null;

		if (input) input.value = payload;
	});

	$effect(() => {
		const value = payload;

		if (input) input.value = value;
	});

	function fromTree(tree: unknown, parentUid: string | null = null): Node[] {
		if (!Array.isArray(tree)) return [];

		const list: Node[] = [];

		for (const item of tree) {
			if (!item || typeof item !== 'object') continue;

			const node: Node = {
				uid: uid(),
				parentUid,
				title: String((item as { title?: unknown }).title ?? '')
			};

			list.push(node);
			list.push(...fromTree((item as { children?: unknown }).children, node.uid));
		}

		return list;
	}

	function buildTree(parentUid: string | null): TreeNode[] {
		return nodes
			.filter((node) => node.parentUid === parentUid)
			.map((node) => ({ title: node.title, children: buildTree(node.uid) }));
	}

	function descendantIds(uid: string): Set<string> {
		const found = new Set<string>();
		let changed = true;

		while (changed) {
			changed = false;

			for (const node of nodes) {
				if (
					node.parentUid &&
					(node.parentUid === uid || found.has(node.parentUid)) &&
					!found.has(node.uid)
				) {
					found.add(node.uid);
					changed = true;
				}
			}
		}

		return found;
	}

	function lastDescendantIndex(uid: string): number {
		const ids = descendantIds(uid);
		let last = nodes.findIndex((node) => node.uid === uid);

		nodes.forEach((node, index) => {
			if (ids.has(node.uid)) last = Math.max(last, index);
		});

		return last;
	}

	function addRoot(): void {
		nodes.push({ uid: uid(), parentUid: null, title: '' });
	}

	function addChild(row: IndexRow): void {
		const node: Node = { uid: uid(), parentUid: row.uid, title: '' };
		const index = lastDescendantIndex(row.uid);

		nodes.splice(index + 1, 0, node);
		expanded = { ...expanded, [row.uid]: true };
	}

	function removeRow(row: IndexRow): void {
		const doomed = new Set([row.uid, ...descendantIds(row.uid)]);
		nodes = nodes.filter((node) => !doomed.has(node.uid));
	}

	function rename(row: IndexRow, value: string): void {
		const node = nodes.find((candidate) => candidate.uid === row.uid);

		if (node) node.title = value;
	}

	function handleCellChange(event: { row: IndexRow; columnId: string; newValue: unknown }): void {
		if (event.columnId !== 'title') return;

		rename(event.row, String(event.newValue ?? ''));
	}

	function resolveSide(source: IndexRow, target: IndexRow, ratio: number): IndexDropSide | null {
		if (source.uid === target.uid) return null;
		if (descendantIds(source.uid).has(target.uid)) return null;

		if (ratio < 0.3) return 'before';
		if (ratio > 0.7) return 'after';

		return 'into';
	}

	function handleDragStart(event: {
		operation: { source: { data?: { row?: IndexRow } } | null };
	}): void {
		const row = event.operation.source?.data?.row;

		if (!row) return;

		activeRow = row;
		dropHint = null;
	}

	function handleDragMove(event: {
		to?: { y: number };
		operation: { target: { element?: Element; data?: { row?: IndexRow } } | null };
	}): void {
		const source = activeRow;
		const target = event.operation.target;
		const targetRow = target?.data?.row;
		const element = target?.element as HTMLElement | undefined;

		if (!source || !targetRow || !element || !gridShell) {
			dropHint = null;

			return;
		}

		const rect = element.getBoundingClientRect();
		const pointerY = event.to?.y ?? rect.top;
		const ratio = (pointerY - rect.top) / Math.max(1, rect.height);
		const side = resolveSide(source, targetRow, ratio);

		if (!side) {
			dropHint = null;

			return;
		}

		const shell = gridShell.getBoundingClientRect();
		const into = side === 'into';

		dropHint = {
			targetId: targetRow.id,
			side,
			top: (into ? rect.top : side === 'before' ? rect.top : rect.bottom) - shell.top,
			left: rect.left - shell.left,
			width: rect.width,
			height: into ? rect.height : 2
		};
	}

	function handleDragEnd(event: { canceled: boolean }): void {
		const source = activeRow;
		const hint = dropHint;

		activeRow = null;
		dropHint = null;

		if (!source || !hint || event.canceled) return;

		const target = rows.find((row) => row.id === hint.targetId);

		if (target) {
			moveNode(source, target, hint.side);
		}
	}

	function takeSubtree(uid: string): Node[] {
		const ids = new Set([uid, ...descendantIds(uid)]);
		const subtree = nodes.filter((node) => ids.has(node.uid));

		nodes = nodes.filter((node) => !ids.has(node.uid));

		return subtree;
	}

	function moveNode(source: IndexRow, target: IndexRow, side: IndexDropSide): void {
		const subtree = takeSubtree(source.uid);
		const node = subtree[0];

		if (!node) return;

		if (side === 'into') {
			node.parentUid = target.uid;
			const index = lastDescendantIndex(target.uid);

			nodes.splice(index + 1, 0, ...subtree);
			expanded = { ...expanded, [target.uid]: true };
		} else {
			const index = nodes.findIndex((candidate) => candidate.uid === target.uid);

			if (index < 0) {
				nodes.push(...subtree);

				return;
			}

			node.parentUid = target.parentUid;
			nodes.splice(side === 'before' ? index : lastDescendantIndex(target.uid) + 1, 0, ...subtree);
		}
	}
</script>

{#snippet ActionsCell({
	row,
	onadd,
	ondelete,
	dragLabel
}: {
	row: IndexRow;
	onadd: (row: IndexRow) => void;
	ondelete: (row: IndexRow) => void;
	dragLabel: string;
})}
	<div class="grid-actions">
		{#key row.id}
			<IndexRowDroppable {row} />
			<IndexDragHandle {row} label={dragLabel} />
		{/key}
		<button type="button" title={t('index.addChild')} onclick={() => onadd(row)} aria-label={t('index.addChild')}>
			+
		</button>
		<button
			type="button"
			class="danger"
			title={t('common.delete')}
			onclick={() => ondelete(row)}
			aria-label={t('common.delete')}
		>
			✕
		</button>
	</div>
{/snippet}

<DragDropProvider onDragStart={handleDragStart} onDragMove={handleDragMove} onDragEnd={handleDragEnd}>
	<div class="index-editor">
		<div class="index-toolbar">
			<button type="button" class="btn btn-secondary btn-sm" onclick={addRoot}>
				+ {t('index.addRoot')}
			</button>
			<span class="field-hint">{t('index.hint')}</span>
		</div>

		<div class="grid-shell" style:--grid-height="{gridHeight}px" bind:this={gridShell}>
			<SvGrid
				data={rows}
				columns={[
					{ field: 'title', header: t('index.column'), width: 600, editorType: 'text' },
					{
						id: 'actions',
						header: '',
						width: 96,
						cell: (context) =>
							renderSnippet(ActionsCell, {
								row: context.row.original,
								onadd: addChild,
								ondelete: removeRow,
								dragLabel: t('index.drag')
							})
					}
				] satisfies GridColumns<IndexRow>}
				getRowId={(row: IndexRow) => row.id}
				treeData={{ parentField: 'parentUid', idField: 'id', column: 'title', indentPx: 22 }}
				{expanded}
				onExpandedChange={(map) => (expanded = map)}
				rowHeight={44}
				editable
				selectionMode="none"
				onCellValueChange={handleCellChange}
			/>

			{#if rows.length === 0}
				<div class="index-empty">{t('index.empty')}</div>
			{/if}

			{#if dropHint}
				<div
					class="drop-marker"
					class:is-into={dropHint.side === 'into'}
					style:top="{dropHint.top}px"
					style:left="{dropHint.left}px"
					style:width="{dropHint.width}px"
					style:height="{dropHint.height}px"
				></div>
			{/if}
		</div>
	</div>

	<DragOverlay dropAnimation={null}>
		{#if activeRow}
			<div class="drag-ghost">
				<span class="drag-ghost-name" dir="auto">{activeRow.title || t('index.untitled')}</span>
			</div>
		{/if}
	</DragOverlay>
</DragDropProvider>
