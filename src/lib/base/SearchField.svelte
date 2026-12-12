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
		class: className
	}: {
		value?: string;
		action?: string;
		name?: string;
		placeholder?: string;
		label?: string;
		submitLabel?: string;
		size?: 'sm' | 'md' | 'lg';
		class?: string;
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
	onsubmit={(event) => event.preventDefault()}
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
		aria-label={label}
	/>
</form>
