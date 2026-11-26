<script lang="ts">
	import Store from '@lucide/svelte/icons/store';
	import ArrowLeft from '@lucide/svelte/icons/arrow-left';
</script>

<div class="col-span-1 w-full px-4 lg:col-span-2 lg:px-0">
	<div
		class="flex flex-col items-start gap-5 rounded-xl border border-[#e4d7c3] bg-primary-tint p-6 md:flex-row md:items-center md:justify-between lg:p-8"
	>
		<div class="flex items-start gap-4">
			<span class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-full bg-primary/20 text-primary-deep sm:flex">
				<Store class="h-6 w-6" strokeWidth={1.7} />
			</span>
			<div>
				<p class="text-xs font-bold text-primary">للمكتبات ودور النشر والبائعين</p>
				<h2 class="mt-1 font-serif text-2xl leading-snug font-bold text-[#3d3022]">افتح متجرك على كتابك</h2>
				<p class="mt-2 max-w-2xl text-sm leading-relaxed text-[#5c4a33]">
					اعرض كتبك الإسلامية لطلاب العلم، وأدر المخزون والطلبات من لوحة واحدة.
				</p>
			</div>
		</div>
		<a
			href="#"
			class="inline-flex shrink-0 items-center gap-2 rounded-full bg-primary px-6 py-3 text-sm font-bold text-espresso transition-opacity hover:opacity-90"
		>
			ابدأ البيع
			<ArrowLeft class="h-4 w-4" strokeWidth={2} />
		</a>
	</div>
</div>
