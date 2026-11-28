export type IndexRow = {
	id: string;
	uid: string;
	parentUid: string | null;
	title: string;
};

export type IndexDropSide = 'before' | 'after' | 'into';
