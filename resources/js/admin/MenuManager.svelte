<script lang="ts">
	import { onMount, setContext, tick } from 'svelte';
	import { DragDropProvider, DragOverlay } from '@dnd-kit/svelte';
	import { ApiError, apiGet, apiPut } from './api';
	import { t } from './i18n';
	import InlineInput from './InlineInput.svelte';
	import StorefrontGroup from './StorefrontGroup.svelte';
	import StorefrontItem from './StorefrontItem.svelte';
	import type {
		CategoryOption,
		DropSide,
		GroupNode,
		InlineEditing,
		ItemNode,
		LinkNode,
		MenuEditor,
		NodeRef,
		Promo
	} from './menu-types';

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

	type Selection = { kind: 'item' | 'link'; uid: string };

	type SelectedNode =
		| { kind: 'item'; item: ItemNode; group: null; link: null }
		| { kind: 'link'; item: ItemNode; group: GroupNode; link: LinkNode };

	type DropTarget = { kind: NodeRef['kind']; uid: string; side: DropSide };

	type SelectionPath = { item: number; group: number; link: number };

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
	let selection = $state<Selection | null>(null);
	let openUid = $state<string | null>(null);
	let inline = $state<InlineEditing | null>(null);
	let activeNode = $state<NodeRef | null>(null);
	let dropTarget = $state<DropTarget | null>(null);

	let menuLayout = $state<HTMLDivElement>();
	let promoTitleInput = $state<HTMLInputElement>();

	const visibleItems = $derived(items.filter((item) => item.visible));
	const openItem = $derived(openUid ? (findItem(openUid) ?? null) : null);
	const creatingItem = $derived(inline?.mode === 'create' && inline.kind === 'item');

	const selectedNode = $derived.by<SelectedNode | null>(() => {
		if (!selection) return null;

		if (selection.kind === 'item') {
			const item = findItem(selection.uid);

			return item ? { kind: 'item', item, group: null, link: null } : null;
		}

		const found = findLink(selection.uid);

		return found ? { kind: 'link', item: found.item, group: found.group, link: found.link } : null;
	});

	const selectedItem = $derived(selectedNode?.item ?? null);

	const selectedTarget = $derived.by(() => {
		const node = selectedNode;

		if (!node) return null;

		return node.kind === 'item'
			? { categoryId: node.item.categoryId, href: node.item.href, visible: node.item.visible }
			: { categoryId: node.link.categoryId, href: node.link.href, visible: null };
	});

	const editor: MenuEditor = {
		isOpen: (itemUid) => openUid === itemUid,
		isSelected: (kind, uid) => selection?.kind === kind && selection.uid === uid,
		isRenaming: (kind, uid) =>
			inline?.mode === 'rename' && inline.kind === kind && inline.uid === uid,
		isCreatingGroup: (itemUid) =>
			inline?.mode === 'create' && inline.kind === 'group' && inline.itemUid === itemUid,
		isCreatingLink: (groupUid) =>
			inline?.mode === 'create' && inline.kind === 'link' && inline.groupUid === groupUid,
		dropSide: (uid) => (dropTarget?.uid === uid ? dropTarget.side : null),
		openItem: toggleItemDropdown,
		selectItem: (itemUid) => (selection = { kind: 'item', uid: itemUid }),
		selectLink: (uid) => (selection = { kind: 'link', uid }),
		toggleVisible,
		beginRename,
		beginAddGroup,
		beginAddLink,
		removeItem,
		removeGroup,
		removeLink,
		commitInline,
		cancelInline
	};

	setContext<MenuEditor>('menu-editor', editor);

	onMount(() => {
		load();

		const closeOnOutside = (event: PointerEvent) => {
			if (!openUid) return;

			const target = event.target as Node | null;

			if (target && menuLayout?.contains(target)) return;

			openUid = null;
		};

		const closeOnEscape = (event: KeyboardEvent) => {
			if (event.key !== 'Escape') return;

			if (inline) {
				inline = null;
			} else {
				openUid = null;
			}
		};

		document.addEventListener('pointerdown', closeOnOutside);
		window.addEventListener('keydown', closeOnEscape);

		return () => {
			document.removeEventListener('pointerdown', closeOnOutside);
			window.removeEventListener('keydown', closeOnEscape);
		};
	});

	async function load(): Promise<void> {
		loading = true;
		error = null;

		try {
			const data = await apiGet<DataResponse>(dataUrl);
			items = fromPayload(data.items);
			categories = data.categories ?? [];
			selection = items[0] ? { kind: 'item', uid: items[0].uid } : null;
			openUid = null;
			inline = null;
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

			if (group) return group;
		}

		return undefined;
	}

	function findLink(linkUid: string): { item: ItemNode; group: GroupNode; link: LinkNode } | undefined {
		for (const item of items) {
			for (const group of item.groups) {
				const link = group.links.find((candidate) => candidate.uid === linkUid);

				if (link) return { item, group, link };
			}
		}

		return undefined;
	}

	function itemOfGroup(groupUid: string): ItemNode | undefined {
		return items.find((item) => item.groups.some((group) => group.uid === groupUid));
	}

	function groupOfLink(linkUid: string): GroupNode | undefined {
		return findLink(linkUid)?.group;
	}

	function itemOfLink(linkUid: string): ItemNode | undefined {
		return findLink(linkUid)?.item;
	}

	function nodeLabel(node: NodeRef): string {
		if (node.kind === 'item') return findItem(node.uid)?.label || t('menu.untitledItem');
		if (node.kind === 'group') return findGroup(node.uid)?.title || t('menu.untitledGroup');

		return findLink(node.uid)?.link.label || t('menu.newLinkPlaceholder');
	}

	/* What is open and selected in the editor. */

	function toggleItemDropdown(itemUid: string): void {
		selection = { kind: 'item', uid: itemUid };
		openUid = openUid === itemUid ? null : itemUid;
	}

	function beginAddItem(): void {
		openUid = null;
		inline = { mode: 'create', kind: 'item', uid: null, itemUid: null, groupUid: null, value: '' };
	}

	function beginAddGroup(itemUid: string): void {
		openUid = itemUid;
		selection = { kind: 'item', uid: itemUid };
		inline = { mode: 'create', kind: 'group', uid: null, itemUid, groupUid: null, value: '' };
	}

	function beginAddLink(groupUid: string): void {
		const item = itemOfGroup(groupUid);

		if (!item) return;

		openUid = item.uid;
		selection = { kind: 'item', uid: item.uid };
		inline = { mode: 'create', kind: 'link', uid: null, itemUid: item.uid, groupUid, value: '' };
	}

	function beginRename(kind: NodeRef['kind'], uid: string): void {
		if (kind === 'item') {
			const item = findItem(uid);

			if (!item) return;

			selection = { kind: 'item', uid };
			inline = {
				mode: 'rename',
				kind,
				uid,
				itemUid: uid,
				groupUid: null,
				value: item.label
			};

			return;
		}

		if (kind === 'group') {
			const group = findGroup(uid);

			if (!group) return;

			inline = {
				mode: 'rename',
				kind,
				uid,
				itemUid: itemOfGroup(uid)?.uid ?? null,
				groupUid: uid,
				value: group.title
			};

			return;
		}

		const found = findLink(uid);

		if (!found) return;

		selection = { kind: 'link', uid };
		openUid = found.item.uid;
		inline = {
			mode: 'rename',
			kind,
			uid,
			itemUid: found.item.uid,
			groupUid: found.group.uid,
			value: found.link.label
		};
	}

	function cancelInline(): void {
		inline = null;
	}

	function commitInline(value: string): void {
		const state = inline;

		if (!state) return;

		inline = null;

		if (state.mode === 'rename') {
			if (!state.uid) return;

			if (state.kind === 'item') {
				const item = findItem(state.uid);

				if (item) {
					item.label = value;
					markDirty();
				}
			} else if (state.kind === 'group') {
				const group = findGroup(state.uid);

				if (group) {
					group.title = value;
					markDirty();
				}
			} else {
				const found = findLink(state.uid);

				if (found) {
					found.link.label = value;
					markDirty();
				}
			}

			return;
		}

		if (state.kind === 'item') {
			if (value === '') return;

			const item: ItemNode = {
				uid: uid('item'),
				label: value,
				href: '',
				categoryId: null,
				visible: true,
				promo: emptyPromo(),
				groups: []
			};

			items.push(item);
			selection = { kind: 'item', uid: item.uid };
			openUid = item.uid;
			markDirty();

			return;
		}

		if (state.kind === 'group') {
			const item = findItem(state.itemUid ?? '');

			if (!item) return;

			item.groups.push({ uid: uid('group'), title: value, links: [] });
			openUid = item.uid;
			markDirty();

			return;
		}

		const group = findGroup(state.groupUid ?? '');

		if (!group) return;

		const link: LinkNode = { uid: uid('link'), label: value, href: '', categoryId: null };
		group.links.push(link);
		selection = { kind: 'link', uid: link.uid };
		markDirty();
	}

	function toggleVisible(itemUid: string): void {
		const item = findItem(itemUid);

		if (!item) return;

		item.visible = !item.visible;
		markDirty();
	}

	/* Deleting nodes. */

	function removeItem(itemUid: string): void {
		const item = findItem(itemUid);

		if (!item) return;

		const name = item.label.trim() || t('menu.untitledItem');

		if (!window.confirm(t('menu.deleteItem', { name }))) return;

		const selectionInside =
			selection !== null &&
			(selection.kind === 'item' ? selection.uid === itemUid : itemOfLink(selection.uid)?.uid === itemUid);

		if (inline?.itemUid === itemUid) inline = null;
		if (openUid === itemUid) openUid = null;

		items = items.filter((candidate) => candidate.uid !== itemUid);

		if (selectionInside) {
			selection = items[0] ? { kind: 'item', uid: items[0].uid } : null;
		}

		markDirty();
	}

	function removeGroup(groupUid: string): void {
		const group = findGroup(groupUid);
		const item = itemOfGroup(groupUid);

		if (!group || !item) return;

		const name = group.title.trim() || t('menu.untitledGroup');

		if (!window.confirm(t('menu.deleteGroup', { name }))) return;

		const selectionInside = selection?.kind === 'link' && groupOfLink(selection.uid)?.uid === groupUid;

		if (inline?.groupUid === groupUid) inline = null;

		item.groups = item.groups.filter((candidate) => candidate.uid !== groupUid);

		if (selectionInside) selection = { kind: 'item', uid: item.uid };

		markDirty();
	}

	function removeLink(linkUid: string): void {
		const found = findLink(linkUid);

		if (!found) return;

		const name = found.link.label.trim() || t('menu.newLinkPlaceholder');

		if (!window.confirm(t('menu.deleteLink', { name }))) return;

		if (inline?.uid === linkUid) inline = null;

		found.group.links = found.group.links.filter((candidate) => candidate.uid !== linkUid);

		if (selection?.kind === 'link' && selection.uid === linkUid) {
			selection = { kind: 'item', uid: found.item.uid };
		}

		markDirty();
	}

	/* Drag and drop reordering. */

	function handleDragStart(event: {
		operation: { source: { data?: { node?: NodeRef } } | null };
	}): void {
		const node = event.operation.source?.data?.node;

		if (!node) return;

		activeNode = node;
		error = null;

		if (node.kind === 'item') {
			selection = { kind: 'item', uid: node.uid };
		} else if (node.kind === 'link') {
			selection = { kind: 'link', uid: node.uid };
		} else {
			const item = itemOfGroup(node.uid);

			if (item) {
				selection = { kind: 'item', uid: item.uid };
				openUid = item.uid;
			}
		}
	}

	function resolveSide(
		source: NodeRef,
		target: NodeRef,
		element: HTMLElement,
		point: { x: number; y: number }
	): DropSide | null {
		if (source.uid === target.uid) return null;

		if (source.kind === 'item') {
			if (target.kind !== 'item') return null;

			const rect = element.getBoundingClientRect();

			// The bar runs right to left, so the right half is "before".
			return point.x >= rect.left + rect.width / 2 ? 'before' : 'after';
		}

		if (source.kind === 'group') {
			if (target.kind === 'group' && target.uid === source.uid) return null;
			if (target.kind === 'link' && groupOfLink(target.uid)?.uid === source.uid) return null;
			if (target.kind === 'item' || target.kind === 'link') return 'into';
		}

		if (source.kind === 'link' && target.kind === 'item') return 'into';

		const rect = element.getBoundingClientRect();
		const ratio = (point.y - rect.top) / Math.max(1, rect.height);

		return ratio < 0.5 ? 'before' : 'after';
	}

	function handleDragMove(event: {
		to?: { x: number; y: number };
		operation: {
			target: { element?: Element; data?: { node?: NodeRef } } | null;
		};
	}): void {
		const source = activeNode;
		const target = event.operation.target;
		const targetNode = target?.data?.node;
		const element = target?.element as HTMLElement | undefined;

		if (!source || !targetNode || !element) {
			dropTarget = null;

			return;
		}

		const side = resolveSide(source, targetNode, element, event.to ?? { x: 0, y: 0 });

		dropTarget = side ? { kind: targetNode.kind, uid: targetNode.uid, side } : null;
	}

	function handleDragEnd(event: { canceled: boolean }): void {
		const source = activeNode;
		const target = dropTarget;

		activeNode = null;
		dropTarget = null;

		if (!source || !target || event.canceled) return;

		moveNode(source, { kind: target.kind, uid: target.uid }, target.side);
	}

	function takeNode(node: NodeRef): ItemNode | GroupNode | LinkNode | null {
		if (node.kind === 'item') {
			const index = items.findIndex((item) => item.uid === node.uid);

			return index < 0 ? null : items.splice(index, 1)[0];
		}

		if (node.kind === 'group') {
			const item = itemOfGroup(node.uid);
			const index = item ? item.groups.findIndex((group) => group.uid === node.uid) : -1;

			return item && index >= 0 ? item.groups.splice(index, 1)[0] : null;
		}

		const group = groupOfLink(node.uid);
		const index = group ? group.links.findIndex((link) => link.uid === node.uid) : -1;

		return group && index >= 0 ? group.links.splice(index, 1)[0] : null;
	}

	function lastGroupOf(itemUid: string): GroupNode | undefined {
		const item = findItem(itemUid);

		if (!item) return undefined;

		let group = item.groups[item.groups.length - 1];

		if (!group) {
			group = { uid: uid('group'), title: '', links: [] };
			item.groups.push(group);
		}

		return group;
	}

	function moveNode(source: NodeRef, target: NodeRef, side: DropSide): void {
		const node = takeNode(source);

		if (!node) return;

		if (source.kind === 'item') {
			const index = items.findIndex((item) => item.uid === target.uid);

			if (index < 0) {
				items.push(node as ItemNode);
			} else {
				items.splice(side === 'before' ? index : index + 1, 0, node as ItemNode);
			}
		} else if (source.kind === 'group') {
			const host =
				target.kind === 'item'
					? findItem(target.uid)
					: target.kind === 'group'
						? itemOfGroup(target.uid)
						: itemOfLink(target.uid);

			if (!host) return;

			const targetGroup = target.kind === 'group' ? findGroup(target.uid) : undefined;

			if (targetGroup && side !== 'into') {
				const index = host.groups.findIndex((candidate) => candidate.uid === targetGroup.uid);

				if (index >= 0) {
					host.groups.splice(side === 'before' ? index : index + 1, 0, node as GroupNode);
				} else {
					host.groups.push(node as GroupNode);
				}
			} else {
				host.groups.push(node as GroupNode);
			}
		} else {
			const host =
				target.kind === 'group'
					? findGroup(target.uid)
					: target.kind === 'link'
						? groupOfLink(target.uid)
						: lastGroupOf(target.uid);

			if (!host) return;

			if (target.kind === 'link' && side !== 'into') {
				const index = host.links.findIndex((candidate) => candidate.uid === target.uid);

				if (index >= 0) {
					host.links.splice(side === 'before' ? index : index + 1, 0, node as LinkNode);
				} else {
					host.links.push(node as LinkNode);
				}
			} else {
				host.links.push(node as LinkNode);
			}
		}

		markDirty();

		if (source.kind === 'item') {
			selection = { kind: 'item', uid: source.uid };
		} else if (source.kind === 'link') {
			selection = { kind: 'link', uid: source.uid };

			const item = itemOfLink(source.uid);

			if (item) openUid = item.uid;
		} else {
			const item = itemOfGroup(source.uid);

			if (item) {
				selection = { kind: 'item', uid: item.uid };
				openUid = item.uid;
			}
		}
	}

	/* The inspector. */

	function updateCategory(value: string): void {
		if (!selectedNode) return;

		const categoryId = value === '' ? null : Number(value);

		if (selectedNode.kind === 'item') {
			selectedNode.item.categoryId = categoryId;
		} else {
			selectedNode.link.categoryId = categoryId;
		}

		markDirty();
	}

	function updateHref(value: string): void {
		if (!selectedNode) return;

		if (selectedNode.kind === 'item') {
			selectedNode.item.href = value;
		} else {
			selectedNode.link.href = value;
		}

		markDirty();
	}

	function updatePromo(field: keyof Promo, value: string): void {
		if (!selectedItem) return;

		selectedItem.promo[field] = value;
		markDirty();
	}

	async function editPromo(itemUid: string): Promise<void> {
		selection = { kind: 'item', uid: itemUid };

		await tick();

		promoTitleInput?.focus();
		promoTitleInput?.scrollIntoView({ block: 'nearest' });
	}

	/* Saving. */

	function selectionPath(): SelectionPath | null {
		if (!selection) return null;

		const itemIndex = items.findIndex((item) => item.uid === selection.uid);

		if (itemIndex >= 0) return { item: itemIndex, group: -1, link: -1 };

		for (let item = 0; item < items.length; item++) {
			for (let group = 0; group < items[item].groups.length; group++) {
				const link = items[item].groups[group].links.findIndex(
					(candidate) => candidate.uid === selection.uid
				);

				if (link >= 0) return { item, group, link };
			}
		}

		return null;
	}

	function resolveSelection(path: SelectionPath | null): Selection | null {
		if (!path) return null;

		const item = items[path.item];

		if (!item) return null;
		if (path.group < 0) return { kind: 'item', uid: item.uid };

		const group = item.groups[path.group];

		if (!group) return { kind: 'item', uid: item.uid };

		const link = group.links[path.link];

		return link ? { kind: 'link', uid: link.uid } : { kind: 'item', uid: item.uid };
	}

	async function save(): Promise<void> {
		if (saving) return;

		const unnamed = items.find((item) => item.label.trim() === '');

		if (unnamed) {
			error = t('menu.labelRequired');
			selection = { kind: 'item', uid: unnamed.uid };
			openUid = unnamed.uid;

			return;
		}

		const path = selectionPath();
		const openIndex = items.findIndex((item) => item.uid === openUid);

		saving = true;
		error = null;

		try {
			const data = await apiPut<DataResponse>(saveUrl, { items: toPayload() });
			items = fromPayload(data.items);
			categories = data.categories ?? categories;
			selection = resolveSelection(path) ?? (items[0] ? { kind: 'item', uid: items[0].uid } : null);
			openUid = openIndex >= 0 ? (items[openIndex]?.uid ?? null) : null;
			inline = null;
			dirty = false;
			savedAt = data.saved_at ?? new Date().toISOString();
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('menu.saveFailed');
		} finally {
			saving = false;
		}
	}

	function discard(): void {
		if (dirty && !window.confirm(t('common.discard') + '?')) return;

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

<DragDropProvider onDragStart={handleDragStart} onDragMove={handleDragMove} onDragEnd={handleDragEnd}>
	{#if loading}
		<div class="manager-loading">{t('menu.loading')}</div>
	{:else}
		{#if error}
			<div class="alert alert-error manager-error" role="alert">{error}</div>
		{/if}

		<div class="menu-layout" bind:this={menuLayout}>
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{t('menu.editorTitle')}</h2>
						<p class="panel-desc">{t('menu.editorDesc')}</p>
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
						<button type="button" class="btn btn-ghost btn-sm" onclick={discard} disabled={saving || !dirty}>
							{t('common.discard')}
						</button>
					</div>
				</div>

				<div class="panel-body">
					<div class="sf-frame" dir="rtl" aria-label={t('menu.previewTitle')}>
						<div class="sf-chrome" aria-hidden="true">
							<span class="sf-brand">{t('menu.previewBrand')}</span>
							<span class="sf-search">
								<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
									<circle cx="7" cy="7" r="4.2" />
									<path d="m10.2 10.2 3 3" />
								</svg>
								<span>{t('menu.previewSearch')}</span>
							</span>
							<span class="sf-chrome-end">
								<span class="sf-chrome-cart">
									<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4">
										<path d="M1.5 2h1.7l1.6 8.3h7.4l1.6-6H4.1" />
										<circle cx="6.2" cy="13" r="1" />
										<circle cx="11.6" cy="13" r="1" />
									</svg>
									{t('menu.previewCart')}
								</span>
							</span>
						</div>

						<div class="sf-nav">
							<div class="sf-nav-items">
								{#each items as item (item.uid)}
									<StorefrontItem {item} />
								{/each}
							</div>

							{#if creatingItem}
								<div class="sf-add-slot">
									<InlineInput
										placeholder={t('menu.newItemPlaceholder')}
										ariaLabel={t('menu.newItemPlaceholder')}
										onCommit={commitInline}
										onCancel={cancelInline}
									/>
								</div>
							{:else}
								<button type="button" class="sf-add-item" onclick={beginAddItem}>
									<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
										<path d="M8 3v10M3 8h10" />
									</svg>
									<span>{t('menu.addItem')}</span>
								</button>
							{/if}
						</div>

						{#if items.length === 0 && !creatingItem}
							<div class="sf-empty">
								<p>{t('menu.emptyBar')}</p>
								<button type="button" class="sf-empty-add" onclick={beginAddItem}>
									<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
										<path d="M8 3v10M3 8h10" />
									</svg>
									{t('menu.addFirstItem')}
								</button>
							</div>
						{/if}

						{#if openItem}
							<div class="sf-dropdown" role="region" aria-label={openItem.label}>
								<div class="sf-dropdown-inner">
									<div class="sf-groups">
										{#each openItem.groups as group (group.uid)}
											<StorefrontGroup {group} />
										{/each}

										{#if editor.isCreatingGroup(openItem.uid)}
											<div class="sf-group is-draft">
												<div class="sf-group-head">
													<InlineInput
														placeholder={t('menu.groupTitlePlaceholder')}
														ariaLabel={t('menu.groupTitlePlaceholder')}
														allowEmpty
														onCommit={commitInline}
														onCancel={cancelInline}
													/>
												</div>
											</div>
										{:else}
											{#if openItem.groups.length === 0}
												<p class="sf-dropdown-empty">{t('menu.emptyDropdown')}</p>
											{/if}

											<button type="button" class="sf-add-group" onclick={() => beginAddGroup(openItem.uid)}>
												<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
													<path d="M8 3v10M3 8h10" />
												</svg>
												{t('menu.addGroup')}
											</button>
										{/if}
									</div>

									{#if openItem.promo.title || openItem.promo.cta}
										<button
											type="button"
											class="sf-promo"
											title={t('menu.promoEdit')}
											onclick={() => editPromo(openItem.uid)}
										>
											<span class="sf-promo-body">
												{#if openItem.promo.title}
													<span class="sf-promo-title">{openItem.promo.title}</span>
												{/if}
												{#if openItem.promo.text}
													<span class="sf-promo-text">{openItem.promo.text}</span>
												{/if}
											</span>
											{#if openItem.promo.cta}
												<span class="sf-promo-cta">{openItem.promo.cta}</span>
											{/if}
										</button>
									{:else}
										<button
											type="button"
											class="sf-promo is-empty"
											onclick={() => editPromo(openItem.uid)}
										>
											<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
												<path d="M8 3v10M3 8h10" />
											</svg>
											<span>{t('menu.promoEmpty')}</span>
										</button>
									{/if}
								</div>
							</div>
						{/if}
					</div>
				</div>

				<div class="panel-foot">
					<span>{t('menu.foot_meta', { visible: visibleItems.length, count: items.length })}</span>
					<span>{t('menu.foot_note')}</span>
				</div>
			</section>

			<aside class="menu-rail">
				<section class="panel">
					<div class="panel-head has-border">
						<div>
							<h2 class="panel-title">
								{selectedNode?.kind === 'link' ? t('menu.selectedLink') : t('menu.selectedItem')}
							</h2>
							<p class="panel-desc">{t('menu.linkTargetHelp')}</p>
						</div>
					</div>
					<div class="panel-body">
						{#if selectedNode && selectedTarget}
							<div class="form-stack">
								<p class="sf-selected-name" dir="auto">
									{selectedNode.kind === 'item' ? selectedNode.item.label : selectedNode.link.label}
								</p>

								<label class="field">
									<span class="field-label">{t('menu.category')}</span>
									<select
										class="input"
										aria-label={t('menu.category')}
										value={selectedTarget.categoryId ?? ''}
										onchange={(event) => updateCategory(event.currentTarget.value)}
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
										aria-label={t('menu.href')}
										value={selectedTarget.href}
										oninput={(event) => updateHref(event.currentTarget.value)}
									/>
								</label>

								{#if selectedTarget.visible !== null}
									<label class="sf-toggle">
										<input
											type="checkbox"
											aria-label={t('menu.showOnSite')}
											checked={selectedTarget.visible}
											onchange={() => selectedNode.kind === 'item' && toggleVisible(selectedNode.item.uid)}
										/>
										<span>{t('menu.showOnSite')}</span>
									</label>
								{/if}
							</div>
						{:else}
							<p class="muted">{t('menu.selectHint')}</p>
						{/if}
					</div>
				</section>

				<section class="panel">
					<div class="panel-head has-border">
						<div>
							<h2 class="panel-title">
								{t('menu.inspector')} <span class="muted">({t('common.optional')})</span>
							</h2>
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
										aria-label={t('menu.promoTitle')}
										bind:this={promoTitleInput}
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
										aria-label={t('menu.promoText')}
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
										aria-label={t('menu.promoCta')}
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
										aria-label={t('menu.promoHref')}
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
		{#if activeNode}
			<div class="sf-drag-ghost">
				<span class="sf-drag-kind">
					{activeNode.kind === 'item'
						? t('menu.item')
						: activeNode.kind === 'group'
							? t('menu.group')
							: t('menu.linkKind')}
				</span>
				<span class="sf-drag-label" dir="auto">{nodeLabel(activeNode)}</span>
			</div>
		{/if}
	</DragOverlay>
</DragDropProvider>
