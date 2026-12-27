<script lang="ts">
	import ChevronLeft from '@lucide/svelte/icons/chevron-left';
	import ChevronRight from '@lucide/svelte/icons/chevron-right';
	import IconButton from './IconButton.svelte';
	import { cn } from './utils';
	import { t } from '#lib/i18n';

	let {
		title,
		titleHref,
		curator,
		curatorHref,
		curatorIcon,
		viewAllHref,
		viewAllLabel,
		onPrev,
		onNext,
		prevDisabled = false,
		nextDisabled = false,
		class: className
	}: {
		title: string;
		titleHref?: string;
		curator?: string;
		curatorHref?: string;
		curatorIcon?: string;
		viewAllHref?: string;
		viewAllLabel?: string;
		onPrev?: () => void;
		onNext?: () => void;
		prevDisabled?: boolean;
		nextDisabled?: boolean;
		class?: string;
	} = $props();

	let showArrows = $derived(Boolean(onPrev || onNext));
</script>

<div class={cn('flex w-full flex-col', className)}>
	<div class="flex items-center">
		{#if titleHref}
			<a href={titleHref} aria-label={title}>
				<h2 class="me-2 mb-2 font-serif text-xl leading-snug font-bold text-ink lg:mb-0 lg:text-2xl">
					{title}
				</h2>
			</a>
		{:else}
			<h2 class="me-2 mb-2 font-serif text-xl leading-snug font-bold text-ink lg:mb-0 lg:text-2xl">
				{title}
			</h2>
		{/if}
	</div>

	<div class="flex items-center gap-2 self-stretch">
		<div class="flex flex-1 items-center">
			{#if curator}
				{#if curatorHref}
					<a href={curatorHref} class="flex items-center gap-2" aria-label={curator}>
						{#if curatorIcon}
							<img src={curatorIcon} alt="" width="24" height="24" class="h-6 w-6 rounded-full object-cover" loading="lazy" />
						{/if}
						<p class="text-sm text-muted">{t('base.curatedBy', { curator })}</p>
					</a>
				{:else}
					<div class="flex items-center gap-2">
						{#if curatorIcon}
							<img src={curatorIcon} alt="" width="24" height="24" class="h-6 w-6 rounded-full object-cover" loading="lazy" />
						{/if}
						<p class="text-sm text-muted">{t('base.curatedBy', { curator })}</p>
					</div>
				{/if}
			{/if}
		</div>

		<div class="ms-auto flex items-center gap-2">
			{#if viewAllHref}
				<a href={viewAllHref} aria-label={viewAllLabel ?? title}>
					<p class="border-b border-primary text-base whitespace-nowrap text-ink">
						{viewAllLabel ?? title}
					</p>
				</a>
			{/if}

			{#if showArrows}
				<IconButton
					label={t('base.previous')}
					onclick={onPrev}
					disabled={prevDisabled}
					class="hidden lg:inline-flex"
				>
					<ChevronRight strokeWidth={1.5} />
				</IconButton>
				<IconButton
					label={t('base.next')}
					onclick={onNext}
					disabled={nextDisabled}
					class="hidden lg:inline-flex"
				>
					<ChevronLeft strokeWidth={1.5} />
				</IconButton>
			{/if}
		</div>
	</div>
</div>
