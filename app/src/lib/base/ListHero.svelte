<script lang="ts">
	import { cn } from './utils';
	import { t } from '#lib/i18n';
	import type { CoverBook } from './types';

	let {
		title,
		description,
		curator,
		curatorHref,
		curatorIcon,
		covers,
		class: className
	}: {
		title: string;
		description?: string;
		curator?: string;
		curatorHref?: string;
		curatorIcon?: string;
		covers: CoverBook[];
		class?: string;
	} = $props();
</script>

<header class={cn('relative w-full overflow-hidden bg-primary-deep text-white', className)}>
	<div
		class="mx-auto grid max-w-[1314px] items-center gap-6 px-6 py-10 lg:h-[25rem] lg:grid-cols-2 lg:px-10 lg:py-0"
	>
		<div class="relative z-10 order-1">
			<h1 class="font-serif text-3xl leading-tight font-bold lg:text-5xl">{title}</h1>
			{#if description}
				<p class="mt-3 max-w-prose text-sm leading-relaxed text-white/85">{description}</p>
			{/if}
			{#if curator}
				{#if curatorHref}
					<a href={curatorHref} class="mt-4 flex w-fit items-center gap-2" aria-label={curator}>
						{#if curatorIcon}
							<img src={curatorIcon} alt="" width="48" height="48" class="h-12 w-12 rounded-full object-cover" loading="lazy" />
						{/if}
						<p class="text-white">{t('base.curatedBy', { curator })}</p>
					</a>
				{:else}
					<div class="mt-4 flex items-center gap-2">
						{#if curatorIcon}
							<img src={curatorIcon} alt="" width="48" height="48" class="h-12 w-12 rounded-full object-cover" loading="lazy" />
						{/if}
						<p class="text-white">{t('base.curatedBy', { curator })}</p>
					</div>
				{/if}
			{/if}
		</div>

		<div class="order-2 grid grid-cols-3 gap-2 sm:gap-3 lg:h-full lg:items-center" aria-hidden="true">
			{#each covers.slice(0, 6) as cover, i}
				<img
					src={cover.image}
					alt=""
					width="137"
					height="205"
					loading="lazy"
					class={cn(
						'aspect-[137/205] w-full rounded object-cover shadow-cover',
						i % 3 === 1 ? 'translate-y-3' : '-translate-y-2'
					)}
				/>
			{/each}
		</div>
	</div>
</header>
