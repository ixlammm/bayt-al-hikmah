import { content, format } from '#lib/i18n';

export type Book = { title: string; image: string };

export type HeroBook = {
	id?: number;
	title: string;
	image: string | null;
	blur?: string | null;
	color?: string | null;
	rotation?: number | null;
	href?: string;
	shop?: string | null;
};

export type ListRow = {
	title: string;
	curator: string;
	curatorIcon: string;
	count: number;
	books: Book[];
};

export type HeroSlide = {
	theme: 'sage' | 'festive' | 'winter';
	eyebrow: string;
	title: string;
	subtitle: string;
	note?: string;
	cta: string;
	href?: string;
	books: HeroBook[];
};

export type SponsoredTitle = {
	title: string;
	heading: string;
	body: string;
	bg: string;
	image: string;
};

const palettes = [
	['e9ddcb', '5c4a33'],
	['d8c7ae', '4a3a28'],
	['f1e7d8', '6b563d'],
	['cbb79d', '3d3022'],
	['e3d4bf', '5c4a33'],
	['f5ede1', '7a6147']
] as const;

function cover(n: number, width = 300, height = 450) {
	const [bg, fg] = palettes[n % palettes.length];
	return `https://placehold.co/${width}x${height}/${bg}/${fg}?text=Book+${n}`;
}

function curatorIcon(n: number) {
	const [bg, fg] = palettes[n % palettes.length];
	return `https://placehold.co/48x48/${bg}/${fg}?text=S${(n % 9) + 1}`;
}

function makeBooks(start: number, count: number): Book[] {
	return Array.from({ length: count }, (_, i) => ({
		title: format(content.bookTitle, { n: start + i + 1 }),
		image: cover(start + i + 1)
	}));
}

export const featuredLists: ListRow[] = content.featuredLists.map((list, i) => ({
	...list,
	curatorIcon: curatorIcon(i),
	count: i === 0 ? 30 : 24,
	books: makeBooks(i * 3, 3)
}));

export const sponsoredTitles: SponsoredTitle[] = content.sponsoredTitles.map((item) => ({
	...item,
	bg: '#f3ece1',
	image: 'https://placehold.co/600x470/efe4d4/5c4a33?text=Sponsored'
}));

export const listRows: ListRow[] = content.rowTitles.map((title, i) => ({
	title,
	curator: content.storeNames[i % content.storeNames.length],
	curatorIcon: curatorIcon(i),
	count: 12 + i * 2,
	books: makeBooks(i * 12, 12)
}));

const heroThemes = ['sage', 'festive', 'winter'] as const;
const heroBooks = [0, 2, 9] as const;

export const heroSlides: HeroSlide[] = content.heroSlides.map((slide, i) => ({
	...slide,
	theme: heroThemes[i],
	books: listRows[heroBooks[i]].books.slice(0, 4)
}));
