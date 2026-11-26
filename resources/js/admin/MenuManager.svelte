<script lang="ts">
	import { onMount } from 'svelte';
	import { SvGrid, renderSnippet, type GridColumns } from '@svgrid/grid';
	import { ApiError, apiGet, apiPut } from './api';
	import { t } from './i18n';

	let { dataUrl, saveUrl }: { dataUrl: string; saveUrl: string } = $props();

	type Promo = { title: string; text: string; cta: string; href: string };
	type LinkNode = { uid: string; label: string; href: string };
	type GroupNode = { uid: string; title: string; links: LinkNode[] };
	type ItemNode = {
		uid: string;
		label: string;
		href: string;
		visible: boolean;
		promo: Promo;
		groups: GroupNode[];
	};

	type Row = {
		id: string;
		uid: string;
		parentUid: string | null;
		kind: 'item' | 'group' | 'link';
		name: string;
		href: string;
		visible: boolean;
		itemUid: string;
	};

	type PayloadLink = { label: string; href: string | null };
	type PayloadGroup = { title: string | null; links: PayloadLink[] };
	type PayloadItem = {
		label: string;
		href: string | null;
		is_visible: boolean;
		promo_title: string | null;
		promo_text: string | null;
		promo_cta: string | null;
		promo_href: string | null;
		groups: PayloadGroup[];
	};

	type DataResponse = { items: PayloadItem[]; saved_at?: string };

	let sequence = 0;
	const uid = (prefix: string) => `${prefix}-${++sequence}`;

	const emptyPromo = (): Promo => ({ title: '', text: '', cta: '', href: '' });

	let items = $state<ItemNode[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let dirty = $state(false);
	let savedAt = $state<string | null>(null);
	let error = $state<string | null>(null);
	let selectedUid = $state<string | null>(null);
	let expanded = $state<Record<string, boolean>>({});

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
						visible: true,
						itemUid: item.uid
					});
				}
			}
		}

		return list;
	});

	const selectedItem = $derived.by<ItemNode | null>(() => {
		const row = rows.find((candidate) => candidate.uid === selectedUid);

		if (!row) {
			return null;
		}

		return items.find((item) => item.uid === row.itemUid) ?? null;
	});

	const visibleItems = $derived(items.filter((item) => item.visible));
	const gridHeight = $derived(Math.min(640, Math.max(240, rows.length * 42 + 48)));

	onMount(load);

	async function load(): Promise<void> {
		loading = true;
		error = null;

		try {
			const data = await apiGet<DataResponse>(dataUrl);
			items = fromPayload(data.items);
			expanded = expandAll(items);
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
					href: link.href ?? ''
				}))
			}))
		}));
	}

	function expandAll(list: ItemNode[]): Record<string, boolean> {
		const map: Record<string, boolean> = {};

		for (const item of list) {
			map[item.uid] = true;

			for (const group of item.groups) {
				map[group.uid] = true;
			}
		}

		return map;
	}

	function toPayload(): PayloadItem[] {
		return items.map((item) => ({
			label: item.label.trim(),
			href: item.href.trim() === '' ? null : item.href.trim(),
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
						href: link.href.trim() === '' ? null : link.href.trim()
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

			const link: LinkNode = { uid: uid('link'), label: t('menu.newLink'), href: '' };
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

	function moveRow(row: Row, direction: -1 | 1): void {
		const list: { uid: string }[] | undefined =
			row.kind === 'item'
				? items
				: row.kind === 'group'
					? findItem(row.itemUid)?.groups
					: findGroup(row.parentUid ?? '')?.links;

		if (!list) return;

		const index = list.findIndex((candidate) => candidate.uid === row.uid);
		const target = index + direction;

		if (index < 0 || target < 0 || target >= list.length) {
			return;
		}

		setTimeout(() => {
			const [moved] = list.splice(index, 1);
			list.splice(target, 0, moved);
			markDirty();
		}, 0);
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
			expanded = expandAll(items);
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
	onmove,
	ondelete
}: {
	row: Row;
	onadd: (row: Row) => void;
	onmove: (row: Row, direction: -1 | 1) => void;
	ondelete: (row: Row) => void;
})}
	<div class="grid-actions">
		{#if row.kind !== 'link'}
			<button
				type="button"
				title={row.kind === 'item' ? t('menu.addGroup') : t('menu.addLink')}
				onclick={() => onadd(row)}
			>
				+
			</button>
		{/if}
		<button type="button" title={t('common.moveUp')} onclick={() => onmove(row, -1)}>↑</button>
		<button type="button" title={t('common.moveDown')} onclick={() => onmove(row, 1)}>↓</button>
		<button type="button" class="danger" title={t('common.delete')} onclick={() => ondelete(row)}>✕</button>
	</div>
{/snippet}

{#if loading}
	<div class="manager-loading">{t('menu.loading')}</div>
{:else}
	{#if error}
		<div class="alert alert-error manager-error" role="alert">{error}</div>
	{/if}

	<div class="site-preview menu-preview">
		<div class="site-preview-nav" dir="rtl">
			{#each visibleItems as item (item.uid)}
				<span>{item.label} {#if item.groups.length}<em>⌄</em>{/if}</span>
			{:else}
				<span class="muted">{t('menu.previewEmpty')}</span>
			{/each}
		</div>
		<div class="site-preview-foot">{t('menu.previewHelp')}</div>
	</div>

	<div class="manager-toolbar">
		<button type="button" class="btn btn-primary" onclick={save} disabled={saving || !dirty}>
			{saving ? t('common.saving') : t('common.save')}
		</button>
		<button type="button" class="btn btn-secondary" onclick={addItem}>+ {t('menu.addItem')}</button>
		{#if dirty}
			<span class="manager-status">{t('common.unsaved')}</span>
		{:else if savedAt}
			<span class="manager-status">{t('common.saved')}</span>
		{/if}
		<button type="button" class="btn btn-ghost btn-sm" onclick={discard} disabled={saving || !dirty}>
			{t('common.discard')}
		</button>
	</div>

	<div class="menu-layout">
		<div class="grid-shell">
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
						width: 120,
						cell: (context) =>
							renderSnippet(ActionsCell, {
								row: context.row.original,
								onadd: addChild,
								onmove: moveRow,
								ondelete: deleteRow
							})
					}
				] satisfies GridColumns<Row>}
				getRowId={(row: Row) => row.id}
				treeData={{ parentField: 'parentUid', idField: 'id', column: 'name', indentPx: 22 }}
				{expanded}
				onExpandedChange={(map) => (expanded = map)}
				height={gridHeight}
				editable
				selectionMode="none"
				onCellValueChange={handleCellChange}
				onRowClick={(event) => selectRow(event.row)}
			/>
		</div>

		<aside class="manager-card inspector">
			<h2>{t('menu.inspector')} <span class="muted">({t('common.optional')})</span></h2>

			{#if selectedItem}
				<p class="muted">{t('menu.inspectorHelp')}</p>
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
			{:else}
				<p class="inspector-empty">{t('menu.inspectorEmpty')}</p>
			{/if}
		</aside>
	</div>
{/if}
