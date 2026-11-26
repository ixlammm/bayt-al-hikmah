<script lang="ts">
	import { Accordion } from 'bits-ui';
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import Star from '@lucide/svelte/icons/star';
	import { footerColumns } from '#lib/data/nav';

	const openColumns = footerColumns.map((c) => c.title);

	const socials = [
		{ label: 'فيسبوك', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=FB' },
		{ label: 'إنستغرام', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=IG' },
		{ label: 'تويتر', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=X' },
		{ label: 'يوتيوب', icon: 'https://placehold.co/30x30/efe4d4/5c4a33?text=YT' }
	];

	const legal = ['شروط الاستخدام', 'إشعار إمكانية الوصول', 'إشعار الخصوصية'];
</script>

<footer class="relative z-0">
	<div class="flex w-full flex-col items-center justify-center bg-primary-deep p-6">
		<p class="pb-4 text-center font-serif text-lg leading-relaxed font-bold text-white">
			اقرأ كتبك الإسلامية في أي وقت وأي مكان عبر تطبيقات كتابك لنظامي iOS وAndroid.
		</p>
		<div class="flex space-x-4">
			<a href="#" aria-label="متجر التطبيقات">
				<img src="https://placehold.co/140x45/ffffff/5c4a33?text=App+Store" alt="" width="140" height="45" class="rounded" />
			</a>
			<a href="#" aria-label="متجر بلاي">
				<img src="https://placehold.co/140x45/ffffff/5c4a33?text=Google+Play" alt="" width="140" height="45" class="rounded" />
			</a>
		</div>
	</div>

	<div class="flex w-full flex-col items-center gap-12 bg-espresso p-6 md:p-6 lg:px-6 lg:pt-12">
		<div class="flex w-full max-w-6xl flex-col items-center justify-center gap-2 lg:gap-12">
			<div class="grid w-full grid-cols-1 items-start gap-6 md:grid-cols-2 lg:grid-cols-5 lg:gap-8">
				<Accordion.Root type="multiple" value={openColumns} class="contents">
					{#each footerColumns as column}
						<Accordion.Item value={column.title} class="group">
							<Accordion.Header>
								<Accordion.Trigger
									class="flex w-full cursor-pointer list-none items-center justify-between text-start font-serif text-[18px] leading-[26px] font-bold text-white"
								>
									<span>{column.title}</span>
									<ChevronDown
										class="ms-2 h-5 w-5 shrink-0 transition-transform group-data-[state=open]:rotate-180 md:hidden"
										strokeWidth={1.5}
									/>
								</Accordion.Trigger>
							</Accordion.Header>
							<Accordion.Content class="overflow-hidden">
								<ul class="mt-2 flex flex-col gap-2">
									{#each column.links as link}
										<li>
											<a
												href="#"
												class="font-sans text-[15px] leading-6 font-normal text-white hover:underline md:text-sm"
											>
												{link}
											</a>
										</li>
									{/each}
								</ul>
							</Accordion.Content>
						</Accordion.Item>
					{/each}
				</Accordion.Root>

				<div class="flex flex-col">
					<div class="mb-6 flex flex-col items-start">
						<h3 class="mb-3 w-full text-start font-sans text-[15px] font-bold text-white">
							احصل على ترشيحات الكتب الإسلامية في بريدك!
						</h3>
						<a
							href="#"
							class="w-full rounded bg-primary px-5 py-2.5 text-center font-sans text-[14px] font-bold text-espresso hover:opacity-90 focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-espresso focus:outline-none"
						>
							اشترك
						</a>
						<p class="mt-3 text-start font-sans text-[10px] leading-relaxed font-normal text-white">
							بالاشتراك في العروض والتحديثات البريدية، فإنك توافق على سياسة الخصوصية وشروط الاستخدام.
						</p>
					</div>
					<nav class="flex flex-col items-center" aria-label="تابعنا">
						<h3 class="mb-2 text-start font-sans text-[14px] font-normal text-white">تابعنا</h3>
						<div class="mb-4 flex items-center justify-center gap-4">
							{#each socials as social}
								<a href="#" aria-label="{social.label}" title="{social.label}">
									<img src={social.icon} alt="" width="30" height="30" class="rounded" />
								</a>
							{/each}
						</div>
					</nav>
				</div>
			</div>

			<section class="flex w-full flex-col items-center gap-6 lg:flex-row lg:justify-center lg:gap-10">
				<div class="flex w-[220px] flex-col gap-1 rounded bg-[#2e2418] p-3" aria-label="تقييمات القرّاء">
					<div class="flex items-center gap-1 text-sm font-bold text-white">
						<span class="text-[#00b67a]">★</span> تقييمات القرّاء
					</div>
					<div class="flex gap-0.5" aria-label="4.8 من 5 نجوم">
						{#each Array(5) as _}
							<span class="flex h-5 w-5 items-center justify-center bg-[#00b67a] text-[#2e2418]">
								<Star class="h-4 w-4 fill-white text-white" strokeWidth={0} />
							</span>
						{/each}
					</div>
					<p class="text-xs text-white">
						<span class="font-bold">التقييم 4.8</span>
						<span class="text-white/70">| 128 مراجعة</span>
					</p>
				</div>

				<div class="flex shrink-0 flex-row items-center justify-center gap-2.5">
					<a href="#" aria-label="شارة" class="block shrink-0">
						<img
							src="https://placehold.co/153x71/f1e7d8/5c4a33?text=Badge"
							alt="شارة"
							width="153"
							height="71"
							class="rounded object-contain"
						/>
					</a>
					<a href="#" aria-label="شعار" class="block shrink-0">
						<img
							src="https://placehold.co/66x81/f1e7d8/5c4a33?text=Logo"
							alt="شعار"
							width="66"
							height="81"
							class="rounded object-contain"
						/>
					</a>
				</div>

				<div class="flex flex-col items-center">
					<div class="mb-2 text-center font-sans text-[14px] font-normal text-white">طرق الدفع المقبولة</div>
					<div class="flex items-center justify-center gap-[5px]">
						{#each Array(4) as _}
							<img
								src="https://placehold.co/37x24/ffffff/5c4a33?text=Card"
								alt="بطاقة دفع"
								width="37"
								height="24"
								class="rounded"
							/>
						{/each}
					</div>
					<div class="mt-[5px] flex items-center justify-center gap-[5px]">
						<img
							src="https://placehold.co/120x26/ffffff/5c4a33?text=Payments"
							alt="مدفوعات"
							width="120"
							height="26"
							class="rounded"
						/>
					</div>
				</div>
			</section>
		</div>

		<section class="w-full text-center">
			<div class="flex flex-col items-center gap-3 lg:flex-row lg:justify-center lg:gap-6">
				<p class="text-sm text-white">© 2026 كتابك. جميع الحقوق محفوظة</p>
				<div class="flex flex-wrap items-center justify-center gap-x-6 gap-y-2 lg:flex-nowrap lg:gap-y-0">
					{#each legal as item}
						<a href="#" class="text-center text-sm text-white underline">{item}</a>
					{/each}
					<span class="flex items-center gap-1">
						<img
							src="https://placehold.co/30x14/efe4d4/5c4a33?text=ON"
							alt=""
							class="h-3.5 w-auto rounded-sm"
							aria-hidden="true"
							width="30"
							height="14"
						/>
						<button type="button" class="cursor-pointer text-center text-sm text-white underline">
							خيارات الخصوصية
						</button>
					</span>
				</div>
				<a href="#" class="flex items-center gap-2 rounded-full bg-white px-3 py-1.5" aria-label="اللغة والمنطقة">
					<img
						src="https://placehold.co/24x18/efe4d4/5c4a33?text=AR"
						alt=""
						width="24"
						height="18"
						class="rounded-sm"
					/>
					<span class="text-sm font-bold text-gray-800">AR/EN</span>
				</a>
			</div>
		</section>
	</div>
</footer>
