<script lang="ts">
	import LoaderCircle from '@lucide/svelte/icons/loader-circle';
	import { cn } from './utils';

	let {
		label,
		size = 'md',
		class: className
	}: {
		label?: string;
		size?: 'sm' | 'md' | 'lg';
		class?: string;
	} = $props();

	const sizes = {
		sm: 'h-4 w-4',
		md: 'h-6 w-6',
		lg: 'h-9 w-9'
	};
</script>

<LoaderCircle class={cn('animate-spin', sizes[size], className)} aria-hidden="true" />
{#if label}
	<span class="sr-only">{label}</span>
{/if}
