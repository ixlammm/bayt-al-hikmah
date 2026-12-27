import type { NavItem } from '#lib/types/site';

/**
 * Arabic UI copy. Every user-facing string lives here (or in `content` below),
 * never in components, so another locale can be added without touching markup.
 */
export const ui = {
	brand: 'بيت الحكمة',
	loader: {
		loading: 'جارٍ التحميل...',
		error: 'تعذّر إكمال التحميل. حاول مرة أخرى.',
		retry: 'إعادة المحاولة'
	},
	header: {
		nav: 'أعلى الصفحة',
		browseStores: 'عرض المكاتب',
		signIn: 'تسجيل الدخول',
		account: 'حسابي',
		languageRegion: 'اللغة والمنطقة',
		cart: 'السلة'
	},
	auth: {
		loginTitle: 'تسجيل الدخول',
		loginDescription: 'أدخل بريدك الإلكتروني وكلمة المرور للمتابعة إلى حساب متجرك في بيت الحكمة.',
		registerTitle: 'افتح متجرك على بيت الحكمة',
		registerDescription: 'أنشئ حساب متجرك وابدأ بعرض كتبك لطلاب العلم. لا يستغرق الأمر سوى دقائق.',
		completeTitle: 'أكمل بيانات متجرك',
		completeDescription: 'حسابك جاهز. أضف بيانات المتجر لإكمال التسجيل.',
		email: 'البريد الإلكتروني',
		emailPlaceholder: 'name@example.com',
		password: 'كلمة المرور',
		passwordPlaceholder: '••••••••',
		passwordConfirmation: 'تأكيد كلمة المرور',
		storeName: 'اسم المتجر',
		storeNamePlaceholder: 'مكتبة الأفق',
		ownerName: 'اسم المالك',
		ownerNamePlaceholder: 'الاسم الكامل',
		phone: 'رقم الهاتف',
		phonePlaceholder: '0550 00 00 00',
		city: 'المدينة',
		cityPlaceholder: 'الجزائر',
		description: 'نبذة عن المتجر',
		descriptionPlaceholder: 'تخصص المتجر، سنوات الخبرة، وما يميّزه...',
		descriptionHint: 'تظهر هذه النبذة للقرّاء في صفحة متجرك.',
		storePicture: 'صورة المتجر',
		storePictureHint: 'تظهر شعاراً لمتجرك في صفحته وبطاقات العرض. PNG أو JPG حتى 4 ميجابايت.',
		choosePicture: 'اختيار صورة',
		changePicture: 'تغيير الصورة',
		removePicture: 'إزالة الصورة',
		savePicture: 'حفظ الصورة',
		savingPicture: 'جارٍ حفظ الصورة...',
		pictureSaved: 'تم تحديث صورة المتجر.',
		cancel: 'إلغاء',
		storePicturePreview: 'معاينة صورة المتجر',
		submitLogin: 'دخول',
		submitRegister: 'إنشاء حساب المتجر',
		submitComplete: 'حفظ بيانات المتجر',
		google: 'المتابعة بحساب Google',
		googleRegister: 'إنشاء الحساب بحساب Google',
		or: 'أو',
		noAccount: 'ليس لديك حساب متجر؟',
		createAccount: 'افتح متجرك الآن',
		haveAccount: 'لديك حساب بالفعل؟',
		signIn: 'تسجيل الدخول',
		terms: 'أوافق على شروط الاستخدام وسياسة الخصوصية.',
		forgot: 'نسيت كلمة المرور؟',
		resetTitle: 'استعادة كلمة المرور',
		resetDescription: 'أدخل بريد حسابك وسنرسل لك رابط إعادة تعيين كلمة المرور.',
		sendReset: 'إرسال رابط الاستعادة',
		resetSent: 'أرسلنا رابط إعادة تعيين كلمة المرور إلى {email}.',
		resetBack: 'العودة إلى تسجيل الدخول',
		submitting: 'جارٍ الإرسال...',
		errorTitle: 'تعذّر إكمال الطلب',
		accountTitle: 'حساب متجري',
		accountDescription: 'بيانات متجرك على بيت الحكمة.',
		signedInAs: 'مسجّل الدخول باسم {name}',
		storeDetails: 'بيانات المتجر',
		noStoreTitle: 'لا يوجد متجر مرتبط بحسابك',
		noStoreBody: 'أكمل بيانات متجرك لتتمكن من عرض كتبك على بيت الحكمة.',
		completeCta: 'إكمال بيانات المتجر',
		signOut: 'تسجيل الخروج',
		signedOutTitle: 'لم تسجّل الدخول',
		signedOutBody: 'سجّل الدخول للوصول إلى حساب متجرك.',
		goToLogin: 'تسجيل الدخول',
		fieldEmail: 'البريد الإلكتروني',
		fieldOwner: 'المالك',
		fieldPhone: 'الهاتف',
		fieldCity: 'المدينة',
		fieldDescription: 'النبذة',
		registeredOn: 'تاريخ التسجيل',
		loading: 'جارٍ التحميل...',
		errors: {
			generic: 'حدث خطأ غير متوقع. حاول مرة أخرى.',
			invalidEmail: 'صيغة البريد الإلكتروني غير صحيحة.',
			userDisabled: 'تم تعطيل هذا الحساب. تواصل مع الدعم.',
			userNotFound: 'لا يوجد حساب بهذا البريد الإلكتروني.',
			wrongPassword: 'كلمة المرور غير صحيحة.',
			invalidCredential: 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
			emailInUse: 'يوجد حساب مسجّل بهذا البريد الإلكتروني. سجّل الدخول بدلاً من ذلك.',
			weakPassword: 'كلمة المرور ضعيفة. استخدم 8 أحرف على الأقل.',
			tooManyRequests: 'محاولات كثيرة. انتظر قليلاً ثم حاول مرة أخرى.',
			popupClosed: 'أُغلقت نافذة تسجيل الدخول قبل إتمام العملية.',
			popupBlocked: 'منع المتصفح النافذة المنبثقة. اسمح بها ثم أعد المحاولة.',
			accountExists: 'هذا البريد مسجّل بطريقة دخول أخرى. سجّل الدخول بالطريقة الأصلية.',
			operationNotAllowed: 'طريقة تسجيل الدخول هذه غير مفعّلة في إعدادات Firebase.',
			network: 'تعذّر الاتصال بالخادم. تحقق من الشبكة وحاول مرة أخرى.',
			recentLogin: 'سجّل الدخول من جديد لإتمام هذه العملية.',
			permissionDenied: 'لا تملك صلاحية حفظ بيانات المتجر.',
			notSignedIn: 'لم تسجّل الدخول. أعد المحاولة.',
			sessionFailed: 'تم الدخول، لكن تعذّر بدء الجلسة. أعد تحميل الصفحة وحاول مرة أخرى.',
			storeExists: 'هذا الحساب مرتبط بمتجر بالفعل. سجّل الدخول بدلاً من ذلك.',
			storeSaveFailed: 'أُنشئ الحساب، لكن تعذّر حفظ بيانات المتجر. سجّل الدخول وأكمل البيانات.',
			pictureFailed: 'تعذّر حفظ صورة المتجر. حاول مرة أخرى.',
			pictureTooLarge: 'حجم الصورة كبير. الحد الأقصى 4 ميجابايت.',
			pictureType: 'يرجى اختيار ملف صورة صالح.',
			required: 'يرجى تعبئة هذا الحقل.',
			emailInvalid: 'أدخل بريداً إلكترونياً صحيحاً.',
			passwordShort: 'كلمة المرور يجب أن تكون 8 أحرف على الأقل.',
			passwordMismatch: 'كلمتا المرور غير متطابقتين.',
			phoneInvalid: 'أدخل رقم هاتف صحيحاً.',
			termsRequired: 'يجب الموافقة على الشروط للمتابعة.'
		}
	},
	search: {
		submit: 'بحث',
		placeholder: 'ابحث عن كتاب أو مؤلف أو مكتبة',
		label: 'ابحث في بيت الحكمة',
		title: 'البحث · بيت الحكمة',
		heading: 'ابحث في بيت الحكمة',
		resultsFor: 'نتائج البحث عن «{query}»',
		resultsCount: '{count} نتيجة',
		booksHeading: 'الكتب',
		librariesHeading: 'المكاتب',
		categoriesHeading: 'التصنيفات',
		emptyQueryTitle: 'ابحث عن كتاب أو مكتبة',
		emptyQueryBody: 'اكتب عنوان كتاب أو اسم مؤلف أو مكتبة أو كلمة من وصف الكتاب.',
		emptyTitle: 'لا توجد نتائج',
		emptyBody: 'لم نعثر على ما يطابق «{query}». جرّب كلمات أقل أو تحقق من الإملاء.',
		unavailable: 'تعذّر إتمام البحث الآن. حاول مرة أخرى.',
		suggestionsLabel: 'اقتراحات البحث',
		suggestionsLoading: 'جارٍ البحث...',
		suggestionsEmpty: 'لا توجد اقتراحات مطابقة',
		viewAllSuggestions: 'عرض كل النتائج'
	},
	home: {
		latest: 'أحدث الكتب',
		emptyTitle: 'لا توجد كتب منشورة بعد',
		emptyBody: 'ستظهر الكتب هنا فور نشرها من المكتبات.'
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
		title: 'افتح متجرك على بيت الحكمة',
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
		body: 'نجمع طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين. يتيح بيت الحكمة للبائعين فتح متاجرهم وعرض كتبهم، ويمنح القرّاء طريقة بسيطة لاكتشاف الكتب الإسلامية وشرائها مباشرة من أصحابها.',
		badgeAlt: 'شارة',
		learnMore: 'اعرف المزيد'
	},
	footer: {
		appPrompt: 'اقرأ كتبك الإسلامية في أي وقت وأي مكان عبر تطبيقات بيت الحكمة لنظامي iOS وAndroid.',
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
		addedToCart: 'أضيف إلى السلة: {title}',
		message: 'رسالتك',
		preOrder: 'اطلب مسبقاً',
		backorder: 'طلب مسبق',
		viewAll: 'عرض الكل ({count})',
		shelfFrom: 'من رف {name}',
		curatedBy: 'قائمة من {curator}',
		previous: 'السابق',
		next: 'التالي',
		coverAlt: 'غلاف كتاب {title}',
		sponsored: 'قائمة مدفوعة',
		sponsoredTitle: 'إعلان مدفوع',
		sponsoredTooltip:
			'يمنح بيت الحكمة أكثر من 80% من أرباحه للمكتبات المستقلة. ولتمويل رسالتنا نعرض إعلانات في أنحاء الموقع.',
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
	sellerBooks: {
		manage: 'إدارة كتبك',
		title: 'كتب متجري',
		description: 'أضف كتبك وعدّلها، وستظهر في تصنيفات المتجر بعد النشر وموافقة المراجعة.',
		add: 'إضافة كتاب',
		count: '{count} كتاب',
		loading: 'جارٍ تحميل الكتب...',
		emptyTitle: 'لا توجد كتب بعد',
		emptyBody: 'أضف أول كتاب إلى متجرك ليظهر لطلاب العلم في المتجر.',
		edit: 'تعديل',
		delete: 'حذف',
		deleteConfirm: 'هل تريد حذف «{title}»؟ لا يمكن التراجع عن هذا الإجراء.',
		newTitle: 'إضافة كتاب جديد',
		newDescription: 'املأ بيانات الكتاب ثم احفظه؛ سيُراجع قبل ظهوره في المتجر.',
		editTitle: 'تعديل الكتاب',
		editDescription: 'حدّث بيانات الكتاب أو صوره ثم احفظ التغييرات.',
		unnamedAuthor: 'مؤلف غير معروف',
		trusted: 'متجر موثوق',
		statuses: {
			draft: 'مسودة',
			under_review: 'قيد المراجعة',
			published: 'منشور'
		},
		publish: 'نشر',
		toDraft: 'إلى المسودة',
		updating: 'جارٍ التحديث...',
		reviewPendingTitle: 'الكتاب قيد المراجعة',
		reviewPendingBody:
			'سيظهر الكتاب في المتجر بعد موافقة فريق المراجعة. يمكنك تحويله إلى مسودة في أي وقت.',
		reviewRejectedTitle: 'ملاحظة المراجعة',
		volumesValue: '{count} مجلد',
		quantityValue: 'المتوفر: {count}',
		priceValue: '{price} دج',
		form: {
			section: 'القسم',
			sectionPlaceholder: 'اختر القسم',
			group: 'التصنيف الفرعي',
			groupPlaceholder: 'اختر التصنيف الفرعي',
			title: 'عنوان الكتاب',
			titlePlaceholder: 'تفسير القرآن العظيم',
			category: 'التصنيف',
			categoryPlaceholder: 'اختر تصنيفاً',
			authors: 'المؤلفون',
			authorsPlaceholder: 'ابن كثير، السعدي',
			authorsHint: 'اكتب اسم المؤلف ثم اختره من القائمة أو أضفه يدوياً.',
			removeAuthor: 'إزالة المؤلف {name}',
			searchingAuthors: 'جارٍ البحث عن المؤلفين...',
			noAuthorResults: 'لا توجد نتائج. اضغط Enter لإضافة الاسم يدوياً.',
			volumes: 'عدد المجلدات',
			quantity: 'الكمية المتوفرة',
			quantityPlaceholder: '1',
			quantityHint: 'عدد النسخ المتاحة للبيع (الافتراضي 1).',
			paperQuality: 'جودة الورق',
			paperQualityPlaceholder: 'غير محدد',
			verifier: 'المحقق',
			verifierPlaceholder: 'اسم المحقق',
			publisher: 'الناشر',
			publisherPlaceholder: 'دار النشر',
			price: 'السعر',
			pricePlaceholder: 'السعر بالدينار الجزائري',
			priceHint: 'رقم صحيح بالدينار الجزائري (دج). اتركه فارغاً إذا لم تحدده.',
			details: 'الوصف',
			detailsPlaceholder: 'نبذة عن الكتاب والمحتوى والطبعة...',
			detailsHint: 'يدعم تنسيق Markdown البسيط.',
			images: 'صور الكتاب',
			imagesHint: 'أول صورة هي الغلاف. حتى 5 صور، وبحد أقصى 4 ميجابايت لكل صورة.',
			currentImages: 'الصور الحالية',
			removeImage: 'إزالة',
			dropImages: 'اسحب الصور هنا أو تصفّح جهازك',
			browseImages: 'PNG أو JPG حتى 4 ميجابايت للصورة',
			imageCount: '{count} من {max} صور',
			keepImage: 'الاحتفاظ بالصورة',
			save: 'حفظ',
			saveAndPublish: 'حفظ ونشر',
			saveHintReview: '«حفظ» يبقي الكتاب مسودة، و«حفظ ونشر» يرسله للمراجعة قبل ظهوره في المتجر.',
			saveHintTrusted: '«حفظ» يبقي الكتاب مسودة، و«حفظ ونشر» ينشره مباشرة لأن متجرك موثوق.',
			submitting: 'جارٍ الحفظ...'
		},
		errors: {
			loadFailed: 'تعذّر تحميل الكتب. تحقق من اتصال الخادم وحاول مرة أخرى.',
			saveFailed: 'تعذّر حفظ الكتاب. تحقق من البيانات وحاول مرة أخرى.',
			deleteFailed: 'تعذّر حذف الكتاب. حاول مرة أخرى.',
			noStore: 'لا يوجد متجر مرتبط بحسابك.',
			titleRequired: 'عنوان الكتاب مطلوب.',
			categoryRequired: 'اختر تصنيفاً للكتاب.',
			volumesInvalid: 'عدد المجلدات يجب أن يكون بين 1 و100.',
			quantityInvalid: 'الكمية يجب أن تكون رقماً صحيحاً بين 0 و100000.',
			priceInvalid: 'السعر يجب أن يكون رقماً صحيحاً موجباً.',
			tooManyImages: 'يمكنك رفع 5 صور كحد أقصى.',
			imageTooLarge: 'حجم الصورة كبير. الحد الأقصى 4 ميجابايت.',
			imageType: 'يرجى اختيار ملفات صور فقط.'
		}
	},

	imports: {
		title: 'استيراد من تلغرام',
		description:
			'استورد كتب قناة عامة إلى متجرك. نقرأ المنشورات، نستخرج بيانات الكتب، ونقترح المؤلفين المطابقين قبل أن تحفظها كمسودات.',
		pointsLabel: 'رصيد النقاط',
		points: '{count} نقطة',
		cost: '{count} نقطة لكل كتاب',
		costHint:
			'تُخصم النقاط عند قراءة كل كتاب من المنشور، حتى لو لم تحفظه. المنشورات التي لا تحتوي كتاباً أو تفشل قراءتها لا تُخصم.',
		channel: 'قناة تلغرام',
		channelPlaceholder: 'https://t.me/ilmsafi أو @ilmsafi',
		channelHint: 'تعمل القنوات العامة فقط. لا تستخدم روابط الدعوة الخاصة.',
		posts: 'عدد الكتب',
		postsHint: 'نقرأ المنشورات تباعاً حتى نصل إلى هذا العدد من الكتب أو تنفد المنشورات. عدد الكتب محدود أيضاً برصيدك.',
		start: 'ابدأ الاستيراد',
		starting: 'جارٍ بدء الاستيراد...',
		readyNoticeBadge: 'جاهز للمراجعة',
		readyNoticeBody: 'تم استخراج {count} كتاباً وتجهيزها للمراجعة. راجعها ثم أضفها إلى كتبك.',
		reviewNow: 'راجع الاستيراد',
		history: 'عمليات الاستيراد السابقة',
		noHistory: 'لم تستورد من تلغرام بعد.',
		loading: 'جارٍ تحميل الاستيراد...',
		status: {
			queued: 'في الانتظار',
			scraping: 'جارٍ جلب المنشورات',
			extracting: 'جارٍ قراءة الكتب',
			review: 'جاهز للمراجعة',
			completed: 'مكتمل',
			failed: 'تعذّر',
			cancelled: 'ملغى'
		},
		progress: {
			scraping: 'نجلب أحدث منشورات القناة.',
			extracting: 'نستخرج بيانات الكتب ونطابق أسماء المؤلفين.',
			hint: 'يمكنك ترك الصفحة؛ سيستمر الاستيراد.'
		},
		postsScanned: '{count} منشوراً',
		booksFound: '{count} كتاباً',
		pointsSpent: 'تم خصم {count} نقطة',
		limitReached: 'توقف الاستيراد عند حد النقاط. أضف نقاطاً ثم استورد الباقي.',
		partial: 'تعذّرت قراءة {count} منشوراً.',
		open: 'فتح',
		cancel: 'إلغاء الاستيراد',
		cancelling: 'جارٍ الإلغاء...',
		back: 'العودة إلى الاستيراد',
		reviewTitle: 'راجع الكتب قبل الحفظ',
		reviewDescription:
			'عدّل ما تريد، اختر التصنيف لكل كتاب، ثم احفظه كمسودة. النقاط خُصمت عند القراءة بالفعل.',
		selected: '{count} من {total} مختار',
		include: 'إضافة هذا الكتاب',
		titleField: 'عنوان الكتاب',
		authors: 'المؤلفون',
		matched: 'مطابق: {name}',
		unmatched: 'غير موجود في الفهرس',
		needsReview: 'تأكد من المؤلف',
		searchAuthor: 'ابحث عن مؤلف آخر',
		searching: 'جارٍ البحث...',
		noAuthorResults: 'لا توجد نتائج.',
		unlinkAuthor: 'إلغاء الربط',
		category: 'التصنيف',
		chooseCategory: 'اختر تصنيفاً',
		categoryRequired: 'اختر تصنيفاً لكل كتاب مختار قبل التأكيد.',
		categoryMissing: 'التصنيف مطلوب',
		needsAttentionTitle: 'هذا الكتاب يحتاج إلى تصنيف',
		needsAttentionBody: 'اختر تصنيفاً من التفاصيل قبل تأكيد الاستيراد.',
		editDetails: 'تعديل التفاصيل',
		hideDetails: 'إخفاء التفاصيل',
		volumes: 'المجلدات',
		paper: 'جودة الورق',
		verifier: 'المحقق',
		publisher: 'الناشر',
		price: 'السعر: {price} دج',
		details: 'الوصف',
		source: 'عرض المنشور',
		cover: 'غلاف الكتاب',
		confirm: 'تأكيد وإضافة كمسودات',
		confirming: 'جارٍ الحفظ...',
		confirmHint: 'ستُضاف الكتب كمسودات خاصة بمتجرك. يمكنك نشرها لاحقاً.',
		confirmLocked: 'انتظر انتهاء الاستخراج',
		extractingHint: 'لم يكتمل الاستخراج بعد. ستتمكن من تأكيد الاستيراد بعد انتهاء قراءة كل المنشورات.',
		streamingHint:
			'نعرض كل كتاب فور اكتمال استخراجه ومطابقة غلافه. يمكنك تعديل التفاصيل الآن، والتأكيد يصبح متاحاً بعد انتهاء استخراج جميع الكتب.',
		successTitle: 'تم الاستيراد',
		successBody: 'أُضيفت الكتب إلى كتب متجرك كمسودات. راجعها وأضف ما تحتاجه ثم انشرها.',
		viewBooks: 'عرض كتبي',
		another: 'استيراد قناة أخرى',
		empty: 'لم نجد كتباً في هذه القناة.',
		loadFailed: 'تعذّر تحميل عملية الاستيراد.',
		errors: {
			loadFailed: 'تعذّر تحميل عمليات الاستيراد. حاول مرة أخرى.',
			createFailed: 'تعذّر بدء الاستيراد. تحقق من الرابط وحاول مرة أخرى.',
			confirmFailed: 'تعذّر حفظ الكتب. راجع البيانات وحاول مرة أخرى.',
			cancelFailed: 'تعذّر إلغاء الاستيراد. حاول مرة أخرى.',
			invalidChannel: 'أدخل اسم قناة عامة أو رابط t.me صحيحاً.',
			noPoints: 'لا تملك نقاطاً كافية لاستيراد كتاب آخر.',
			running: 'هناك عملية استيراد قيد التنفيذ. انتظر انتهاءها.',
			alreadyRead: 'هذه العملية قرأت كتباً بالفعل ولا يمكن إلغاؤها. يمكنك تجاهلها في المراجعة.',
			tooMany: 'محاولات استيراد كثيرة. انتظر قليلاً ثم حاول مرة أخرى.',
			noStore: 'لا يوجد متجر مرتبط بحسابك.'
		}
	},
	showcase: {
		title: 'أساسيات واجهة بيت الحكمة',
		intro:
			'مكوّنات قاعدة مستخرجة من صفحات المتجر المرجعية، مجمّعة هنا لمراجعة الشكل والسلوك قبل استخدامها في الصفحات.',
		foundations: 'الألوان والخطوط',
		actions: 'الأزرار والشارات',
		forms: 'الحقول والنماذج',
		books: 'بطاقات الكتب',
		shelf: 'رف الكتب',
		cards: 'القوائم والإعلانات',
		heroes: 'ترويسات الصفحات',
		filters: 'التصفية والتنقل',
		product: 'صفحة الكتاب',
		auth: 'تسجيل الدخول',
		states: 'الحالات والتنبيهات',
		bookGridLabel: 'شبكة كتب تجريبية',
		login: 'دخول',
		signup: 'إنشاء حساب جديد',
		emailPlaceholder: 'name@example.com',
		passwordPlaceholder: '••••••••',
		remember: 'تذكرني',
		forgot: 'نسيت كلمة المرور؟',
		emptyTitle: 'لا توجد نتائج بعد',
		emptyBody: 'جرّب تعديل كلمات البحث أو إزالة بعض عوامل التصفية.',
		emptyAction: 'إزالة التصفية'
	},
	category: {
		home: 'الرئيسية',
		breadcrumbLabel: 'مسار التصفح',
		title: 'كتب {name} · بيت الحكمة',
		description: 'تصفّح كتب {name} من المكتبات ودور النشر المستقلة على بيت الحكمة.',
		heading: 'الكتب في هذا التصنيف',
		bookCount: 'عدد الكتب: {count}',
		gridLabel: 'كتب {name}',
		paginationLabel: 'صفحات نتائج التصنيف',
		previous: 'السابق',
		next: 'التالي',
		volumes: 'عدد المجلدات: {count}',
		paperQuality: 'جودة الورق: {value}',
		verifier: 'المحقق: {value}',
		publisher: 'الناشر: {value}',
		price: 'السعر: {price} دج',
		priceLabel: 'السعر',
		priceValue: '{price} دج',
		stockAvailable: 'متوفر: {count}',
		quantity: 'المتوفر: {count}',
		outOfStock: 'غير متوفر',
		libraryLabel: 'من {name}',
		verifiedLibrary: 'مكتبة موثوقة',
		partnerLibrary: 'مكتبة شريكة',
		authorSeparator: '، ',
		emptyTitle: 'لا توجد كتب في هذا التصنيف بعد',
		emptyBody: 'ستظهر الكتب هنا فور إضافتها من المكتبات.',
		notFoundTitle: 'التصنيف غير موجود',
		unavailableTitle: 'تعذّر تحميل التصنيف'
	},
	book: {
		title: '{title} · بيت الحكمة',
		authorsLabel: 'المؤلفون',
		price: 'السعر: {price} دج',
		priceValue: '{price} دج',
		priceTbd: 'السعر غير محدد',
		inStock: 'المتوفر: {count} نسخة',
		outOfStock: 'غير متوفر حالياً',
		notAvailable: 'لا يمكن طلب هذا الكتاب حالياً.',
		details: 'نبذة عن الكتاب',
		purchaseTitle: 'طلب الكتاب',
		purchaseHint: 'أدخل الكمية وبياناتك وسنتواصل معك لتأكيد الطلب. لا يلزم إنشاء حساب.',
		quantity: 'الكمية',
		fullName: 'الاسم الكامل',
		fullNamePlaceholder: 'مثال: أحمد بن سالم',
		phone: 'رقم الهاتف',
		phonePlaceholder: '0550 00 00 00',
		total: 'المجموع: {total} دج',
		submit: 'تأكيد الطلب',
		submitting: 'جارٍ إرسال الطلب...',
		successTitle: 'تم استلام طلبك',
		successBody: 'طلبك رقم {id} بمجموع {total} دج. سيتواصل معك المتجر على {phone} لتأكيد التوصيل والدفع.',
		store: 'المتجر',
		viewStore: 'زيارة صفحة المتجر',
		categoriesLabel: 'التصنيفات',
		detailsLabel: 'تفاصيل الكتاب',
		detailsRows: {
			volumes: 'عدد المجلدات',
			paperQuality: 'جودة الورق',
			verifier: 'المحقق',
			publisher: 'الناشر',
			quantity: 'المتوفر',
			price: 'السعر',
			store: 'المتجر'
		},
		errors: {
			quantityRange: 'أدخل كمية بين 1 و{max}.',
			quantityInvalid: 'الكمية المطلوبة غير متوفرة.',
			nameRequired: 'أدخل اسمك الكامل.',
			phoneInvalid: 'أدخل رقم هاتف صحيحاً.',
			tooMany: 'طلبات كثيرة. انتظر قليلاً ثم حاول مرة أخرى.',
			blocked: 'تعذّر إتمام الطلب من هذا الاتصال.',
			failed: 'تعذّر إرسال الطلب. تحقق من الاتصال وحاول مرة أخرى.'
		},
		notFoundTitle: 'الكتاب غير موجود',
		unavailableTitle: 'تعذّر تحميل الكتاب'
	},
	stores: {
		title: 'المكاتب',
		description: 'تعرّف على المكتبات ودور النشر والبائعين المستقلين على بيت الحكمة وتصفّح كتبهم.',
		breadcrumbLabel: 'مسار التصفح',
		count: 'عدد المكاتب: {count}',
		booksCount: '{count} كتاب',
		gridLabel: 'قائمة المكاتب',
		paginationLabel: 'صفحات المكاتب',
		previous: 'السابق',
		next: 'التالي',
		emptyTitle: 'لا توجد مكاتب بعد',
		emptyBody: 'ستظهر المكتبات هنا فور تسجيلها.',
		unavailableTitle: 'تعذّر تحميل المكاتب',
		notFoundTitle: 'المكتبة غير موجودة',
		verified: 'مكتبة موثوقة',
		partner: 'مكتبة شريكة',
		location: 'العنوان',
		contact: 'بيانات التواصل',
		phone: 'الهاتف',
		email: 'البريد الإلكتروني',
		links: 'روابط المكتبة',
		booksHeading: 'كتب المكتبة',
		booksGridLabel: 'كتب {name}',
		emptyBooksTitle: 'لا توجد كتب منشورة بعد',
		emptyBooksBody: 'ستظهر كتب هذه المكتبة هنا فور نشرها.',
		pictureAlt: 'شعار {name}',
		viewStore: 'عرض المكتبة',
		home: 'الرئيسية',
		website: 'الموقع'
	},
	orders: {
		title: 'الطلبات الواردة',
		description: 'الطلبات التي أرسلها القرّاء إلى متجرك.',
		loading: 'جارٍ تحميل الطلبات...',
		emptyTitle: 'لا توجد طلبات بعد',
		emptyBody: 'ستظهر هنا الطلبات التي يتلقاها متجرك من القرّاء.',
		count: '{count} طلب',
		manageBooks: 'إدارة الكتب',
		backToAccount: 'العودة إلى الحساب',
		orderNumber: 'طلب رقم {id}',
		date: 'التاريخ',
		customer: 'العميل',
		phone: 'الهاتف',
		book: 'الكتاب',
		quantity: 'الكمية',
		unitPrice: 'سعر النسخة: {price} دج',
		total: 'المجموع: {total} دج',
		statuses: {
			new: 'جديد'
		},
		errors: {
			loadFailed: 'تعذّر تحميل الطلبات. حاول مرة أخرى.'
		}
	},
	errors: {
		title: 'حدث خطأ',
		body: 'تعذّر عرض هذه الصفحة. حاول مرة أخرى، أو تصفّح الكتب من الصفحة الرئيسية.',
		notFoundTitle: 'الصفحة غير موجودة',
		notFoundBody: 'تأكد من الرابط أو عد إلى الصفحة الرئيسية.',
		backHome: 'العودة إلى الرئيسية'
	},
	page: {
		title: 'بيت الحكمة: كتب إسلامية من المكتبات ودور النشر لطلاب العلم',
		description:
			'تصفّح كتب التفسير والحديث والفقه والعقيدة واللغة العربية من مكتبات ودور نشر مستقلة، أو افتح متجرك وابدأ البيع على بيت الحكمة.',
		loadMore: 'عرض المزيد',
		heading: 'بيت الحكمة: منصة كتب إسلامية لطلاب العلم.',
		intro:
			'يجمع بيت الحكمة طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين. تصفّح كتب <a class="underline" href="#">التفسير</a>، <a class="underline" href="#">الحديث</a>، <a class="underline" href="#">الفقه</a>، <a class="underline" href="#">العقيدة</a>، <a class="underline" href="#">اللغة العربية</a>، <a class="underline" href="#">السيرة والتاريخ</a>، <a class="underline" href="#">المتون والشروح</a> وغيرها، واكتشف قوائم مختارة تناسب مستواك في الطلب.',
		seller:
			'هل تدير مكتبة أو دار نشر أو تبيع كتباً مستقلة؟ <a class="underline" href="#">افتح متجرك على بيت الحكمة</a>، واعرض كتبك لجمهور من طلاب العلم، وأدر مخزونك وطلباتك وشحنك من لوحة واحدة. ابدأ البيع اليوم وانضم إلى شبكة البائعين.',
		apps: 'اقرأ كتبك الإسلامية في أي وقت وأي مكان عبر تطبيقات بيت الحكمة لنظامي iOS وAndroid.'
	}
};

/** Catalogue, navigation and marketing content, kept out of the components too. */
export const content = {
	bookTitle: 'كتاب {n}',
	featuredLists: [
		{ title: 'الأكثر مبيعاً هذا الأسبوع', curator: 'فريق بيت الحكمة' },
		{ title: 'إصدارات جديدة', curator: 'فريق بيت الحكمة' }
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
	baseShowcase: {
		typography: {
			serif: 'طلب العلم يبدأ بكتاب',
			body: 'يجمع بيت الحكمة طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين في مكان واحد.',
			muted: 'نص ثانوي للتوضيح والوصف، بخط أصغر ولون أهدأ.'
		},
		author: 'د. عبد الرحمن السعدي',
		hardcover: 'غلاف مقوى',
		paperback: 'غلاف ورقي',
		ebook: 'كتاب إلكتروني',
		price: '95 ر.س',
		compareAt: '110 ر.س',
		badge: 'خصم 15%',
		curator: 'مكتبة الأفق',
		categoryTitle: 'كتب الأطفال: القصص المصوّرة',
		categoryDescription:
			'قصص مصوّرة وروايات graphic novels مختارة لتنمية حب القراءة عند الأطفال، من دور نشر مستقلة ومكتبات محلية.',
		listTitle: 'الأكثر مبيعاً هذا الأسبوع',
		listDescription:
			'مختارات من الكتب الإسلامية الأكثر طلباً هذا الأسبوع عند طلاب العلم، من متون وشروح وطبعات محققة.',
		authTitle: 'تسجيل الدخول',
		authDescription: 'أدخل بريدك الإلكتروني وكلمة المرور للمتابعة إلى حسابك في بيت الحكمة.',
		description: [
			'يجمع هذا الكتاب بين أصول المسائل وفروعها، ويعرضها بعبارة واضحة مع الأمثلة والتنبيهات التي يحتاجها طالب العلم في بداية الطلب.',
			'اعتنى المحقق بضبط النص وتخريج الآثار، وأضاف فهارس للآيات والأحاديث والأعلام تسهّل الرجوع إلى المادة العلمية.',
			'الطبعة مشكولة جزئياً على ورق فاخر، وتناسب الدراسة الفردية والحلقات العلمية على حد سواء.'
		],
		details: [
			{ label: 'الناشر', value: 'دار المعرفة' },
			{ label: 'تاريخ النشر', value: '١٤٤٧ هـ / ٢٠٢٦ م' },
			{ label: 'الصفحات', value: '٣٥٢' },
			{ label: 'اللغة', value: 'العربية' },
			{ label: 'النوع', value: 'غلاف مقوى' },
			{ label: 'ردمك', value: '9781668221402' },
			{ label: 'الأبعاد', value: '٢٢٨ × ١٥٢ × ٣٠ مم' }
		],
		features: [
			'جميع الطلبات تدعم المكتبات المستقلة',
			'شحن سريع إلى جميع المدن',
			'إرجاع سهل خلال ٣٠ يوماً',
			'تغليف هدية متاح عند الدفع'
		],
		payments: ['VISA', 'MC', 'AMEX', 'APPLE', 'PAY'],
		formats: [
			{ label: 'غلاف مقوى', value: 'hardcover', count: 24 },
			{ label: 'غلاف ورقي', value: 'paperback', count: 18 },
			{ label: 'كتاب إلكتروني', value: 'ebook', count: 9 }
		]
	},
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
			title: 'افتح متجرك على بيت الحكمة',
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
						{ label: 'كيف تبيع على بيت الحكمة', href: '#' },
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
				links: ['عن بيت الحكمة', 'رسالتنا', 'فريقنا', 'الوظائف', 'الشروط', 'الخصوصية']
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
			{ label: 'فيسبوك', icon: 'https://placehold.co/30x30/d8e9eb/0a3f47?text=FB' },
			{ label: 'إنستغرام', icon: 'https://placehold.co/30x30/d8e9eb/0a3f47?text=IG' },
			{ label: 'تويتر', icon: 'https://placehold.co/30x30/d8e9eb/0a3f47?text=X' },
			{ label: 'يوتيوب', icon: 'https://placehold.co/30x30/d8e9eb/0a3f47?text=YT' }
		]
	},
	topBar: [
		'<strong>خصم 15%</strong> على <a href="#">مختارات طلاب العلم</a> هذا الأسبوع',
		'<a href="#">للبائعين</a>: <strong>افتح متجرك</strong> اليوم على بيت الحكمة'
	]
};
