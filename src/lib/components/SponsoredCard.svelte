<script lang="ts">
	import Info from '@lucide/svelte/icons/info';
	import type { SponsoredTitle } from '#lib/data/home';

	let { item }: { item: SponsoredTitle } = $props();
</script>

<div class="group/sponsored relative mb-4 isolate">
	<div class="relative rounded-lg shadow-lg" style="background-color: {item.bg}">
		<a href="#" title={item.title} aria-label={item.title} class="absolute inset-0 z-10 rounded-lg"></a>

		<div class="absolute -start-3 top-4 z-20">
			<button
				type="button"
				class="flex cursor-default items-stretch text-sm leading-5 font-bold text-white focus:outline-none"
			>
				<span class="flex items-center gap-1 bg-green py-1 pe-1 ps-2">
					إعلان مدفوع
					<Info class="h-[15px] w-[15px]" strokeWidth={2} />
				</span>
				<svg
					width="8"
					viewBox="0 0 8 28"
					preserveAspectRatio="none"
					class="-scale-x-100 fill-green"
					aria-hidden="true"
				>
					<path d="M0 0H8L0 28Z"></path>
				</svg>
			</button>
			<svg
				width="12"
				height="8"
				viewBox="0 0 12 8"
				class="block -scale-x-100 fill-[#333333]"
				aria-hidden="true"
			>
				<path d="M0 0H12V8Z"></path>
			</svg>

			<div class="invisible absolute inset-x-0 bottom-full opacity-0 transition-opacity group-hover/sponsored:visible group-hover/sponsored:opacity-100 group-focus-within/sponsored:visible group-focus-within/sponsored:opacity-100">
				<div
					role="tooltip"
					class="absolute bottom-[7px] start-0 w-64 rounded bg-[#333333] px-3.5 py-2.5 text-center text-xs leading-[18px] font-normal text-white shadow-lg sm:start-[calc(100%-28px)]"
				>
					هذه مساحة إعلانية مدفوعة. تساعد الإعلانات على تشغيل المتجر ودعم المكتبات المستقلة.
				</div>
				<svg width="14" height="8" viewBox="0 0 14 8" class="absolute bottom-0 start-[calc(100%-26.5px)] fill-[#333333]" aria-hidden="true">
					<path d="M0 0H14L7 8Z"></path>
				</svg>
			</div>
		</div>

		<div class="flex pt-2">
			<div class="w-2/5 pt-5 pe-2 pb-4 ps-3 sm:p-4 sm:pt-8">
				<div class="flex h-full flex-col justify-start p-1 sm:justify-center sm:p-3">
					<div class="text-center">
						<img
							src={item.image}
							alt={item.title}
							class="mb-2 h-[235px] w-full rounded-lg object-contain sm:h-[220px]"
						/>
					</div>
				</div>
			</div>

			<div class="flex w-3/5 flex-col justify-between pt-8 pe-3 pb-4 ps-2 sm:p-6 sm:pt-8 sm:ps-0">
				<div>
					<p class="mb-2 text-base leading-snug font-bold text-gray-900 sm:text-lg">{item.heading}</p>
					<p class="mb-3 text-sm leading-relaxed text-gray-700 sm:text-[15px]">{item.body}</p>
				</div>
				<div class="relative z-20 mt-auto">
					<a
						href="#"
						title={item.title}
						class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-sale px-4 py-4 text-sm font-bold text-white no-underline transition-opacity hover:opacity-90"
					>
						اعرف المزيد
					</a>
				</div>
			</div>
		</div>
	</div>
</div>
