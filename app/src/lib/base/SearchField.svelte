<script lang="ts">
	import Search from '@lucide/svelte/icons/search';
	import { cn } from './utils';
	import { t } from '#lib/i18n';

	let {
		value = $bindable(''),
		action = '/',
		name = 'keywords',
		placeholder = t('search.placeholder'),
		label = t('search.label'),
		submitLabel = t('search.submit'),
		size = 'md',
		class: className,
		autocomplete,
		inputRole,
		ariaControls,
		ariaExpanded,
		ariaActivedescendant,
		ariaAutocomplete,
		oninput,
		onkeydown,
		onfocus,
		onblur,
		onsubmit
	}: {
		value?: string;
		action?: string;
		name?: string;
		placeholder?: string;
		label?: string;
		submitLabel?: string;
		size?: 'sm' | 'md' | 'lg';
		class?: string;
		autocomplete?: HTMLInputElement['autocomplete'];
		inputRole?: string;
		ariaControls?: string;
		ariaExpanded?: boolean;
		ariaActivedescendant?: string;
		ariaAutocomplete?: 'list' | 'both' | 'inline' | 'none';
		oninput?: (event: Event) => void;
		onkeydown?: (event: KeyboardEvent) => void;
		onfocus?: (event: FocusEvent) => void;
		onblur?: (event: FocusEvent) => void;
		onsubmit?: (event: SubmitEvent) => void;
	} = $props();

	const sizes = {
		sm: 'h-10 text-sm',
		md: 'h-11 text-sm',
		lg: 'h-[45px] text-sm'
	};
</script>

<form
	{action}
	method="GET"
	role="search"
	class={cn('flex w-full min-w-0 items-center gap-2 rounded-full bg-[#f8f8f8] px-3', sizes[size], className)}
	{onsubmit}
>
	<button type="submit" class="flex shrink-0 cursor-pointer items-center" aria-label={submitLabel}>
		<Search class="h-3.5 w-3.5 text-ink lg:h-4 lg:w-4" strokeWidth={2} />
	</button>
	<input
		bind:value
		class="min-w-0 flex-1 border-0 bg-transparent p-0 text-ellipsis text-ink placeholder:text-muted focus:ring-0 focus:outline-none"
		type="search"
		{name}
		{placeholder}
		{autocomplete}
		aria-label={label}
		role={inputRole}
		aria-controls={ariaControls}
		aria-expanded={ariaExpanded}
		aria-activedescendant={ariaActivedescendant}
		aria-autocomplete={ariaAutocomplete}
		{oninput}
		{onkeydown}
		{onfocus}
		{onblur}
	/>
</form>
