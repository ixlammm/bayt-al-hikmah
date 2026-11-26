<script lang="ts">
	import { onMount } from 'svelte';

	const slides = [
		{ html: '<strong>خصم 15%</strong> على <a href="#" class="underline">مختارات طلاب العلم</a> هذا الأسبوع' },
		{ html: '<a href="#" class="underline">للبائعين</a>: <strong>افتح متجرك</strong> اليوم على كتابك' }
	];

	let index = $state(1);

	onMount(() => {
		const timer = setInterval(() => (index = (index + 1) % slides.length), 6000);
		return () => clearInterval(timer);
	});
</script>

<div class="grid overflow-hidden text-center text-sm" style="background-color: #FAF8F0; color: #333333;">
	{#each slides as slide, i}
		<div
			class="flex items-center justify-center px-4 py-2 transition-transform duration-500 ease-in-out [grid-area:1/1]"
			class:-translate-y-full={i !== index}
			aria-hidden={i !== index}
		>
			<div>{@html slide.html}</div>
		</div>
	{/each}
</div>
