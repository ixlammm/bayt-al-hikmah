<script lang="ts">
	import SponsoredRibbon from './SponsoredRibbon.svelte';
	import Button from './Button.svelte';
	import { cn } from './utils';
	import type { SponsoredItem } from './types';

	let {
		item,
		class: className
	}: {
		item: SponsoredItem;
		class?: string;
	} = $props();
</script>

<div class={cn('group/sponsored relative isolate mb-4', className)}>
	<div class="relative rounded-lg shadow-lg" style="background-color: {item.background ?? 'var(--color-surface)'}">
		<a href={item.href} title={item.title} aria-label={item.title} class="absolute inset-0 z-10 rounded-lg"></a>

		<SponsoredRibbon />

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
					<p class="mb-2 text-base leading-snug font-bold text-ink sm:text-lg">{item.heading}</p>
					<p class="mb-3 text-sm leading-relaxed text-ink/80 sm:text-[15px]">{item.body}</p>
				</div>
				<div class="relative z-20 mt-auto">
					<Button href={item.href} variant="sale" size="xl" fullWidth title={item.title}>
						{item.ctaLabel}
					</Button>
				</div>
			</div>
		</div>
	</div>
</div>
