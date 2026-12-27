<script lang="ts">
	import type { Snippet } from 'svelte';
	import { Tooltip } from 'bits-ui';

	let {
		content,
		children,
		side = 'top'
	}: {
		content: string;
		children: Snippet;
		side?: 'top' | 'bottom' | 'left' | 'right';
	} = $props();
</script>

<Tooltip.Provider>
	<Tooltip.Root>
		<Tooltip.Trigger>
			{@render children()}
		</Tooltip.Trigger>
		<Tooltip.Portal>
			<Tooltip.Content
				{side}
				sideOffset={8}
				class="z-50 max-w-64 rounded bg-ink px-3.5 py-2.5 text-center text-xs leading-relaxed font-normal text-white shadow-lg"
			>
				{content}
				<Tooltip.Arrow class="fill-ink" />
			</Tooltip.Content>
		</Tooltip.Portal>
	</Tooltip.Root>
</Tooltip.Provider>
