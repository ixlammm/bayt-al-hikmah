<script lang="ts">
	import { blurStyle } from '#lib/blur';
	import { onMount } from 'svelte';
	import Pause from '@lucide/svelte/icons/pause';
	import Play from '@lucide/svelte/icons/play';
	import type { HeroSlide } from '#lib/data/home';
	import { t } from '#lib/i18n';

	let { slides }: { slides: HeroSlide[] } = $props();

	let index = $state(0);
	let paused = $state(false);
	let timer: ReturnType<typeof setInterval> | null = null;

	function restartTimer() {
		if (timer !== null) {
			clearInterval(timer);
			timer = null;
		}

		if (slides.length < 2 || paused) return;

		timer = setInterval(() => {
			index = (index + 1) % slides.length;
		}, 7000);
	}

	onMount(() => {
		restartTimer();
		return () => {
			if (timer !== null) clearInterval(timer);
		};
	});

	function goToSlide(next: number) {
		index = next;
		restartTimer();
	}

	const themes = {
		sage: {
			bg: 'linear-gradient(120deg,#f8fbf2 0%,#eef4e3 45%,#d9e7c7 100%)',
			text: 'text-[#2e4728]',
			sub: 'text-[#41593a]',
			eyebrow: 'text-[#6b8a4b]',
			button: 'bg-[#3f5f35] text-white hover:bg-[#334d2a]',
			shelf: '#b7cba2',
			glow: 'rgba(255,255,255,0.55)',
			accent: '#a8c389'
		},
		festive: {
			bg: 'linear-gradient(120deg,#0e352e 0%,#14453a 55%,#0a2b25 100%)',
			text: 'text-[#f7fbfb]',
			sub: 'text-[#cfe2e5]',
			eyebrow: 'text-[#9fc4ca]',
			button: 'bg-[#eef6f7] text-[#123c34] hover:bg-[#d8e9eb]',
			shelf: '#d8e9eb',
			glow: 'rgba(200,240,245,0.16)',
			accent: '#9fc4ca'
		},
		winter: {
			bg: 'linear-gradient(120deg,#f4fafe 0%,#e3f1f8 50%,#cfe6f1 100%)',
			text: 'text-[#26526a]',
			sub: 'text-[#356a85]',
			eyebrow: 'text-[#5e8fa6]',
			button: 'bg-sale text-white hover:bg-[#c81f4b]',
			shelf: '#a9cddd',
			glow: 'rgba(255,255,255,0.65)',
			accent: '#8ec1d8'
		}
	} as const;

	const turns = [-6, 3, -3, 6];

	function readableText(color: string | null | undefined): string {
		let hex = (color ?? '#d8e9eb').replace('#', '');

		if (hex.length === 3) {
			hex = hex
				.split('')
				.map((part) => part + part)
				.join('');
		}

		const r = Number.parseInt(hex.slice(0, 2), 16) || 0;
		const g = Number.parseInt(hex.slice(2, 4), 16) || 0;
		const b = Number.parseInt(hex.slice(4, 6), 16) || 0;
		const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

		return luminance > 0.6 ? '#17282c' : '#f7fbfb';
	}
</script>

