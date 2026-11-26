<script lang="ts">
	import HeroCarousel from '#lib/components/HeroCarousel.svelte';
	import ListCard from '#lib/components/ListCard.svelte';
	import SponsoredCard from '#lib/components/SponsoredCard.svelte';
	import BookList from '#lib/components/BookList.svelte';
	import Footer from '#lib/components/Footer.svelte';
	import SellerBanner from '#lib/components/SellerBanner.svelte';
	import CookieBanner from '#lib/components/CookieBanner.svelte';
	import { featuredLists, sponsoredTitles, listRows } from '#lib/data/home';

	let visibleCount = $state(10);
	const visibleRows = $derived(listRows.slice(0, visibleCount));
</script>

<svelte:head>
	<title>كتابك: كتب إسلامية من المكتبات ودور النشر لطلاب العلم</title>
	<meta
		name="description"
		content="تصفّح كتب التفسير والحديث والفقه والعقيدة واللغة العربية من مكتبات ودور نشر مستقلة، أو افتح متجرك وابدأ البيع على كتابك."
	/>
</svelte:head>

<main class="w-full flex-grow">
	<HeroCarousel />

	<div
		class="flex w-full flex-shrink-0 flex-col items-center overflow-x-clip lg:mx-auto lg:min-h-screen lg:max-w-[1314px] lg:gap-6 lg:p-6 lg:px-8 lg:pt-3"
	>
		<div class="flex w-full flex-col items-center lg:max-w-[1250px]">
			<div class="grid h-full w-full grid-cols-1 gap-4 lg:grid-cols-2 lg:gap-x-6 lg:gap-y-10">
				{#each featuredLists.slice(0, 2) as list}
					<div class="col-span-1 w-full px-4 lg:px-0">
						<ListCard {list} />
					</div>
				{/each}

				<div class="col-span-1 grid w-full grid-cols-1 gap-6 px-4 lg:col-span-2 lg:grid-cols-2 lg:px-0">
					{#each sponsoredTitles as item}
						<SponsoredCard {item} />
					{/each}
				</div>

				<SellerBanner />

				{#each visibleRows as list (list.title)}
					<BookList {list} />
				{/each}

				{#if visibleCount < listRows.length}
					<div class="col-span-1 mt-2 flex w-full justify-center lg:col-span-2">
						<button
							type="button"
							class="cursor-pointer rounded-full border-2 border-primary px-8 py-3 text-sm font-bold text-primary transition-opacity hover:opacity-70"
							onclick={() => (visibleCount = listRows.length)}
						>
							عرض المزيد
						</button>
					</div>
				{/if}
			</div>
		</div>

		<section class="w-full px-4 pt-4 pb-12 text-black md:w-2/3 lg:px-0">
			<h1 class="mb-4 font-serif text-2xl leading-snug font-bold lg:text-3xl">
				كتابك: منصة كتب إسلامية لطلاب العلم.
			</h1>
			<p class="mb-4 text-[16px] leading-loose text-gray-700 last:mb-0">
				يجمع كتابك طلاب العلم بالمكتبات ودور النشر والبائعين المستقلين. تصفّح كتب
				<a class="underline" href="#">التفسير</a>، <a class="underline" href="#">الحديث</a>،
				<a class="underline" href="#">الفقه</a>، <a class="underline" href="#">العقيدة</a>،
				<a class="underline" href="#">اللغة العربية</a>، <a class="underline" href="#">السيرة والتاريخ</a>،
				<a class="underline" href="#">المتون والشروح</a> وغيرها، واكتشف قوائم مختارة تناسب مستواك في الطلب.
			</p>
			<p class="mb-4 text-[16px] leading-loose text-gray-700 last:mb-0">
				هل تدير مكتبة أو دار نشر أو تبيع كتباً مستقلة؟ <a class="underline" href="#">افتح متجرك على كتابك</a>،
				واعرض كتبك لجمهور من طلاب العلم، وأدر مخزونك وطلباتك وشحنك من لوحة واحدة. ابدأ البيع اليوم وانضم إلى
				شبكة البائعين.
			</p>
			<p class="mb-4 text-[16px] leading-loose text-gray-700 last:mb-0">
				اقرأ كتبك الإسلامية في أي وقت وأي مكان عبر تطبيقات كتابك لنظامي iOS وAndroid.
			</p>
		</section>
	</div>
</main>

<Footer />
<CookieBanner />
