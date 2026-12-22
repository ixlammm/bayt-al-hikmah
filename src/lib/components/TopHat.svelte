<script lang="ts">
	import { onMount } from 'svelte';

	let { messages }: { messages: string[] } = $props();

	let index = $state(0);

	onMount(() => {
		if (messages.length < 2) return;

		const timer = setInterval(() => (index = (index + 1) % messages.length), 6000);
		return () => clearInterval(timer);
	});
</script>

{#if messages.length > 0}
	<div
		class="grid overflow-hidden text-center text-sm [&_a]:underline [&_a]:underline-offset-4"
		style="background-color: var(--color-egg); color: var(--color-ink);"
	>
		{#each messages as message, i (i)}
			<div
				class="flex items-center justify-center px-4 py-2 transition-transform duration-500 ease-in-out [grid-area:1/1]"
				class:-translate-y-full={i !== index}
				aria-hidden={i !== index}
			>
				<div>{@html message}</div>
			</div>
		{/each}
	</div>
{/if}