<div class="w-full lg:px-6 lg:py-2">
	<div class="overflow-hidden lg:rounded-xl" aria-roledescription="carousel" aria-label={t('hero.carousel')}>
		<div class="flex transition-transform duration-500 ease-out" style="transform: translate3d({index * 100}%, 0, 0);">
			{#each slides as slide, i}
				{@const theme = themes[slide.theme]}
				<div class="min-w-0 flex-[0_0_100%]" aria-hidden={i !== index}>
					<div
						class="relative block h-[230px] overflow-hidden sm:h-[300px] lg:h-[358px]"
						style="background: {theme.bg}"
					>
						<div
							class="pointer-events-none absolute -start-24 -top-24 h-72 w-72 rounded-full blur-2xl"
							style="background: {theme.glow}"
						></div>
						<div
							class="pointer-events-none absolute -end-20 -bottom-24 h-64 w-64 rounded-full opacity-30 blur-xl sm:h-80 sm:w-80"
							style="background: {theme.accent}"
						></div>

						<div class="relative z-10 flex h-full items-center">
							<a
								href={slide.href || '#'}
								class="flex h-full w-full flex-col items-center justify-center px-7 text-center sm:px-12 lg:w-[56%] lg:items-start lg:px-14 lg:text-start xl:ps-20"
								tabindex={i === index ? 0 : -1}
								aria-label={slide.title}
							>
								<p class="mb-2 text-[11px] font-bold {theme.eyebrow} sm:text-xs">{slide.eyebrow}</p>
								<h2 class="text-3xl leading-tight font-bold {theme.text} sm:text-4xl lg:text-[44px]">
									{slide.title}
								</h2>
								<p class="mt-3 max-w-md text-sm leading-relaxed {theme.sub} sm:text-base lg:text-lg">
									{slide.subtitle}
								</p>
								<span
									class="mt-5 inline-flex w-fit items-center rounded-full px-6 py-2.5 text-sm font-bold shadow-sm transition-colors {theme.button}"
								>
									{slide.cta}
								</span>
								{#if slide.note}
									<p class="mt-3 text-[11px] font-semibold {theme.sub} opacity-80 sm:text-xs">{slide.note}</p>
								{/if}
							</a>

							<div class="relative hidden h-full flex-1 items-center justify-center lg:flex">
								<div
									class="absolute bottom-[19%] h-2.5 w-[86%] rounded-full opacity-70"
									style="background: {theme.shelf}"
								></div>
								<div class="relative flex items-end justify-center pb-2">
									{#each slide.books as book, bi (book.id ?? bi)}
										{@const rotation =
											typeof book.rotation === 'number' ? book.rotation : turns[bi % turns.length]}
										{@const color = book.color || '#d8e9eb'}
										<a
											href={book.href || '#'}
											class="group/book relative block shrink-0 cursor-pointer transition-transform duration-300 ease-out hover:z-20 hover:-translate-y-2 hover:scale-[1.05] focus-visible:z-20 focus-visible:-translate-y-2 focus-visible:scale-[1.05] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
											style="z-index: {slide.books.length - bi}; margin-inline-start: {bi === 0 ? 0 : -26}px;"
											tabindex={i === index ? 0 : -1}
											title={book.shop ? `${book.title} — ${book.shop}` : book.title}
											aria-label={t('hero.bookCoverAlt', { title: book.title })}
										>
											{#if book.image}
												<img
													src={book.image}
													alt={t('hero.bookCoverAlt', { title: book.title })}
													loading={i === 0 ? 'eager' : 'lazy'}
													class="h-36 w-auto rounded shadow-[0_16px_28px_rgba(20,25,20,0.35)] transition-[filter,box-shadow] duration-300 ease-out group-hover/book:brightness-110 group-hover/book:shadow-[0_24px_40px_rgba(20,25,20,0.45)] xl:h-48"
													style="background-color: {color}; {blurStyle(book.blur) ?? ''} transform: rotate({rotation}deg);"
												/>
											{:else}
												<div
													class="flex h-36 w-24 items-center justify-center overflow-hidden rounded p-2 text-center text-sm leading-snug font-bold shadow-[0_16px_28px_rgba(20,25,20,0.35)] transition-[filter,box-shadow] duration-300 ease-out group-hover/book:brightness-110 group-hover/book:shadow-[0_24px_40px_rgba(20,25,20,0.45)] xl:h-48 xl:w-32"
													style="background: {color}; color: {readableText(color)}; transform: rotate({rotation}deg);"
												>
													<span>{book.title}</span>
												</div>
											{/if}
										</a>
									{/each}
								</div>
							</div>
						</div>
					</div>
				</div>
			{/each}
		</div>
	</div>

	<div class="flex items-center justify-center gap-3 pt-4 pb-4">
		<div class="flex items-center gap-2">
			{#each slides as _, i}
				<button
					type="button"
					aria-label={t('hero.goToSlide', { index: i + 1 })}
					aria-current={i === index}
					class="h-[10px] w-[10px] rounded-full transition-colors lg:h-[14px] lg:w-[14px] {i === index
						? 'bg-primary'
						: 'bg-primary-soft hover:bg-line-strong'}"
					onclick={() => goToSlide(i)}
				></button>
			{/each}
		</div>
		<button
			type="button"
			aria-label={paused ? t('hero.play') : t('hero.pause')}
			class="flex h-4 w-4 items-center justify-center text-primary transition-opacity hover:opacity-80"
			onclick={() => {
				paused = !paused;
				restartTimer();
			}}
		>
			{#if paused}
				<Play class="h-[14px] w-[14px] fill-current" strokeWidth={0} />
			{:else}
				<Pause class="h-[14px] w-[14px] fill-current" strokeWidth={0} />
			{/if}
		</button>
	</div>
</div>
