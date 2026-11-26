export type Book = { title: string; image: string };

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
	books: Book[];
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
		title: `كتاب ${start + i + 1}`,
		image: cover(start + i + 1)
	}));
}

export const featuredLists: ListRow[] = [
	{
		title: 'الأكثر مبيعاً هذا الأسبوع',
		curator: 'فريق كتابك',
		curatorIcon: curatorIcon(0),
		count: 30,
		books: makeBooks(0, 3)
	},
	{
		title: 'إصدارات جديدة',
		curator: 'فريق كتابك',
		curatorIcon: curatorIcon(1),
		count: 24,
		books: makeBooks(3, 3)
	}
];

export const sponsoredTitles: SponsoredTitle[] = [
	{
		title: 'مساحة إعلانية',
		heading: 'أعلن عن متجرك أو إصدارك',
		body: 'مساحة إعلانية مخصّصة للمكتبات ودور النشر لعرض إصداراتها لطلاب العلم. استبدل النص والصورة بمحتوى حملتك عند النشر.',
		bg: '#f3ece1',
		image: 'https://placehold.co/600x470/efe4d4/5c4a33?text=Sponsored'
	},
	{
		title: 'مساحة إعلانية',
		heading: 'إصدار جديد لطلاب العلم',
		body: 'عرّف القرّاء بكتابك الجديد أو مجموعتك المحققة، وأضف شعارك ووصفاً قصيراً ورابطاً إلى صفحة الكتاب.',
		bg: '#f3ece1',
		image: 'https://placehold.co/600x470/efe4d4/5c4a33?text=Sponsored'
	}
];

const rowTitles = [
	'الأكثر مبيعاً هذا الأسبوع',
	'إصدارات جديدة',
	'مختارات طلاب العلم',
	'التفسير وعلوم القرآن',
	'الحديث وشروحه',
	'الفقه وأصوله',
	'العقيدة',
	'السيرة والتاريخ الإسلامي',
	'اللغة العربية والنحو',
	'المتون والشروح',
	'طبعات محققة',
	'الرقائق والآداب',
	'كتب الأطفال',
	'المناهج الدراسية',
	'علوم الحديث',
	'القراءات والتجويد',
	'الفتاوى والمجاميع',
	'الزهد والسلوك',
	'كتب الدعوة',
	'مختارات الكتبيين',
	'إصدارات دور النشر'
];

const storeNames = [
	'مكتبة الأفق',
	'دار المعرفة',
	'مكتبة النخبة',
	'دار القلم',
	'مكتبة البحر',
	'دار السرد',
	'مكتبة الياسمين',
	'دار البيان'
];

export const listRows: ListRow[] = rowTitles.map((title, i) => ({
	title,
	curator: storeNames[i % storeNames.length],
	curatorIcon: curatorIcon(i),
	count: 12 + i * 2,
	books: makeBooks(i * 12, 12)
}));

export const heroSlides: HeroSlide[] = [
	{
		theme: 'sage',
		eyebrow: 'لطلاب العلم',
		title: 'طلب العلم يبدأ بكتاب',
		subtitle: 'آلاف الكتب الإسلامية من المكتبات ودور النشر الموثوقة',
		note: 'توصيل لكل المدن',
		cta: 'تصفّح الكتب',
		books: listRows[0].books.slice(0, 4)
	},
	{
		theme: 'festive',
		eyebrow: 'للمكتبات والبائعين',
		title: 'افتح متجرك على كتابك',
		subtitle: 'اعرض كتبك لطلاب العلم وأدر مبيعاتك من لوحة واحدة',
		note: 'ابدأ البيع خلال دقائق',
		cta: 'ابدأ البيع',
		books: listRows[2].books.slice(0, 4)
	},
	{
		theme: 'winter',
		eyebrow: 'للطلاب والمشايخ',
		title: 'المتون والشروح',
		subtitle: 'طبعات محققة وشروح معتمدة في مختلف العلوم',
		cta: 'تصفّح المجموعة',
		books: listRows[9].books.slice(0, 4)
	}
];
