<script lang="ts">
	import Info from '@lucide/svelte/icons/info';
	import { cn } from './utils';
	import { t } from '#lib/i18n';

	let {
		label = t('base.sponsored'),
		tooltip = t('base.sponsoredTooltip'),
		class: className
	}: {
		label?: string;
		tooltip?: string;
		class?: string;
	} = $props();
</script>

<div class={cn('group/sponsored absolute -start-3 top-4 z-20', className)}>
	<button
		type="button"
		class="flex cursor-default items-stretch text-sm leading-5 font-bold text-white focus:outline-none"
	>
		<span class="flex items-center gap-1 bg-green py-1 pe-1 ps-2">
			{label}
			<Info class="h-[15px] w-[15px]" strokeWidth={2} aria-hidden="true" />
		</span>
		<svg width="8" viewBox="0 0 8 28" preserveAspectRatio="none" class="-scale-x-100 fill-green" aria-hidden="true">
			<path d="M0 0H8L0 28Z"></path>
		</svg>
	</button>
	<svg width="12" height="8" viewBox="0 0 12 8" class="block -scale-x-100 fill-ink" aria-hidden="true">
		<path d="M0 0H12V8Z"></path>
	</svg>

	<div
		class="invisible absolute inset-x-0 bottom-full opacity-0 transition-opacity group-hover/sponsored:visible group-hover/sponsored:opacity-100 group-focus-within/sponsored:visible group-focus-within/sponsored:opacity-100"
	>
		<div
			role="tooltip"
			class="absolute bottom-[7px] start-0 w-64 rounded bg-ink px-3.5 py-2.5 text-center text-xs leading-[18px] font-normal text-white shadow-lg sm:start-[calc(100%-28px)]"
		>
			{tooltip}
		</div>
		<svg width="14" height="8" viewBox="0 0 14 8" class="absolute bottom-0 start-[calc(100%-26.5px)] fill-ink" aria-hidden="true">
			<path d="M0 0H14L7 8Z"></path>
		</svg>
	</div>
</div>
