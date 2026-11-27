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

export type RowKind = 'item' | 'group' | 'link';

/** One line of the flat list the grid renders; nodes still live in the tree. */
export type Row = {
	id: string;
	uid: string;
	parentUid: string | null;
	kind: RowKind;
	name: string;
	href: string;
	categoryId: number | null;
	visible: boolean;
	itemUid: string;
};

export type DropSide = 'before' | 'after' | 'into';
