<script lang="ts">
	import type { Snippet } from 'svelte';
	import CircleCheck from '@lucide/svelte/icons/circle-check';
	import CircleAlert from '@lucide/svelte/icons/circle-alert';
	import Info from '@lucide/svelte/icons/info';
	import { cn } from './utils';

	type Tone = 'info' | 'success' | 'warning' | 'error';

	let {
		tone = 'info',
		title,
		children,
		class: className
	}: {
		tone?: Tone;
		title?: string;
		children: Snippet;
		class?: string;
	} = $props();

	const tones: Record<Tone, string> = {
		info: 'border-info-soft bg-info-soft text-primary',
		success: 'border-green/20 bg-green/5 text-green',
		warning: 'border-warning-soft bg-warning-soft text-amber-800',
		error: 'border-sale/20 bg-sale/5 text-sale'
	};

	const icons = { info: Info, success: CircleCheck, warning: CircleAlert, error: CircleAlert };
	let Icon = $derived(icons[tone]);
</script>

<div
	role={tone === 'error' || tone === 'warning' ? 'alert' : 'status'}
	class={cn('flex items-start gap-3 rounded-lg border p-3 text-sm', tones[tone], className)}
>
	<Icon class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
	<div class="flex flex-col gap-1">
		{#if title}
			<p class="font-bold">{title}</p>
		{/if}
		<div class="leading-relaxed">{@render children()}</div>
	</div>
</div>
