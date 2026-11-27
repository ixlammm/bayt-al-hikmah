<script lang="ts">
	import { onMount } from 'svelte';
	import { SvGrid, renderSnippet, type GridColumns } from '@svgrid/grid';
	import { DragDropProvider, DragOverlay } from '@dnd-kit/svelte';
	import { ApiError, apiGet, apiPut } from './api';
	import { t } from './i18n';
	import DragHandle from './DragHandle.svelte';
	import RowDroppable from './RowDroppable.svelte';
	import type { CategoryOption, DropSide, GroupNode, ItemNode, LinkNode, Promo, Row } from './menu-types';

	let { dataUrl, saveUrl }: { dataUrl: string; saveUrl: string } = $props();

	type PayloadLink = { label: string; href: string | null; category_id: number | null };
	type PayloadGroup = { title: string | null; links: PayloadLink[] };
	type PayloadItem = {
		label: string;
		href: string | null;
		category_id: number | null;
		is_visible: boolean;
		promo_title: string | null;
		promo_text: string | null;
		promo_cta: string | null;
		promo_href: string | null;
		groups: PayloadGroup[];
	};

	type DataResponse = { items: PayloadItem[]; categories: CategoryOption[]; saved_at?: string };

	let sequence = 0;
	const uid = (prefix: string) => `${prefix}-${++sequence}`;

	const emptyPromo = (): Promo => ({ title: '', text: '', cta: '', href: '' });

	let items = $state<ItemNode[]>([]);
	let categories = $state<CategoryOption[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let dirty = $state(false);
	let savedAt = $state<string | null>(null);
	let error = $state<string | null>(null);
	let selectedUid = $state<string | null>(null);
	let expanded = $state<Record<string, boolean>>({});
	let activeRow = $state<Row | null>(null);
	let dropHint = $state<{
		targetId: string;
		side: DropSide;
		top: number;
		left: number;
		width: number;
		height: number;
	} | null>(null);

	let gridShell: HTMLDivElement | undefined;

	const rows = $derived.by<Row[]>(() => {
		const list: Row[] = [];

		for (const item of items) {
			list.push({
				id: item.uid,
				uid: item.uid,
				parentUid: null,
				kind: 'item',
				name: item.label,
				href: item.href,
				categoryId: item.categoryId,
				visible: item.visible,
				itemUid: item.uid
			});

			for (const group of item.groups) {
				list.push({
					id: group.uid,
					uid: group.uid,
					parentUid: item.uid,
					kind: 'group',
					name: group.title,
					href: '',
					categoryId: null,
					visible: true,
					itemUid: item.uid
				});

				for (const link of group.links) {
					list.push({
						id: link.uid,
						uid: link.uid,
						parentUid: group.uid,
						kind: 'link',
						name: link.label,
						href: link.href,
						categoryId: link.categoryId,
						visible: true,
						itemUid: item.uid
					});
				}
			}
		}

		return list;
	});

	let selectedItem = $derived.by<ItemNode | null>(() => {
		const row = rows.find((candidate) => candidate.uid === selectedUid);

		if (!row) {
			return null;
		}

		return items.find((item) => item.uid === row.itemUid) ?? null;
	});

	const selectedRow = $derived(rows.find((row) => row.uid === selectedUid) ?? null);

	const visibleItems = $derived(items.filter((item) => item.visible));

	// Only the rows the tree is currently showing need room in the grid.
	const visibleRowCount = $derived.by(() => {
		let count = 0;

		for (const item of items) {
			count++;

			if (!expanded[item.uid]) continue;

			for (const group of item.groups) {
				count++;

				if (expanded[group.uid]) count += group.links.length;
			}
		}

		return count;
	});

	const gridHeight = $derived(Math.min(760, Math.max(240, visibleRowCount * 44 + 48)));

	onMount(load);

	async function load(): Promise<void> {
		loading = true;
		error = null;

		try {
			const data = await apiGet<DataResponse>(dataUrl);
			items = fromPayload(data.items);
			categories = data.categories ?? [];
			expanded = {};
			selectedUid = items[0]?.uid ?? null;
			dirty = false;
			savedAt = null;
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('menu.loadFailed');
		} finally {
			loading = false;
		}
	}

	function fromPayload(payload: PayloadItem[]): ItemNode[] {
		return payload.map((item) => ({
			uid: uid('item'),
			label: item.label,
			href: item.href ?? '',
			categoryId: item.category_id ?? null,
			visible: item.is_visible,
			promo: {
				title: item.promo_title ?? '',
				text: item.promo_text ?? '',
				cta: item.promo_cta ?? '',
				href: item.promo_href ?? ''
			},
			groups: (item.groups ?? []).map((group) => ({
				uid: uid('group'),
				title: group.title ?? '',
				links: (group.links ?? []).map((link) => ({
					uid: uid('link'),
					label: link.label,
					href: link.href ?? '',
					categoryId: link.category_id ?? null
				}))
			}))
		}));
	}

	function toPayload(): PayloadItem[] {
		return items.map((item) => ({
			label: item.label.trim(),
			href: item.href.trim() === '' ? null : item.href.trim(),
			category_id: item.categoryId,
			is_visible: item.visible,
			promo_title: item.promo.title.trim() === '' ? null : item.promo.title.trim(),
			promo_text: item.promo.text.trim() === '' ? null : item.promo.text.trim(),
			promo_cta: item.promo.cta.trim() === '' ? null : item.promo.cta.trim(),
			promo_href: item.promo.href.trim() === '' ? null : item.promo.href.trim(),
			groups: item.groups.map((group) => ({
				title: group.title.trim() === '' ? null : group.title.trim(),
				links: group.links
					.filter((link) => link.label.trim() !== '')
					.map((link) => ({
						label: link.label.trim(),
						href: link.href.trim() === '' ? null : link.href.trim(),
						category_id: link.categoryId
					}))
			}))
		}));
	}

	function markDirty(): void {
		dirty = true;
		savedAt = null;
	}

	function findItem(itemUid: string): ItemNode | undefined {
		return items.find((item) => item.uid === itemUid);
	}

	function findGroup(groupUid: string): GroupNode | undefined {
		for (const item of items) {
			const group = item.groups.find((candidate) => candidate.uid === groupUid);

			if (group) {
				return group;
			}
		}

		return undefined;
	}

	function updateName(row: Row, value: string): void {
		if (row.kind === 'item') {
			const item = findItem(row.uid);

			if (item) item.label = value;
		} else if (row.kind === 'group') {
			const group = findGroup(row.uid);

			if (group) group.title = value;
		} else {
			const group = findGroup(row.parentUid ?? '');
			const link = group?.links.find((candidate) => candidate.uid === row.uid);

			if (link) link.label = value;
		}

		markDirty();
	}

	function updateHref(row: Row, value: string): void {
		if (row.kind === 'item') {
			const item = findItem(row.uid);

			if (item) item.href = value;
		} else if (row.kind === 'link') {
			const group = findGroup(row.parentUid ?? '');
			const link = group?.links.find((candidate) => candidate.uid === row.uid);

			if (link) link.href = value;
		}

		markDirty();
	}

	function updateCategory(row: Row, value: string): void {
		const categoryId = value === '' ? null : Number(value);

		if (row.kind === 'item') {
			const item = findItem(row.uid);

			if (item) item.categoryId = categoryId;
		} else if (row.kind === 'link') {
			const group = findGroup(row.parentUid ?? '');
			const link = group?.links.find((candidate) => candidate.uid === row.uid);

			if (link) link.categoryId = categoryId;
		}

		markDirty();
	}

	function toggleVisible(row: Row): void {
		const item = findItem(row.itemUid);

		if (!item) return;

		item.visible = !item.visible;
		markDirty();
	}

	function addItem(): void {
		const item: ItemNode = {
			uid: uid('item'),
			label: t('menu.newItem'),
			href: '',
			categoryId: null,
			visible: true,
			promo: emptyPromo(),
			groups: []
		};

		items.push(item);
		selectedUid = item.uid;
		markDirty();
	}

	function addChild(row: Row): void {
		if (row.kind === 'item') {
			const item = findItem(row.uid);

			if (!item) return;

			const group: GroupNode = { uid: uid('group'), title: '', links: [] };
			item.groups.push(group);
			expanded = { ...expanded, [item.uid]: true };
			selectedUid = group.uid;
			markDirty();

			return;
		}

		if (row.kind === 'group') {
			const group = findGroup(row.uid);

			if (!group) return;

			const link: LinkNode = { uid: uid('link'), label: t('menu.newLink'), href: '', categoryId: null };
			group.links.push(link);
			expanded = { ...expanded, [row.parentUid ?? '']: true };
			selectedUid = link.uid;
			markDirty();
		}
	}

	function deleteRow(row: Row): void {
		const name = row.name.trim() === '' ? t('menu.newItem') : row.name;
		const question =
			row.kind === 'item'
				? t('menu.deleteItem', { name })
				: row.kind === 'group'
					? t('menu.deleteGroup', { name })
					: t('menu.deleteLink', { name });

		if (!window.confirm(question)) {
			return;
		}

		// Let the grid finish its own click handling before the row list changes.
		setTimeout(() => {
			if (row.kind === 'item') {
				items = items.filter((item) => item.uid !== row.uid);
			} else if (row.kind === 'group') {
				const item = findItem(row.itemUid);

				if (item) {
					item.groups = item.groups.filter((group) => group.uid !== row.uid);
				}
			} else {
				const group = findGroup(row.parentUid ?? '');

				if (group) {
					group.links = group.links.filter((link) => link.uid !== row.uid);
				}
			}

			if (selectedUid === row.uid) {
				selectedUid = null;
			}

			markDirty();
		}, 0);
	}

	function resolveSide(source: Row, target: Row, ratio: number): DropSide | null {
		if (source.id === target.id) return null;

		if (target.kind === 'item') {
			if (source.kind === 'item') return ratio < 0.5 ? 'before' : 'after';

			return 'into';
		}

		if (target.kind === 'group') {
			if (source.kind === 'group') return ratio < 0.5 ? 'before' : 'after';

			return 'into';
		}

		// Dropping on a link.
		if (source.kind === 'item') return null;
		if (source.kind === 'group') return 'into';

		return ratio < 0.5 ? 'before' : 'after';
	}

	function handleDragStart(event: {
		operation: { source: { data?: { row?: Row } } | null };
	}): void {
		const row = event.operation.source?.data?.row;

		if (!row) return;

		activeRow = row;
		selectedUid = row.uid;
		error = null;
	}

	function handleDragMove(event: {
		to?: { y: number };
		operation: {
			target: { element?: Element; data?: { row?: Row } } | null;
		};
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

	function takeNode(row: Row): ItemNode | GroupNode | LinkNode | null {
		if (row.kind === 'item') {
			const index = items.findIndex((item) => item.uid === row.uid);

			return index < 0 ? null : items.splice(index, 1)[0];
		}

		if (row.kind === 'group') {
			const item = findItem(row.itemUid);
			const index = item ? item.groups.findIndex((group) => group.uid === row.uid) : -1;

			return item && index >= 0 ? item.groups.splice(index, 1)[0] : null;
		}

		const group = findGroup(row.parentUid ?? '');
		const index = group ? group.links.findIndex((link) => link.uid === row.uid) : -1;

		return group && index >= 0 ? group.links.splice(index, 1)[0] : null;
	}

	function moveNode(source: Row, target: Row, side: DropSide): void {
		const node = takeNode(source);

		if (!node) return;

		if (source.kind === 'item') {
			const index = items.findIndex((item) => item.uid === target.uid);

			if (index < 0) return;

			items.splice(side === 'before' ? index : index + 1, 0, node as ItemNode);
		} else if (source.kind === 'group') {
			const group = node as GroupNode;
			const targetGroup = target.kind === 'group' ? findGroup(target.uid) : undefined;
			const host =
				target.kind === 'item'
					? findItem(target.uid)
					: findItem(targetGroup?.uid ? target.itemUid : target.itemUid);

			if (!host) return;

			if (targetGroup && side !== 'into') {
				const index = host.groups.findIndex((candidate) => candidate.uid === targetGroup.uid);

				if (index >= 0) {
					host.groups.splice(side === 'before' ? index : index + 1, 0, group);

					markDirty();
					selectedUid = source.uid;

					return;
				}
			}

			host.groups.push(group);
		} else {
			const link = node as LinkNode;

			if (target.kind === 'link') {
				const targetGroup = findGroup(target.parentUid ?? '');

				if (!targetGroup) return;

				const index = targetGroup.links.findIndex((candidate) => candidate.uid === target.uid);

				if (index >= 0) {
					targetGroup.links.splice(side === 'before' ? index : index + 1, 0, link);
				} else {
					targetGroup.links.push(link);
				}
			} else if (target.kind === 'group') {
				findGroup(target.uid)?.links.push(link);
			} else {
				const item = findItem(target.uid);

				if (!item) return;

				let group = item.groups[item.groups.length - 1];

				if (!group) {
					group = { uid: uid('group'), title: '', links: [] };
					item.groups.push(group);
					expanded = { ...expanded, [item.uid]: true };
				}

				group.links.push(link);
			}
		}

		markDirty();
		selectedUid = source.uid;
	}

	function handleCellChange(event: { row: Row; columnId: string; newValue: unknown }): void {
		const value = String(event.newValue ?? '');

		if (event.columnId === 'name') {
			updateName(event.row, value);
		} else if (event.columnId === 'href') {
			updateHref(event.row, value);
		}
	}

	function selectRow(row: Row): void {
		selectedUid = row.uid;
	}

	function updatePromo(field: keyof Promo, value: string): void {
		if (!selectedItem) return;

		selectedItem.promo[field] = value;
		markDirty();
	}

	async function save(): Promise<void> {
		if (saving) return;

		const unnamed = items.find((item) => item.label.trim() === '');

		if (unnamed) {
			error = t('menu.labelRequired');
			selectedUid = unnamed.uid;
			return;
		}

		saving = true;
		error = null;

		try {
			const data = await apiPut<DataResponse>(saveUrl, { items: toPayload() });
			items = fromPayload(data.items);
			categories = data.categories ?? categories;
			expanded = {};
			selectedUid = items[0]?.uid ?? null;
			dirty = false;
			savedAt = data.saved_at ?? new Date().toISOString();
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('menu.saveFailed');
		} finally {
			saving = false;
		}
	}

	function discard(): void {
		if (dirty && !window.confirm(t('common.discard') + '?')) {
			return;
		}

		load();
	}

	$effect(() => {
		if (!dirty) return;

		const handler = (event: BeforeUnloadEvent) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener('beforeunload', handler);

		return () => window.removeEventListener('beforeunload', handler);
	});
</script>

{#snippet KindCell({ row }: { row: Row })}
	<span class="kind kind-{row.kind}">
		{row.kind === 'item' ? t('menu.item') : row.kind === 'group' ? t('menu.group') : t('menu.linkKind')}
	</span>
{/snippet}

{#snippet VisibleCell({ row, ontoggle }: { row: Row; ontoggle: (row: Row) => void })}
	{#if row.kind === 'item'}
		<label class="grid-check" onclick={(event) => event.stopPropagation()}>
			<input type="checkbox" checked={row.visible} onchange={() => ontoggle(row)} />
			<span>{row.visible ? t('common.visible') : t('common.hidden')}</span>
		</label>
	{:else}
		<span class="muted">—</span>
	{/if}
{/snippet}

{#snippet ActionsCell({
	row,
	onadd,
	ondelete,
	dragLabel
}: {
	row: Row;
	onadd: (row: Row) => void;
	ondelete: (row: Row) => void;
	dragLabel: string;
})}
	<div class="grid-actions">
		{#key row.id}
			<RowDroppable {row} />
			<DragHandle {row} label={dragLabel} />
		{/key}
		{#if row.kind !== 'link'}
			<button
				type="button"
				title={row.kind === 'item' ? t('menu.addGroup') : t('menu.addLink')}
				onclick={() => onadd(row)}
			>
				+
			</button>
		{/if}
		<button type="button" class="danger" title={t('common.delete')} onclick={() => ondelete(row)}>✕</button>
	</div>
{/snippet}

<DragDropProvider onDragStart={handleDragStart} onDragMove={handleDragMove} onDragEnd={handleDragEnd}>

{#if loading}
	<div class="manager-loading">{t('menu.loading')}</div>
{:else}
	{#if error}
		<div class="alert alert-error manager-error" role="alert">{error}</div>
	{/if}

	<div class="menu-layout">
		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{t('menu.structure_title')}</h2>
					<p class="panel-desc">{t('menu.structure_desc')}</p>
				</div>
				<div class="panel-actions">
					{#if dirty}
						<span class="badge badge-warning">{t('common.unsaved')}</span>
					{:else if savedAt}
						<span class="badge badge-success">{t('common.saved')}</span>
					{/if}
					<button type="button" class="btn btn-primary btn-sm" onclick={save} disabled={saving || !dirty}>
						{saving ? t('common.saving') : t('common.save')}
					</button>
					<button type="button" class="btn btn-secondary btn-sm" onclick={addItem}>+ {t('menu.addItem')}</button>
					<button type="button" class="btn btn-ghost btn-sm" onclick={discard} disabled={saving || !dirty}>
						{t('common.discard')}
					</button>
				</div>
			</div>

			<div class="panel-body flush">
				<div class="grid-shell" style:--grid-height="{gridHeight}px" bind:this={gridShell}>
					<SvGrid
						data={rows}
						columns={[
							{ field: 'name', header: t('menu.name'), width: 260, editorType: 'text' },
							{
								id: 'kind',
								header: t('menu.type'),
								width: 84,
								cell: (context) => renderSnippet(KindCell, { row: context.row.original })
							},
							{
								field: 'href',
								header: t('menu.link'),
								width: 160,
								editorType: 'text',
								editable: (context) => context.row.original.kind !== 'group'
							},
							{
								id: 'visible',
								header: t('menu.visible'),
								width: 96,
								cell: (context) =>
									renderSnippet(VisibleCell, { row: context.row.original, ontoggle: toggleVisible })
							},
							{
								id: 'actions',
								header: '',
								width: 110,
								cell: (context) =>
									renderSnippet(ActionsCell, {
										row: context.row.original,
										onadd: addChild,
										ondelete: deleteRow,
										dragLabel: t('menu.drag')
									})
							}
						] satisfies GridColumns<Row>}
						getRowId={(row: Row) => row.id}
						treeData={{ parentField: 'parentUid', idField: 'id', column: 'name', indentPx: 22 }}
						{expanded}
						onExpandedChange={(map) => (expanded = map)}
						rowHeight={44}
						editable
						selectionMode="none"
						onCellValueChange={handleCellChange}
						onRowClick={(event) => selectRow(event.row)}
					/>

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

			<div class="panel-foot">
				<span>{t('menu.foot_meta', { visible: visibleItems.length, count: items.length })}</span>
				<span>{t('menu.foot_note')}</span>
			</div>
		</section>

		<aside class="menu-rail">
			{#if selectedRow && selectedRow.kind !== 'group'}
				<section class="panel">
					<div class="panel-head has-border">
						<div>
							<h2 class="panel-title">{t('menu.linkTarget')}</h2>
							<p class="panel-desc">{t('menu.linkTargetHelp')}</p>
						</div>
					</div>
					<div class="panel-body form-stack">
						<label class="field">
							<span class="field-label">{t('menu.category')}</span>
							<select
								class="input"
								value={selectedRow.categoryId ?? ''}
								onchange={(event) => selectedRow && updateCategory(selectedRow, event.currentTarget.value)}
							>
								<option value="">{t('menu.noCategory')}</option>
								{#each categories as category (category.id)}
									<option value={category.id}>{category.name}</option>
								{/each}
							</select>
							<span class="field-hint">{t('menu.categoryHelp')}</span>
						</label>
						<label class="field">
							<span class="field-label">{t('menu.href')}</span>
							<input
								class="input"
								type="text"
								dir="ltr"
								maxlength="255"
								value={selectedRow.href}
								oninput={(event) => selectedRow && updateHref(selectedRow, event.currentTarget.value)}
							/>
						</label>
					</div>
				</section>
			{/if}

			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{t('menu.preview_panel_title')}</h2>
						<p class="panel-desc">{t('menu.previewHelp')}</p>
					</div>
				</div>
				<div class="panel-body">
					<div class="site-preview">
						<div class="site-preview-nav" dir="rtl">
							{#each visibleItems as item (item.uid)}
								<span>{item.label} {#if item.groups.length}<em>⌄</em>{/if}</span>
							{:else}
								<span class="muted">{t('menu.previewEmpty')}</span>
							{/each}
						</div>
					</div>
				</div>
			</section>

			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{t('menu.inspector')} <span class="muted">({t('common.optional')})</span></h2>
						<p class="panel-desc">{t('menu.inspectorHelp')}</p>
					</div>
				</div>
				<div class="panel-body">
					{#if selectedItem}
						<div class="form-stack">
							<label class="field">
								<span class="field-label">{t('menu.promoTitle')}</span>
								<input
									class="input"
									type="text"
									maxlength="150"
									dir="auto"
									value={selectedItem.promo.title}
									oninput={(event) => updatePromo('title', event.currentTarget.value)}
								/>
							</label>
							<label class="field">
								<span class="field-label">{t('menu.promoText')}</span>
								<input
									class="input"
									type="text"
									maxlength="255"
									dir="auto"
									value={selectedItem.promo.text}
									oninput={(event) => updatePromo('text', event.currentTarget.value)}
								/>
							</label>
							<label class="field">
								<span class="field-label">{t('menu.promoCta')}</span>
								<input
									class="input"
									type="text"
									maxlength="100"
									dir="auto"
									value={selectedItem.promo.cta}
									oninput={(event) => updatePromo('cta', event.currentTarget.value)}
								/>
							</label>
							<label class="field">
								<span class="field-label">{t('menu.promoHref')}</span>
								<input
									class="input"
									type="text"
									maxlength="255"
									dir="ltr"
									value={selectedItem.promo.href}
									oninput={(event) => updatePromo('href', event.currentTarget.value)}
								/>
							</label>
						</div>
					{:else}
						<p class="muted">{t('menu.inspectorEmpty')}</p>
					{/if}
				</div>
			</section>
		</aside>
	</div>
{/if}

	<DragOverlay dropAnimation={null}>
		{#if activeRow}
			<div class="drag-ghost">
				<span class="kind kind-{activeRow.kind}">
					{activeRow.kind === 'item' ? t('menu.item') : activeRow.kind === 'group' ? t('menu.group') : t('menu.linkKind')}
				</span>
				<span class="drag-ghost-name" dir="auto">{activeRow.name || t('menu.untitled')}</span>
			</div>
		{/if}
	</DragOverlay>
</DragDropProvider>
