export type Promo = { title: string; text: string; cta: string; href: string };

export type LinkNode = { uid: string; label: string; href: string; categoryId: number | null };

export type GroupNode = { uid: string; title: string; links: LinkNode[] };

export type ItemNode = {
	uid: string;
	label: string;
	href: string;
	categoryId: number | null;
	visible: boolean;
	promo: Promo;
	groups: GroupNode[];
};

export type CategoryOption = { id: number; name: string; slug: string };

export type NodeKind = 'item' | 'group' | 'link';

export type PromoField = 'title' | 'text' | 'cta' | 'href';

export type NodeRef = { kind: NodeKind; uid: string };

export type DropSide = 'before' | 'after' | 'into';

/** The inline input currently open in the storefront editor. */
export type InlineEditing = {
	mode: 'rename' | 'create';
	kind: NodeKind;
	/** The node being renamed, or null while creating one. */
	uid: string | null;
	itemUid: string | null;
	groupUid: string | null;
	value: string;
};

/**
 * The editor state the nested storefront nodes read from context, so a node
 * does not need a dozen callbacks passed down from the manager.
 */
export type MenuEditor = {
	isOpen(itemUid: string): boolean;
	isSelected(kind: 'item' | 'link', uid: string): boolean;
	isRenaming(kind: NodeKind, uid: string): boolean;
	isCreatingGroup(itemUid: string): boolean;
	isCreatingLink(groupUid: string): boolean;
	dropSide(uid: string): DropSide | null;

	openItem(itemUid: string): void;
	selectItem(itemUid: string): void;
	selectLink(uid: string): void;
	toggleVisible(itemUid: string): void;
	beginRename(kind: NodeKind, uid: string): void;
	beginAddGroup(itemUid: string): void;
	beginAddLink(groupUid: string): void;
	removeItem(itemUid: string): void;
	removeGroup(groupUid: string): void;
	removeLink(uid: string): void;
	commitInline(value: string): void;
	cancelInline(): void;
};
