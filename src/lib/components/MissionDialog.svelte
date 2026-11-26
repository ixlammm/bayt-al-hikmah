<script lang="ts">
	import { Dialog } from 'bits-ui';
	import Info from '@lucide/svelte/icons/info';
	import X from '@lucide/svelte/icons/x';
</script>

<Dialog.Root>
	<Dialog.Trigger
		class="group/banner relative flex w-full cursor-pointer flex-col items-center justify-center gap-x-1 bg-primary-tint px-10 py-2 text-center text-sm text-[#333333] lg:flex-row lg:px-0 lg:text-base"
		aria-label="تعرّف على رسالتنا"
	>
		<span class="block lg:inline lg:ms-1">كتب إسلامية من المكتبات ودور النشر المستقلة.</span>
		<span class="block text-primary lg:inline lg:ms-1">اكتشف كيف</span>
		<Info class="absolute end-5 top-1/2 h-6 w-6 shrink-0 -translate-y-1/2 text-primary lg:static lg:ms-1.5 lg:translate-y-0" strokeWidth={2} />
	</Dialog.Trigger>
	<Dialog.Portal>
		<Dialog.Overlay class="fixed inset-0 z-40 bg-black/10" />
		<Dialog.Content
			class="fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100%-40px)] w-full max-w-[434px] -translate-x-1/2 -translate-y-1/2 flex-col items-center overflow-y-auto rounded-[22px] bg-white p-4 text-sm text-[#2c293b] shadow-[0_0_10px_rgba(0,0,0,0.1)] outline-none"
		>
			<Dialog.Close
				class="absolute end-3.5 top-3.5 z-20 transform text-black transition-transform hover:scale-[1.15]"
			>
				<span class="sr-only">إغلاق</span>
				<X class="h-7 w-7" strokeWidth={2} />
			</Dialog.Close>
			<div class="relative flex flex-col items-center px-5">
				<img
					src="https://placehold.co/96x82/efe4d4/5c4a33?text=Logo"
					alt="شعار"
					class="my-4 rounded"
					width="96"
					height="82"
				/>
				<Dialog.Title
					class="mb-5 text-center text-2xl leading-9 font-bold text-black"
					style="font-family: var(--font-serif);"
				>
					رسالتنا: كتب إسلامية تصل إلى طلاب العلم
				</Dialog.Title>
				<Dialog.Description class="text-center text-base leading-loose text-black">
					نجمع طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين. يتيح كتابك للبائعين فتح متاجرهم وعرض
					كتبهم، ويمنح القرّاء طريقة بسيطة لاكتشاف الكتب الإسلامية وشرائها مباشرة من أصحابها.
				</Dialog.Description>
				<img
					src="https://placehold.co/260x86/f1e7d8/5c4a33?text=Badge"
					alt="شارة"
					class="my-2 rounded"
					height="86"
					width="260"
				/>
				<a
					href="#"
					class="mt-1 mb-4 w-full cursor-pointer rounded-full border-2 border-transparent bg-[#ab8b64] px-8 py-4 text-center font-bold text-espresso transition-all duration-200 hover:scale-x-[1.025] hover:border-[#ab8b64] hover:bg-white hover:text-[#ab8b64]"
				>
					اعرف المزيد
				</a>
			</div>
		</Dialog.Content>
	</Dialog.Portal>
</Dialog.Root>
