<script lang="ts">
	import Search from '@lucide/svelte/icons/search';

	let { mobile = false }: { mobile?: boolean } = $props();
</script>

<form
	class="flex h-10 w-full min-w-0 items-center gap-2 rounded-full bg-[#f0f0f0] px-3 {mobile
		? ''
		: 'max-w-[500px] lg:h-[45px]'}"
	action="/"
	method="GET"
	role="search"
	onsubmit={(e) => e.preventDefault()}
>
	<button class="flex shrink-0 items-center" aria-label="بحث" type="submit">
		<Search class="h-3.5 w-3.5 text-[#333] lg:h-4 lg:w-4" strokeWidth={2} />
	</button>
	<input
		class="min-w-0 flex-1 border-0 bg-transparent p-0 text-ellipsis placeholder:text-[#636363] focus:ring-0 focus:outline-none lg:text-sm lg:placeholder:text-sm"
		type="text"
		placeholder="ابحث بالعنوان أو المؤلف أو الموضوع"
		name="keywords"
		aria-label="ابحث عن كتاب إسلامي"
	/>
</form>
