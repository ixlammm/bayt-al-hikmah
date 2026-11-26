<script lang="ts">
	import { onMount } from 'svelte';
	import X from '@lucide/svelte/icons/x';

	let visible = $state(false);

	onMount(() => {
		visible = localStorage.getItem('kitabok-cookie-consent') !== 'true';
	});

	function decide() {
		localStorage.setItem('kitabok-cookie-consent', 'true');
		visible = false;
	}
</script>

{#if visible}
	<div class="fixed inset-x-0 bottom-0 z-50 bg-espresso px-4 py-4 text-white shadow-[0_-4px_20px_rgba(0,0,0,0.2)] md:px-6">
		<div class="mx-auto flex max-w-7xl flex-col gap-3 md:flex-row md:items-center md:justify-between">
			<p class="max-w-4xl pe-8 text-sm leading-relaxed">
				يستخدم هذا الموقع تقنيات مثل ملفات تعريف الارتباط لتشغيل الوظائف الأساسية، وكذلك للتحليلات والتخصيص
				والإعلانات الموجّهة. لمعرفة المزيد، راجع:
				<a href="#" class="text-white underline">سياسة الخصوصية</a>
			</p>
			<div class="flex shrink-0 items-center gap-2">
				<button
					class="rounded-full border border-white px-4 py-2 text-sm font-bold text-white transition-colors hover:bg-white/10"
					onclick={decide}
				>
					أرفض
				</button>
				<button
					class="rounded-full bg-white px-5 py-2 text-sm font-bold text-espresso transition-opacity hover:opacity-90"
					onclick={decide}
				>
					أوافق على الكل
				</button>
				<button class="ms-2 rounded p-1 text-white hover:bg-white/10" aria-label="إغلاق" onclick={decide}>
					<X class="h-5 w-5" />
				</button>
			</div>
		</div>
	</div>
{/if}
