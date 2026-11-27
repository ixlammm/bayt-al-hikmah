import type { NavItem } from '#lib/types/site';

/**
 * Arabic UI copy. Every user-facing string lives here (or in `content` below),
 * never in components, so another locale can be added without touching markup.
 */
export const ui = {
	brand: 'كتابك',
	header: {
		nav: 'أعلى الصفحة',
		browseStores: 'عرض المكاتب',
		signIn: 'تسجيل الدخول',
		languageRegion: 'اللغة والمنطقة',
		cart: 'السلة'
	},
	search: {
		submit: 'بحث',
		placeholder: 'ابحث بالعنوان أو المؤلف أو الموضوع',
		label: 'ابحث عن كتاب إسلامي'
	},
	hero: {
		carousel: 'عروض مميزة',
		bookCoverAlt: 'غلاف كتاب {title}',
		goToSlide: 'انتقل إلى الشريحة {index}',
		pause: 'إيقاف العرض مؤقتاً',
		play: 'تشغيل العرض'
	},
	list: {
		linkToList: 'رابط إلى {title}',
		linkToCurator: 'رابط إلى {curator}',
		curatedBy: 'قائمة من {curator}',
		viewAll: 'عرض الكل ({count})',
		linkToAll: 'رابط إلى كل منتجات {title}',
		linkToBook: 'رابط إلى {title}',
		bookCoverAlt: 'غلاف كتاب {title}',
		previous: 'السابق',
		next: 'التالي'
	},
	sponsored: {
		badge: 'إعلان مدفوع',
		tooltip: 'هذه مساحة إعلانية مدفوعة. تساعد الإعلانات على تشغيل المتجر ودعم المكتبات المستقلة.',
		learnMore: 'اعرف المزيد'
	},
	seller: {
		eyebrow: 'للمكتبات ودور النشر والبائعين',
		title: 'افتح متجرك على كتابك',
		body: 'اعرض كتبك الإسلامية لطلاب العلم، وأدر المخزون والطلبات من لوحة واحدة.',
		cta: 'ابدأ البيع'
	},
	mobileMenu: {
		open: 'فتح القائمة',
		title: 'القائمة',
		close: 'إغلاق القائمة',
		nav: 'قائمة الجوال',
		discover: 'اكتشف مكتبات ودور نشر مستقلة',
		or: 'أو',
		createAccount: 'إنشاء حساب',
		support: 'مركز الدعم'
	},
	navMenu: {
		label: 'القائمة الرئيسية'
	},
	cookie: {
		message:
			'يستخدم هذا الموقع تقنيات مثل ملفات تعريف الارتباط لتشغيل الوظائف الأساسية، وكذلك للتحليلات والتخصيص والإعلانات الموجّهة. لمعرفة المزيد، راجع: <a href="#" class="text-white underline">سياسة الخصوصية</a>',
		reject: 'أرفض',
		acceptAll: 'أوافق على الكل',
		close: 'إغلاق'
	},
	mission: {
		triggerLabel: 'تعرّف على رسالتنا',
		trigger: 'كتب إسلامية من المكتبات ودور النشر المستقلة.',
		triggerCta: 'اكتشف كيف',
		close: 'إغلاق',
		logoAlt: 'شعار',
		title: 'رسالتنا: كتب إسلامية تصل إلى طلاب العلم',
		body: 'نجمع طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين. يتيح كتابك للبائعين فتح متاجرهم وعرض كتبهم، ويمنح القرّاء طريقة بسيطة لاكتشاف الكتب الإسلامية وشرائها مباشرة من أصحابها.',
		badgeAlt: 'شارة',
		learnMore: 'اعرف المزيد'
	},
	footer: {
		appPrompt: 'اقرأ كتبك الإسلامية في أي وقت وأي مكان عبر تطبيقات كتابك لنظامي iOS وAndroid.',
		appStore: 'متجر التطبيقات',
		playStore: 'متجر بلاي',
		newsletterTitle: 'احصل على ترشيحات الكتب الإسلامية في بريدك!',
		subscribe: 'اشترك',
		newsletterNote:
			'بالاشتراك في العروض والتحديثات البريدية، فإنك توافق على سياسة الخصوصية وشروط الاستخدام.',
		followUs: 'تابعنا',
		reviewsLabel: 'تقييمات القرّاء',
		reviewsTitle: 'تقييمات القرّاء',
		starsLabel: '4.8 من 5 نجوم',
		rating: 'التقييم 4.8',
		reviewCount: '128 مراجعة',
		badgeAlt: 'شارة',
		logoAlt: 'شعار',
		paymentsTitle: 'طرق الدفع المقبولة',
		paymentCardAlt: 'بطاقة دفع',
		paymentsAlt: 'مدفوعات',
		copyright: '© {year} {brand}. جميع الحقوق محفوظة',
		privacyOptions: 'خيارات الخصوصية',
		languageRegion: 'اللغة والمنطقة'
	},
	base: {
		addToCart: 'أضف إلى السلة',
		preOrder: 'اطلب مسبقاً',
		backorder: 'طلب مسبق',
		viewAll: 'عرض الكل ({count})',
		curatedBy: 'قائمة من {curator}',
		previous: 'السابق',
		next: 'التالي',
		coverAlt: 'غلاف كتاب {title}',
		sponsored: 'قائمة مدفوعة',
		sponsoredTitle: 'إعلان مدفوع',
		sponsoredTooltip:
			'يمنح كتابك أكثر من 80% من أرباحه للمكتبات المستقلة. ولتمويل رسالتنا نعرض إعلانات في أنحاء الموقع.',
		readMore: 'اقرأ المزيد',
		readLess: 'اقرأ أقل',
		format: 'التنسيق',
		filters: 'تصفية النتائج',
		clear: 'مسح',
		apply: 'تطبيق',
		productDetails: 'تفاصيل الكتاب',
		description: 'الوصف',
		shelves: 'الرفوف',
		freeShipping: 'شحن مجاني',
		secureCheckout: 'دفع آمن ومضمون',
		returns: 'إرجاع خلال 30 يوماً',
		giftWrap: 'إضافة تغليف هدية',
		addToWishlist: 'أضف إلى قائمة الرغبات',
		becomeAffiliate: 'انضم إلى برنامج التسويق',
		pagination: {
			label: 'صفحات النتائج',
			previous: 'السابق',
			next: 'التالي'
		},
		auth: {
			showPassword: 'إظهار كلمة المرور',
			hidePassword: 'إخفاء كلمة المرور',
			email: 'البريد الإلكتروني',
			password: 'كلمة المرور',
			passwordConfirmation: 'تأكيد كلمة المرور',
			required: 'مطلوب'
		}
	},
	page: {
		title: 'كتابك: كتب إسلامية من المكتبات ودور النشر لطلاب العلم',
		description:
			'تصفّح كتب التفسير والحديث والفقه والعقيدة واللغة العربية من مكتبات ودور نشر مستقلة، أو افتح متجرك وابدأ البيع على كتابك.',
		loadMore: 'عرض المزيد',
		heading: 'كتابك: منصة كتب إسلامية لطلاب العلم.',
		intro:
			'يجمع كتابك طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين. تصفّح كتب <a class="underline" href="#">التفسير</a>، <a class="underline" href="#">الحديث</a>، <a class="underline" href="#">الفقه</a>، <a class="underline" href="#">العقيدة</a>، <a class="underline" href="#">اللغة العربية</a>، <a class="underline" href="#">السيرة والتاريخ</a>، <a class="underline" href="#">المتون والشروح</a> وغيرها، واكتشف قوائم مختارة تناسب مستواك في الطلب.',
		seller:
			'هل تدير مكتبة أو دار نشر أو تبيع كتباً مستقلة؟ <a class="underline" href="#">افتح متجرك على كتابك</a>، واعرض كتبك لجمهور من طلاب العلم، وأدر مخزونك وطلباتك وشحنك من لوحة واحدة. ابدأ البيع اليوم وانضم إلى شبكة البائعين.',
		apps: 'اقرأ كتبك الإسلامية في أي وقت وأي مكان عبر تطبيقات كتابك لنظامي iOS وAndroid.'
	}
};

