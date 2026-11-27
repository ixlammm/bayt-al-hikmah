<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from './utils';

	let {
		title,
		description,
		children,
		footer,
		class: className
	}: {
		title: string;
		description?: string;
		children: Snippet;
		footer?: Snippet;
		class?: string;
	} = $props();
</script>

<main class={cn('min-h-[60vh] bg-surface px-4 py-12', className)}>
	<div class="mx-auto w-full max-w-[480px]">
		<h1 class="mb-6 text-center font-serif text-3xl font-bold text-ink">{title}</h1>

		<div class="rounded-card border border-line bg-white">
			{#if description}
				<div class="border-b border-line p-6 text-sm leading-relaxed font-semibold text-primary-deep">
					{description}
				</div>
			{/if}
			<div class="p-6">
				{@render children()}
			</div>
		</div>

		{#if footer}
			<div class="mt-5 text-center text-sm text-muted">
				{@render footer()}
			</div>
		{/if}
	</div>
</main>
