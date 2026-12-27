<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';
	import type { TrustFeature } from './types';

	let {
		features,
		payments = [],
		paymentsLabel,
		children,
		class: className
	}: {
		features: TrustFeature[];
		payments?: { src: string; alt: string }[];
		paymentsLabel?: string;
		children?: Snippet;
		class?: string;
	} = $props();
</script>

<section class={cn('w-full rounded-card border border-primary-soft bg-white p-4 text-ink sm:p-5', className)}>
	{#if children}
		<div class="border-b border-line pb-4">
			{@render children()}
		</div>
	{/if}

	<ul class="grid grid-cols-1 gap-4 pt-4 text-sm leading-relaxed sm:grid-cols-2 lg:grid-cols-4">
		{#each features as feature}
			<li class="flex items-center gap-2.5">
				{#if feature.icon}
					<img src={feature.icon} alt="" width="36" height="36" class="h-9 w-9 shrink-0" loading="lazy" />
				{/if}
				<span>{feature.text}</span>
			</li>
		{/each}
	</ul>

	{#if payments.length}
		<ul class="mt-4 flex flex-wrap items-center gap-1.5 border-t border-line pt-4" aria-label={paymentsLabel}>
			{#each payments as payment}
				<li class="flex-1 basis-10">
					<img src={payment.src} alt={payment.alt} width="37" height="25" class="h-auto w-full" loading="lazy" />
				</li>
			{/each}
		</ul>
	{/if}
</section>