/** Catalogue, navigation and marketing content, kept out of the components too. */
export const content = {
	bookTitle: 'كتاب {n}',
	featuredLists: [
		{ title: 'الأكثر مبيعاً هذا الأسبوع', curator: 'فريق كتابك' },
		{ title: 'إصدارات جديدة', curator: 'فريق كتابك' }
	],
	sponsoredTitles: [
		{
			title: 'مساحة إعلانية',
			heading: 'أعلن عن متجرك أو إصدارك',
			body: 'مساحة إعلانية مخصّصة للمكتبات ودور النشر لعرض إصداراتها لطلاب العلم. استبدل النص والصورة بمحتوى حملتك عند النشر.'
		},
		{
			title: 'مساحة إعلانية',
			heading: 'إصدار جديد لطلاب العلم',
			body: 'عرّف القرّاء بكتابك الجديد أو مجموعتك المحققة، وأضف شعارك ووصفاً قصيراً ورابطاً إلى صفحة الكتاب.'
		}
	],
	rowTitles: [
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
	],
	storeNames: [
		'مكتبة الأفق',
		'دار المعرفة',
		'مكتبة النخبة',
		'دار القلم',
		'مكتبة البحر',
		'دار السرد',
		'مكتبة الياسمين',
		'دار البيان'
	],
	heroSlides: [
		{
			eyebrow: 'لطلاب العلم',
			title: 'طلب العلم يبدأ بكتاب',
			subtitle: 'آلاف الكتب الإسلامية من المكتبات ودور النشر الموثوقة',
			note: 'توصيل لكل المدن',
			cta: 'تصفّح الكتب'
		},
		{
			eyebrow: 'للمكتبات والبائعين',
			title: 'افتح متجرك على كتابك',
			subtitle: 'اعرض كتبك لطلاب العلم وأدر مبيعاتك من لوحة واحدة',
			note: 'ابدأ البيع خلال دقائق',
			cta: 'ابدأ البيع'
		},
		{
			eyebrow: 'للطلاب والمشايخ',
			title: 'المتون والشروح',
			subtitle: 'طبعات محققة وشروح معتمدة في مختلف العلوم',
			note: undefined,
			cta: 'تصفّح المجموعة'
		}
	],
	nav: [
		{
			label: 'القرآن وعلومه',
			href: '#',
			groups: [
				{
					title: 'التفسير',
					links: [
						{ label: 'التفسير الكامل', href: '#' },
						{ label: 'تفسير آيات الأحكام', href: '#' },
						{ label: 'التفسير الموضوعي', href: '#' },
						{ label: 'التفاسير الميسرة', href: '#' },
						{ label: 'أصول التفسير', href: '#' }
					]
				},
				{
					title: 'علوم القرآن',
					links: [
						{ label: 'علوم القرآن', href: '#' },
						{ label: 'أسباب النزول', href: '#' },
						{ label: 'الناسخ والمنسوخ', href: '#' },
						{ label: 'إعجاز القرآن', href: '#' },
						{ label: 'رسم المصحف', href: '#' }
					]
				},
				{
					title: 'المصاحف والتلاوة',
					links: [
						{ label: 'المصاحف', href: '#' },
						{ label: 'القراءات', href: '#' },
						{ label: 'التجويد', href: '#' },
						{ label: 'أحكام التلاوة', href: '#' }
					]
				}
			],
			promo: {
				title: 'المصحف الشريف',
				text: 'نسخ معتمدة بخط واضح وأحكام تجويد.',
				cta: 'تصفّح المصاحف',
				href: '#'
			}
		},
		{
			label: 'الحديث وعلومه',
			href: '#',
			groups: [
				{
					title: 'المصادر',
					links: [
						{ label: 'الصحيحان', href: '#' },
						{ label: 'السنن', href: '#' },
						{ label: 'المسانيد', href: '#' },
						{ label: 'الموطآت', href: '#' }
					]
				},
				{
					title: 'الشروح',
					links: [
						{ label: 'شروح الصحيحين', href: '#' },
						{ label: 'شروح السنن', href: '#' },
						{ label: 'الأربعونيات', href: '#' }
					]
				},
				{
					title: 'علوم الحديث',
					links: [
						{ label: 'مصطلح الحديث', href: '#' },
						{ label: 'الجرح والتعديل', href: '#' },
						{ label: 'تخريج الحديث', href: '#' }
					]
				}
			]
		},
		{
			label: 'الفقه وأصوله',
			href: '#',
			groups: [
				{
					title: 'المذاهب',
					links: [
						{ label: 'الفقه الحنفي', href: '#' },
						{ label: 'الفقه المالكي', href: '#' },
						{ label: 'الفقه الشافعي', href: '#' },
						{ label: 'الفقه الحنبلي', href: '#' }
					]
				},
				{
					title: 'الأصول والقواعد',
					links: [
						{ label: 'أصول الفقه', href: '#' },
						{ label: 'القواعد الفقهية', href: '#' },
						{ label: 'مقاصد الشريعة', href: '#' }
					]
				},
				{
					title: 'الأبواب والفروع',
					links: [
						{ label: 'العبادات', href: '#' },
						{ label: 'المعاملات', href: '#' },
						{ label: 'فقه الأسرة', href: '#' },
						{ label: 'الفتاوى', href: '#' }
					]
				}
			]
		},
		{
			label: 'العقيدة',
			href: '#',
			groups: [
				{
					links: [
						{ label: 'التوحيد', href: '#' },
						{ label: 'أسماء الله وصفاته', href: '#' },
						{ label: 'الفرق والملل', href: '#' },
						{ label: 'العقيدة السلفية', href: '#' },
						{ label: 'الردود والمناظرات', href: '#' }
					]
				}
			]
		},
		{
			label: 'اللغة العربية',
			href: '#',
			groups: [
				{
					links: [
						{ label: 'النحو', href: '#' },
						{ label: 'الصرف', href: '#' },
						{ label: 'البلاغة', href: '#' },
						{ label: 'الإعراب', href: '#' },
						{ label: 'المعاجم', href: '#' },
						{ label: 'الأدب العربي', href: '#' }
					]
				}
			]
		},
		{
			label: 'السيرة والتاريخ',
			href: '#',
			groups: [
				{
					links: [
						{ label: 'السيرة النبوية', href: '#' },
						{ label: 'الصحابة والتابعون', href: '#' },
						{ label: 'الخلافة والتاريخ', href: '#' },
						{ label: 'تاريخ الأندلس', href: '#' },
						{ label: 'تراجم العلماء', href: '#' }
					]
				}
			]
		},
		{
			label: 'المتون والشروح',
			href: '#',
			groups: [
				{
					links: [
						{ label: 'متون الحديث', href: '#' },
						{ label: 'متون الفقه', href: '#' },
						{ label: 'متون النحو', href: '#' },
						{ label: 'متون العقيدة', href: '#' },
						{ label: 'الشروح والحواشي', href: '#' }
					]
				}
			]
		},
		{
			label: 'الأطفال',
			href: '#',
			groups: [
				{
					links: [
						{ label: 'قصص الأنبياء', href: '#' },
						{ label: 'السيرة للأطفال', href: '#' },
						{ label: 'القرآن للأطفال', href: '#' },
						{ label: 'آداب وأخلاق', href: '#' },
						{ label: 'أنشطة تعليمية', href: '#' }
					]
				}
			]
		},
		{
			label: 'المناهج الدراسية',
			href: '#',
			groups: [
				{
					links: [
						{ label: 'مناهج المعاهد', href: '#' },
						{ label: 'المستويات التمهيدية', href: '#' },
						{ label: 'المستويات المتقدمة', href: '#' },
						{ label: 'كتب الاختبارات', href: '#' },
						{ label: 'أوراق العمل', href: '#' }
					]
				}
			]
		},
		{ label: 'المكتبات', href: '#' },
		{
			label: 'للبائعين',
			href: '#',
			groups: [
				{
					title: 'ابدأ البيع',
					links: [
						{ label: 'افتح متجرك', href: '#' },
						{ label: 'كيف تبيع على كتابك', href: '#' },
						{ label: 'العمولات والدفع', href: '#' },
						{ label: 'دليل البائع', href: '#' }
					]
				},
				{
					title: 'إدارة المتجر',
					links: [
						{ label: 'لوحة التحكم', href: '#' },
						{ label: 'إدارة المخزون', href: '#' },
						{ label: 'الطلبات والشحن', href: '#' },
						{ label: 'التقارير', href: '#' }
					]
				}
			],
			promo: {
				title: 'أنت مكتبة أو دار نشر؟',
				text: 'اعرض كتبك لطلاب العلم وابدأ البيع اليوم.',
				cta: 'افتح متجرك',
				href: '#'
			}
		},
		{
			label: 'العروض',
			href: '#',
			groups: [
				{
					title: 'مختارات',
					links: [
						{ label: 'عروض الموسم', href: '#' },
						{ label: 'خصم 15% على المختارات', href: '#' },
						{ label: 'عروض المتون والشروح', href: '#' }
					]
				},
				{
					title: 'تصفّح',
					links: [
						{ label: 'عروض الكتب الإلكترونية', href: '#' },
						{ label: 'صفقات الأسبوع', href: '#' },
						{ label: 'عرض كل العروض', href: '#' }
					]
				}
			]
		}
	] satisfies NavItem[],
	footer: {
		columns: [
			{
				title: 'تصفّح الأقسام',
				links: [
					'القرآن وعلومه',
					'الحديث',
					'الفقه وأصوله',
					'العقيدة',
					'اللغة العربية',
					'السيرة والتاريخ',
					'كتب الأطفال'
				]
			},
			{
				title: 'للبائعين',
				links: ['افتح متجرك', 'كيف تبيع', 'العمولات والدفع', 'دليل البائع', 'لوحة التحكم', 'دعم البائعين']
			},
			{
				title: 'من نحن',
				links: ['عن كتابك', 'رسالتنا', 'فريقنا', 'الوظائف', 'الشروط', 'الخصوصية']
			},
			{
				title: 'المساعدة',
				links: [
					'مركز الدعم',
					'الشحن والتوصيل',
					'الإرجاع والاستبدال',
					'الأسئلة الشائعة',
					'اتصل بنا',
					'أعلن معنا'
				]
			}
		],
		legal: ['شروط الاستخدام', 'إشعار إمكانية الوصول', 'إشعار الخصوصية'],
		socials: [
			{ label: 'فيسبوك', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=FB' },
			{ label: 'إنستغرام', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=IG' },
			{ label: 'تويتر', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=X' },
			{ label: 'يوتيوب', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=YT' }
		]
	},
	topBar: [
		'<strong>خصم 15%</strong> على <a href="#">مختارات طلاب العلم</a> هذا الأسبوع',
		'<a href="#">للبائعين</a>: <strong>افتح متجرك</strong> اليوم على كتابك'
	]
};
